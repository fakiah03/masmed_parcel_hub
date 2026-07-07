<?php
/**
 * MASMED Parcel Hub System
 * admin/user_edit.php — Add / Edit user form
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'users';
$userRole    = 'admin';

$pdo    = getDB();
$editId = (int)($_GET['id'] ?? 0);
$isAdd  = ($_GET['action'] ?? '') === 'add' || !$editId;
$target = null;
$errors = [];
$success = '';

if (!$isAdd) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $target = $stmt->fetch();
    if (!$target) { header('Location: ' . APP_URL . '/admin/users.php'); exit; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $fullName  = trim($_POST['full_name']  ?? '');
    $email     = trim($_POST['email']      ?? '');
    $phone     = trim($_POST['phone']      ?? '');
    $roleVal   = clean($_POST['role']      ?? '');
    $statusVal = clean($_POST['status']    ?? '');
    $studentId = trim($_POST['student_id'] ?? '');
    $password  = $_POST['password']        ?? '';

    if (strlen($fullName) < 3) $errors[] = 'Full name must be at least 3 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email.';
    if (!in_array($roleVal, ['student','staff','admin'])) $errors[] = 'Invalid role.';
    if (!in_array($statusVal, ['active','inactive','suspended'])) $errors[] = 'Invalid status.';
    if ($isAdd && strlen($password) < PASSWORD_MIN_LENGTH) $errors[] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    if (!$isAdd && !empty($password) && strlen($password) < PASSWORD_MIN_LENGTH) $errors[] = 'New password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';

    if (empty($errors)) {
        // Check email uniqueness
        $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :e AND user_id != :id');
        $chk->execute([':e' => $email, ':id' => $editId]);
        if ($chk->fetchColumn() > 0) $errors[] = 'Email already in use.';
    }

    if (empty($errors)) {
        if ($isAdd) {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            $pdo->prepare(
                'INSERT INTO users (student_id, full_name, email, phone, password_hash, role, status)
                 VALUES (:sid, :name, :email, :phone, :hash, :role, :status)'
            )->execute([
                ':sid' => ($roleVal === 'student' ? $studentId : null),
                ':name' => $fullName, ':email' => $email, ':phone' => $phone,
                ':hash' => $hash, ':role' => $roleVal, ':status' => $statusVal,
            ]);
            logActivity('user_created', "Admin created user: {$fullName} ({$roleVal}).");
            setFlash('success', "User {$fullName} created successfully.");
        } else {
            $sets = 'full_name = :name, email = :email, phone = :phone, role = :role, status = :status';
            $vals = [':name' => $fullName, ':email' => $email, ':phone' => $phone, ':role' => $roleVal, ':status' => $statusVal, ':id' => $editId];
            if ($roleVal === 'student') { $sets .= ', student_id = :sid'; $vals[':sid'] = $studentId; }
            if (!empty($password)) { $sets .= ', password_hash = :hash'; $vals[':hash'] = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]); }
            $pdo->prepare("UPDATE users SET $sets WHERE user_id = :id")->execute($vals);
            logActivity('user_updated', "Admin updated user: {$fullName} (ID: {$editId}).");
            setFlash('success', "User {$fullName} updated successfully.");
        }
        header('Location: ' . APP_URL . '/admin/users.php'); exit;
    }
}

$t = $target ?? [];
$pageTitle = $isAdd ? 'Add User' : 'Edit User — ' . ($t['full_name'] ?? '');
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper" style="max-width:800px;">

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= APP_URL ?>/admin/users.php">Users</a></li>
      <li class="breadcrumb-item active"><?= $isAdd ? 'Add User' : 'Edit User' ?></li>
    </ol>
  </nav>

  <div class="page-header">
    <h1 class="page-title">
      <i class="bi bi-person-<?= $isAdd ? 'plus' : 'gear' ?> me-2"></i>
      <?= $isAdd ? 'Add New User' : 'Edit User' ?>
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
            <label class="form-label">Full Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="full_name"
                   value="<?= e($_POST['full_name'] ?? $t['full_name'] ?? '') ?>"
                   required minlength="3">
            <div class="invalid-feedback">Required, min 3 chars.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" class="form-control" name="email"
                   value="<?= e($_POST['email'] ?? $t['email'] ?? '') ?>" required>
            <div class="invalid-feedback">Valid email required.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Phone</label>
            <input type="tel" class="form-control" name="phone"
                   value="<?= e($_POST['phone'] ?? $t['phone'] ?? '') ?>">
          </div>
          <div class="col-md-6" id="studentIdField">
            <label class="form-label">Student ID (Matric)</label>
            <input type="text" class="form-control" name="student_id"
                   value="<?= e($_POST['student_id'] ?? $t['student_id'] ?? '') ?>"
                   placeholder="10 digits — for students only">
          </div>
          <div class="col-md-4">
            <label class="form-label">Role <span class="text-danger">*</span></label>
            <select class="form-select" name="role" id="roleSelect" required>
              <option value="">— Select —</option>
              <?php foreach (['student','staff','admin'] as $r): ?>
                <option value="<?= $r ?>"
                  <?= ($_POST['role'] ?? $t['role'] ?? '') === $r ? 'selected' : '' ?>>
                  <?= ucfirst($r) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Role is required.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Status <span class="text-danger">*</span></label>
            <select class="form-select" name="status" required>
              <?php foreach (['active','inactive','suspended'] as $s): ?>
                <option value="<?= $s ?>"
                  <?= ($_POST['status'] ?? $t['status'] ?? 'active') === $s ? 'selected' : '' ?>>
                  <?= ucfirst($s) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">
              <?= $isAdd ? 'Password' : 'New Password (leave blank to keep)' ?>
              <?= $isAdd ? '<span class="text-danger">*</span>' : '' ?>
            </label>
            <div class="input-group">
              <input type="password" class="form-control" name="password" id="pwdInput"
                     placeholder="Min <?= PASSWORD_MIN_LENGTH ?> chars"
                     <?= $isAdd ? 'required' : '' ?>>
              <button class="btn btn-outline-secondary" type="button"
                      onclick="this.previousElementSibling.type = this.previousElementSibling.type === 'password' ? 'text' : 'password'; this.querySelector('i').className = this.previousElementSibling.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="col-12 pt-2">
            <button type="submit" class="btn btn-primary me-2">
              <i class="bi bi-check2 me-2"></i><?= $isAdd ? 'Create User' : 'Save Changes' ?>
            </button>
            <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </div>
      </form>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
function toggleStudentId() {
  const sel = document.getElementById('roleSelect').value;
  document.getElementById('studentIdField').style.display = sel === 'student' ? '' : 'none';
}
document.getElementById('roleSelect')?.addEventListener('change', toggleStudentId);
toggleStudentId();

document.querySelectorAll('form.needs-validation').forEach(f => {
  f.addEventListener('submit', e => { if (!f.checkValidity()) { e.preventDefault(); e.stopPropagation(); } f.classList.add('was-validated'); });
});
</script>
