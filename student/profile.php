<?php
/**
 * MASMED Parcel Hub System
 * student/profile.php — View and edit student profile
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'profile';
$errors      = [];
$success     = '';

$pdo = getDB();

// ── Handle Profile Update ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!validateCsrf()) { $errors[] = 'Security error.'; }
    else {
        $action = $_POST['action'];

        if ($action === 'update_profile') {
            $fullName = trim($_POST['full_name'] ?? '');
            $phone    = trim($_POST['phone']     ?? '');

            if (strlen($fullName) < 3) $errors[] = 'Full name must be at least 3 characters.';

            // Handle profile picture upload
            $picturePath = $user['profile_picture'];
            if (!empty($_FILES['profile_picture']['name'])) {
                $file    = $_FILES['profile_picture'];
                $allowed = ALLOWED_IMG_TYPES;
                $maxSize = MAX_UPLOAD_SIZE;

                if ($file['size'] > $maxSize) {
                    $errors[] = 'Image must be smaller than 2MB.';
                } elseif (!in_array($file['type'], $allowed)) {
                    $errors[] = 'Only JPG, PNG, GIF, or WebP images allowed.';
                } else {
                    $ext         = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $newFilename = 'profile_' . $userId . '_' . time() . '.' . $ext;
                    $dest        = PROFILE_PATH . '/' . $newFilename;
                    if (move_uploaded_file($file['tmp_name'], $dest)) {
                        // Delete old picture
                        if ($user['profile_picture'] && file_exists(PROFILE_PATH . '/' . $user['profile_picture'])) {
                            unlink(PROFILE_PATH . '/' . $user['profile_picture']);
                        }
                        $picturePath = $newFilename;
                    } else {
                        $errors[] = 'Failed to upload image.';
                    }
                }
            }

            if (empty($errors)) {
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name = :name, phone = :phone, profile_picture = :pic WHERE user_id = :id'
                );
                $stmt->execute([
                    ':name'  => $fullName,
                    ':phone' => $phone,
                    ':pic'   => $picturePath,
                    ':id'    => $userId,
                ]);
                // Update session name
                $_SESSION['user_name'] = $fullName;
                logActivity('profile_updated', "User {$fullName} updated their profile.");
                $success = 'Profile updated successfully!';
                $user    = getCurrentUser();
            }

        } elseif ($action === 'change_password') {
            $currentPwd = $_POST['current_password'] ?? '';
            $newPwd     = $_POST['new_password']     ?? '';
            $conPwd     = $_POST['confirm_password'] ?? '';

            if (!password_verify($currentPwd, $user['password_hash'] ?? '')) {
                // Re-fetch with hash
                $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = :id');
                $stmt->execute([':id' => $userId]);
                $hash = $stmt->fetchColumn();
                if (!password_verify($currentPwd, $hash)) $errors[] = 'Current password is incorrect.';
            }
            if (strlen($newPwd) < PASSWORD_MIN_LENGTH) $errors[] = 'New password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
            if ($newPwd !== $conPwd) $errors[] = 'New passwords do not match.';

            if (empty($errors)) {
                $hash = password_hash($newPwd, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                $pdo->prepare('UPDATE users SET password_hash = :h WHERE user_id = :id')
                    ->execute([':h' => $hash, ':id' => $userId]);
                logActivity('password_changed', "User {$user['full_name']} changed their password.");
                $success = 'Password changed successfully!';
            }
        }
    }
}

$pageTitle = 'My Profile';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">
<div class="container py-4" style="max-width:700px;">
  <div class="page-header">
    <h1 class="page-title"><i class="bi bi-person-circle me-2"></i>My Profile</h1>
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

  <!-- Profile Card -->
  <div class="card-masmed mb-4">
    <div class="card-header"><i class="bi bi-person me-2"></i>Personal Information</div>
    <div class="card-body">
      <div class="d-flex align-items-center gap-3 mb-4">
        <!-- Avatar -->
        <div style="width:80px;height:80px;border-radius:50%;overflow:hidden;background:var(--sage-green);
                    display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:800;
                    color:var(--dark-green);flex-shrink:0;border:3px solid var(--forest-green);">
          <?php if ($user['profile_picture'] && file_exists(PROFILE_PATH . '/' . $user['profile_picture'])): ?>
            <img src="<?= APP_URL ?>/uploads/profile_pictures/<?= e($user['profile_picture']) ?>"
                 alt="Profile" style="width:100%;height:100%;object-fit:cover;">
          <?php else: ?>
            <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
          <?php endif; ?>
        </div>
        <div>
          <h4 class="mb-0 fw-800"><?= e($user['full_name']) ?></h4>
          <div class="text-muted small"><?= e($user['email']) ?></div>
          <span class="badge-status badge-student mt-1">Student</span>
        </div>
      </div>

      <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="action" value="update_profile">

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Student ID (Matric)</label>
            <input type="text" class="form-control" value="<?= e($user['student_id']) ?>" disabled>
          </div>
          <div class="col-md-6">
            <label class="form-label">Email Address</label>
            <input type="email" class="form-control" value="<?= e($user['email']) ?>" disabled>
          </div>
          <div class="col-md-6">
            <label class="form-label">Full Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="full_name"
                   value="<?= e($user['full_name']) ?>" required minlength="3">
            <div class="invalid-feedback">Minimum 3 characters.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Phone Number</label>
            <input type="tel" class="form-control" name="phone"
                   value="<?= e($user['phone'] ?? '') ?>">
          </div>
          <div class="col-12">
            <label class="form-label">Profile Picture</label>
            <input type="file" class="form-control" name="profile_picture"
                   accept="image/jpeg,image/png,image/gif,image/webp">
            <div class="form-text">Max 2MB. JPG, PNG, GIF, or WebP.</div>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-check2 me-2"></i>Save Changes
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- Change Password -->
  <div class="card-masmed">
    <div class="card-header"><i class="bi bi-lock me-2"></i>Change Password</div>
    <div class="card-body">
      <form method="POST" class="needs-validation" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="action" value="change_password">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Current Password</label>
            <div class="input-group">
              <input type="password" class="form-control" name="current_password" required>
              <button class="btn btn-outline-secondary" type="button"
                      onclick="togglePasswordVisibility('current_password', this)">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">New Password</label>
            <div class="input-group">
              <input type="password" class="form-control" name="new_password"
                     id="newPwd" minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
              <button class="btn btn-outline-secondary" type="button"
                      onclick="togglePasswordVisibility('newPwd', this)">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Confirm New Password</label>
            <div class="input-group">
              <input type="password" class="form-control" name="confirm_password"
                     id="conPwd" required>
              <button class="btn btn-outline-secondary" type="button"
                      onclick="togglePasswordVisibility('conPwd', this)">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-danger">
              <i class="bi bi-lock me-2"></i>Change Password
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
function togglePasswordVisibility(id, btn) {
  const el = document.getElementById(id);
  el.type = el.type === 'password' ? 'text' : 'password';
  btn.querySelector('i').className = el.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
}
document.querySelectorAll('form.needs-validation').forEach(f => {
  f.addEventListener('submit', e => { if (!f.checkValidity()) { e.preventDefault(); e.stopPropagation(); } f.classList.add('was-validated'); });
});
</script>
