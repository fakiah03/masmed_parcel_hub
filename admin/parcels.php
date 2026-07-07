<?php
/**
 * MASMED Parcel Hub System
 * admin/parcels.php — Admin parcel management (all parcels)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'parcels';
$userRole    = 'admin';
$pdo         = getDB();

$search = clean($_GET['search'] ?? '');
$status = clean($_GET['status'] ?? '');
$sort   = in_array($_GET['sort'] ?? '', ['arrived_at','tracking_number','status','courier']) ? $_GET['sort'] : 'arrived_at';
$dir    = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$page   = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];
if ($search) {
    $where[] = '(p.tracking_number LIKE :q1 OR u.full_name LIKE :q2 OR u.student_id LIKE :q3 OR p.courier LIKE :q4)';
    $params[':q1'] = "%{$search}%";
    $params[':q2'] = "%{$search}%";
    $params[':q3'] = "%{$search}%";
    $params[':q4'] = "%{$search}%";
}
if ($status && in_array($status, ['pending','stored','collected','unclaimed'])) { $where[] = 'p.status = :st'; $params[':st'] = $status; }
$whereStr = implode(' AND ', $where);

$stC = $pdo->prepare("SELECT COUNT(*) FROM parcels p JOIN users u ON p.student_id = u.user_id WHERE $whereStr");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
$pag   = paginate($total, $page);

$stmt = $pdo->prepare(
    "SELECT p.*, u.full_name AS student_name, u.student_id AS student_matric,
            ls.slot_code, py.payment_status, py.total_amount
     FROM parcels p
     JOIN users u ON p.student_id = u.user_id
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE $whereStr ORDER BY p.{$sort} {$dir} LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$parcels = $stmt->fetchAll();

$flashSuccess = getFlash('success');
$pageTitle    = 'Manage Parcels';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-box-seam me-2"></i>All Parcels</h1>
      <p class="page-subtitle"><?= number_format($total) ?> total parcel(s)</p>
    </div>
  </div>

  <?php if ($flashSuccess): ?><div class="alert alert-success alert-auto-dismiss"><i class="bi bi-check-circle-fill me-2"></i><?= e($flashSuccess) ?></div><?php endif; ?>

  <!-- Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="1">
        <div class="col-md-4">
          <label class="form-label small fw-600">Search</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search text-green"></i></span>
            <input type="text" class="form-control" name="search"
                   placeholder="Tracking, student, matric, courier..." value="<?= e($search) ?>">
          </div>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Status</label>
          <select class="form-select" name="status">
            <option value="">All</option>
            <?php foreach (['pending','stored','collected','unclaimed'] as $s): ?>
              <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Sort By</label>
          <select class="form-select" name="sort">
            <option value="arrived_at" <?= $sort === 'arrived_at' ? 'selected' : '' ?>>Arrival</option>
            <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Status</option>
            <option value="tracking_number" <?= $sort === 'tracking_number' ? 'selected' : '' ?>>Tracking</option>
          </select>
        </div>
        <div class="col-md-1">
          <select class="form-select" name="dir">
            <option value="desc" <?= $dir === 'DESC' ? 'selected' : '' ?>>↓</option>
            <option value="asc"  <?= $dir === 'ASC'  ? 'selected' : '' ?>>↑</option>
          </select>
        </div>
        <div class="col-md-1"><button type="submit" class="btn btn-primary w-100">Go</button></div>
        <div class="col-md-2"><a href="<?= APP_URL ?>/admin/parcels.php" class="btn btn-outline-secondary w-100">Clear</a></div>
      </form>
    </div>
  </div>

  <!-- Table -->
  <div class="card-masmed">
    <div class="card-body p-0">
      <?php if (empty($parcels)): ?>
        <div class="empty-state"><div class="empty-state-icon">📭</div><h5>No Parcels Found</h5></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr>
                <th>Tracking</th><th>Student</th><th>Courier</th><th>Locker</th>
                <th>Arrived</th><th>Status</th><th>Payment</th><th>Days</th><th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($parcels as $p):
                $pay     = calculatePayment($p['arrived_at']);
                $overdue = $pay['late_days'] > 0 && in_array($p['status'], ['stored','pending']);
              ?>
              <tr class="<?= $overdue ? 'table-warning' : '' ?>">
                <td class="fw-700"><?= e($p['tracking_number']) ?></td>
                <td>
                  <div class="fw-600"><?= e($p['student_name']) ?></div>
                  <div class="small text-muted"><?= e($p['student_matric']) ?></div>
                </td>
                <td><?= e($p['courier']) ?></td>
                <td><?= e($p['slot_code'] ?? '—') ?></td>
                <td class="small"><?= formatDate($p['arrived_at'], 'd M Y') ?></td>
                <td><span class="badge-status badge-<?= e($p['status']) ?>"><?= ucfirst($p['status']) ?></span></td>
                <td>
                  <?php if ($p['payment_status']): ?>
                    <span class="badge-status badge-<?= e($p['payment_status']) ?>"><?= ucfirst($p['payment_status']) ?></span>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td class="fw-700 <?= $overdue ? 'text-danger' : 'text-muted' ?>"><?= $pay['days_held'] ?>d</td>
                <td class="actions">
                  <a href="<?= APP_URL ?>/staff/parcel_edit.php?id=<?= $p['parcel_id'] ?>"
                     class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Edit">
                    <i class="bi bi-pencil"></i>
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($pag['pages'] > 1): ?>
        <div class="p-3 border-top">
          <nav><ul class="pagination mb-0">
            <?php for ($i = 1; $i <= $pag['pages']; $i++): ?>
              <li class="page-item <?= $i === $pag['current'] ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>&sort=<?= $sort ?>&dir=<?= strtolower($dir) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
          </ul></nav>
        </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
