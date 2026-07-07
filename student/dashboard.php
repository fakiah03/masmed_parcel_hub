<?php
/**
 * MASMED Parcel Hub System
 * student/dashboard.php — Student home dashboard
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'dashboard';

$pdo = getDB();

// ── Stats ──────────────────────────────────────────────────
$stmtActive = $pdo->prepare(
    "SELECT COUNT(*) FROM parcels WHERE student_id = :id AND status IN ('stored','pending')"
);
$stmtActive->execute([':id' => $userId]);
$activeCount = (int)$stmtActive->fetchColumn();

$stmtCollected = $pdo->prepare("SELECT COUNT(*) FROM parcels WHERE student_id = :id AND status = 'collected'");
$stmtCollected->execute([':id' => $userId]);
$collectedCount = (int)$stmtCollected->fetchColumn();

$stmtPending = $pdo->prepare(
    "SELECT COUNT(*) FROM payments py
     JOIN parcels p ON py.parcel_id = p.parcel_id
     WHERE py.student_id = :id AND py.payment_status = 'pending'"
);
$stmtPending->execute([':id' => $userId]);
$pendingPayments = (int)$stmtPending->fetchColumn();

// ── Recent / Active Parcels ────────────────────────────────
$stmtParcels = $pdo->prepare(
    "SELECT p.*, ls.slot_code,
            py.payment_status, py.total_amount, py.late_days
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.student_id = :id AND p.status IN ('stored','pending')
     ORDER BY p.arrived_at DESC
     LIMIT 5"
);
$stmtParcels->execute([':id' => $userId]);
$activeParcels = $stmtParcels->fetchAll();

// ── Check for Unassigned Parcels ───────────────────────────
$unassignedUser = $pdo->query("SELECT user_id FROM users WHERE student_id = 'UNASSIGNED'")->fetchColumn();
$possibleUnassigned = 0;
if ($unassignedUser) {
    $nameParts = explode(' ', $user['full_name']);
    // Try to match the first or second name if available (avoid matching on very short names like "Bin" or "A")
    $searchName = '';
    foreach ($nameParts as $part) {
        if (strlen($part) > 3) {
            $searchName = $part;
            break;
        }
    }
    if ($searchName) {
        $chkUnassigned = $pdo->prepare("SELECT COUNT(*) FROM parcels WHERE student_id = :uid AND description LIKE :nm AND status IN ('stored','pending')");
        $chkUnassigned->execute([':uid' => $unassignedUser, ':nm' => "%{$searchName}%"]);
        $possibleUnassigned = (int)$chkUnassigned->fetchColumn();
    }
}

$pageTitle = 'Home';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

<!-- Top Header for Notification Bell -->
  <div class="d-flex justify-content-end align-items-center mb-3 pt-2">
    <div class="dropdown">
      <a href="#" class="text-dark position-relative text-decoration-none" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-bell fs-4"></i>
        <?php if ($unreadCount > 0): ?>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:.6rem;">
            <?= $unreadCount ?>
          </span>
        <?php endif; ?>
      </a>
      <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width:300px; z-index:1050;">
        <li><h6 class="dropdown-header">Recent Notifications</h6></li>
        <?php
        $stmtNotifs = $pdo->prepare("SELECT * FROM notifications WHERE user_id = :id ORDER BY created_at DESC LIMIT 5");
        $stmtNotifs->execute([':id' => $userId]);
        $notifs = $stmtNotifs->fetchAll();
        if (empty($notifs)) {
            echo '<li><span class="dropdown-item text-muted small py-3 text-center">No notifications</span></li>';
        } else {
            foreach ($notifs as $n) {
                $bg = $n['is_read'] ? '' : 'bg-light fw-bold';
                echo "<li><a class='dropdown-item border-bottom py-2 $bg' href='" . APP_URL . "/student/notifications.php'>";
                echo "<div class='small text-muted mb-1'>" . date('d M, H:i', strtotime($n['created_at'])) . "</div>";
                echo "<div style='white-space:normal;font-size:.85rem;'>" . e($n['title']) . "</div>";
                echo "</a></li>";
            }
        }
        ?>
        <li><a class="dropdown-item text-center small text-primary py-2" href="<?= APP_URL ?>/student/notifications.php">View All</a></li>
      </ul>
    </div>
  </div>

<!-- Unassigned Parcel Alert -->
<?php if ($possibleUnassigned > 0): ?>
  <div class="alert alert-warning d-flex align-items-center mb-4 shadow-sm" role="alert" style="border-radius: 12px; border-left: 5px solid #F39C12;">
    <i class="bi bi-exclamation-triangle-fill fs-4 me-3 text-warning"></i>
    <div>
      <h6 class="alert-heading mb-1 fw-bold">Unverified Parcels Detected</h6>
      <p class="mb-0" style="font-size: 0.9rem;">
        We found <strong><?= $possibleUnassigned ?></strong> unregistered parcel(s) that might belong to you based on the name on the package. 
        Please visit the Parcel Hub counter with your Student ID to verify and claim them.
      </p>
    </div>
  </div>
<?php endif; ?>

<!-- Welcome Banner -->
  <div class="animate-slide-up mb-4" style="
    background: linear-gradient(135deg, #1B5E20 0%, #2E7D32 50%, #388E3C 100%);
    border-radius: 20px;
    padding: 24px 24px 20px;
    color: #fff;
    position: relative;
    overflow: hidden;
    box-shadow: 0 8px 32px rgba(46,125,50,0.22);
  ">
    <!-- Decorative blobs -->
    <div style="position:absolute;top:-50px;right:-50px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,0.06);pointer-events:none;"></div>
    <div style="position:absolute;bottom:-70px;right:60px;width:260px;height:260px;border-radius:50%;background:rgba(255,255,255,0.04);pointer-events:none;"></div>

    <!-- Row 1: Avatar + Name -->
    <div class="d-flex align-items-center gap-3 mb-4">
      <!-- Avatar -->
      <?php if (!empty($user['profile_picture'])): ?>
        <img src="<?= APP_URL ?>/uploads/profile_pictures/<?= e($user['profile_picture']) ?>"
             alt="Avatar"
             class="rounded-circle flex-shrink-0"
             style="width:56px;height:56px;object-fit:cover;border:2.5px solid rgba(255,255,255,0.45);box-shadow:0 3px 10px rgba(0,0,0,0.2);">
      <?php else: ?>
        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
             style="width:56px;height:56px;background:rgba(255,255,255,0.15);border:2.5px solid rgba(255,255,255,0.3);font-size:1.6rem;color:#fff;">
          <i class="bi bi-person"></i>
        </div>
      <?php endif; ?>

      <!-- Name & ID -->
      <div style="min-width:0;">
        <div style="font-size:.7rem;font-weight:700;opacity:.7;text-transform:uppercase;letter-spacing:.06em;line-height:1;">Welcome back</div>
        <div style="font-size:1.2rem;font-weight:800;color:#fff;line-height:1.25;margin-top:3px;word-break:break-word;">
          <?= e($user['full_name']) ?>
        </div>
        <div style="font-size:.8rem;opacity:.78;margin-top:3px;">
          <i class="bi bi-mortarboard me-1"></i><?= e($user['student_id'] ?? '') ?>
        </div>
      </div>
    </div>

    <!-- Row 2: Stats – 3 equal columns, no wrapping -->
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
      <div style="background:rgba(255,255,255,0.14);border-radius:12px;padding:12px 8px;text-align:center;">
        <div style="font-size:1.7rem;font-weight:800;line-height:1;color:#fff;"><?= $activeCount ?></div>
        <div style="font-size:.7rem;font-weight:700;opacity:.75;text-transform:uppercase;letter-spacing:.04em;margin-top:3px;">Active</div>
      </div>
      <div style="background:<?= $pendingPayments > 0 ? 'rgba(239,68,68,0.3)' : 'rgba(255,255,255,0.12)' ?>;border-radius:12px;padding:12px 8px;text-align:center;">
        <div style="font-size:1.7rem;font-weight:800;line-height:1;color:#fff;"><?= $pendingPayments ?></div>
        <div style="font-size:.7rem;font-weight:700;opacity:.75;text-transform:uppercase;letter-spacing:.04em;margin-top:3px;">Pending Pay</div>
      </div>
      <div style="background:rgba(255,255,255,0.12);border-radius:12px;padding:12px 8px;text-align:center;">
        <div style="font-size:1.7rem;font-weight:800;line-height:1;color:#fff;"><?= $collectedCount ?></div>
        <div style="font-size:.7rem;font-weight:700;opacity:.75;text-transform:uppercase;letter-spacing:.04em;margin-top:3px;">Collected</div>
      </div>
    </div>
  </div>



  <div class="row g-4">
    <!-- Active Parcels -->
    <div class="col-12">
      <div class="card-masmed">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-box-seam me-2"></i>Active Parcels</span>
          <a href="<?= APP_URL ?>/student/parcels.php" class="btn btn-primary btn-sm">View All</a>
        </div>
        <div class="card-body p-0">
          <?php if (empty($activeParcels)): ?>
            <div class="empty-state">
              <div class="empty-state-icon">📭</div>
              <h5>No Active Parcels</h5>
              <p>You have no parcels awaiting collection.</p>
            </div>
          <?php else: ?>
            <div class="p-3 d-flex flex-column gap-3">
              <?php foreach ($activeParcels as $parcel):
                $pay    = calculatePayment($parcel['arrived_at']);
                $overdue = $pay['late_days'] > 0;
              ?>
              <a href="<?= APP_URL ?>/student/parcel_detail.php?id=<?= $parcel['parcel_id'] ?>"
                 class="parcel-card <?= $overdue ? 'overdue' : '' ?> text-decoration-none">
                <div class="d-flex justify-content-between align-items-start">
                  <div>
                    <div class="parcel-tracking"><?= e($parcel['tracking_number']) ?></div>
                    <div class="parcel-courier"><?= e($parcel['courier']) ?></div>
                    <div class="parcel-locker">
                      <i class="bi bi-grid-3x3-gap me-1"></i>
                      Locker: <?= e($parcel['slot_code'] ?? 'TBD') ?>
                    </div>
                    <?php if ((new DateTime($parcel['arrived_at']))->format('Y-m-d') === (new DateTime())->format('Y-m-d')): ?>
                      <div class="badge bg-warning text-dark mt-2" style="font-size: 0.7rem;">Available Tomorrow</div>
                    <?php endif; ?>
                  </div>
                  <div class="text-end">
                    <span class="badge-status badge-<?= e($parcel['status']) ?>"><?= ucfirst($parcel['status']) ?></span>
                    <div class="parcel-fee mt-2 <?= $overdue ? 'overdue' : 'text-success fw-bold' ?>">
                      <?php if ($overdue): ?>
                        <i class="bi bi-exclamation-triangle me-1"></i>RM <?= number_format($pay['total'], 2) ?>
                      <?php else: ?>
                        <i class="bi bi-check-circle me-1"></i>RM <?= number_format($pay['total'], 2) ?>
                      <?php endif; ?>
                    </div>
                    <div style="font-size:.72rem;color:var(--text-muted);margin-top:.2rem;">
                      Day <?= $pay['days_held'] ?> of <?= FREE_DAYS ?> free storage days
                    </div>
                  </div>
                </div>
              </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>



</div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
