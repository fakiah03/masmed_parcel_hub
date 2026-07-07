<?php
/**
 * MASMED Parcel Hub System
 * admin/payments.php — View and manage all payments
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'payments';
$userRole    = 'admin';
$pdo         = getDB();

$search = clean($_GET['search'] ?? '');
$status = clean($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];
if ($search) {
    $where[] = '(p.tracking_number LIKE :q1 OR u.full_name LIKE :q2 OR u.student_id LIKE :q3 OR py.receipt_number LIKE :q4)';
    $params[':q1'] = "%{$search}%";
    $params[':q2'] = "%{$search}%";
    $params[':q3'] = "%{$search}%";
    $params[':q4'] = "%{$search}%";
}
if ($status && in_array($status, ['pending','paid','waived'])) { $where[] = 'py.payment_status = :st'; $params[':st'] = $status; }
$whereStr = implode(' AND ', $where);

$stC = $pdo->prepare("SELECT COUNT(*) FROM payments py JOIN parcels p ON py.parcel_id = p.parcel_id JOIN users u ON py.student_id = u.user_id WHERE $whereStr");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
$pag   = paginate($total, $page);

$stmt = $pdo->prepare(
    "SELECT py.*, p.tracking_number, p.courier, p.arrived_at,
            u.full_name AS student_name, u.student_id AS student_matric,
            u2.full_name AS staff_name
     FROM payments py
     JOIN parcels p ON py.parcel_id = p.parcel_id
     JOIN users u ON py.student_id = u.user_id
     LEFT JOIN users u2 ON py.processed_by = u2.user_id
     WHERE $whereStr
     ORDER BY py.created_at DESC
     LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$payments = $stmt->fetchAll();

// Summary
$summary = $pdo->query(
    "SELECT payment_status, COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as total FROM payments GROUP BY payment_status"
)->fetchAll();
$summaryMap = [];
foreach ($summary as $s) $summaryMap[$s['payment_status']] = $s;

$pageTitle = 'Payments';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header">
    <h1 class="page-title"><i class="bi bi-cash-stack me-2"></i>Payments</h1>
    <p class="page-subtitle"><?= number_format($total) ?> payment record(s)</p>
  </div>

  <!-- Summary Stats -->
  <div class="row g-3 mb-4">
    <div class="col-sm-4">
      <div class="stat-card green">
        <div class="stat-icon green"><i class="bi bi-check-circle"></i></div>
        <div>
          <div class="stat-label">Total Collected</div>
          <div class="stat-value">RM <?= number_format($summaryMap['paid']['total'] ?? 0, 2) ?></div>
          <div class="stat-trend up"><?= $summaryMap['paid']['cnt'] ?? 0 ?> payments</div>
        </div>
      </div>
    </div>
    <div class="col-sm-4">
      <div class="stat-card <?= ($summaryMap['pending']['cnt'] ?? 0) > 0 ? 'danger' : 'sage' ?>">
        <div class="stat-icon <?= ($summaryMap['pending']['cnt'] ?? 0) > 0 ? 'danger' : 'sage' ?>">
          <i class="bi bi-hourglass-split"></i>
        </div>
        <div>
          <div class="stat-label">Pending</div>
          <div class="stat-value">RM <?= number_format($summaryMap['pending']['total'] ?? 0, 2) ?></div>
          <div class="stat-trend down"><?= $summaryMap['pending']['cnt'] ?? 0 ?> unpaid</div>
        </div>
      </div>
    </div>
    <div class="col-sm-4">
      <div class="stat-card info">
        <div class="stat-icon info"><i class="bi bi-gift"></i></div>
        <div>
          <div class="stat-label">Waived</div>
          <div class="stat-value"><?= $summaryMap['waived']['cnt'] ?? 0 ?></div>
          <div class="stat-trend up">Exempted</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="1">
        <div class="col-md-5">
          <label class="form-label small fw-600">Search</label>
          <input type="text" class="form-control" name="search"
                 value="<?= e($search) ?>" placeholder="Tracking, student, matric, receipt...">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Status</label>
          <select class="form-select" name="status">
            <option value="">All</option>
            <?php foreach (['pending','paid','waived'] as $s): ?>
              <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Filter</button></div>
        <div class="col-md-3"><a href="<?= APP_URL ?>/admin/payments.php" class="btn btn-outline-secondary w-100">Clear</a></div>
      </form>
    </div>
  </div>

  <!-- Table -->
  <div class="card-masmed">
    <div class="card-body p-0">
      <?php if (empty($payments)): ?>
        <div class="empty-state"><div class="empty-state-icon">💳</div><h5>No Payments Found</h5></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr>
                <th>Receipt</th><th>Student</th><th>Tracking</th>
                <th>Base</th><th>Late Fee</th><th>Total</th>
                <th>Method</th><th>Status</th><th>Paid At</th><th>Processed By</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($payments as $pay): ?>
              <tr>
                <td class="fw-700 small"><?= e($pay['receipt_number'] ?? '—') ?></td>
                <td>
                  <div class="fw-600"><?= e($pay['student_name']) ?></div>
                  <div class="small text-muted"><?= e($pay['student_matric']) ?></div>
                </td>
                <td class="small"><?= e($pay['tracking_number']) ?></td>
                <td>RM <?= number_format($pay['base_fee'], 2) ?></td>
                <td class="<?= $pay['late_fee'] > 0 ? 'text-danger fw-700' : '' ?>">
                  RM <?= number_format($pay['late_fee'], 2) ?>
                </td>
                <td class="fw-800">RM <?= number_format($pay['total_amount'], 2) ?></td>
                <td class="text-capitalize"><?= e($pay['payment_method']) ?></td>
                <td><span class="badge-status badge-<?= e($pay['payment_status']) ?>"><?= ucfirst($pay['payment_status']) ?></span></td>
                <td class="small text-muted"><?= $pay['paid_at'] ? formatDate($pay['paid_at'], 'd M Y') : '—' ?></td>
                <td class="small"><?= e($pay['staff_name'] ?? '—') ?></td>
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
                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>"><?= $i ?></a>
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
