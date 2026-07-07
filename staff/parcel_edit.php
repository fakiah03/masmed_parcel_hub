<?php
/**
 * MASMED Parcel Hub System
 * staff/parcel_edit.php — Edit parcel information
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'parcel_search';
$userRole    = getUserRole();
$parcelId    = (int)($_GET['id'] ?? 0);

if (!$parcelId) { header('Location: ' . APP_URL . '/staff/parcel_search.php'); exit; }

$pdo  = getDB();
$stmt = $pdo->prepare(
    "SELECT p.*, ls.slot_code, ls.slot_id as current_slot_id,
            u.full_name AS student_name, u.student_id AS student_matric,
            py.payment_id, py.payment_status, py.total_amount,
            p.qr_token, p.qr_expires_at
     FROM parcels p
     JOIN users u ON p.student_id = u.user_id
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE p.parcel_id = :id LIMIT 1"
);
$stmt->execute([':id' => $parcelId]);
$parcel = $stmt->fetch();

if (!$parcel) { header('Location: ' . APP_URL . '/staff/parcel_search.php'); exit; }

$errors  = [];
$success = '';

// ── Handle Update ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_parcel'])) {
    if (!validateCsrf()) { $errors[] = 'Security error.'; }
    else {
        $courier  = clean($_POST['courier']  ?? '');
        $weight   = (float)($_POST['weight'] ?? 0);
        $size     = clean($_POST['size']     ?? '');
        $desc     = clean($_POST['description'] ?? '');
        $status   = clean($_POST['status']   ?? '');

        if (empty($courier)) $errors[] = 'Courier is required.';
        if ($weight < 0 || $weight > 100) $errors[] = 'Weight must be between 0 and 100 kg.';
        if (!in_array($size, ['small','medium','large'])) $errors[] = 'Invalid size.';
        if (!in_array($status, ['pending','stored','collected','unclaimed'])) $errors[] = 'Invalid status.';

        if (empty($errors)) {
            $upd = $pdo->prepare(
                "UPDATE parcels SET courier = :courier, weight = :weight, size = :size,
                    description = :desc, status = :status
                 WHERE parcel_id = :id"
            );
            $upd->execute([
                ':courier' => $courier,
                ':weight'  => $weight,
                ':size'    => $size,
                ':desc'    => $desc,
                ':status'  => $status,
                ':id'      => $parcelId,
            ]);

            // If status changed to collected, release locker and set collected_at
            if ($status === 'collected' && $parcel['status'] !== 'collected') {
                $pdo->prepare('UPDATE parcels SET collected_at = NOW() WHERE parcel_id = :id')
                    ->execute([':id' => $parcelId]);
                if ($parcel['current_slot_id']) {
                    releaseLocker((int)$parcel['current_slot_id']);
                }
            }

            logActivity('parcel_updated',
                "Parcel {$parcel['tracking_number']} updated by {$user['full_name']}. Status: {$status}."
            );

            $success = 'Parcel updated successfully.';
            $parcel  = array_merge($parcel, [
                'courier' => $courier, 'weight' => $weight,
                'size' => $size, 'description' => $desc, 'status' => $status,
            ]);
        }
    }
}

// ── Handle Delete ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_parcel']) && $userRole === 'admin') {
    if (validateCsrf()) {
        // Release locker if occupied
        if ($parcel['current_slot_id']) releaseLocker((int)$parcel['current_slot_id']);
        $pdo->prepare('DELETE FROM parcels WHERE parcel_id = :id')->execute([':id' => $parcelId]);
        logActivity('parcel_deleted', "Parcel {$parcel['tracking_number']} deleted by {$user['full_name']}.");
        setFlash('success', 'Parcel deleted successfully.');
        header('Location: ' . APP_URL . '/staff/parcel_search.php');
        exit;
    }
}

$pay     = calculatePayment($parcel['arrived_at']);
$pageTitle = 'Edit Parcel — ' . $parcel['tracking_number'];
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/staff/dashboard.php">Dashboard</a></li>
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/staff/parcel_search.php">Search</a></li>
      <li class="breadcrumb-item active">Edit Parcel</li>
    </ol>
  </nav>

  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-pencil me-2"></i>Edit Parcel</h1>
      <p class="page-subtitle"><?= e($parcel['tracking_number']) ?> — <?= e($parcel['student_name']) ?></p>
    </div>
    <div class="d-flex gap-2">
      <?php if ($userRole === 'admin'): ?>
      <form method="POST" onsubmit="return confirm('Delete this parcel permanently?');">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <button name="delete_parcel" value="1" class="btn btn-danger">
          <i class="bi bi-trash3 me-1"></i>Delete
        </button>
      </form>
      <?php endif; ?>
      <a href="<?= APP_URL ?>/staff/parcel_search.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back
      </a>
    </div>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger"><?php foreach ($errors as $e) echo '<i class="bi bi-x-circle me-2"></i>' . e($e) . '<br>'; ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-box-seam me-2"></i>Parcel Details</div>
        <div class="card-body">
          <form method="POST" class="needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Tracking Number</label>
                <input type="text" class="form-control" value="<?= e($parcel['tracking_number']) ?>" disabled>
              </div>
              <div class="col-md-6">
                <label class="form-label">Student</label>
                <input type="text" class="form-control" value="<?= e($parcel['student_name']) ?> (<?= e($parcel['student_matric']) ?>)" disabled>
              </div>
              <div class="col-md-6">
                <label class="form-label">Locker Slot</label>
                <input type="text" class="form-control" value="<?= e($parcel['slot_code'] ?? 'None') ?>" disabled>
              </div>
              <div class="col-md-6">
                <label class="form-label">Arrived At</label>
                <input type="text" class="form-control" value="<?= formatDate($parcel['arrived_at']) ?>" disabled>
              </div>

              <div class="col-md-6">
                <label class="form-label">Courier <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="courier"
                       value="<?= e($parcel['courier']) ?>" list="courierList" required>
                <datalist id="courierList">
                  <option value="Pos Laju"><option value="J&T Express"><option value="DHL">
                  <option value="FedEx"><option value="Shopee Express"><option value="Lazada Express">
                </datalist>
                <div class="invalid-feedback">Required.</div>
              </div>
              <div class="col-md-3">
                <label class="form-label">Weight (kg)</label>
                <input type="number" class="form-control" name="weight"
                       value="<?= e($parcel['weight']) ?>" step="0.01" min="0">
              </div>
              <div class="col-md-3">
                <label class="form-label">Size <span class="text-danger">*</span></label>
                <select class="form-select" name="size" required>
                  <?php foreach (['small','medium','large'] as $s): ?>
                    <option value="<?= $s ?>" <?= $parcel['size'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Status</label>
                <select class="form-select" name="status">
                  <?php foreach (['pending','stored','collected','unclaimed'] as $s): ?>
                    <option value="<?= $s ?>" <?= $parcel['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-12">
                <label class="form-label">Description</label>
                <textarea class="form-control" name="description" rows="2"><?= e($parcel['description'] ?? '') ?></textarea>
              </div>
              <div class="col-12">
                <button type="submit" name="update_parcel" value="1" class="btn btn-primary">
                  <i class="bi bi-check2 me-2"></i>Save Changes
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Info Panel -->
    <div class="col-lg-4">
      <div class="card-masmed mb-4">
        <div class="card-header"><i class="bi bi-cash-coin me-2"></i>Payment Status</div>
        <div class="card-body">
          <div class="d-flex justify-content-between mb-2">
            <span class="text-muted small">Days Held</span>
            <strong><?= $pay['days_held'] ?></strong>
          </div>
          <div class="d-flex justify-content-between mb-2">
            <span class="text-muted small">Late Days</span>
            <strong class="<?= $pay['late_days'] > 0 ? 'text-danger' : 'text-success' ?>"><?= $pay['late_days'] ?></strong>
          </div>
          <div class="d-flex justify-content-between mb-2">
            <span class="text-muted small">Base Fee</span>
            <strong>RM <?= number_format(BASE_FEE, 2) ?></strong>
          </div>
          <div class="d-flex justify-content-between mb-3">
            <span class="text-muted small">Late Fee</span>
            <strong class="text-danger">RM <?= number_format($pay['late_fee'], 2) ?></strong>
          </div>
          <div class="receipt-total">
            <span class="label">Total</span>
            <span class="value">RM <?= number_format($pay['total'], 2) ?></span>
          </div>
          <div class="mt-3 text-center">
            <span class="badge-status badge-<?= e($parcel['payment_status'] ?? 'pending') ?>">
              <?= ucfirst($parcel['payment_status'] ?? 'Pending') ?>
            </span>
          </div>
        </div>
      </div>

      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-qr-code me-2"></i>QR Token</div>
        <div class="card-body">
          <?php if (!empty($parcel['qr_token'])): ?>
            <div class="mb-2">
              <label class="form-label small fw-600 text-muted">Token</label>
              <div class="input-group">
                <input type="text" class="form-control form-control-sm font-monospace" 
                       value="<?= e($parcel['qr_token']) ?>" readonly id="qrTokenField">
                <button class="btn btn-outline-secondary btn-sm" type="button" 
                        onclick="navigator.clipboard.writeText(document.getElementById('qrTokenField').value); this.innerHTML='<i class=\'bi bi-check\'></i>';">
                  <i class="bi bi-clipboard"></i>
                </button>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-600 text-muted">Expires At</label>
              <div class="small">
                <?php if ($parcel['qr_expires_at']): ?>
                  <?= formatDate($parcel['qr_expires_at'], 'd M Y, h:i A') ?>
                  <?php 
                    $expired = strtotime($parcel['qr_expires_at']) < time();
                  ?>
                  <?php if ($expired): ?>
                    <span class="badge bg-danger ms-1">Expired</span>
                  <?php else: ?>
                    <span class="badge bg-success ms-1">Active</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-muted">Not set</span>
                <?php endif; ?>
              </div>
            </div>
            <?php if (in_array($parcel['status'], ['stored','pending'])): ?>
              <a href="<?= APP_URL ?>/student/qr_code.php?id=<?= $parcelId ?>" target="_blank"
                 class="btn btn-primary btn-sm w-100">
                <i class="bi bi-qr-code me-2"></i>View QR Code Image
              </a>
            <?php endif; ?>
          <?php else: ?>
            <div class="text-center text-muted py-2">
              <i class="bi bi-qr-code fs-3 d-block mb-2 opacity-50"></i>
              <div class="small">No QR token generated yet.</div>
              <div class="small">The student must request a QR code first.</div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
document.querySelectorAll('form.needs-validation').forEach(f => {
  f.addEventListener('submit', e => { if (!f.checkValidity()) { e.preventDefault(); e.stopPropagation(); } f.classList.add('was-validated'); });
});
</script>
