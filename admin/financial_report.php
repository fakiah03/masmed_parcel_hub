<?php
/**
 * MASMED Parcel Hub System
 * admin/financial_report.php — Financial Report Module
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'financial_report';
$userRole    = 'admin';
$pdo         = getDB();

// ── Filters & Search ──
$presetDate = clean($_GET['date_filter'] ?? 'this_month');
$dateFrom   = clean($_GET['date_from'] ?? '');
$dateTo     = clean($_GET['date_to'] ?? '');
$search     = clean($_GET['search'] ?? '');
$sort       = clean($_GET['sort'] ?? 'date_desc');
$page       = max(1, (int)($_GET['page'] ?? 1));

// Determine date conditions
$dateCond = "1=1";
if ($presetDate === 'custom' && $dateFrom && $dateTo) {
    $dateCond = "DATE(py.created_at) BETWEEN :df AND :dt";
} else {
    // Defaults to created_at for all, paid_at for revenue
    switch ($presetDate) {
        case 'today':      $dateCond = "DATE(py.created_at) = CURDATE()"; break;
        case 'this_week':  $dateCond = "YEARWEEK(py.created_at, 1) = YEARWEEK(CURDATE(), 1)"; break;
        case 'this_month': $dateCond = "YEAR(py.created_at) = YEAR(CURDATE()) AND MONTH(py.created_at) = MONTH(CURDATE())"; break;
        case 'this_year':  $dateCond = "YEAR(py.created_at) = YEAR(CURDATE())"; break;
        case 'all_time':   $dateCond = "1=1"; break;
        default:           $presetDate = 'this_month'; $dateCond = "YEAR(py.created_at) = YEAR(CURDATE()) AND MONTH(py.created_at) = MONTH(CURDATE())";
    }
}

// Build query conditions
$where = [$dateCond];
$params = [];

if ($presetDate === 'custom') {
    $params[':df'] = $dateFrom;
    $params[':dt'] = $dateTo;
}

if ($search) {
    $where[] = "(py.receipt_number LIKE :q1 OR u.full_name LIKE :q2 OR u.student_id LIKE :q3)";
    $params[':q1'] = "%{$search}%";
    $params[':q2'] = "%{$search}%";
    $params[':q3'] = "%{$search}%";
}
$whereStr = implode(' AND ', $where);

// Sorting
$orderBy = "py.created_at DESC";
if ($sort === 'date_asc') $orderBy = "py.created_at ASC";
if ($sort === 'amount_desc') $orderBy = "py.total_amount DESC";
if ($sort === 'amount_asc') $orderBy = "py.total_amount ASC";

// ── Summary Statistics ──
// We use the same WHERE conditions for these stats, but for revenue we only count 'paid' status.
$sqlStats = "
    SELECT 
        COUNT(*) as total_payments,
        SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END) as total_revenue,
        SUM(CASE WHEN payment_status = 'pending' THEN total_amount ELSE 0 END) as pending_amount,
        COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_count,
        SUM(CASE WHEN payment_status = 'waived' THEN 1 ELSE 0 END) as waived_count,
        SUM(CASE WHEN payment_status = 'paid' AND payment_method = 'cash' THEN total_amount ELSE 0 END) as cash_revenue,
        SUM(CASE WHEN payment_status = 'paid' AND payment_method = 'online' THEN total_amount ELSE 0 END) as online_revenue
    FROM payments py
    LEFT JOIN users u ON py.student_id = u.user_id
    WHERE $whereStr
";
$stmtStats = $pdo->prepare($sqlStats);
$stmtStats->execute($params);
$summary = $stmtStats->fetch();

// ── Trend Chart Data ──
// Group by Day if period is <= month, else group by Month
$trendFormat = ($presetDate === 'this_year' || $presetDate === 'all_time') ? "'%Y-%m'" : "'%Y-%m-%d'";
$sqlTrend = "
    SELECT DATE_FORMAT(py.paid_at, $trendFormat) as label, SUM(py.total_amount) as revenue
    FROM payments py
    LEFT JOIN users u ON py.student_id = u.user_id
    WHERE $whereStr AND py.payment_status = 'paid' AND py.paid_at IS NOT NULL
    GROUP BY label ORDER BY label ASC
";
$stmtTrend = $pdo->prepare($sqlTrend);
$stmtTrend->execute($params);
$trendData = $stmtTrend->fetchAll();

// ── Transactions Table ──
$sqlCount = "SELECT COUNT(*) FROM payments py LEFT JOIN users u ON py.student_id = u.user_id WHERE $whereStr";
$stmtC = $pdo->prepare($sqlCount);
$stmtC->execute($params);
$totalRecords = (int)$stmtC->fetchColumn();
$pag = paginate($totalRecords, $page, 20);

$sqlTrans = "
    SELECT py.*, u.full_name as student_name, u.student_id as student_matric, p.tracking_number
    FROM payments py
    LEFT JOIN users u ON py.student_id = u.user_id
    LEFT JOIN parcels p ON py.parcel_id = p.parcel_id
    WHERE $whereStr
    ORDER BY $orderBy
    LIMIT :lim OFFSET :off
";
$stmtTrans = $pdo->prepare($sqlTrans);
$stmtTrans->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmtTrans->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
foreach ($params as $k => $v) { $stmtTrans->bindValue($k, $v); }
$stmtTrans->execute();
$transactions = $stmtTrans->fetchAll();

// Export URLs
$exportParams = http_build_query([
    'date_filter' => $presetDate, 'date_from' => $dateFrom, 'date_to' => $dateTo,
    'search' => $search, 'sort' => $sort
]);

$pageTitle = 'Financial Report';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <!-- Header -->
  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-wallet2 me-2"></i>Financial Report</h1>
      <p class="page-subtitle">Analyze revenue and payment transactions</p>
    </div>
    <div class="d-flex gap-2">
      <a href="<?= APP_URL ?>/admin/export_financial.php?format=pdf&<?= $exportParams ?>" target="_blank" class="btn btn-outline-danger">
        <i class="bi bi-file-earmark-pdf me-2"></i>PDF
      </a>
      <a href="<?= APP_URL ?>/admin/export_financial.php?format=excel&<?= $exportParams ?>" class="btn btn-outline-success">
        <i class="bi bi-file-earmark-excel me-2"></i>Excel
      </a>
      <a href="<?= APP_URL ?>/admin/export_financial.php?format=csv&<?= $exportParams ?>" class="btn btn-outline-primary">
        <i class="bi bi-filetype-csv me-2"></i>CSV
      </a>
    </div>
  </div>

  <!-- Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" id="filterForm" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="1">
        <div class="col-md-2">
          <label class="form-label small fw-600">Time Period</label>
          <select class="form-select" name="date_filter" id="dateFilter" onchange="toggleCustomDates()">
            <option value="today" <?= $presetDate === 'today' ? 'selected' : '' ?>>Today</option>
            <option value="this_week" <?= $presetDate === 'this_week' ? 'selected' : '' ?>>This Week</option>
            <option value="this_month" <?= $presetDate === 'this_month' ? 'selected' : '' ?>>This Month</option>
            <option value="this_year" <?= $presetDate === 'this_year' ? 'selected' : '' ?>>This Year</option>
            <option value="all_time" <?= $presetDate === 'all_time' ? 'selected' : '' ?>>All Time</option>
            <option value="custom" <?= $presetDate === 'custom' ? 'selected' : '' ?>>Custom Range...</option>
          </select>
        </div>
        <div class="col-md-2 custom-date" style="display: <?= $presetDate === 'custom' ? 'block' : 'none' ?>;">
          <label class="form-label small fw-600">From</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div class="col-md-2 custom-date" style="display: <?= $presetDate === 'custom' ? 'block' : 'none' ?>;">
          <label class="form-label small fw-600">To</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-600">Search</label>
          <input type="text" class="form-control" name="search" placeholder="Receipt, name, matric..." value="<?= e($search) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Sort By</label>
          <select class="form-select" name="sort">
            <option value="date_desc" <?= $sort === 'date_desc' ? 'selected' : '' ?>>Newest First</option>
            <option value="date_asc" <?= $sort === 'date_asc' ? 'selected' : '' ?>>Oldest First</option>
            <option value="amount_desc" <?= $sort === 'amount_desc' ? 'selected' : '' ?>>Highest Amount</option>
            <option value="amount_asc" <?= $sort === 'amount_asc' ? 'selected' : '' ?>>Lowest Amount</option>
          </select>
        </div>
        <div class="col-md-1"><button type="submit" class="btn btn-primary w-100">Apply</button></div>
      </form>
    </div>
  </div>

  <!-- Summary Cards -->
  <div class="row g-3 mb-4 animate-children">
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card green h-100">
        <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
        <div>
          <div class="stat-label">Total Revenue</div>
          <div class="stat-value text-nowrap">RM <?= number_format($summary['total_revenue'] ?? 0, 2) ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card info h-100">
        <div class="stat-icon info"><i class="bi bi-receipt"></i></div>
        <div>
          <div class="stat-label">Total Transactions</div>
          <div class="stat-value"><?= number_format($summary['total_payments'] ?? 0) ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card warning h-100">
        <div class="stat-icon warning"><i class="bi bi-hourglass-split"></i></div>
        <div>
          <div class="stat-label">Pending Payments</div>
          <div class="stat-value text-nowrap">
            RM <?= number_format($summary['pending_amount'] ?? 0, 2) ?>
            <span class="fs-6 text-muted ms-1">(<?= $summary['pending_count'] ?? 0 ?>)</span>
          </div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card sage h-100">
        <div class="stat-icon sage"><i class="bi bi-pie-chart"></i></div>
        <div>
          <div class="stat-label">Payment Methods</div>
          <div class="small fw-600 mt-1">
            <span class="text-success"><i class="bi bi-cash me-1"></i>Cash: RM <?= number_format($summary['cash_revenue'] ?? 0, 2) ?></span><br>
            <span class="text-info"><i class="bi bi-globe me-1"></i>Online: RM <?= number_format($summary['online_revenue'] ?? 0, 2) ?></span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Chart & Insights -->
  <div class="row g-4 mb-4">
    <div class="col-12">
      <div class="chart-card">
        <div class="chart-title"><i class="bi bi-graph-up-arrow me-2"></i>Revenue Trend</div>
        <?php if (empty($trendData)): ?>
          <div class="text-center text-muted py-5"><i class="bi bi-bar-chart fs-1 mb-2 d-block"></i>No revenue data for this period.</div>
        <?php else: ?>
          <canvas id="financialTrendChart" height="80"></canvas>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Transactions Table -->
  <div class="card-masmed mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><i class="bi bi-table me-2"></i>Payment Transactions</span>
      <span class="badge bg-secondary"><?= number_format($totalRecords) ?> Records</span>
    </div>
    <div class="card-body p-0">
      <?php if (empty($transactions)): ?>
        <div class="empty-state"><div class="empty-state-icon">📄</div><h5>No transactions found</h5></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr>
                <th>Date</th>
                <th>Receipt No</th>
                <th>Student</th>
                <th>Tracking Number</th>
                <th>Method</th>
                <th>Status</th>
                <th class="text-end">Amount (RM)</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($transactions as $t): ?>
              <tr>
                <td class="small"><?= formatDate($t['created_at'], 'd M Y, h:i A') ?></td>
                <td class="fw-700"><?= e($t['receipt_number'] ?? '—') ?></td>
                <td>
                  <div class="fw-600"><?= e($t['student_name']) ?></div>
                  <div class="small text-muted"><?= e($t['student_matric']) ?></div>
                </td>
                <td class="small"><?= e($t['tracking_number']) ?></td>
                <td>
                  <?php if ($t['payment_method'] === 'cash'): ?>
                    <span class="badge bg-success bg-opacity-10 text-success"><i class="bi bi-cash me-1"></i>Cash</span>
                  <?php else: ?>
                    <span class="badge bg-info bg-opacity-10 text-info"><i class="bi bi-globe me-1"></i>Online</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge-status badge-<?= e($t['payment_status']) ?>">
                    <?= ucfirst($t['payment_status']) ?>
                  </span>
                </td>
                <td class="text-end fw-800 <?= $t['payment_status'] === 'paid' ? 'text-success' : 'text-muted' ?>">
                  <?= number_format($t['total_amount'], 2) ?>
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
                <a class="page-link" href="?page=<?= $i ?>&date_filter=<?= $presetDate ?>&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>&search=<?= urlencode($search) ?>&sort=<?= $sort ?>"><?= $i ?></a>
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

<script>
function toggleCustomDates() {
  const isCustom = document.getElementById('dateFilter').value === 'custom';
  document.querySelectorAll('.custom-date').forEach(el => {
    el.style.display = isCustom ? 'block' : 'none';
  });
}

<?php if (!empty($trendData)): ?>
const trendCtx = document.getElementById('financialTrendChart');
if (trendCtx) {
  new Chart(trendCtx, {
    type: 'line',
    data: {
      labels: <?= json_encode(array_column($trendData, 'label')) ?>,
      datasets: [{
        label: 'Revenue (RM)',
        data: <?= json_encode(array_column($trendData, 'revenue')) ?>,
        fill: true,
        backgroundColor: 'rgba(67, 116, 50, 0.15)',
        borderColor: '#437432',
        borderWidth: 2,
        tension: 0.4,
        pointBackgroundColor: '#437432',
        pointRadius: 4
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => 'RM ' + ctx.raw.toFixed(2) } } },
      scales: {
        y: { beginAtZero: true, ticks: { callback: v => 'RM ' + v, font: { family: 'Montserrat' } } },
        x: { ticks: { font: { family: 'Montserrat' } } }
      }
    }
  });
}
<?php endif; ?>
</script>
