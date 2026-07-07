<?php
/**
 * MASMED Parcel Hub System
 * staff/dashboard.php — Staff operations dashboard (Premium Redesign)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'dashboard';
$userRole    = getUserRole();
$pdo         = getDB();

// ── Stats ──────────────────────────────────────────────────
$stats = [];
$q = [
    'total_stored'    => "SELECT COUNT(*) FROM parcels WHERE status IN ('stored','pending')",
    'collected_today' => "SELECT COUNT(*) FROM parcels WHERE status = 'collected' AND DATE(collected_at) = CURDATE()",
    'registered_today'=> "SELECT COUNT(*) FROM parcels WHERE DATE(arrived_at) = CURDATE()",
    'overdue_count'   => "SELECT COUNT(*) FROM parcels WHERE status IN ('stored','pending') AND DATEDIFF(NOW(), arrived_at) > " . FREE_DAYS,
    'available_lockers'=> "SELECT COUNT(*) FROM locker_slots WHERE status = 'available'",
    'pending_payments' => "SELECT COUNT(*) FROM payments WHERE payment_status = 'pending'",
];
foreach ($q as $k => $sql) {
    $stats[$k] = (int)$pdo->query($sql)->fetchColumn();
}

// ── Recent Parcels ────────────────────────────────────────
$stmtRecent = $pdo->query(
    "SELECT p.parcel_id, p.tracking_number, p.courier, p.status, p.arrived_at,
            u.full_name AS student_name, u.student_id,
            ls.slot_code
     FROM parcels p
     JOIN users u ON p.student_id = u.user_id
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     ORDER BY p.arrived_at DESC
     LIMIT 8"
);
$recentParcels = $stmtRecent->fetchAll();

// ── Today's Activity ─────────────────────────────────────
$stmtLog = $pdo->query(
    "SELECT al.action, al.description, al.created_at, u.full_name
     FROM activity_log al
     LEFT JOIN users u ON al.user_id = u.user_id
     WHERE DATE(al.created_at) = CURDATE()
     ORDER BY al.created_at DESC
     LIMIT 6"
);
$todayActivity = $stmtLog->fetchAll();

$pageTitle = 'Staff Dashboard';
include __DIR__ . '/../includes/header.php';
?>

<style>
/* PREMIUM DASHBOARD OVERRIDES */
:root {
    --primary-green: #2E7D32;
    --secondary-green: #43A047;
    --bg-color: #F8FAFC;
    --card-bg: #FFFFFF;
    --border-color: #E5E7EB;
    --text-main: #1F2937;
    --text-muted: #6B7280;
    
    --success: #22C55E;
    --warning: #F59E0B;
    --danger: #EF4444;
    --info: #3B82F6;
}

body {
    background-color: var(--bg-color);
    font-family: 'Inter', sans-serif;
    color: var(--text-main);
}

.main-with-sidebar {
    padding: 24px;
}

/* Page Header */
.premium-header {
    margin-bottom: 32px;
}
.premium-header h1 {
    font-size: 36px;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--text-main);
    margin-bottom: 4px;
}
.premium-header .welcome-msg {
    font-size: 16px;
    color: var(--text-muted);
    font-weight: 500;
    margin-bottom: 2px;
}
.premium-header .date-text {
    font-size: 14px;
    color: #9CA3AF;
    font-weight: 500;
}
.btn-premium {
    background-color: var(--primary-green);
    color: #fff;
    border: none;
    border-radius: 12px;
    padding: 12px 24px;
    font-weight: 600;
    font-size: 15px;
    box-shadow: 0 4px 12px rgba(46,125,50,0.2);
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.btn-premium:hover {
    background-color: #1B5E20;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(46,125,50,0.3);
    color: #fff;
}

/* Premium Stat Cards */
.premium-stat-card {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 24px;
    display: flex;
    align-items: flex-start;
    gap: 16px;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -1px rgba(0,0,0,0.02);
    transition: all 0.3s ease;
    height: 100%;
    position: relative;
    overflow: hidden;
}
.premium-stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 25px -5px rgba(0,0,0,0.05), 0 8px 10px -6px rgba(0,0,0,0.01);
}
.premium-stat-card::after {
    content: '';
    position: absolute;
    top: 0; left: 0; width: 4px; height: 100%;
}
.premium-stat-card.border-primary::after { background-color: var(--primary-green); }
.premium-stat-card.border-success::after { background-color: var(--success); }
.premium-stat-card.border-warning::after { background-color: var(--warning); }
.premium-stat-card.border-danger::after { background-color: var(--danger); }
.premium-stat-card.border-info::after { background-color: var(--info); }

.stat-icon-wrapper {
    width: 56px; height: 56px;
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 28px;
    flex-shrink: 0;
}
.bg-primary-soft { background: #E8F5E9; color: var(--primary-green); }
.bg-success-soft { background: #DCFCE7; color: var(--success); }
.bg-warning-soft { background: #FEF3C7; color: var(--warning); }
.bg-danger-soft { background: #FEE2E2; color: var(--danger); }
.bg-info-soft { background: #DBEAFE; color: var(--info); }

.stat-content {
    flex-grow: 1;
}
.stat-number {
    font-size: 40px;
    font-weight: 800;
    line-height: 1;
    color: var(--text-main);
    margin-bottom: 8px;
    letter-spacing: -0.03em;
}
.stat-title {
    font-size: 14px;
    font-weight: 600;
    color: var(--text-muted);
    margin-bottom: 4px;
}
.stat-status {
    font-size: 13px;
    font-weight: 600;
}
.text-primary-green { color: var(--primary-green); }

/* Quick Actions – Modern Icon Grid */
.section-title {
    font-size: 20px;
    font-weight: 700;
    color: var(--text-main);
    margin-bottom: 16px;
    letter-spacing: -0.01em;
}
.qa-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}
.qa-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 110px;
    min-height: 96px;
    padding: 16px 8px;
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 14px;
    text-decoration: none;
    color: var(--text-main);
    font-size: 12px;
    font-weight: 600;
    text-align: center;
    line-height: 1.3;
    transition: all 0.2s ease;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    cursor: pointer;
    position: relative;
    overflow: hidden;
}
.qa-btn::before {
    content: '';
    position: absolute;
    inset: 0;
    background: var(--primary-green);
    opacity: 0;
    transition: opacity 0.2s ease;
    border-radius: 14px;
}
.qa-btn:hover {
    border-color: var(--primary-green);
    color: var(--primary-green);
    transform: translateY(-3px);
    box-shadow: 0 6px 18px rgba(46,125,50,0.12);
}
.qa-btn:hover .qa-btn-icon { color: var(--primary-green); background: #E8F5E9; }
.qa-btn-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: #F3F4F6;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    color: #4B5563;
    transition: all 0.2s ease;
    flex-shrink: 0;
}
.qa-btn-icon.icon-green  { background: #E8F5E9; color: #2E7D32; }
.qa-btn-icon.icon-blue   { background: #DBEAFE; color: #1D4ED8; }
.qa-btn-icon.icon-amber  { background: #FEF3C7; color: #B45309; }
.qa-btn-icon.icon-purple { background: #EDE9FE; color: #7C3AED; }
.qa-btn-icon.icon-red    { background: #FEE2E2; color: #DC2626; }
.qa-btn-label {
    font-size: 11.5px;
    font-weight: 700;
    color: var(--text-main);
    line-height: 1.3;
}
.qa-btn .qa-notif-badge {
    position: absolute;
    top: 8px;
    right: 8px;
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 20px;
    font-weight: 700;
}

/* Premium Table Card */
.premium-card {
    background: var(--card-bg);
    border-radius: 16px;
    border: 1px solid var(--border-color);
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02);
    overflow: hidden;
}
.premium-card-header {
    padding: 20px 24px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #FFFFFF;
}
.premium-card-title {
    font-size: 18px;
    font-weight: 700;
    margin: 0;
}

.table-premium {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
}
.table-premium th {
    background: #F8FAFC;
    padding: 14px 24px;
    font-size: 12px;
    font-weight: 600;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.05em;
    border-bottom: 1px solid var(--border-color);
}
.table-premium td {
    padding: 16px 24px;
    font-size: 14px;
    vertical-align: middle;
    border-bottom: 1px solid #F1F5F9;
    color: var(--text-main);
    transition: background 0.15s;
}
.table-premium tbody tr:hover td {
    background: #F8FAFC;
}
.table-premium tbody tr:last-child td { border-bottom: none; }

/* Status Badges */
.badge-premium {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.02em;
    display: inline-block;
}
.badge-ready { background: #DCFCE7; color: #166534; }
.badge-collected { background: #DBEAFE; color: #1E40AF; }
.badge-pending { background: #FEF3C7; color: #92400E; }
.badge-overdue { background: #FEE2E2; color: #991B1B; }

/* Today's Activity Feed */
.activity-feed {
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.activity-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px;
    border-radius: 12px;
    background: #F8FAFC;
    border: 1px solid #F1F5F9;
    transition: background 0.15s ease;
}
.activity-item:hover { background: #EFF6FF; border-color: #DBEAFE; }
.activity-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}
.act-login       { background: #DCFCE7; color: #15803D; }
.act-parcel      { background: #DBEAFE; color: #1D4ED8; }
.act-collection  { background: #FEF9C3; color: #A16207; }
.act-payment     { background: #F3E8FF; color: #7E22CE; }
.act-warning     { background: #FEE2E2; color: #B91C1C; }
.act-default     { background: #F1F5F9; color: #475569; }
.activity-body {
    flex: 1;
    min-width: 0;
}
.activity-title {
    font-size: 13px;
    font-weight: 700;
    color: #1F2937;
    margin-bottom: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.activity-desc {
    font-size: 12px;
    color: #6B7280;
    line-height: 1.4;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.activity-time {
    font-size: 11px;
    font-weight: 600;
    color: #9CA3AF;
    flex-shrink: 0;
    padding-top: 2px;
    white-space: nowrap;
}
</style>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper" style="max-width: 1400px; margin: 0 auto;">

  <!-- Header -->
  <div class="premium-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
      <h1>Staff Dashboard</h1>
      <div class="welcome-msg">Welcome back, <?= e($user['full_name'] ?? 'Staff') ?></div>
      <div class="date-text"><?= date('l, d F Y • h:i A') ?></div>
    </div>
    <a href="<?= APP_URL ?>/staff/parcel_register.php" class="btn-premium">
      <i class="bi bi-plus-lg"></i> Register New Parcel
    </a>
  </div>

  <!-- Statistics Cards -->
  <div class="row g-4 mb-5">
    
    <div class="col-md-6 col-xl-4">
      <div class="premium-stat-card border-primary">
        <div class="stat-icon-wrapper bg-primary-soft"><i class="bi bi-box-seam"></i></div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['total_stored']) ?></div>
          <div class="stat-title">Parcels In Storage</div>
          <div class="stat-status text-primary-green">Active</div>
        </div>
      </div>
    </div>

    <div class="col-md-6 col-xl-4">
      <div class="premium-stat-card border-success">
        <div class="stat-icon-wrapper bg-success-soft"><i class="bi bi-check2-circle"></i></div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['collected_today']) ?></div>
          <div class="stat-title">Collected Today</div>
          <div class="stat-status text-success">Today</div>
        </div>
      </div>
    </div>

    <div class="col-md-6 col-xl-4">
      <div class="premium-stat-card border-info">
        <div class="stat-icon-wrapper bg-info-soft"><i class="bi bi-plus-square"></i></div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['registered_today']) ?></div>
          <div class="stat-title">Registered Today</div>
          <div class="stat-status text-info">Today</div>
        </div>
      </div>
    </div>

    <div class="col-md-6 col-xl-4">
      <div class="premium-stat-card border-danger">
        <div class="stat-icon-wrapper bg-danger-soft"><i class="bi bi-exclamation-triangle"></i></div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['overdue_count']) ?></div>
          <div class="stat-title">Overdue Parcels</div>
          <div class="stat-status text-danger">> <?= FREE_DAYS ?> days held</div>
        </div>
      </div>
    </div>

    <div class="col-md-6 col-xl-4">
      <div class="premium-stat-card border-primary">
        <div class="stat-icon-wrapper bg-primary-soft"><i class="bi bi-grid-3x3-gap"></i></div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['available_lockers']) ?></div>
          <div class="stat-title">Available Lockers</div>
          <div class="stat-status text-primary-green">Ready</div>
        </div>
      </div>
    </div>

    <div class="col-md-6 col-xl-4">
      <div class="premium-stat-card border-warning">
        <div class="stat-icon-wrapper bg-warning-soft"><i class="bi bi-cash-coin"></i></div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['pending_payments']) ?></div>
          <div class="stat-title">Pending Payments</div>
          <div class="stat-status text-warning">Awaiting</div>
        </div>
      </div>
    </div>

  </div>

  <!-- Quick Actions – Icon Grid -->
  <div class="mb-5">
    <h2 class="section-title">Quick Actions</h2>
    <div class="qa-grid">

      <a href="<?= APP_URL ?>/staff/parcel_register.php" class="qa-btn">
        <div class="qa-btn-icon icon-green"><i class="bi bi-plus-square"></i></div>
        <span class="qa-btn-label">Register Parcel</span>
      </a>

      <a href="<?= APP_URL ?>/staff/scan_qr.php" class="qa-btn">
        <div class="qa-btn-icon icon-blue"><i class="bi bi-qr-code-scan"></i></div>
        <span class="qa-btn-label">Scan QR / Collect</span>
      </a>

      <a href="<?= APP_URL ?>/staff/parcel_search.php" class="qa-btn">
        <div class="qa-btn-icon icon-amber"><i class="bi bi-search"></i></div>
        <span class="qa-btn-label">Search Parcel</span>
      </a>

      <a href="<?= APP_URL ?>/staff/notifications.php" class="qa-btn">
        <?php if ($unreadCount > 0): ?>
          <span class="qa-notif-badge badge bg-danger"><?= $unreadCount ?></span>
        <?php endif; ?>
        <div class="qa-btn-icon icon-purple"><i class="bi bi-bell"></i></div>
        <span class="qa-btn-label">Notifications</span>
      </a>

      <a href="<?= APP_URL ?>/staff/parcel_search.php?status=unclaimed" class="qa-btn">
        <div class="qa-btn-icon icon-red"><i class="bi bi-exclamation-triangle"></i></div>
        <span class="qa-btn-label">Overdue Parcels</span>
      </a>

    </div>
  </div>

  <div class="row g-4">
    
    <!-- Recent Parcels -->
    <div class="col-lg-7 col-xl-8">
      <div class="premium-card h-100">
        <div class="premium-card-header">
          <h2 class="premium-card-title"><i class="bi bi-box-seam text-primary-green me-2"></i>Recent Parcels</h2>
          <a href="<?= APP_URL ?>/staff/parcel_search.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-600">View All</a>
        </div>
        <div class="table-responsive">
          <?php if (empty($recentParcels)): ?>
            <div class="p-5 text-center text-muted">
              <i class="bi bi-inbox fs-1 mb-3 d-block text-black-50"></i>
              <h5 class="fw-bold">No Parcels Found</h5>
              <p>Parcels will appear here once registered.</p>
            </div>
          <?php else: ?>
          <table class="table-premium">
            <thead>
              <tr>
                <th>Tracking</th>
                <th>Student</th>
                <th>Locker</th>
                <th>Status</th>
                <th>Arrived</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentParcels as $p): 
                $badgeClass = match($p['status']) {
                    'stored', 'ready' => 'badge-ready',
                    'collected' => 'badge-collected',
                    'pending' => 'badge-pending',
                    'unclaimed', 'overdue' => 'badge-overdue',
                    default => 'bg-secondary'
                };
              ?>
              <tr>
                <td>
                  <a href="<?= APP_URL ?>/staff/parcel_edit.php?id=<?= $p['parcel_id'] ?>" class="text-decoration-none fw-700 text-dark">
                    <?= e($p['tracking_number']) ?>
                  </a>
                </td>
                <td>
                  <div class="fw-600"><?= e($p['student_name']) ?></div>
                  <div class="small text-muted"><?= e($p['student_id']) ?></div>
                </td>
                <td class="fw-600 text-muted"><?= e($p['slot_code'] ?? '—') ?></td>
                <td><span class="badge-premium <?= $badgeClass ?>"><?= ucfirst($p['status']) ?></span></td>
                <td class="text-muted fw-500"><?= formatDate($p['arrived_at'], 'd M Y') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Today's Activity -->
    <div class="col-lg-5 col-xl-4">
      <div class="premium-card h-100">
        <div class="premium-card-header">
          <h2 class="premium-card-title"><i class="bi bi-activity text-primary-green me-2"></i>Today's Activity</h2>
          <span class="badge rounded-pill" style="background:#E8F5E9;color:#2E7D32;font-weight:700;font-size:12px;"><?= count($todayActivity) ?> events</span>
        </div>

        <?php if (empty($todayActivity)): ?>
          <div class="p-5 text-center text-muted">
            <i class="bi bi-journal-x fs-2 mb-3 d-block text-black-50"></i>
            <h6 class="fw-bold">No Activity Yet</h6>
            <p class="small">System actions will be logged here.</p>
          </div>
        <?php else: ?>
          <div class="activity-feed">
            <?php foreach ($todayActivity as $log):
              $action = $log['action'];
              // Determine icon & color class based on action type
              if (str_contains($action, 'login') || str_contains($action, 'logout')) {
                $iconClass = 'act-login'; $icon = 'bi-person-check';
              } elseif (str_contains($action, 'parcel') || str_contains($action, 'register')) {
                $iconClass = 'act-parcel'; $icon = 'bi-box-seam';
              } elseif (str_contains($action, 'collect') || str_contains($action, 'qr')) {
                $iconClass = 'act-collection'; $icon = 'bi-box-arrow-right';
              } elseif (str_contains($action, 'payment') || str_contains($action, 'paid')) {
                $iconClass = 'act-payment'; $icon = 'bi-cash-coin';
              } elseif (str_contains($action, 'fail') || str_contains($action, 'error') || str_contains($action, 'suspend')) {
                $iconClass = 'act-warning'; $icon = 'bi-exclamation-triangle';
              } else {
                $iconClass = 'act-default'; $icon = 'bi-gear';
              }
            ?>
            <div class="activity-item">
              <div class="activity-icon <?= $iconClass ?>">
                <i class="bi <?= $icon ?>"></i>
              </div>
              <div class="activity-body">
                <div class="activity-title"><?= e(ucwords(str_replace('_', ' ', $action))) ?></div>
                <div class="activity-desc" title="<?= e($log['description']) ?>"><?= e(mb_substr($log['description'], 0, 70)) ?><?= strlen($log['description']) > 70 ? '…' : '' ?></div>
              </div>
              <div class="activity-time"><?= formatDate($log['created_at'], 'h:i A') ?></div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      </div>
    </div>

  </div>

</div><!-- page-wrapper -->
</div><!-- main-with-sidebar -->
</div><!-- d-flex -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
