<?php
/**
 * MASMED Parcel Hub System
 * student/qr_code.php — QR code display with auto-refresh every 60s
 * 
 * Uses phpqrcode library (lib/phpqrcode/qrlib.php)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$parcelId    = (int)($_GET['id'] ?? 0);

if (!$parcelId) { header('Location: ' . APP_URL . '/student/parcels.php'); exit; }

$pdo  = getDB();
$stmt = $pdo->prepare(
    "SELECT p.*, ls.slot_code, py.payment_status, py.total_amount
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.parcel_id = :pid AND p.student_id = :uid
       AND p.status IN ('stored','pending')
     LIMIT 1"
);
$stmt->execute([':pid' => $parcelId, ':uid' => $userId]);
$parcel = $stmt->fetch();

if (!$parcel) {
    setFlash('error', 'Parcel not found or already collected.');
    header('Location: ' . APP_URL . '/student/parcels.php');
    exit;
}

// ── Backend enforcement: block QR if parcel arrived today ─────
$arrivedDate = (new DateTime($parcel['arrived_at']))->format('Y-m-d');
$today       = (new DateTime())->format('Y-m-d');
if ($arrivedDate === $today) {
    setFlash('error', 'This parcel is not ready for collection yet. QR Code will be available starting tomorrow.');
    header('Location: ' . APP_URL . '/student/parcel_detail.php?id=' . $parcelId);
    exit;
}

// Generate/refresh QR token
$token = generateQrToken($parcelId);

// Build QR content: JSON with token + parcel info
$qrContent = json_encode([
    'token'      => $token,
    'parcel_id'  => $parcelId,
    'student_id' => $userId,
    'ts'         => time(),
]);

// Generate QR image URL via api endpoint
$qrImageUrl = APP_URL . '/api/qr_generate.php?parcel_id=' . $parcelId . '&_t=' . time();

$pay     = calculatePayment($parcel['arrived_at']);
$overdue = $pay['late_days'] > 0;
$payOk   = !$overdue || in_array($parcel['payment_status'], ['paid', 'waived']);

$currentPage = 'parcels';
$pageTitle   = 'QR Code — ' . $parcel['tracking_number'];
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">
<div class="container py-4" style="max-width:520px;">
  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/student/parcels.php">My Parcels</a></li>
      <li class="breadcrumb-item active">QR Code</li>
    </ol>
  </nav>

  <div class="card-masmed">
    <div class="card-header text-center">
      <i class="bi bi-qr-code me-2"></i>Collection QR Code
    </div>
    <div class="card-body">

      <!-- Parcel Summary -->
      <div class="d-flex justify-content-between align-items-center mb-3 p-3 rounded-xl bg-soft-mint">
        <div>
          <div style="font-size:.72rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;">Tracking</div>
          <div class="fw-700"><?= e($parcel['tracking_number']) ?></div>
        </div>
        <div class="text-center">
          <div style="font-size:.72rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;">Locker</div>
          <div class="fw-700"><?= e($parcel['slot_code'] ?? '—') ?></div>
        </div>
        <div class="text-end">
          <div style="font-size:.72rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;">Courier</div>
          <div class="fw-700"><?= e($parcel['courier']) ?></div>
        </div>
      </div>

      <!-- Payment Warning -->
      <?php if ($overdue && !$payOk): ?>
        <div class="alert alert-danger mb-3">
          <i class="bi bi-exclamation-triangle-fill me-2"></i>
          <strong>Payment Required!</strong> You must pay RM<?= number_format($pay['total'], 2) ?> before collecting.
          <a href="<?= APP_URL ?>/student/payment.php?id=<?= $parcelId ?>" class="btn btn-danger btn-sm mt-2 w-100">
            <i class="bi bi-credit-card me-2"></i>Pay Now
          </a>
        </div>
      <?php endif; ?>

      <!-- QR Code Display -->
      <div class="qr-container">
        <div class="qr-wrapper">
          <img id="qrImage"
               src="<?= $qrImageUrl ?>"
               alt="QR Code for parcel <?= e($parcel['tracking_number']) ?>"
               width="220" height="220"
               style="display:block;">
          <div id="qrOverlay" class="qr-overlay" style="display:none;">
            <div class="text-center">
              <div class="spinner-masmed mx-auto mb-2"></div>
              <div class="small fw-600">Refreshing QR...</div>
            </div>
          </div>
        </div>

        <!-- Countdown Timer -->
        <div class="qr-timer mt-3">
          <i class="bi bi-arrow-repeat text-green"></i>
          <span>Refreshes in</span>
          <span class="countdown" id="qrCountdown">60s</span>
        </div>
      </div>

      <p class="text-center text-muted small mt-3 mb-0">
        <i class="bi bi-info-circle me-1"></i>
        This QR code refreshes every <?= QR_REFRESH_SECONDS ?> seconds for security.
        Present it to the staff member to collect your parcel.
      </p>
    </div>
  </div>

  <div class="text-center mt-3">
    <a href="<?= APP_URL ?>/student/parcel_detail.php?id=<?= $parcelId ?>"
       class="btn btn-outline-primary me-2">
      <i class="bi bi-arrow-left me-2"></i>Back to Details
    </a>
    <a href="<?= APP_URL ?>/student/parcels.php" class="btn btn-outline-secondary">
      <i class="bi bi-box-seam me-2"></i>All Parcels
    </a>
  </div>
</div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
// Start QR refresh countdown
startQrRefresh(<?= $parcelId ?>, <?= QR_REFRESH_SECONDS ?>);
</script>
