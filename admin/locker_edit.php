<?php
/**
 * MASMED Parcel Hub System
 * admin/locker_edit.php — Add / Edit locker slot
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'lockers';
$userRole    = 'admin';

$pdo    = getDB();
$editId = (int)($_GET['id'] ?? 0);
$isAdd  = ($_GET['action'] ?? '') === 'add' || !$editId;
$target = null;
$errors = [];

if (!$isAdd) {
    $stmt = $pdo->prepare('SELECT * FROM locker_slots WHERE slot_id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $target = $stmt->fetch();
    if (!$target) { header('Location: ' . APP_URL . '/admin/lockers.php'); exit; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $slotCode = strtoupper(trim($_POST['slot_code'] ?? ''));
    $location = trim($_POST['location'] ?? '');
    $size     = clean($_POST['size']     ?? '');
    $status   = clean($_POST['status']   ?? '');

    if (empty($slotCode)) $errors[] = 'Slot code is required.';
    if (!in_array($size, ['small','medium','large'])) $errors[] = 'Invalid size.';
    if (!in_array($status, ['available','occupied','defective','reserved'])) $errors[] = 'Invalid status.';

    if (empty($errors)) {
        // Uniqueness check
        $chk = $pdo->prepare('SELECT COUNT(*) FROM locker_slots WHERE slot_code = :c AND slot_id != :id');
        $chk->execute([':c' => $slotCode, ':id' => $editId]);
        if ($chk->fetchColumn() > 0) $errors[] = "Slot code '{$slotCode}' already exists.";
    }

    if (empty($errors)) {
        if ($isAdd) {
            $pdo->prepare(
                'INSERT INTO locker_slots (slot_code, location, size, status) VALUES (:code, :loc, :size, :status)'
            )->execute([':code' => $slotCode, ':loc' => $location, ':size' => $size, ':status' => $status]);
            logActivity('locker_created', "Admin created locker slot: {$slotCode} ({$size}).");
            setFlash('success', "Locker slot {$slotCode} created.");
        } else {
            $pdo->prepare(
                'UPDATE locker_slots SET slot_code = :code, location = :loc, size = :size, status = :status WHERE slot_id = :id'
            )->execute([':code' => $slotCode, ':loc' => $location, ':size' => $size, ':status' => $status, ':id' => $editId]);
            logActivity('locker_updated', "Admin updated locker slot: {$slotCode} (ID: {$editId}).");
            setFlash('success', "Locker slot {$slotCode} updated.");
        }
        header('Location: ' . APP_URL . '/admin/lockers.php'); exit;
    }
}

$t = $target ?? [];
$pageTitle = $isAdd ? 'Add Locker Slot' : 'Edit Locker — ' . ($t['slot_code'] ?? '');
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper" style="max-width:600px;">

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/admin/lockers.php">Lockers</a></li>
      <li class="breadcrumb-item active"><?= $isAdd ? 'Add' : 'Edit' ?></li>
    </ol>
  </nav>

  <div class="page-header">
    <h1 class="page-title">
      <i class="bi bi-grid-3x3-gap me-2"></i>
      <?= $isAdd ? 'Add New Locker Slot' : 'Edit Locker Slot' ?>
    </h1>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?><i class="bi bi-x-circle me-2"></i><?= e($e) ?><br><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card-masmed">
    <div class="card-body">
      <form method="POST" class="needs-validation" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Slot Code <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="slot_code"
                   value="<?= e($_POST['slot_code'] ?? $t['slot_code'] ?? '') ?>"
                   placeholder="e.g. A-01" required
                   style="text-transform:uppercase;">
            <div class="form-text">Unique code like A-01, B-03</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Location</label>
            <input type="text" class="form-control" name="location"
                   value="<?= e($_POST['location'] ?? $t['location'] ?? 'Main Hub') ?>"
                   placeholder="e.g. Block A Ground Floor">
          </div>
          <div class="col-md-6">
            <label class="form-label">Size <span class="text-danger">*</span></label>
            <select class="form-select" name="size" required>
              <?php foreach (['small','medium','large'] as $s): ?>
                <option value="<?= $s ?>"
                  <?= ($_POST['size'] ?? $t['size'] ?? 'medium') === $s ? 'selected' : '' ?>>
                  <?= ucfirst($s) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Status <span class="text-danger">*</span></label>
            <select class="form-select" name="status" required>
              <?php foreach (['available','occupied','defective','reserved'] as $s): ?>
                <option value="<?= $s ?>"
                  <?= ($_POST['status'] ?? $t['status'] ?? 'available') === $s ? 'selected' : '' ?>>
                  <?= ucfirst($s) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary me-2">
              <i class="bi bi-check2 me-2"></i><?= $isAdd ? 'Create Slot' : 'Save Changes' ?>
            </button>
            <a href="<?= APP_URL ?>/admin/lockers.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </div>
      </form>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
document.querySelectorAll('form.needs-validation').forEach(f => {
  f.addEventListener('submit', e => { if (!f.checkValidity()) { e.preventDefault(); e.stopPropagation(); } f.classList.add('was-validated'); });
});
document.querySelector('[name=slot_code]')?.addEventListener('input', function() {
  this.value = this.value.toUpperCase();
});
</script>
