<?php
/**
 * MASMED Parcel Hub System
 * staff/parcel_register.php — Register incoming parcel
 * Workflow: Scan barcode → Fill info → Auto-assign locker → Save → Notify student
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'parcel_register';
$userRole    = getUserRole();

$pdo    = getDB();
$errors = [];
$success = '';

// ── Handle Form Submit ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_parcel'])) {
    if (!validateCsrf()) { $errors[] = 'Security error.'; }
    else {
        $tracking   = clean($_POST['tracking_number'] ?? '');
        $studentSearch = clean($_POST['student_search'] ?? '');
        $studentId  = (int)($_POST['student_id']      ?? 0);
        $unverifiedName = clean($_POST['unverified_name'] ?? '');
        $courier    = clean($_POST['courier']          ?? '');
        $weight     = (float)($_POST['weight']         ?? 0);
        $size       = clean($_POST['size']             ?? '');
        $desc       = clean($_POST['description']      ?? '');

        if ($unverifiedName) {
            $desc = "Unverified Name: " . $unverifiedName . ($desc ? " | " . $desc : "");
        }

        if (empty($tracking))   $errors[] = 'Tracking number is required.';
        if (!$studentId)        $errors[] = 'Please select a valid student.';
        if (empty($courier))    $errors[] = 'Courier is required.';
        if ($weight < 0 || $weight > 100) $errors[] = 'Weight must be between 0 and 100 kg.';
        if (!in_array($size, ['small','medium','large'])) $errors[] = 'Invalid parcel size.';

        // Check tracking number uniqueness
        if (empty($errors)) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM parcels WHERE tracking_number = :t');
            $chk->execute([':t' => $tracking]);
            if ($chk->fetchColumn() > 0) $errors[] = 'This tracking number already exists in the system.';
        }

        // Verify student exists (allow UNASSIGNED dummy account which is inactive)
        if (empty($errors)) {
            $stChk = $pdo->prepare("SELECT user_id FROM users WHERE user_id = :id AND role = 'student' AND (status = 'active' OR student_id = 'UNASSIGNED')");
            $stChk->execute([':id' => $studentId]);
            if (!$stChk->fetch()) $errors[] = 'Student not found or inactive.';
        }

        // Auto-allocate locker and insert parcel (transactional)
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                $slotId = allocateLocker($size);
                
                if (!$slotId) {
                    $pdo->rollBack();
                    $errors[] = "No available locker slot of size '{$size}'. Please contact admin to add more slots.";
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO parcels
                            (tracking_number, student_id, slot_id, courier, weight, size, description, arrived_at, status, registered_by)
                         VALUES
                            (:track, :sid, :slot, :courier, :weight, :size, :desc, NOW(), 'stored', :regby)"
                    );
                    $ins->execute([
                        ':track'  => $tracking,
                        ':sid'    => $studentId,
                        ':slot'   => $slotId,
                        ':courier'=> $courier,
                        ':weight' => $weight,
                        ':size'   => $size,
                        ':desc'   => $desc,
                        ':regby'  => $userId,
                    ]);
                    $parcelId = (int)$pdo->lastInsertId();
                    
                    // Create payment record
                    $pay = calculatePayment(date('Y-m-d H:i:s'));
                    $pdo->prepare(
                        "INSERT INTO payments (parcel_id, student_id, base_fee, late_days, late_fee, total_amount, payment_method, payment_status)
                         VALUES (:pid, :sid, :bf, 0, 0.00, :tot, 'cash', 'pending')"
                    )->execute([':pid' => $parcelId, ':sid' => $studentId, ':bf' => BASE_FEE, ':tot' => BASE_FEE]);

                    $pdo->commit();

                    // Generate initial QR token
                    generateQrToken($parcelId);

                    // Get slot code for notification
                    $slotStmt = $pdo->prepare('SELECT slot_code FROM locker_slots WHERE slot_id = :id');
                    $slotStmt->execute([':id' => $slotId]);
                    $slotCode = $slotStmt->fetchColumn();

                    // Notify student if it's a real user
                    if ($studentId !== $unassignedId) {
                        sendNotification(
                            $studentId,
                            'Parcel Arrived! 📦',
                            "Your parcel with tracking number {$tracking} from {$courier} has arrived and been stored in locker {$slotCode}. Please collect it within " . FREE_DAYS . " days to avoid late fees.",
                            'parcel_arrived'
                        );
                    }

                    // Log activity
                    $stName = $pdo->prepare('SELECT full_name, student_id FROM users WHERE user_id = :id');
                    $stName->execute([':id' => $studentId]);
                    $st = $stName->fetch();
                    logActivity('parcel_registered',
                        "Registered parcel {$tracking} for {$st['full_name']} ({$st['student_id']}). Locker {$slotCode} assigned."
                    );

                    $success = "Parcel {$tracking} registered successfully! Locker {$slotCode} assigned. Student has been notified.";
                    $_POST = []; // Clear form
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                error_log('Parcel registration error: ' . $e->getMessage());
                $errors[] = 'A database error occurred during registration. Please try again.';
            }
        }
    }
}

// ── Load Students for autocomplete ──────────────────────────
$students = $pdo->query(
    "SELECT user_id, student_id, full_name, email FROM users WHERE role = 'student' AND status = 'active' ORDER BY full_name"
)->fetchAll();

// Get the UNASSIGNED user ID
$unassignedId = (int)$pdo->query("SELECT user_id FROM users WHERE student_id = 'UNASSIGNED'")->fetchColumn();

$pageTitle = 'Register Parcel';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header">
    <h1 class="page-title"><i class="bi bi-plus-circle me-2"></i>Register New Parcel</h1>
    <p class="page-subtitle">Scan barcode, fill details, and assign locker automatically</p>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?><i class="bi bi-x-circle me-2"></i><?= e($e) ?><br><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success alert-auto-dismiss">
      <i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Main Form -->
    <div class="col-lg-8">
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-upc-scan me-2"></i>Parcel Information</div>
        <div class="card-body">
          <form method="POST" class="needs-validation" novalidate id="parcelForm">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">

            <!-- Barcode Scanner Input -->
            <div class="mb-4">
              <label class="form-label">
                <i class="bi bi-upc-scan me-1"></i>Scan / Enter Tracking Number
              </label>
              <div class="input-group">
                <span class="input-group-text">
                  <i class="bi bi-upc-scan text-green"></i>
                </span>
                <input type="text" class="form-control" id="trackingInput"
                       name="tracking_number"
                       placeholder="Scan barcode with device, or enter manually..."
                       value="<?= e($_POST['tracking_number'] ?? '') ?>"
                       autofocus required>
                <div class="invalid-feedback">Tracking number is required.</div>
              </div>
              <div class="form-text text-muted mt-2">
                <i class="bi bi-info-circle me-1"></i>If a barcode scanner is unavailable, please type the tracking number manually as a fallback.
              </div>
              <div id="parcelInfoSection"></div>
            </div>

            <div class="row g-3">
              <!-- Student Search -->
              <div class="col-12">
                <div class="d-flex justify-content-between align-items-end mb-2">
                  <label class="form-label mb-0">
                    <i class="bi bi-person me-1"></i>Student <span class="text-danger">*</span>
                  </label>
                  <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" id="unknownStudentCheck">
                    <label class="form-check-label small fw-600 text-muted" for="unknownStudentCheck">
                      Unknown / Unregistered Student
                    </label>
                  </div>
                </div>

                <input type="hidden" name="student_id" id="studentIdHidden"
                       value="<?= e($_POST['student_id'] ?? '') ?>">
                <div class="input-group" id="studentSearchGroup">
                  <span class="input-group-text"><i class="bi bi-search text-green"></i></span>
                  <input type="text" class="form-control" id="studentSearch"
                         name="student_search"
                         placeholder="Search by name, matric or email..."
                         value="<?= e($_POST['student_search'] ?? '') ?>"
                         autocomplete="off" required>
                </div>
                <div id="studentSuggestions" class="list-group mt-1" style="position:absolute;z-index:100;width:auto;"></div>
                <div class="form-text" id="studentSearchHelp">Type to search — select from suggestions.</div>

                <div id="unknownStudentWrapper" class="mt-3" style="display: none;">
                  <label class="form-label text-warning"><i class="bi bi-exclamation-triangle me-1"></i>Name on Package <span class="text-danger">*</span></label>
                  <input type="text" class="form-control border-warning" id="unverifiedName" name="unverified_name" placeholder="Type the name exactly as written on the parcel...">
                  <div class="form-text text-muted">This parcel will be held in the system until the student registers and visits the counter.</div>
                </div>
              </div>

              <!-- Courier -->
              <div class="col-md-6">
                <label class="form-label">Courier <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="courier"
                       id="field_courier"
                       placeholder="e.g. Pos Laju, J&T, DHL"
                       value="<?= e($_POST['courier'] ?? '') ?>"
                       list="courierList" required>
                <datalist id="courierList">
                  <option value="Pos Laju">
                  <option value="J&T Express">
                  <option value="DHL">
                  <option value="FedEx">
                  <option value="Shopee Express">
                  <option value="Lazada Express">
                  <option value="City-Link">
                  <option value="GDex">
                </datalist>
                <div class="invalid-feedback">Courier is required.</div>
              </div>

              <!-- Weight -->
              <div class="col-md-6">
                <label class="form-label">Weight (kg)</label>
                <input type="number" class="form-control" name="weight"
                       id="field_weight"
                       placeholder="0.00" step="0.01" min="0"
                       value="<?= e($_POST['weight'] ?? '0') ?>">
              </div>

              <!-- Size -->
              <div class="col-md-6">
                <label class="form-label">Parcel Size <span class="text-danger">*</span></label>
                <select class="form-select" name="size" id="field_size" required>
                  <option value="">— Select size —</option>
                  <?php foreach (['small','medium','large'] as $s): ?>
                    <option value="<?= $s ?>" <?= ($_POST['size'] ?? '') === $s ? 'selected' : '' ?>>
                      <?= ucfirst($s) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Please select a size.</div>
              </div>

              <!-- Available Lockers Preview -->
              <div class="col-md-6" id="lockerPreview"></div>

              <!-- Description -->
              <div class="col-12">
                <label class="form-label">Description / Notes</label>
                <textarea class="form-control" name="description" id="field_description"
                          rows="2" placeholder="Optional: e.g. Fragile, Electronics..."><?= e($_POST['description'] ?? '') ?></textarea>
              </div>

              <!-- Submit -->
              <div class="col-12">
                <button type="submit" name="submit_parcel" value="1"
                        class="btn btn-primary btn-lg me-2">
                  <i class="bi bi-check2-circle me-2"></i>Register Parcel & Assign Locker
                </button>
                <a href="<?= APP_URL ?>/staff/dashboard.php" class="btn btn-outline-secondary btn-lg">
                  Cancel
                </a>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Side Info -->
    <div class="col-lg-4">
      <!-- Available Lockers Summary -->
      <div class="card-masmed mb-4">
        <div class="card-header"><i class="bi bi-grid-3x3-gap me-2"></i>Available Lockers</div>
        <div class="card-body">
          <?php
          $lockerSizes = ['small','medium','large'];
          foreach ($lockerSizes as $sz):
            $cnt = (int)$pdo->query("SELECT COUNT(*) FROM locker_slots WHERE status = 'available' AND size = '$sz'")->fetchColumn();
          ?>
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="fw-600 text-capitalize"><?= $sz ?></span>
            <span class="badge-status <?= $cnt > 0 ? 'badge-available' : 'badge-occupied' ?>">
              <?= $cnt ?> available
            </span>
          </div>
          <?php endforeach; ?>
          <div class="form-text mt-2">
            <i class="bi bi-info-circle me-1"></i>
            Locker will be assigned automatically based on parcel size.
          </div>
        </div>
      </div>

      <!-- Business Rules Info -->
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-info-circle me-2"></i>Payment Rules</div>
        <div class="card-body">
          <ul class="list-unstyled mb-0" style="font-size:.82rem;">
            <li class="mb-2"><i class="bi bi-check-circle text-success me-2"></i>First <?= FREE_DAYS ?> days: <strong>FREE</strong></li>
            <li class="mb-2"><i class="bi bi-exclamation-triangle text-warning me-2"></i>From Day <?= FREE_DAYS + 1 ?>: <strong>RM<?= number_format(LATE_FEE_PER_DAY, 2) ?>/day</strong></li>
            <li><i class="bi bi-cash-coin text-green me-2"></i>Base fee: <strong>RM<?= number_format(BASE_FEE, 2) ?></strong></li>
          </ul>
          <div class="mt-3 p-2 bg-soft-mint rounded">
            <strong class="small">Formula:</strong>
            <div class="small text-muted">Total = RM<?= number_format(BASE_FEE, 2) ?> + (Late Days × RM<?= number_format(LATE_FEE_PER_DAY, 2) ?>)</div>
          </div>
        </div>
      </div>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// Student data from PHP
const students = <?= json_encode(array_map(fn($s) => [
  'id'   => $s['user_id'],
  'name' => $s['full_name'],
  'matric' => $s['student_id'],
  'email' => $s['email'],
], $students)) ?>;

// Prevent Enter key from submitting form prematurely when using a hardware scanner
document.getElementById('trackingInput')?.addEventListener('keydown', function(e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    document.getElementById('studentSearch').focus(); // Move focus to the next field
  }
});

// Prevent Enter on student search from submitting before a student is selected
document.getElementById('studentSearch')?.addEventListener('keydown', function(e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    // If suggestions are visible, pick the first one
    const first = document.querySelector('#studentSuggestions .list-group-item-action');
    if (first) first.click();
    else document.getElementById('field_courier')?.focus();
  }
});

// Student autocomplete
const searchInput = document.getElementById('studentSearch');
const hiddenInput = document.getElementById('studentIdHidden');
const suggestions = document.getElementById('studentSuggestions');

searchInput?.addEventListener('input', function() {
  const q = this.value.toLowerCase().trim();
  suggestions.innerHTML = '';
  hiddenInput.value = '';
  if (!q) return;

  const matches = students.filter(s =>
    s.name.toLowerCase().includes(q) || s.matric.includes(q) || s.email.toLowerCase().includes(q)
  ).slice(0, 6);

  matches.forEach(s => {
    const item = document.createElement('a');
    item.href = '#';
    item.className = 'list-group-item list-group-item-action py-2';
    item.style.fontFamily = 'Montserrat,sans-serif';
    item.style.fontSize   = '.82rem';
    item.innerHTML = `<strong>${s.name}</strong> <span class="text-muted">${s.matric}</span><br><small class="text-muted">${s.email}</small>`;
    item.addEventListener('click', e => {
      e.preventDefault();
      searchInput.value   = `${s.name} (${s.matric})`;
      hiddenInput.value   = s.id;
      suggestions.innerHTML = '';
      document.getElementById('field_courier')?.focus();
    });
    suggestions.appendChild(item);
  });
});

// Client-side form validation: ensure a student was actually selected
document.getElementById('parcelForm')?.addEventListener('submit', function(e) {
  const hiddenVal = document.getElementById('studentIdHidden')?.value;
  if (!hiddenVal) {
    e.preventDefault();
    e.stopPropagation();
    const searchEl = document.getElementById('studentSearch');
    searchEl.setCustomValidity('Please select a student from the suggestions.');
    searchEl.reportValidity();
    searchEl.focus();
    return false;
  }
  document.getElementById('studentSearch').setCustomValidity('');
});

document.addEventListener('click', e => {
  if (!suggestions.contains(e.target) && e.target !== searchInput) {
    suggestions.innerHTML = '';
  }
});

// Unknown Student Toggle Logic
const unassignedId = <?= json_encode($unassignedId) ?>;
const unknownCheck = document.getElementById('unknownStudentCheck');
const unknownWrapper = document.getElementById('unknownStudentWrapper');
const unverifiedNameInput = document.getElementById('unverifiedName');
const searchGroup = document.getElementById('studentSearchGroup');

unknownCheck?.addEventListener('change', function() {
  if (this.checked) {
    // Disable normal search
    searchInput.value = 'UNASSIGNED - Pending Registration';
    searchInput.readOnly = true;
    searchInput.classList.add('bg-light');
    hiddenInput.value = unassignedId;
    suggestions.innerHTML = '';
    
    // Show manual name input
    unknownWrapper.style.display = 'block';
    unverifiedNameInput.required = true;
    unverifiedNameInput.focus();
  } else {
    // Re-enable normal search
    searchInput.value = '';
    searchInput.readOnly = false;
    searchInput.classList.remove('bg-light');
    hiddenInput.value = '';
    
    // Hide manual name input
    unknownWrapper.style.display = 'none';
    unverifiedNameInput.required = false;
    unverifiedNameInput.value = '';
  }
});

// Show available locker count when size changes
document.getElementById('field_size')?.addEventListener('change', function() {
  const lockerData = <?= json_encode(array_column(
    $pdo->query("SELECT size, COUNT(*) as cnt FROM locker_slots WHERE status='available' GROUP BY size")->fetchAll(),
    'cnt', 'size'
  )) ?>;
  const size = this.value;
  const cnt  = lockerData[size] ?? 0;
  const preview = document.getElementById('lockerPreview');
  if (preview) {
    preview.innerHTML = size ? `
      <label class="form-label">Available Lockers (${size})</label>
      <div class="alert ${cnt > 0 ? 'alert-success' : 'alert-danger'} py-2 mb-0">
        <i class="bi bi-${cnt > 0 ? 'check-circle' : 'x-circle'} me-2"></i>
        <strong>${cnt}</strong> locker(s) available
      </div>` : '';
  }
});
</script>
