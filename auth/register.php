<?php
/**
 * MASMED Parcel Hub System
 * auth/register.php — Student self-registration
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) { header('Location: ' . APP_URL . '/index.php'); exit; }

$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security token mismatch. Please try again.';
    } else {
        $studentId  = trim($_POST['student_id']  ?? '');
        $fullName   = trim($_POST['full_name']   ?? '');
        $email      = trim($_POST['email']       ?? '');
        $phone      = trim($_POST['phone']       ?? '');
        $password   = $_POST['password']         ?? '';
        $confirmPwd = $_POST['confirm_password'] ?? '';

        // Validation
        if (empty($studentId))                           $errors[] = 'Student ID is required.';
        elseif (!preg_match('/^\d{10}$/', $studentId))   $errors[] = 'Student ID must be exactly 10 digits.';

        if (empty($fullName))                            $errors[] = 'Full name is required.';
        elseif (strlen($fullName) < 3)                   $errors[] = 'Full name must be at least 3 characters.';

        if (empty($email))                               $errors[] = 'Email is required.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';

        if (strlen($password) < PASSWORD_MIN_LENGTH)     $errors[] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
        if ($password !== $confirmPwd)                   $errors[] = 'Passwords do not match.';

        if (!preg_match('/^[0-9+\-\s()]{8,20}$/', $phone) && !empty($phone)) {
            $errors[] = 'Invalid phone number format.';
        }

        if (empty($errors)) {
            $pdo = getDB();

            // Check uniqueness
            $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :e OR student_id = :s');
            $chk->execute([':e' => $email, ':s' => $studentId]);
            if ($chk->fetchColumn() > 0) {
                $errors[] = 'An account with this email or Student ID already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                $ins  = $pdo->prepare(
                    'INSERT INTO users (student_id, full_name, email, phone, password_hash, role, status)
                     VALUES (:sid, :name, :email, :phone, :hash, "student", "active")'
                );
                $ins->execute([
                    ':sid'   => $studentId,
                    ':name'  => $fullName,
                    ':email' => $email,
                    ':phone' => $phone,
                    ':hash'  => $hash,
                ]);
                $newId = (int)$pdo->lastInsertId();

                // Welcome notification
                sendNotification($newId,
                    'Welcome to ' . APP_NAME . '!',
                    "Hello {$fullName}! Your account has been created successfully. You'll be notified whenever a parcel arrives for you.",
                    'announcement'
                );

                logActivity('register', "New student registered: {$fullName} ({$studentId}).", $newId);

                setFlash('success', 'Account created successfully! You can now log in.');
                header('Location: ' . APP_URL . '/auth/login.php');
                exit;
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
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <title>Register | <?= APP_NAME ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card animate-slide-up" style="max-width:520px;">

    <div class="auth-logo">
      <img src="<?= APP_URL ?>/assets/img/logo.png" alt="ParcelHub Logo" style="max-width:160px; height:auto; margin-bottom:1rem;">
      <h1>Create Account</h1>
      <p>Register as a student to track your parcels</p>
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-danger mb-3">
        <i class="bi bi-x-circle-fill me-2"></i>
        <ul class="mb-0 ps-2">
          <?php foreach ($errors as $e): ?>
            <li><?= e($e) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="POST" class="needs-validation" novalidate id="registerForm">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="student_id">
            <i class="bi bi-person-badge me-1"></i>Student ID (Matric Number)
          </label>
          <input type="text" class="form-control" id="student_id" name="student_id"
                 placeholder="e.g. 2021234567" maxlength="10"
                 value="<?= e($_POST['student_id'] ?? '') ?>"
                 pattern="\d{10}" required>
          <div class="invalid-feedback">Student ID must be exactly 10 digits.</div>
        </div>

        <div class="col-12">
          <label class="form-label" for="full_name">
            <i class="bi bi-person me-1"></i>Full Name
          </label>
          <input type="text" class="form-control" id="full_name" name="full_name"
                 placeholder="As per IC / Student Card"
                 value="<?= e($_POST['full_name'] ?? '') ?>"
                 minlength="3" required>
          <div class="invalid-feedback">Please enter your full name.</div>
        </div>

        <div class="col-12">
          <label class="form-label" for="email">
            <i class="bi bi-envelope me-1"></i>Email Address
          </label>
          <input type="email" class="form-control" id="email" name="email"
                 placeholder="yourid@student.masmed.edu.my"
                 value="<?= e($_POST['email'] ?? '') ?>"
                 required>
          <div class="invalid-feedback">Please enter a valid email.</div>
        </div>

        <div class="col-12">
          <label class="form-label" for="phone">
            <i class="bi bi-telephone me-1"></i>Phone Number
          </label>
          <input type="tel" class="form-control" id="phone" name="phone"
                 placeholder="e.g. 0123456789"
                 value="<?= e($_POST['phone'] ?? '') ?>">
        </div>

        <div class="col-sm-6">
          <label class="form-label" for="password">
            <i class="bi bi-lock me-1"></i>Password
          </label>
          <div class="input-group">
            <input type="password" class="form-control" id="password" name="password"
                   placeholder="Min 8 characters"
                   minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
            <button class="btn btn-outline-secondary" type="button"
                    onclick="togglePasswordVisibility('password', this)">
              <i class="bi bi-eye"></i>
            </button>
          </div>
          <div class="invalid-feedback">Minimum 8 characters.</div>
        </div>

        <div class="col-sm-6">
          <label class="form-label" for="confirm_password">
            <i class="bi bi-lock-fill me-1"></i>Confirm Password
          </label>
          <div class="input-group">
            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                   placeholder="Re-enter password" required>
            <button class="btn btn-outline-secondary" type="button"
                    onclick="togglePasswordVisibility('confirm_password', this)">
              <i class="bi bi-eye"></i>
            </button>
          </div>
          <div class="invalid-feedback">Please confirm your password.</div>
        </div>

        <!-- Password Strength Indicator -->
        <div class="col-12">
          <div id="passwordStrength" style="height:4px;border-radius:2px;background:var(--border);overflow:hidden;">
            <div id="strengthBar" style="height:100%;width:0;transition:all .3s;border-radius:2px;"></div>
          </div>
          <div id="strengthText" class="mt-1" style="font-size:.73rem;font-weight:600;color:var(--text-muted);"></div>
        </div>

        <div class="col-12">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="agreeTerms" required>
            <label class="form-check-label small fw-600" for="agreeTerms">
              I agree to the Terms & Conditions of MASMED Parcel Hub
            </label>
            <div class="invalid-feedback">You must agree before registering.</div>
          </div>
        </div>

        <div class="col-12">
          <button type="submit" class="btn btn-primary w-100 btn-lg" id="registerBtn">
            <i class="bi bi-person-check me-2"></i>Create Account
          </button>
        </div>
      </div>
    </form>

    <div class="auth-divider">Already have an account?</div>
    <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-outline-primary w-100">
      <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
    </a>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePasswordVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  const icon  = btn.querySelector('i');
  input.type  = (input.type === 'password') ? 'text' : 'password';
  icon.className = (input.type === 'text') ? 'bi bi-eye-slash' : 'bi bi-eye';
}

// Password strength meter
document.getElementById('password')?.addEventListener('input', function() {
  const val = this.value;
  let score = 0;
  if (val.length >= 8) score++;
  if (/[A-Z]/.test(val)) score++;
  if (/[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;

  const bar  = document.getElementById('strengthBar');
  const text = document.getElementById('strengthText');
  const levels = [
    { w: '0%',   c: '',        t: '' },
    { w: '25%',  c: '#E74C3C', t: 'Weak' },
    { w: '50%',  c: '#F39C12', t: 'Fair' },
    { w: '75%',  c: '#3498DB', t: 'Good' },
    { w: '100%', c: '#27AE60', t: 'Strong' },
  ];
  bar.style.width      = levels[score].w;
  bar.style.background = levels[score].c;
  text.textContent     = levels[score].t;
  text.style.color     = levels[score].c;
});

// Confirm password match
document.getElementById('registerForm')?.addEventListener('submit', function(e) {
  const pwd  = document.getElementById('password').value;
  const cpwd = document.getElementById('confirm_password').value;
  if (pwd !== cpwd) {
    e.preventDefault();
    document.getElementById('confirm_password').setCustomValidity('Passwords do not match.');
    this.classList.add('was-validated');
  } else {
    document.getElementById('confirm_password').setCustomValidity('');
  }
  if (!this.checkValidity()) {
    e.stopPropagation();
    this.classList.add('was-validated');
    return;
  }
  const btn = document.getElementById('registerBtn');
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creating account...';
  btn.disabled = true;
});
</script>
</body>
</html>
