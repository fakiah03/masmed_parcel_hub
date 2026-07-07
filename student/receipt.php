<?php
/**
 * MASMED Parcel Hub System
 * student/receipt.php — Payment receipt display
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$userId   = getUserId();
$parcelId = (int)($_GET['id'] ?? 0);

$pdo  = getDB();
$stmt = $pdo->prepare(
    "SELECT p.*, ls.slot_code,
            py.payment_id, py.base_fee, py.late_days, py.late_fee,
            py.total_amount, py.payment_method, py.payment_status,
            py.paid_at, py.receipt_number,
            u_staff.full_name AS staff_name
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     LEFT JOIN users u_staff ON py.processed_by = u_staff.user_id
     WHERE p.parcel_id = :pid AND p.student_id = :uid
     LIMIT 1"
);
$stmt->execute([':pid' => $parcelId, ':uid' => $userId]);
$row = $stmt->fetch();

if (!$row || $row['payment_status'] !== 'paid') {
    header('Location: ' . APP_URL . '/student/parcels.php'); exit;
}

$user        = getCurrentUser();
$unreadCount = getUnreadCount($userId);
$currentPage = 'history';
$pageTitle   = 'Receipt — ' . $row['receipt_number'];
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">
<div class="container py-4" style="max-width:540px;">

  <div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="<?= APP_URL ?>/student/history.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Back
    </a>
    <button class="btn btn-outline-primary btn-sm" onclick="printReceipt()">
      <i class="bi bi-printer me-1"></i>Print Receipt
    </button>
  </div>

  <div class="receipt-container">
    <!-- Header -->
    <div class="receipt-header">
      <div style="font-size:2rem;margin-bottom:.5rem;">🧾</div>
      <h3><?= APP_NAME ?></h3>
      <p>Official Payment Receipt</p>
    </div>

    <!-- Body -->
    <div class="receipt-body">
      <?php if (in_array($row['status'], ['pending', 'stored'])): 
          $token = generateQrToken($parcelId);
          $qrImageUrl = APP_URL . '/api/qr_generate.php?parcel_id=' . $parcelId . '&_t=' . time();
      ?>
      <div class="text-center mb-4 pb-3 border-bottom border-success border-opacity-25">
        <h5 class="text-success fw-bold mb-1"><i class="bi bi-check-circle-fill me-2"></i>Pre-Paid & Ready</h5>
        <p class="text-muted small mb-3">Show this QR code at the counter to collect your parcel.</p>
        <img src="<?= $qrImageUrl ?>" alt="Collection QR" class="img-fluid border rounded shadow-sm p-2 mb-2" style="max-width: 200px; background: white;">
      </div>
      <?php endif; ?>
      <!-- Receipt Meta -->
      <div class="d-flex justify-content-between align-items-center mb-3 p-2 rounded" style="background:rgba(168,189,132,.1);">
        <div>
          <div style="font-size:.7rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;">Receipt No.</div>
          <div class="fw-800" style="font-size:.95rem;"><?= e($row['receipt_number']) ?></div>
        </div>
        <span class="badge-status badge-paid">PAID</span>
      </div>

      <!-- Student Info -->
      <div class="receipt-row">
        <span class="label">Student Name</span>
        <span class="value"><?= e($user['full_name']) ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Matric No.</span>
        <span class="value"><?= e($user['student_id']) ?></span>
      </div>

      <!-- Parcel Info -->
      <div class="receipt-row">
        <span class="label">Tracking Number</span>
        <span class="value"><?= e($row['tracking_number']) ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Courier</span>
        <span class="value"><?= e($row['courier']) ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Locker</span>
        <span class="value"><?= e($row['slot_code'] ?? '—') ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Arrival Date</span>
        <span class="value"><?= formatDate($row['arrived_at'], 'd M Y') ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Collection Date</span>
        <span class="value"><?= formatDate($row['collected_at'] ?? $row['paid_at'], 'd M Y') ?></span>
      </div>

      <!-- Payment Breakdown -->
      <div style="height:1px;background:var(--border);margin:1rem 0;"></div>
      <div class="receipt-row">
        <span class="label">Days Held</span>
        <span class="value"><?= (int)$row['late_days'] + FREE_DAYS ?> days</span>
      </div>
      <div class="receipt-row">
        <span class="label">Overdue Days</span>
        <span class="value"><?= (int)$row['late_days'] ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Base Fee</span>
        <span class="value">RM <?= number_format($row['base_fee'], 2) ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Late Fee</span>
        <span class="value">RM <?= number_format($row['late_fee'], 2) ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Payment Method</span>
        <span class="value"><?= ucfirst($row['payment_method']) ?></span>
      </div>
      <div class="receipt-row">
        <span class="label">Payment Date</span>
        <span class="value"><?= formatDate($row['paid_at']) ?></span>
      </div>
      <?php if ($row['staff_name']): ?>
      <div class="receipt-row">
        <span class="label">Processed By</span>
        <span class="value"><?= e($row['staff_name']) ?></span>
      </div>
      <?php endif; ?>

      <!-- Total -->
      <div class="receipt-total">
        <span class="label">TOTAL PAID</span>
        <span class="value">RM <?= number_format($row['total_amount'], 2) ?></span>
      </div>

      <!-- Footer Note -->
      <p class="text-center text-muted mt-3 mb-0" style="font-size:.72rem;">
        This is a computer-generated receipt. No signature required.<br>
        Thank you for using <?= APP_NAME ?>.
      </p>
    </div>
  </div>
</div>

<style>
@media print {
  .no-print, nav, .navbar-masmed, footer { display: none !important; }
  body { background: #fff; }
  .receipt-container { box-shadow: none; border: 1px solid #ccc; max-width: 100%; }
}
</style>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
