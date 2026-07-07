<?php
/**
 * MASMED Parcel Hub System
 * student/history.php — Parcel collection history (collected/unclaimed)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'history';

// Pagination & Filters
$page    = max(1, (int)($_GET['page'] ?? 1));
$search  = clean($_GET['search'] ?? '');
$status  = clean($_GET['status'] ?? '');

$pdo    = getDB();
$where  = ['p.student_id = :uid', "p.status NOT IN ('stored','pending')"];
$params = [':uid' => $userId];

if ($search) {
    $where[]            = '(p.tracking_number LIKE :q1 OR p.courier LIKE :q2)';
    $params[':q1']      = "%{$search}%";
    $params[':q2']      = "%{$search}%";
}
if ($status && in_array($status, ['collected', 'unclaimed'])) {
    $where[]            = 'p.status = :st';
    $params[':st']      = $status;
}

$whereStr = implode(' AND ', $where);

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM parcels p WHERE $whereStr");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();

$pag = paginate($total, $page);

$stmt = $pdo->prepare(
    "SELECT p.*, ls.slot_code,
            py.total_amount, py.payment_status, py.receipt_number
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE $whereStr
     ORDER BY p.updated_at DESC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit',  $pag['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$parcels = $stmt->fetchAll();

$pageTitle = 'Parcel History';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

<div class="page-header">
    <h1 class="page-title"><i class="bi bi-clock-history me-2"></i>Parcel History</h1>
    <p class="page-subtitle">Your past parcel collections</p>
  </div>

  <!-- Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="1">
        <div class="col-md-5">
          <label class="form-label small fw-600">Search</label>
          <input type="text" class="form-control" name="search"
                 placeholder="Tracking number or courier..."
                 value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-600">Status</label>
          <select class="form-select" name="status">
            <option value="">All</option>
            <option value="collected" <?= $status === 'collected' ? 'selected' : '' ?>>Collected</option>
            <option value="unclaimed" <?= $status === 'unclaimed' ? 'selected' : '' ?>>Unclaimed</option>
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-search me-1"></i>Filter
          </button>
        </div>
        <div class="col-md-2">
          <a href="<?= APP_URL ?>/student/history.php" class="btn btn-outline-secondary w-100">
            <i class="bi bi-x-circle me-1"></i>Clear
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- Results -->
  <div class="card-masmed">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span>
        <i class="bi bi-list-ul me-2"></i>
        <?= $total ?> parcel(s) found
      </span>
    </div>
    <div class="card-body p-0">
      <?php if (empty($parcels)): ?>
        <div class="empty-state">
          <div class="empty-state-icon">📋</div>
          <h5>No Records Found</h5>
          <p>Your parcel collection history will appear here.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr>
                <th data-sort>Tracking Number</th>
                <th data-sort>Courier</th>
                <th data-sort>Locker</th>
                <th data-sort>Arrived</th>
                <th data-sort>Collected</th>
                <th data-sort>Payment</th>
                <th data-sort>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($parcels as $p): ?>
              <tr>
                <td class="fw-700"><?= e($p['tracking_number']) ?></td>
                <td><?= e($p['courier']) ?></td>
                <td><?= e($p['slot_code'] ?? '—') ?></td>
                <td><?= formatDate($p['arrived_at'], 'd M Y') ?></td>
                <td><?= $p['collected_at'] ? formatDate($p['collected_at'], 'd M Y') : '—' ?></td>
                <td>
                  <?php if ($p['payment_status']): ?>
                    <span class="badge-status badge-<?= e($p['payment_status']) ?>">
                      <?= ucfirst($p['payment_status']) ?>
                    </span>
                    <?php if ($p['total_amount']): ?>
                      <div class="small text-muted">RM <?= number_format($p['total_amount'], 2) ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge-status badge-<?= e($p['status']) ?>">
                    <?= ucfirst($p['status']) ?>
                  </span>
                </td>
                <td class="actions">
                  <a href="<?= APP_URL ?>/student/parcel_detail.php?id=<?= $p['parcel_id'] ?>"
                     class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="View Details">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if ($p['payment_status'] === 'paid'): ?>
                    <a href="<?= APP_URL ?>/student/receipt.php?id=<?= $p['parcel_id'] ?>"
                       class="btn btn-sm btn-outline-success ms-1" data-bs-toggle="tooltip" title="View Receipt">
                      <i class="bi bi-receipt"></i>
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <?php if ($pag['pages'] > 1): ?>
        <div class="p-3">
          <nav>
            <ul class="pagination mb-0">
              <li class="page-item <?= $pag['current'] <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $pag['current'] - 1 ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>">
                  &laquo; Prev
                </a>
              </li>
              <?php for ($i = 1; $i <= $pag['pages']; $i++): ?>
                <li class="page-item <?= $i === $pag['current'] ? 'active' : '' ?>">
                  <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>"><?= $i ?></a>
                </li>
              <?php endfor; ?>
              <li class="page-item <?= $pag['current'] >= $pag['pages'] ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $pag['current'] + 1 ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>">
                  Next &raquo;
                </a>
              </li>
            </ul>
          </nav>
        </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
