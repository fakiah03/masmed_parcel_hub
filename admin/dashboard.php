<?php
/**
 * MASMED Parcel Hub System
 * admin/dashboard.php — Merged Admin Dashboard (Stats + Reports + Activity Log)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'dashboard';
$userRole    = 'admin';

$pdo = getDB();

// ── Auto-cleanup: Delete activity logs older than 48 hours ──
$pdo->exec("DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)");

// ══════════════════════════════════════════════════════════════
// SECTION A: System Statistics
// ══════════════════════════════════════════════════════════════
$stats = [];
foreach ([
    'total_users'      => "SELECT COUNT(*) FROM users WHERE role = 'student'",
    'total_staff'      => "SELECT COUNT(*) FROM users WHERE role = 'staff'",
    'total_parcels'    => 'SELECT COUNT(*) FROM parcels',
    'stored_parcels'   => "SELECT COUNT(*) FROM parcels WHERE status IN ('stored','pending')",
    'collected_parcels'=> "SELECT COUNT(*) FROM parcels WHERE status = 'collected'",
    'overdue_parcels'  => "SELECT COUNT(*) FROM parcels WHERE status IN ('stored','pending') AND DATEDIFF(NOW(), arrived_at) > " . FREE_DAYS,
    'total_lockers'    => 'SELECT COUNT(*) FROM locker_slots',
    'available_lockers'=> "SELECT COUNT(*) FROM locker_slots WHERE status = 'available'",
    'total_revenue'    => "SELECT COALESCE(SUM(total_amount),0) FROM payments WHERE payment_status = 'paid'",
    'pending_payments' => "SELECT COUNT(*) FROM payments WHERE payment_status = 'pending'",
] as $k => $q) {
    $stats[$k] = $pdo->query($q)->fetchColumn();
}

// ── 7-day parcel trend ──
$trend = $pdo->query(
    "SELECT DATE(arrived_at) as date, COUNT(*) as count
     FROM parcels
     WHERE arrived_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(arrived_at)
     ORDER BY date ASC"
)->fetchAll();

$trendDates  = [];
$trendCounts = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $trendDates[] = date('d M', strtotime($d));
    $found = array_filter($trend, fn($r) => $r['date'] === $d);
    $trendCounts[] = $found ? reset($found)['count'] : 0;
}

// ── Status distribution ──
$statusDist = $pdo->query(
    "SELECT status, COUNT(*) as count FROM parcels GROUP BY status"
)->fetchAll(PDO::FETCH_KEY_PAIR);

// ══════════════════════════════════════════════════════════════
// SECTION B: Reports Data
// ══════════════════════════════════════════════════════════════

// Period filter for reports
$period = clean($_GET['period'] ?? '30');
$period = in_array($period, ['7','30','365']) ? (int)$period : 30;
$periodLabel = match($period) { 7 => 'Last 7 Days', 30 => 'Last 30 Days', 365 => 'Last 1 Year', default => 'Last 30 Days' };

// Parcel Arrivals (filtered by period)
$parcelTrend = $pdo->prepare(
    "SELECT DATE(arrived_at) as date, COUNT(*) as count
     FROM parcels WHERE arrived_at >= DATE_SUB(CURDATE(), INTERVAL :period DAY)
     GROUP BY DATE(arrived_at) ORDER BY date ASC"
);
$parcelTrend->execute([':period' => $period]);
$parcelTrend = $parcelTrend->fetchAll();

// Revenue by Month (filtered by period)
$revenueData = $pdo->prepare(
    "SELECT DATE_FORMAT(MIN(paid_at),'%b %Y') as month, SUM(total_amount) as revenue
     FROM payments WHERE payment_status = 'paid' AND paid_at IS NOT NULL
       AND paid_at >= DATE_SUB(CURDATE(), INTERVAL :period DAY)
     GROUP BY YEAR(paid_at), MONTH(paid_at)
     ORDER BY MIN(paid_at) ASC LIMIT 12"
);
$revenueData->execute([':period' => $period]);
$revenueData = $revenueData->fetchAll();

// Top Couriers (filtered by period)
$topCouriers = $pdo->prepare(
    "SELECT courier, COUNT(*) as count FROM parcels
     WHERE arrived_at >= DATE_SUB(CURDATE(), INTERVAL :period DAY)
     GROUP BY courier ORDER BY count DESC LIMIT 8"
);
$topCouriers->execute([':period' => $period]);
$topCouriers = $topCouriers->fetchAll();

// Locker Utilization (not period-dependent)
$lockerStats = $pdo->query(
    "SELECT size, status, COUNT(*) as count
     FROM locker_slots GROUP BY size, status ORDER BY size"
)->fetchAll();

// KPIs (filtered by period)
$periodConditionPay = "AND paid_at >= DATE_SUB(CURDATE(), INTERVAL {$period} DAY)";
$periodConditionPar = "AND arrived_at >= DATE_SUB(CURDATE(), INTERVAL {$period} DAY)";
$kpi = [];
foreach ([
    'total_revenue'     => "SELECT COALESCE(SUM(total_amount),0) FROM payments WHERE payment_status='paid' {$periodConditionPay}",
    'total_late_fees'   => "SELECT COALESCE(SUM(late_fee),0) FROM payments WHERE payment_status='paid' {$periodConditionPay}",
    'avg_days_held'     => "SELECT COALESCE(AVG(DATEDIFF(COALESCE(collected_at, NOW()), arrived_at)),0) FROM parcels WHERE 1=1 {$periodConditionPar}",
    'collection_rate'   => "SELECT ROUND(COALESCE(SUM(status='collected') / NULLIF(COUNT(*),0) * 100, 0), 1) FROM parcels WHERE 1=1 {$periodConditionPar}",
    'overdue_count'     => "SELECT COUNT(*) FROM parcels WHERE status IN ('stored','pending') AND DATEDIFF(NOW(), arrived_at) > " . FREE_DAYS,
] as $k => $q) {
    $kpi[$k] = $pdo->query($q)->fetchColumn();
}

// ══════════════════════════════════════════════════════════════
// SECTION C: Activity Log Data
// ══════════════════════════════════════════════════════════════
$logSearch   = clean($_GET['log_search'] ?? '');
$logAction   = clean($_GET['log_action'] ?? '');
$logPage     = max(1, (int)($_GET['log_page'] ?? 1));
$logDateFrom = clean($_GET['log_date_from'] ?? '');
$logDateTo   = clean($_GET['log_date_to']   ?? '');

$where  = ['1=1'];
$params = [];
if ($logSearch) {
    $where[] = '(al.description LIKE :q1 OR u.full_name LIKE :q2 OR u.student_id LIKE :q3)';
    $params[':q1'] = "%{$logSearch}%";
    $params[':q2'] = "%{$logSearch}%";
    $params[':q3'] = "%{$logSearch}%";
}
if ($logAction) { $where[] = 'al.action = :act'; $params[':act'] = $logAction; }
if ($logDateFrom) { $where[] = 'DATE(al.created_at) >= :df'; $params[':df'] = $logDateFrom; }
if ($logDateTo)   { $where[] = 'DATE(al.created_at) <= :dt'; $params[':dt'] = $logDateTo; }
$whereStr = implode(' AND ', $where);

$stC = $pdo->prepare("SELECT COUNT(*) FROM activity_log al LEFT JOIN users u ON al.user_id = u.user_id WHERE $whereStr");
$stC->execute($params);
$logTotal = (int)$stC->fetchColumn();
$pag      = paginate($logTotal, $logPage);

$stmtLogs = $pdo->prepare(
    "SELECT al.*, u.full_name, u.role as user_role, u.student_id as matric FROM activity_log al
     LEFT JOIN users u ON al.user_id = u.user_id
     WHERE $whereStr
     ORDER BY al.created_at DESC
     LIMIT :lim OFFSET :off"
);
$stmtLogs->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmtLogs->bindValue(':off', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmtLogs->bindValue($k, $v);
$stmtLogs->execute();
$logs = $stmtLogs->fetchAll();

// Distinct actions for filter dropdown
$actions = $pdo->query("SELECT DISTINCT action FROM activity_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Admin Dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <!-- Page Header -->
  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title">Admin Dashboard</h1>
      <p class="page-subtitle"><?= date('l, d F Y — h:i A') ?> | Admin: <?= e($user['full_name']) ?></p>
    </div>
    <button onclick="exportReportPDF()" class="btn btn-primary no-print">
      <i class="bi bi-file-earmark-pdf me-2"></i>Export Report PDF
    </button>
  </div>

  <!-- ═══════════════════════════════════════════════════════════ -->
  <!-- SYSTEM STATISTICS -->
  <!-- ═══════════════════════════════════════════════════════════ -->
  <div class="row g-3 mb-4 animate-children">
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card green">
        <div class="stat-icon green"><i class="bi bi-people"></i></div>
        <div>
          <div class="stat-label">Total Students</div>
          <div class="stat-value"><?= number_format($stats['total_users']) ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card info">
        <div class="stat-icon info"><i class="bi bi-box-seam"></i></div>
        <div>
          <div class="stat-label">Total Parcels</div>
          <div class="stat-value"><?= number_format($stats['total_parcels']) ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card <?= $stats['overdue_parcels'] > 0 ? 'danger' : 'sage' ?>">
        <div class="stat-icon <?= $stats['overdue_parcels'] > 0 ? 'danger' : 'sage' ?>">
          <i class="bi bi-exclamation-triangle"></i>
        </div>
        <div>
          <div class="stat-label">Overdue Parcels</div>
          <div class="stat-value"><?= $stats['overdue_parcels'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card green">
        <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
        <div>
          <div class="stat-label">Total Revenue</div>
          <div class="stat-value">RM <?= number_format($stats['total_revenue'], 2) ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card sage">
        <div class="stat-icon sage"><i class="bi bi-grid-3x3-gap"></i></div>
        <div>
          <div class="stat-label">Available Lockers</div>
          <div class="stat-value"><?= $stats['available_lockers'] ?> / <?= $stats['total_lockers'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card info">
        <div class="stat-icon info"><i class="bi bi-check2-circle"></i></div>
        <div>
          <div class="stat-label">Collected</div>
          <div class="stat-value"><?= $stats['collected_parcels'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card warning">
        <div class="stat-icon warning"><i class="bi bi-hourglass-split"></i></div>
        <div>
          <div class="stat-label">In Storage</div>
          <div class="stat-value"><?= $stats['stored_parcels'] ?></div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card <?= $stats['pending_payments'] > 0 ? 'danger' : 'sage' ?>">
        <div class="stat-icon <?= $stats['pending_payments'] > 0 ? 'danger' : 'sage' ?>">
          <i class="bi bi-cash-coin"></i>
        </div>
        <div>
          <div class="stat-label">Pending Payments</div>
          <div class="stat-value"><?= $stats['pending_payments'] ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════ -->
  <!-- CHARTS -->
  <!-- ═══════════════════════════════════════════════════════════ -->
  <div class="row g-4 mb-4">
    <div class="col-lg-8">
      <div class="chart-card">
        <div class="chart-title"><i class="bi bi-graph-up me-2"></i>7-Day Parcel Arrivals</div>
        <canvas id="trendChart" height="80"></canvas>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="chart-card">
        <div class="chart-title"><i class="bi bi-pie-chart me-2"></i>Parcel Status</div>
        <canvas id="statusChart" height="160"></canvas>
        <div class="mt-3">
          <?php foreach (['stored'=>['info','In Storage'], 'pending'=>['warning','Pending'], 'collected'=>['success','Collected'], 'unclaimed'=>['danger','Unclaimed']] as $k => [$col,$lbl]): ?>
          <div class="d-flex justify-content-between align-items-center mb-1 small">
            <span><?= $lbl ?></span>
            <span class="badge-status badge-<?= $k ?>"><?= $statusDist[$k] ?? 0 ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════ -->
  <!-- REPORTS SUMMARY -->
  <!-- ═══════════════════════════════════════════════════════════ -->
  <div id="reports-summary" class="card-masmed mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><i class="bi bi-bar-chart-line me-2"></i>Reports Summary — <?= $periodLabel ?></span>
      <div class="d-flex gap-2 no-print">
        <a href="<?= APP_URL ?>/admin/financial_report.php" class="btn btn-sm btn-outline-primary">
          <i class="bi bi-wallet2 me-1"></i>Full Financial Report
        </a>
        <div class="btn-group">
          <?php foreach (['7'=>'7 Days','30'=>'30 Days','365'=>'1 Year'] as $v => $lbl): ?>
            <a href="?period=<?= $v ?>#reports-summary"
               class="btn btn-sm <?= $period == $v ? 'btn-primary' : 'btn-outline-secondary' ?>">
              <?= $lbl ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="card-body">

      <!-- Report KPIs -->
      <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
          <div class="stat-card green">
            <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
            <div>
              <div class="stat-label">Total Revenue</div>
              <div class="stat-value" style="font-size:1.4rem;">RM <?= number_format($kpi['total_revenue'], 2) ?></div>
            </div>
          </div>
        </div>
        <div class="col-sm-6 col-xl-3">
          <div class="stat-card info">
            <div class="stat-icon info"><i class="bi bi-clock"></i></div>
            <div>
              <div class="stat-label">Avg. Days Held</div>
              <div class="stat-value"><?= number_format($kpi['avg_days_held'], 1) ?> d</div>
            </div>
          </div>
        </div>
        <div class="col-sm-6 col-xl-3">
          <div class="stat-card <?= $kpi['overdue_count'] > 0 ? 'danger' : 'sage' ?>">
            <div class="stat-icon <?= $kpi['overdue_count'] > 0 ? 'danger' : 'sage' ?>">
              <i class="bi bi-exclamation-triangle"></i>
            </div>
            <div>
              <div class="stat-label">Overdue Now</div>
              <div class="stat-value"><?= $kpi['overdue_count'] ?></div>
            </div>
          </div>
        </div>
        <div class="col-sm-6 col-xl-3">
          <div class="stat-card sage">
            <div class="stat-icon sage"><i class="bi bi-check2-circle"></i></div>
            <div>
              <div class="stat-label">Collection Rate</div>
              <div class="stat-value"><?= $kpi['collection_rate'] ?>%</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Parcel Arrivals Chart -->
      <div class="chart-card mb-4">
        <div class="chart-title"><i class="bi bi-graph-up me-2"></i>Parcel Arrivals (<?= $periodLabel ?>)</div>
        <canvas id="reportParcelChart" height="60"></canvas>
      </div>

      <!-- Revenue + Courier Charts -->
      <div class="row g-4 mb-4">
        <div class="col-lg-8">
          <div class="chart-card">
            <div class="chart-title"><i class="bi bi-cash-coin me-2"></i>Monthly Revenue (RM)</div>
            <canvas id="revenueChart" height="60"></canvas>
          </div>
        </div>
        <div class="col-lg-4">
          <div class="chart-card">
            <div class="chart-title"><i class="bi bi-truck me-2"></i>Top Couriers</div>
            <canvas id="courierChart"></canvas>
            <div class="mt-3">
              <?php foreach ($topCouriers as $courier): ?>
              <div class="d-flex justify-content-between align-items-center mb-1 small">
                <span><?= e($courier['courier']) ?></span>
                <span class="fw-700"><?= $courier['count'] ?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- Locker Utilization -->
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-grid-3x3-gap me-2"></i>Locker Utilization by Size</div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table-masmed w-100">
              <thead><tr><th>Size</th><th>Available</th><th>Occupied</th><th>Defective</th><th>Reserved</th><th>Total</th></tr></thead>
              <tbody>
                <?php
                $grouped = [];
                foreach ($lockerStats as $r) {
                  $grouped[$r['size']][$r['status']] = $r['count'];
                }
                foreach (['small','medium','large'] as $sz):
                  $g   = $grouped[$sz] ?? [];
                  $tot = array_sum($g);
                ?>
                <tr>
                  <td class="fw-700 text-capitalize"><?= $sz ?></td>
                  <td class="text-success fw-600"><?= $g['available'] ?? 0 ?></td>
                  <td class="text-info fw-600"><?= $g['occupied']  ?? 0 ?></td>
                  <td class="text-danger fw-600"><?= $g['defective'] ?? 0 ?></td>
                  <td class="text-warning fw-600"><?= $g['reserved'] ?? 0 ?></td>
                  <td class="fw-800"><?= $tot ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Report Generated Note -->
      <div class="text-muted small mt-3 text-end">
        <i class="bi bi-clock me-1"></i>Report generated: <?= date('d M Y, h:i:s A') ?>
      </div>

    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════ -->
  <!-- ACTIVITY LOG -->
  <!-- ═══════════════════════════════════════════════════════════ -->
  <div id="activity-log" class="card-masmed mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><i class="bi bi-journal-text me-2"></i>Activity Log</span>
      <span class="badge bg-secondary"><?= number_format($logTotal) ?> entries (last 48 hours)</span>
    </div>
    <div class="card-body">

      <!-- Filters -->
      <form method="GET" action="<?= APP_URL ?>/admin/dashboard.php#activity-log" class="row g-2 align-items-end mb-3 no-print">
        <input type="hidden" name="log_page" value="1">
        <div class="col-md-3">
          <label class="form-label small fw-600">Search</label>
          <input type="text" class="form-control" name="log_search"
                 value="<?= e($logSearch) ?>" placeholder="Name, matric, description...">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Action</label>
          <select class="form-select" name="log_action">
            <option value="">All Actions</option>
            <?php foreach ($actions as $a): ?>
              <option value="<?= e($a) ?>" <?= $logAction === $a ? 'selected' : '' ?>>
                <?= e(ucwords(str_replace('_', ' ', $a))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">From Date</label>
          <input type="date" class="form-control" name="log_date_from" value="<?= e($logDateFrom) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">To Date</label>
          <input type="date" class="form-control" name="log_date_to" value="<?= e($logDateTo) ?>">
        </div>
        <div class="col-md-1"><button type="submit" class="btn btn-primary w-100">Go</button></div>
        <div class="col-md-2"><a href="<?= APP_URL ?>/admin/dashboard.php#activity-log" class="btn btn-outline-secondary w-100">Clear</a></div>
      </form>

      <!-- Log Table -->
      <?php if (empty($logs)): ?>
        <div class="empty-state"><div class="empty-state-icon">📋</div><h5>No Logs Found</h5></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr><th>Time</th><th>User</th><th>Role</th><th>Action</th><th>Description</th><th>IP</th></tr>
            </thead>
            <tbody>
              <?php foreach ($logs as $log): ?>
              <tr>
                <td class="small text-muted" style="white-space:nowrap;">
                  <?= formatDate($log['created_at'], 'd M Y, h:i A') ?>
                </td>
                <td class="fw-600"><?= e($log['full_name'] ?? 'System') ?></td>
                <td>
                  <?php if ($log['user_role']): ?>
                    <span class="badge-status badge-<?= e($log['user_role']) ?>"><?= ucfirst($log['user_role']) ?></span>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge bg-secondary" style="font-size:.7rem;">
                    <?= e($log['action']) ?>
                  </span>
                </td>
                <td class="small"><?= e($log['description']) ?></td>
                <td class="small text-muted"><?= e($log['ip_address'] ?? '—') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <?php if ($pag['pages'] > 1): ?>
        <div class="p-3 border-top no-print">
          <nav><ul class="pagination mb-0">
            <li class="page-item <?= $pag['current'] <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="?log_page=<?= $pag['current']-1 ?>&log_search=<?= urlencode($logSearch) ?>&log_action=<?= $logAction ?>&log_date_from=<?= $logDateFrom ?>&log_date_to=<?= $logDateTo ?>#activity-log">Prev</a>
            </li>
            <?php for ($i = max(1,$pag['current']-2); $i <= min($pag['pages'],$pag['current']+2); $i++): ?>
              <li class="page-item <?= $i === $pag['current'] ? 'active' : '' ?>">
                <a class="page-link" href="?log_page=<?= $i ?>&log_search=<?= urlencode($logSearch) ?>&log_action=<?= $logAction ?>&log_date_from=<?= $logDateFrom ?>&log_date_to=<?= $logDateTo ?>#activity-log"><?= $i ?></a>
              </li>
            <?php endfor; ?>
            <li class="page-item <?= $pag['current'] >= $pag['pages'] ? 'disabled' : '' ?>">
              <a class="page-link" href="?log_page=<?= $pag['current']+1 ?>&log_search=<?= urlencode($logSearch) ?>&log_action=<?= $logAction ?>&log_date_from=<?= $logDateFrom ?>&log_date_to=<?= $logDateTo ?>#activity-log">Next</a>
            </li>
          </ul></nav>
        </div>
        <?php endif; ?>
      <?php endif; ?>

    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- Print Stylesheet -->
<style>
@media print {
  .sidebar, #sidebarToggle, .sidebar-overlay, .no-print, footer { display:none!important; }
  .main-with-sidebar { margin-left:0!important; }
  .page-wrapper { padding:0!important; }
  body { background:#fff; }
  .card-masmed, .chart-card, .stat-card { break-inside:avoid; }
}
body.printing-report .page-header,
body.printing-report .animate-children,
body.printing-report .row.g-4.mb-4:not(#reports-summary .row),
body.printing-report #activity-log { display:none!important; }
body.printing-report #reports-summary { border:none!important; box-shadow:none!important; }
</style>
<script>
function exportReportPDF() {
  document.body.classList.add('printing-report');
  // Hide the stat cards row and the charts row above reports
  const statRow = document.querySelector('.animate-children');
  const chartRow = document.querySelector('.page-wrapper > .row.g-4.mb-4');
  const actLog = document.getElementById('activity-log');
  const pageHdr = document.querySelector('.page-header');
  if (statRow) statRow.style.display = 'none';
  if (chartRow) chartRow.style.display = 'none';
  if (actLog) actLog.style.display = 'none';
  if (pageHdr) pageHdr.style.display = 'none';
  window.print();
  // Restore after print dialog closes
  setTimeout(function() {
    document.body.classList.remove('printing-report');
    if (statRow) statRow.style.display = '';
    if (chartRow) chartRow.style.display = '';
    if (actLog) actLog.style.display = '';
    if (pageHdr) pageHdr.style.display = '';
  }, 500);
}
</script>

<script>
// 7-Day Trend Chart
const trendCtx = document.getElementById('trendChart');
if (trendCtx) {
  new Chart(trendCtx, {
    type: 'line',
    data: {
      labels: <?= json_encode($trendDates) ?>,
      datasets: [{
        label: 'Parcels Arrived',
        data: <?= json_encode($trendCounts) ?>,
        fill: true,
        backgroundColor: 'rgba(168,189,132,.2)',
        borderColor: '#437432',
        tension: 0.4,
        pointBackgroundColor: '#437432',
        pointRadius: 5,
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { stepSize: 1, font: { family: 'Montserrat' } } },
        x: { ticks: { font: { family: 'Montserrat' } } }
      }
    }
  });
}

// Status Doughnut
const statusCtx = document.getElementById('statusChart');
if (statusCtx) {
  const statusData = <?= json_encode(array_values($statusDist)) ?>;
  const statusLabels = <?= json_encode(array_keys($statusDist)) ?>;
  new Chart(statusCtx, {
    type: 'doughnut',
    data: {
      labels: statusLabels.map(l => l.charAt(0).toUpperCase() + l.slice(1)),
      datasets: [{
        data: statusData,
        backgroundColor: ['#3498DB','#F39C12','#27AE60','#E74C3C'],
        borderWidth: 2,
        borderColor: '#fff',
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      cutout: '65%',
    }
  });
}
// Report Parcel Arrivals Chart (period-filtered)
const rptParcelLabels = <?= json_encode(array_map(fn($r) => date('d M', strtotime($r['date'])), $parcelTrend)) ?>;
const rptParcelData   = <?= json_encode(array_map(fn($r) => $r['count'], $parcelTrend)) ?>;
new Chart(document.getElementById('reportParcelChart'), {
  type: 'bar',
  data: { labels: rptParcelLabels, datasets: [{
    label: 'Parcels', data: rptParcelData,
    backgroundColor: 'rgba(52,152,219,.7)', borderColor: '#2980B9',
    borderWidth: 1, borderRadius: 4 }] },
  options: { responsive: true, plugins: { legend: { display: false } },
    scales: { y: { beginAtZero: true, ticks: { stepSize: 1, font: { family: 'Montserrat' } } },
              x: { ticks: { font: { family: 'Montserrat' }, maxRotation: 45 } } } }
});

// Revenue Chart
const revLabels = <?= json_encode(array_column($revenueData, 'month')) ?>;
const revData   = <?= json_encode(array_column($revenueData, 'revenue')) ?>;
new Chart(document.getElementById('revenueChart'), {
  type: 'bar',
  data: { labels: revLabels, datasets: [{
    label: 'Revenue (RM)', data: revData,
    backgroundColor: 'rgba(67,116,50,.7)', borderColor: '#437432',
    borderWidth: 1, borderRadius: 4 }] },
  options: { responsive: true, plugins: { legend: { display: false } },
    scales: { y: { beginAtZero: true, ticks: { callback: v => 'RM' + v, font: { family: 'Montserrat' } } },
              x: { ticks: { font: { family: 'Montserrat' } } } } }
});

// Couriers Doughnut
const cLabels = <?= json_encode(array_column($topCouriers, 'courier')) ?>;
const cData   = <?= json_encode(array_column($topCouriers, 'count')) ?>;
new Chart(document.getElementById('courierChart'), {
  type: 'doughnut',
  data: { labels: cLabels, datasets: [{
    data: cData,
    backgroundColor: ['#437432','#6A9E5B','#A8BD84','#3498DB','#27AE60','#F39C12','#E74C3C','#9B59B6'],
    borderWidth: 2, borderColor: '#fff' }] },
  options: { responsive: true, plugins: { legend: { display: false } }, cutout: '60%' }
});
</script>
