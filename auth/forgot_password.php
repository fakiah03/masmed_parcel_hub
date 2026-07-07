<?php
/**
 * MASMED Parcel Hub System
 * auth/forgot_password.php — Password reset via token
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) { header('Location: ' . APP_URL . '/index.php'); exit; }

$step    = $_GET['step'] ?? 'request'; // 'request' | 'reset'
$token   = $_GET['token'] ?? '';
$errors  = [];
$success = '';

// ── Step 2: Reset password with token ───────────────────────
if ($step === 'reset' && !empty($token)) {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM password_resets WHERE token = :t AND used = 0 AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([':t' => $token]);
    $resetRow = $stmt->fetch();

    if (!$resetRow) {
        $errors[] = 'This reset link is invalid or has expired. Please request a new one.';
        $step = 'request';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
        if (!validateCsrf()) { $errors[] = 'Security error. Please try again.'; }
        else {
            $newPwd = $_POST['new_password']     ?? '';
            $conPwd = $_POST['confirm_password'] ?? '';

            if (strlen($newPwd) < PASSWORD_MIN_LENGTH)
                $errors[] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
            if ($newPwd !== $conPwd)
                $errors[] = 'Passwords do not match.';

            if (empty($errors)) {
                $hash = password_hash($newPwd, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                $pdo->prepare('UPDATE users SET password_hash = :h WHERE email = :e')
                    ->execute([':h' => $hash, ':e' => $resetRow['email']]);
                $pdo->prepare('UPDATE password_resets SET used = 1 WHERE token = :t')
                    ->execute([':t' => $token]);
                logActivity('password_reset', "Password reset completed for email: {$resetRow['email']}.");
                setFlash('success', 'Password changed successfully! Please log in with your new password.');
                header('Location: ' . APP_URL . '/auth/login.php');
                exit;
            }
        }
    }
}

// ── Step 1: Request reset link ───────────────────────────────
if ($step === 'request' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    if (!validateCsrf()) { $errors[] = 'Security error. Please try again.'; }
    else {
        $email = trim($_POST['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            $pdo  = getDB();
            $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :e AND status = "active" LIMIT 1');
            $stmt->execute([':e' => $email]);
            // Always show success (don't reveal if email exists)
            if ($stmt->fetch()) {
                $resetToken = bin2hex(random_bytes(32));
                $expires    = date('Y-m-d H:i:s', time() + 3600); // 1 hour
                $ins = $pdo->prepare(
                    'INSERT INTO password_resets (email, token, expires_at) VALUES (:e, :t, :exp)'
                );
                $ins->execute([':e' => $email, ':t' => $resetToken, ':exp' => $expires]);
                $resetLink = APP_URL . '/auth/forgot_password.php?step=reset&token=' . $resetToken;
                logActivity('password_reset_requested', "Password reset requested for: {$email}.");
                // In production, send email. Here we show the link for XAMPP demo:
                $success = 'Reset link generated. For demo: <a href="' . $resetLink . '">Click here to reset password</a>';
            } else {
                $success = 'If that email is registered, a reset link has been sent.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password | <?= APP_NAME ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card animate-slide-up">
    <div class="auth-logo">
      <div class="auth-logo-icon">🔑</div>
      <h1><?= $step === 'reset' ? 'Set New Password' : 'Forgot Password' ?></h1>
      <p><?= $step === 'reset' ? 'Enter your new password below' : 'Enter your email to receive a reset link' ?></p>
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-danger mb-3">
        <i class="bi bi-x-circle-fill me-2"></i>
        <?php foreach ($errors as $err): ?><?= e($err) ?><br><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert alert-success mb-3">
        <i class="bi bi-check-circle-fill me-2"></i>
        <?= $success /* Contains intentional HTML link for demo */ ?>
      </div>
    <?php endif; ?>

    <?php if ($step === 'reset' && !empty($token) && empty($errors)): ?>
    <!-- Reset Password Form -->
    <form method="POST" class="needs-validation" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
      <div class="mb-3">
        <label class="form-label">New Password</label>
        <div class="input-group">
          <input type="password" class="form-control" name="new_password"
                 placeholder="Min <?= PASSWORD_MIN_LENGTH ?> characters"
                 minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
          <button class="btn btn-outline-secondary" type="button"
                  onclick="togglePwd('new_password', this)"><i class="bi bi-eye"></i></button>
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label">Confirm New Password</label>
        <div class="input-group">
          <input type="password" class="form-control" name="confirm_password"
                 placeholder="Re-enter new password" required>
          <button class="btn btn-outline-secondary" type="button"
                  onclick="togglePwd('confirm_password', this)"><i class="bi bi-eye"></i></button>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100 btn-lg">
        <i class="bi bi-check2-circle me-2"></i>Change Password
      </button>
    </form>

    <?php else: ?>
    <!-- Request Reset Form -->
    <form method="POST" class="needs-validation" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
      <div class="mb-4">
        <label class="form-label" for="email">
          <i class="bi bi-envelope me-1"></i>Email Address
        </label>
        <input type="email" class="form-control" id="email" name="email"
               placeholder="Enter your registered email"
               value="<?= e($_POST['email'] ?? '') ?>"
               required>
        <div class="invalid-feedback">Please enter a valid email.</div>
      </div>
      <button type="submit" class="btn btn-primary w-100 btn-lg">
        <i class="bi bi-send me-2"></i>Send Reset Link
      </button>
    </form>
    <?php endif; ?>

    <div class="auth-divider">Remember it?</div>
    <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-outline-primary w-100">
      <i class="bi bi-arrow-left me-2"></i>Back to Login
    </a>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePwd(id, btn) {
  const el = document.getElementById(id) || btn.closest('.input-group').querySelector('input');
  el.type  = el.type === 'password' ? 'text' : 'password';
  btn.querySelector('i').className = el.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
}
document.querySelectorAll('form.needs-validation').forEach(f => {
  f.addEventListener('submit', e => { if (!f.checkValidity()) { e.preventDefault(); e.stopPropagation(); } f.classList.add('was-validated'); });
});
</script>
</body>
</html>
