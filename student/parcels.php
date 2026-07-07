<?php
/**
 * MASMED Parcel Hub System
 * student/parcels.php — List of active parcels for student
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'parcels';

$pdo = getDB();

// ── Fetch Active Parcels ────────────────────────────────────
$stmt = $pdo->prepare(
    "SELECT p.*, ls.slot_code, ls.location,
            py.payment_status, py.total_amount, py.paid_at
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.student_id = :id AND p.status IN ('stored','pending')
     ORDER BY p.arrived_at DESC"
);
$stmt->execute([':id' => $userId]);
$parcels = $stmt->fetchAll();

$pageTitle = 'My Parcels';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-box-seam me-2"></i>My Active Parcels</h1>
      <p class="page-subtitle">Parcels awaiting your collection</p>
    </div>
    <a href="<?= APP_URL ?>/student/history.php" class="btn btn-outline-primary">
      <i class="bi bi-clock-history me-2"></i>View History
    </a>
  </div>

  <?php if (empty($parcels)): ?>
    <div class="card-masmed">
      <div class="empty-state">
        <div class="empty-state-icon">📭</div>
        <h5>No Active Parcels</h5>
        <p>You have no parcels awaiting collection. You'll be notified when a new parcel arrives.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($parcels as $parcel):
        $pay    = calculatePayment($parcel['arrived_at']);
        $overdue = $pay['late_days'] > 0;
        $freeRemaining = max(0, FREE_DAYS - $pay['days_held']);
      ?>
      <div class="col-md-6 col-xl-4">
        <div class="parcel-card <?= $overdue ? 'overdue' : '' ?> animate-fade-in">
          <!-- Header -->
          <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
              <div class="parcel-tracking">
                <i class="bi bi-upc-scan me-1"></i><?= e($parcel['tracking_number']) ?>
              </div>
              <div class="parcel-courier"><?= e($parcel['courier']) ?></div>
            </div>
            <span class="badge-status badge-<?= e($parcel['status']) ?>">
              <?= ucfirst($parcel['status']) ?>
            </span>
          </div>

          <!-- Details Grid -->
          <div class="row g-2 mb-3">
            <div class="col-6">
              <div style="font-size:.72rem;color:var(--text-muted);font-weight:600;">LOCKER</div>
              <div class="fw-700 small"><?= e($parcel['slot_code'] ?? 'TBD') ?></div>
            </div>
            <div class="col-6">
              <div style="font-size:.72rem;color:var(--text-muted);font-weight:600;">SIZE</div>
              <div class="fw-700 small"><?= ucfirst($parcel['size']) ?></div>
            </div>
            <div class="col-6">
              <div style="font-size:.72rem;color:var(--text-muted);font-weight:600;">ARRIVED</div>
              <div class="fw-700 small"><?= formatDate($parcel['arrived_at'], 'd M Y') ?></div>
            </div>
            <div class="col-6">
              <div style="font-size:.72rem;color:var(--text-muted);font-weight:600;">DAYS HELD</div>
              <div class="fw-700 small"><?= $pay['days_held'] ?> day(s)</div>
            </div>
          </div>

          <!-- Fee Info -->
          <?php 
          $arrivedToday = (new DateTime($parcel['arrived_at']))->format('Y-m-d') === (new DateTime())->format('Y-m-d');
          if ($overdue): ?>
            <div class="alert alert-danger py-2 mb-3" style="border-radius:8px;font-size:.82rem;">
              <i class="bi bi-exclamation-triangle me-2"></i>
              <strong>Overdue by <?= $pay['late_days'] ?> day(s).</strong>
              Fee: RM <?= number_format($pay['total'], 2) ?>
              <div style="font-size:.75rem;opacity:.8;">
                Base: RM<?= number_format(BASE_FEE, 2) ?> + Late: RM<?= number_format($pay['late_fee'], 2) ?>
              </div>
            </div>
          <?php else: ?>
            <div class="alert alert-success py-2 mb-3" style="border-radius:8px;font-size:.82rem;">
              <i class="bi bi-check-circle me-2"></i>
              Collection Fee: RM<?= number_format(BASE_FEE, 2) ?> (<?= $freeRemaining ?> free storage day(s) remaining)
            </div>
          <?php endif; ?>

          <?php if ($arrivedToday): ?>
            <div class="alert alert-warning py-2 mb-3" style="border-radius:8px;font-size:.82rem;">
              <i class="bi bi-clock-history me-2"></i>
              Your parcel has arrived. It can only be collected starting tomorrow.
            </div>
          <?php endif; ?>

          <!-- Actions -->
          <div class="d-flex gap-2">
            <a href="<?= APP_URL ?>/student/parcel_detail.php?id=<?= $parcel['parcel_id'] ?>"
               class="btn btn-primary flex-grow-1 btn-sm">
              <i class="bi bi-eye me-1"></i>View Details
            </a>
            <?php if (!$arrivedToday): ?>
            <a href="<?= APP_URL ?>/student/qr_code.php?id=<?= $parcel['parcel_id'] ?>"
               class="btn btn-sage btn-sm" data-bs-toggle="tooltip" title="Show QR Code">
              <i class="bi bi-qr-code"></i>
            </a>
            <?php endif; ?>
            <?php if ($overdue && $parcel['payment_status'] === 'pending'): ?>
              <a href="<?= APP_URL ?>/student/payment.php?id=<?= $parcel['parcel_id'] ?>"
                 class="btn btn-danger btn-sm" data-bs-toggle="tooltip" title="Pay Now">
                <i class="bi bi-credit-card"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
