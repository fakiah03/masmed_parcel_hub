<?php
/**
 * MASMED Parcel Hub System
 * student/payment.php — Process online payment
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$userId   = getUserId();
$user     = getCurrentUser();
$parcelId = (int)($_GET['id'] ?? 0);

$pdo = getDB();
$stmt = $pdo->prepare(
    "SELECT p.*, ls.slot_code, py.payment_id, py.payment_status
     FROM parcels p
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.parcel_id = :pid AND p.student_id = :uid
     LIMIT 1"
);
$stmt->execute([':pid' => $parcelId, ':uid' => $userId]);
$parcel = $stmt->fetch();

if (!$parcel || !in_array($parcel['status'], ['stored', 'pending'])) {
    header('Location: ' . APP_URL . '/student/payments.php'); exit;
}
if ($parcel['payment_status'] === 'paid') {
    // Already paid
    header('Location: ' . APP_URL . '/student/receipt.php?id=' . $parcel['parcel_id']); exit;
}

$pay = calculatePayment($parcel['arrived_at']);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_method'])) {
    if (!validateCsrf()) { 
        $error = 'Security error.'; 
    } else {
        $method = $_POST['payment_method']; // e.g. online
        $pay2 = calculatePayment($parcel['arrived_at']);
        
        $receiptNumber = 'REC-' . date('Ymd') . '-' . mt_rand(1000, 9999);
        $paidAt = date('Y-m-d H:i:s');

        if ($parcel['payment_id']) {
            $upd = $pdo->prepare(
                "UPDATE payments SET
                    base_fee = :bf, late_days = :ld, late_fee = :lf,
                    total_amount = :tot, payment_method = 'online', payment_status = 'paid',
                    receipt_number = :rn, paid_at = :pa
                 WHERE payment_id = :pid AND payment_status != 'paid'"
            );
            $upd->execute([
                ':bf'  => $pay2['base_fee'],
                ':ld'  => $pay2['late_days'],
                ':lf'  => $pay2['late_fee'],
                ':tot' => $pay2['total'],
                ':rn'  => $receiptNumber,
                ':pa'  => $paidAt,
                ':pid' => $parcel['payment_id'],
            ]);
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO payments (parcel_id, student_id, base_fee, late_days, late_fee, total_amount, payment_method, payment_status, receipt_number, paid_at)
                 VALUES (:pid, :sid, :bf, :ld, :lf, :tot, 'online', 'paid', :rn, :pa)"
            );
            $ins->execute([
                ':pid' => $parcelId,
                ':sid' => $userId,
                ':bf'  => $pay2['base_fee'],
                ':ld'  => $pay2['late_days'],
                ':lf'  => $pay2['late_fee'],
                ':tot' => $pay2['total'],
                ':rn'  => $receiptNumber,
                ':pa'  => $paidAt,
            ]);
        }

        logActivity('payment_completed',
            "Student {$user['full_name']} paid RM{$pay2['total']} online for parcel {$parcel['tracking_number']}. Receipt: {$receiptNumber}."
        );

        $successUrl = APP_URL . '/student/receipt.php?id=' . $parcelId . '&success=1';
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Processing Payment...</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                body { background-color: #f8fafc; height: 100vh; display: flex; align-items: center; justify-content: center; }
                .processing-card { background: white; padding: 40px; border-radius: 16px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); text-align: center; }
                .spinner-masmed { width: 4rem; height: 4rem; border-width: .25em; color: #10B981; }
            </style>
        </head>
        <body>
            <div class="processing-card">
                <div class="spinner-border spinner-masmed mb-4" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <h4 class="fw-bold text-dark">Processing Payment</h4>
                <p class="text-muted mb-0">Connecting to secure gateway...</p>
                <p class="text-muted small mt-1">Please do not close this window.</p>
            </div>
            <script>
                setTimeout(() => {
                    window.location.href = "<?= $successUrl ?>";
                }, 2000);
            </script>
        </body>
        </html>
        <?php
        exit;
    }
}

$unreadCount = getUnreadCount($userId);
$currentPage = 'payments';
$pageTitle   = 'Online Payment';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">
<div class="container py-4" style="max-width:600px;">
  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/student/payments.php">Payments</a></li>
      <li class="breadcrumb-item active">Checkout</li>
    </ol>
  </nav>

  <?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
  <?php endif; ?>

  <h3 class="mb-4">Complete Your Payment</h3>

  <!-- Fee Breakdown Card -->
  <div class="receipt-container mb-4 shadow-sm" style="border:1px solid var(--border);">
    <div class="receipt-header" style="border-bottom:1px solid var(--border); padding-bottom:1rem; margin-bottom:1rem;">
      <h5 class="mb-1">Payment Summary</h5>
      <p class="mb-0 text-muted small">Parcel: <?= e($parcel['tracking_number']) ?></p>
    </div>
    <div class="receipt-body">
      <div class="d-flex justify-content-between mb-2">
        <span class="text-muted">Base Collection Fee</span>
        <span>RM <?= number_format(BASE_FEE, 2) ?></span>
      </div>
      <?php if ($pay['late_days'] > 0): ?>
      <div class="d-flex justify-content-between mb-2 text-danger">
        <span>Late Fee (<?= $pay['late_days'] ?> days overdue)</span>
        <span>RM <?= number_format($pay['late_fee'], 2) ?></span>
      </div>
      <?php endif; ?>
      <hr>
      <div class="d-flex justify-content-between fw-bold fs-5">
        <span>Total Due</span>
        <span>RM <?= number_format($pay['total'], 2) ?></span>
      </div>
    </div>
  </div>

  <!-- Payment Method Selection -->
  <div class="card-masmed shadow-sm">
    <div class="card-header bg-white"><i class="bi bi-shield-check me-2 text-success"></i>Secure Online Payment</div>
    <div class="card-body">
      <form method="POST" id="paymentForm">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="payment_method" value="online">

        <p class="small text-muted mb-4">Choose your preferred online payment method. Transactions are secured and encrypted.</p>

        <div class="row g-3 mb-4">
          <div class="col-6">
            <input type="radio" class="btn-check" name="gateway" id="payFpx" value="fpx" checked>
            <label class="btn btn-outline-primary w-100 py-3 text-center h-100" for="payFpx">
              <div class="mb-2"><i class="bi bi-bank fs-2"></i></div>
              <div class="fw-bold small">Online Banking (FPX)</div>
            </label>
          </div>
          <div class="col-6">
            <input type="radio" class="btn-check" name="gateway" id="payCard" value="card">
            <label class="btn btn-outline-primary w-100 py-3 text-center h-100" for="payCard">
              <div class="mb-2"><i class="bi bi-credit-card fs-2"></i></div>
              <div class="fw-bold small">Credit / Debit Card</div>
            </label>
          </div>
        </div>

        <button type="submit" class="btn btn-success w-100 btn-lg shadow-sm">
          <i class="bi bi-lock me-2"></i>Pay RM <?= number_format($pay['total'], 2) ?> Now
        </button>
      </form>
    </div>
  </div>
</div>
</div>
</div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
