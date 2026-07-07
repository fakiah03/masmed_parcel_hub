<?php
/**
 * MASMED Parcel Hub System
 * student/parcel_detail.php — Detailed parcel view + QR shortcut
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
    "SELECT p.*, ls.slot_code, ls.location as locker_location,
            u2.full_name AS registered_by_name,
            py.payment_id, py.payment_status, py.total_amount,
            py.base_fee, py.late_days, py.late_fee,
            py.payment_method, py.paid_at, py.receipt_number
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN users u2 ON p.registered_by = u2.user_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.parcel_id = :pid AND p.student_id = :uid
     LIMIT 1"
);
$stmt->execute([':pid' => $parcelId, ':uid' => $userId]);
$parcel = $stmt->fetch();

if (!$parcel) {
    setFlash('error', 'Parcel not found or access denied.');
    header('Location: ' . APP_URL . '/student/parcels.php');
    exit;
}

$pay          = calculatePayment($parcel['arrived_at']);
$overdue      = $pay['late_days'] > 0;
$active       = in_array($parcel['status'], ['stored', 'pending']);

// ── Collection eligibility logic ──────────────────────────────
$arrivedDate  = (new DateTime($parcel['arrived_at']))->format('Y-m-d');
$today        = (new DateTime())->format('Y-m-d');
$arrivedToday = $arrivedDate === $today;
// QR eligible: active + not arrived today + (not overdue OR payment already done)
$paymentDone  = in_array($parcel['payment_status'], ['paid', 'waived']);
$qrEligible   = $active && !$arrivedToday;
// Show Pay Now: active + not arrived today + not paid
$showPayNow   = $active && !$arrivedToday && !$paymentDone;

$currentPage = 'parcels';
$pageTitle   = 'Parcel Details — ' . $parcel['tracking_number'];
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">
<div class="container-fluid py-4 px-4" style="max-width:900px;">
  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/student/dashboard.php">Dashboard</a></li>
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/student/parcels.php">My Parcels</a></li>
      <li class="breadcrumb-item active">Parcel Details</li>
    </ol>
  </nav>

  <?php if ($flash = getFlash('error')): ?>
    <div class="alert alert-danger"><?= e($flash) ?></div>
  <?php endif; ?>

  <div class="row g-4">

    <!-- Left: Parcel Info -->
    <div class="col-md-7">
      <div class="card-masmed mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-box-seam me-2"></i>Parcel Information</span>
          <span class="badge-status badge-<?= e($parcel['status']) ?>"><?= ucfirst($parcel['status']) ?></span>
        </div>
        <div class="card-body">
          <dl class="row mb-0">
            <dt class="col-sm-5 text-muted small fw-600">Tracking Number</dt>
            <dd class="col-sm-7 fw-700 d-flex align-items-center gap-2">
              <?= e($parcel['tracking_number']) ?>
              <button class="btn btn-sm btn-outline-secondary btn-icon"
                      onclick="copyToClipboard('<?= e($parcel['tracking_number']) ?>', this)"
                      data-bs-toggle="tooltip" title="Copy">
                <i class="bi bi-copy"></i>
              </button>
            </dd>

            <dt class="col-sm-5 text-muted small fw-600">Courier</dt>
            <dd class="col-sm-7 fw-700"><?= e($parcel['courier']) ?></dd>

            <dt class="col-sm-5 text-muted small fw-600">Size / Weight</dt>
            <dd class="col-sm-7 fw-700"><?= ucfirst($parcel['size']) ?> / <?= e($parcel['weight']) ?> kg</dd>

            <dt class="col-sm-5 text-muted small fw-600">Locker Slot</dt>
            <dd class="col-sm-7 fw-700">
              <i class="bi bi-grid-3x3-gap me-1 text-green"></i>
              <?= e($parcel['slot_code'] ?? 'TBD') ?>
              <?php if ($parcel['locker_location']): ?>
                <span class="text-muted small"> — <?= e($parcel['locker_location']) ?></span>
              <?php endif; ?>
            </dd>

            <dt class="col-sm-5 text-muted small fw-600">Arrived At</dt>
            <dd class="col-sm-7 fw-700"><?= formatDate($parcel['arrived_at']) ?></dd>

            <?php if ($parcel['collected_at']): ?>
              <dt class="col-sm-5 text-muted small fw-600">Collected At</dt>
              <dd class="col-sm-7 fw-700 text-success"><?= formatDate($parcel['collected_at']) ?></dd>
            <?php endif; ?>

            <?php if ($parcel['description']): ?>
              <dt class="col-sm-5 text-muted small fw-600">Description</dt>
              <dd class="col-sm-7 fw-600"><?= e($parcel['description']) ?></dd>
            <?php endif; ?>

            <dt class="col-sm-5 text-muted small fw-600">Registered By</dt>
            <dd class="col-sm-7 fw-700"><?= e($parcel['registered_by_name']) ?></dd>
          </dl>
        </div>
      </div>

      <!-- Payment Info -->
      <div class="card-masmed">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-cash-coin me-2"></i>Payment Details</span>
          <?php if ($parcel['payment_status']): ?>
            <span class="badge-status badge-<?= e($parcel['payment_status']) ?>">
              <?= ucfirst($parcel['payment_status']) ?>
            </span>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <div class="row g-2">
            <div class="col-6">
              <div class="small text-muted fw-600">Days Held</div>
              <div class="fw-700 fs-5"><?= $pay['days_held'] ?></div>
            </div>
            <div class="col-6">
              <div class="small text-muted fw-600">Overdue Days</div>
              <div class="fw-700 fs-5 <?= $overdue ? 'text-danger' : 'text-success' ?>">
                <?= $pay['late_days'] ?>
              </div>
            </div>
            <div class="col-6">
              <div class="small text-muted fw-600">Base Fee</div>
              <div class="fw-700">RM <?= number_format(BASE_FEE, 2) ?></div>
            </div>
            <div class="col-6">
              <div class="small text-muted fw-600">Late Fee</div>
              <div class="fw-700 <?= $overdue ? 'text-danger' : '' ?>">
                RM <?= number_format($pay['late_fee'], 2) ?>
              </div>
            </div>
          </div>
          <div class="receipt-total mt-3">
            <span class="label">Total Amount</span>
            <span class="value">RM <?= number_format($pay['total'], 2) ?></span>
          </div>

          <?php if ($paymentDone): ?>
            <!-- Already Paid -->
            <div class="alert alert-success mt-3 mb-0">
              <i class="bi bi-check-circle-fill me-2"></i>
              Payment confirmed on <?= formatDate($parcel['paid_at']) ?>. Receipt: <?= e($parcel['receipt_number']) ?>
              <a href="<?= APP_URL ?>/student/receipt.php?id=<?= $parcel['parcel_id'] ?>" class="ms-2">
                <i class="bi bi-receipt me-1"></i>View Receipt
              </a>
            </div>
          <?php elseif ($arrivedToday): ?>
            <!-- Arrived Today – not ready -->
            <div class="alert alert-warning mt-3 mb-0">
              <i class="bi bi-clock-history me-2"></i>
              Your parcel has arrived. It can only be collected starting tomorrow.
            </div>
          <?php elseif ($active): ?>
            <!-- Pay Now Button -->
            <div class="mt-3">
              <?php if ($overdue): ?>
                <div class="alert alert-danger py-2 mb-2">
                  <i class="bi bi-exclamation-triangle-fill me-2"></i>
                  <strong>Overdue!</strong> Your parcel has been held for <?= $pay['late_days'] ?> extra day(s).
                </div>
                <a href="<?= APP_URL ?>/student/payment.php?id=<?= $parcel['parcel_id'] ?>"
                   class="btn btn-danger w-100 btn-lg fw-700">
                  <i class="bi bi-credit-card me-2"></i>Pay Overdue Fee — RM <?= number_format($pay['total'], 2) ?>
                </a>
              <?php else: ?>
                <div class="alert alert-info py-2 mb-2">
                  <i class="bi bi-info-circle me-2"></i>
                  <?= max(0, FREE_DAYS - $pay['days_held']) ?> free storage day(s) remaining.
                </div>
                <a href="<?= APP_URL ?>/student/payment.php?id=<?= $parcel['parcel_id'] ?>"
                   class="btn btn-primary w-100 btn-lg fw-700">
                  <i class="bi bi-credit-card me-2"></i>Pay Now — RM <?= number_format($pay['total'], 2) ?>
                </a>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Right: QR Code + Actions -->
    <div class="col-md-5">
      <?php if ($active): ?>
      <div class="card-masmed mb-4">
        <div class="card-header text-center">
          <i class="bi bi-qr-code me-2"></i>Collection QR Code
        </div>
        <div class="card-body">
          <?php if ($arrivedToday): ?>
            <!-- Blocked: arrived today -->
            <div class="text-center py-4">
              <div style="font-size:3rem; color:#E5E7EB;" class="mb-3"><i class="bi bi-clock-history"></i></div>
              <h6 class="fw-bold text-muted mb-2">Not Available Yet</h6>
              <p class="text-muted small mb-0">QR Code will be available on the scheduled collection date.</p>
              <p class="text-muted small mt-1"><strong>Available from:</strong> <?= date('d M Y', strtotime($parcel['arrived_at'] . ' +1 day')) ?></p>
            </div>
          <?php else: ?>
            <!-- QR Eligible -->
            <div class="qr-container">
              <p class="text-muted small fw-600 mb-3">
                Present this QR code to the staff member when collecting your parcel.
              </p>
              <a href="<?= APP_URL ?>/student/qr_code.php?id=<?= $parcel['parcel_id'] ?>"
                 class="btn btn-primary w-100 btn-lg">
                <i class="bi bi-qr-code me-2"></i>Open QR Code
              </a>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Status Timeline -->
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-diagram-3 me-2"></i>Parcel Journey</div>
        <div class="card-body">
          <div class="timeline">
            <div class="timeline-item">
              <div class="timeline-time"><?= formatDate($parcel['arrived_at']) ?></div>
              <div class="timeline-content">
                <div class="timeline-action">📦 Parcel Arrived</div>
                Registered by <?= e($parcel['registered_by_name']) ?>
              </div>
            </div>
            <?php if ($parcel['slot_code']): ?>
            <div class="timeline-item">
              <div class="timeline-time"><?= formatDate($parcel['arrived_at']) ?></div>
              <div class="timeline-content">
                <div class="timeline-action">🗄 Locker Assigned</div>
                Stored in locker <?= e($parcel['slot_code']) ?>
              </div>
            </div>
            <?php endif; ?>
            <?php if ($parcel['collected_at']): ?>
            <div class="timeline-item">
              <div class="timeline-time"><?= formatDate($parcel['collected_at']) ?></div>
              <div class="timeline-content">
                <div class="timeline-action">✅ Collected</div>
                Parcel successfully collected.
              </div>
            </div>
            <?php else: ?>
            <div class="timeline-item" style="opacity:.4;">
              <div class="timeline-time">Pending</div>
              <div class="timeline-content">
                <div class="timeline-action">⏳ Awaiting Collection</div>
                <?= $arrivedToday ? 'Available for collection starting tomorrow.' : 'Present your QR code to staff.' ?>
              </div>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
function copyToClipboard(text, btn) {
    navigator.clipboard?.writeText(text).then(() => {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check"></i>';
        btn.classList.add('btn-success');
        setTimeout(() => { btn.innerHTML = orig; btn.classList.remove('btn-success'); }, 1500);
    });
}
// Enable tooltips
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el =>
    new bootstrap.Tooltip(el, { trigger: 'hover' })
);
</script>
