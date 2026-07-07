<?php
/**
 * MASMED Parcel Hub System
 * student/payments.php — Payment History & Receipt Viewer (read-only)
 * 
 * NOTE: Actual payment is performed via Parcel Details → Pay Now button.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'payments';

$pdo = getDB();

// Fetch all active parcels with payment status (for outstanding view)
$stmtActive = $pdo->prepare(
    "SELECT p.*, ls.slot_code, py.payment_status, py.total_amount, py.paid_at, py.receipt_number
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.student_id = :id AND p.status IN ('stored','pending')
     ORDER BY p.arrived_at ASC"
);
$stmtActive->execute([':id' => $userId]);
$activeParcels = $stmtActive->fetchAll();

// Fetch paid receipts
$stmtReceipts = $pdo->prepare(
    "SELECT py.*, p.tracking_number, p.courier, p.status AS parcel_status
     FROM payments py
     JOIN parcels p ON py.parcel_id = p.parcel_id
     WHERE py.student_id = :id AND py.payment_status = 'paid'
     ORDER BY py.paid_at DESC
     LIMIT 50"
);
$stmtReceipts->execute([':id' => $userId]);
$receipts = $stmtReceipts->fetchAll();

$pageTitle = 'Payment History';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
      <h1 class="page-title"><i class="bi bi-receipt me-2"></i>Payment History</h1>
      <p class="page-subtitle">View your payment status and download receipts. To make a payment, go to <a href="<?= APP_URL ?>/student/parcels.php">My Parcels</a> and open a parcel.</p>
    </div>
  </div>

  <!-- Outstanding Fees Info Banner (if any) -->
  <?php
  $outstandingCount = 0;
  foreach ($activeParcels as $ap) {
      if ($ap['payment_status'] !== 'paid' && $ap['payment_status'] !== 'waived') {
          $arrivedD = (new DateTime($ap['arrived_at']))->format('Y-m-d');
          if ($arrivedD !== (new DateTime())->format('Y-m-d')) $outstandingCount++;
      }
  }
  ?>
  <?php if ($outstandingCount > 0): ?>
    <div class="alert alert-warning d-flex align-items-center gap-3 mb-4" style="border-radius:14px;">
      <i class="bi bi-exclamation-triangle-fill fs-4"></i>
      <div>
        <strong><?= $outstandingCount ?> outstanding payment(s)</strong> awaiting settlement.
        <a href="<?= APP_URL ?>/student/parcels.php" class="ms-2 fw-bold">
          <i class="bi bi-box-seam me-1"></i>Go to My Parcels to pay
        </a>
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Active Parcels Payment Status -->
    <div class="col-lg-7">
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-hourglass-split me-2"></i>Active Parcel Fees</div>
        <div class="card-body p-0">
          <?php if (empty($activeParcels)): ?>
            <div class="empty-state">
              <div class="empty-state-icon">🎉</div>
              <h5>All Caught Up!</h5>
              <p>You have no active parcels.</p>
            </div>
          <?php else: ?>
            <div class="p-3 d-flex flex-column gap-3">
              <?php foreach ($activeParcels as $parcel):
                $pay      = calculatePayment($parcel['arrived_at']);
                $isPaid   = in_array($parcel['payment_status'], ['paid', 'waived']);
                $arrivedD = (new DateTime($parcel['arrived_at']))->format('Y-m-d');
                $todayD   = (new DateTime())->format('Y-m-d');
                $readyToCollect = $arrivedD !== $todayD;
              ?>
              <div class="parcel-card <?= !$isPaid && $pay['late_days'] > 0 ? 'overdue' : '' ?>"
                   style="<?= !$isPaid ? 'border-left-color:var(--danger-color,#EF4444);' : 'border-left-color:#22C55E;' ?>">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                  <div>
                    <div class="parcel-tracking"><?= e($parcel['tracking_number']) ?></div>
                    <div class="small text-muted mt-1">
                      <i class="bi bi-grid-3x3-gap me-1"></i>Locker: <strong><?= e($parcel['slot_code'] ?? '—') ?></strong>
                      &nbsp;·&nbsp; Arrived: <?= formatDate($parcel['arrived_at'], 'd M Y') ?>
                    </div>
                  </div>
                  <div class="text-end">
                    <?php if ($isPaid): ?>
                      <span class="badge-status badge-paid"><i class="bi bi-check-circle me-1"></i>Paid</span>
                      <?php if ($parcel['receipt_number']): ?>
                        <div class="mt-1">
                          <a href="<?= APP_URL ?>/student/receipt.php?id=<?= $parcel['parcel_id'] ?>"
                             class="btn btn-outline-success btn-sm">
                            <i class="bi bi-receipt me-1"></i>Receipt
                          </a>
                        </div>
                      <?php endif; ?>
                    <?php elseif (!$readyToCollect): ?>
                      <span class="badge-status badge-pending">Available Tomorrow</span>
                      <div class="small text-muted mt-1">RM <?= number_format($pay['total'], 2) ?></div>
                    <?php else: ?>
                      <div class="fw-bold text-danger" style="font-size:1.1rem;">RM <?= number_format($pay['total'], 2) ?></div>
                      <div class="small text-muted">
                        <?= $pay['late_days'] > 0 ? 'Overdue +'.$pay['late_days'].'d' : 'Base fee' ?>
                      </div>
                      <a href="<?= APP_URL ?>/student/parcel_detail.php?id=<?= $parcel['parcel_id'] ?>"
                         class="btn btn-primary btn-sm mt-1">
                        <i class="bi bi-arrow-right me-1"></i>View & Pay
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Payment History / Receipts -->
    <div class="col-lg-5">
      <div class="card-masmed">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-receipt me-2"></i>Payment Receipts</span>
          <span class="badge" style="background:#E8F5E9;color:#2E7D32;font-weight:700;"><?= count($receipts) ?></span>
        </div>
        <div class="card-body p-0">
          <?php if (empty($receipts)): ?>
            <div class="empty-state">
              <div class="empty-state-icon">🧾</div>
              <h5>No Receipts Yet</h5>
              <p>Your payment receipts will appear here once payments are confirmed.</p>
            </div>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($receipts as $r): ?>
                <a href="<?= APP_URL ?>/student/receipt.php?id=<?= $r['parcel_id'] ?>"
                   class="list-group-item list-group-item-action p-3">
                  <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="fw-bold"><?= e($r['receipt_number']) ?></div>
                    <div class="fw-bold text-success">RM <?= number_format($r['total_amount'], 2) ?></div>
                  </div>
                  <div class="d-flex justify-content-between align-items-center small text-muted">
                    <div><i class="bi bi-box-seam me-1"></i><?= e($r['tracking_number']) ?></div>
                    <div><?= formatDate($r['paid_at'], 'd M Y') ?></div>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

</div>
</div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
