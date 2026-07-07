<?php
/**
 * MASMED Parcel Hub System
 * auth/login.php — Secure login page for all user roles
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: ' . APP_URL . '/index.php');
    exit;
}

$error   = '';
$success = getFlash('success') ?? '';

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Please enter both email and password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email format.';
        } else {
            $pdo  = getDB();
            $stmt = $pdo->prepare(
                'SELECT user_id, full_name, email, password_hash, role, status, student_id
                 FROM users WHERE email = :email LIMIT 1'
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $error = 'Invalid email or password.';
                logActivity('login_failed', "Failed login attempt for email: {$email}");
            } elseif ($user['status'] !== 'active') {
                $error = 'Your account is ' . $user['status'] . '. Please contact the administrator.';
            } else {
                // Successful login
                loginUser($user);

                // Update last_login
                $upd = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = :id');
                $upd->execute([':id' => $user['user_id']]);

                logActivity('login', "User {$user['full_name']} ({$user['role']}) logged in successfully.");

                // Redirect based on role
                $redirect = match($user['role']) {
                    'admin' => APP_URL . '/admin/dashboard.php',
                    'staff' => APP_URL . '/staff/dashboard.php',
                    default => APP_URL . '/student/dashboard.php',
                };
                header('Location: ' . $redirect);
                exit;
            }
        }
    }
}

$pageTitle = 'Login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <title>Login | <?= APP_NAME ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card animate-slide-up">

    <!-- Logo -->
    <div class="auth-logo">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="ParcelHub Logo" style="max-width:200px; height:auto; margin-bottom:1rem;">
    </div>

    <!-- Flash Messages -->
    <?php if ($error): ?>
      <div class="alert alert-danger alert-auto-dismiss mb-3">
        <i class="bi bi-x-circle-fill"></i>
        <?= e($error) ?>
      </div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert alert-success alert-auto-dismiss mb-3">
        <i class="bi bi-check-circle-fill"></i>
        <?= e($success) ?>
      </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['timeout_message'])): ?>
      <div class="alert alert-warning alert-auto-dismiss mb-3">
        <i class="bi bi-clock"></i>
        <?= e($_SESSION['timeout_message']) ?>
      </div>
      <?php unset($_SESSION['timeout_message']); ?>
    <?php endif; ?>

    <!-- Login Form -->
    <form method="POST" action="" class="needs-validation" novalidate id="loginForm">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">

      <div class="mb-3">
        <label class="form-label" for="email">
          <i class="bi bi-envelope me-1"></i>Email Address
        </label>
        <input type="email" class="form-control" id="email" name="email"
               placeholder="yourname@masmed.edu.my"
               value="<?= e($_POST['email'] ?? '') ?>"
               required autocomplete="email">
        <div class="invalid-feedback">Please enter a valid email address.</div>
      </div>

      <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <label class="form-label mb-0" for="password">
            <i class="bi bi-lock me-1"></i>Password
          </label>
          <a href="<?= APP_URL ?>/auth/forgot_password.php" class="small fw-600" style="color:var(--forest-green);">
            Forgot password?
          </a>
        </div>
        <div class="input-group">
          <input type="password" class="form-control" id="password" name="password"
                 placeholder="Enter your password" required autocomplete="current-password">
          <button class="btn btn-outline-secondary" type="button" id="togglePwd"
                  onclick="togglePasswordVisibility('password', this)">
            <i class="bi bi-eye"></i>
          </button>
        </div>
        <div class="invalid-feedback">Password is required.</div>
      </div>

      <button type="submit" class="btn btn-primary w-100 btn-lg" id="loginBtn">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </button>
    </form>

    <div class="auth-divider">New student?</div>

    <a href="<?= APP_URL ?>/auth/register.php" class="btn btn-outline-primary w-100">
      <i class="bi bi-person-plus me-2"></i>Create Account
    </a>

    <p class="text-center mt-3 mb-0" style="font-size:.75rem;color:var(--text-muted);">
      <i class="bi bi-shield-lock me-1"></i>
      Secure login — your data is protected.
    </p>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script>
function togglePasswordVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  const icon  = btn.querySelector('i');
  if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'bi bi-eye-slash';
  } else {
    input.type = 'password';
    icon.className = 'bi bi-eye';
  }
}

// Show spinner on submit
document.getElementById('loginForm')?.addEventListener('submit', function() {
  const btn = document.getElementById('loginBtn');
  if (this.checkValidity()) {
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Signing in...';
    btn.disabled = true;
  }
});
</script>
</body>
</html>
