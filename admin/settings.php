<?php
/**
 * MASMED Parcel Hub System
 * admin/settings.php — System configuration settings
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'settings';
$userRole    = 'admin';
$pdo         = getDB();

$errors  = [];
$success = '';

// Load current settings from DB
$settings = [];
$sStmt    = $pdo->query("SELECT setting_key, setting_value FROM settings");
while ($row = $sStmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// ── Handle Save ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $allowedKeys = ['app_name','free_days','late_fee_per_day','base_fee','contact_email','contact_phone','smtp_host','smtp_user'];
    
    foreach ($allowedKeys as $key) {
        if (isset($_POST[$key])) {
            $val = trim($_POST[$key]);
            $chk = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE setting_key = :k');
            $chk->execute([':k' => $key]);
            if ($chk->fetchColumn() > 0) {
                $pdo->prepare('UPDATE settings SET setting_value = :v WHERE setting_key = :k')
                    ->execute([':v' => $val, ':k' => $key]);
            } else {
                $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)')
                    ->execute([':k' => $key, ':v' => $val]);
            }
            $settings[$key] = $val;
        }
    }

    logActivity('settings_updated', "Admin {$user['full_name']} updated system settings.");
    $success = 'Settings saved successfully. Some changes may require a server restart to take full effect.';
}

$pageTitle = 'System Settings';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper" style="max-width:800px;">

  <div class="page-header">
    <h1 class="page-title"><i class="bi bi-gear me-2"></i>System Settings</h1>
    <p class="page-subtitle">Configure system parameters and contact information</p>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger"><?php foreach ($errors as $e) echo e($e) . '<br>'; ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success alert-auto-dismiss"><i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?></div>
  <?php endif; ?>

  <form method="POST" class="needs-validation" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">

    <!-- General Settings -->
    <div class="card-masmed mb-4">
      <div class="card-header"><i class="bi bi-info-circle me-2"></i>General Settings</div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">System Name</label>
            <input type="text" class="form-control" name="app_name"
                   value="<?= e($settings['app_name'] ?? APP_NAME) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Contact Email</label>
            <input type="email" class="form-control" name="contact_email"
                   value="<?= e($settings['contact_email'] ?? '') ?>"
                   placeholder="hub@example.edu.my">
          </div>
          <div class="col-md-6">
            <label class="form-label">Contact Phone</label>
            <input type="tel" class="form-control" name="contact_phone"
                   value="<?= e($settings['contact_phone'] ?? '') ?>"
                   placeholder="+60-3-xxxx-xxxx">
          </div>
        </div>
      </div>
    </div>

    <!-- Fee Settings -->
    <div class="card-masmed mb-4">
      <div class="card-header"><i class="bi bi-cash-coin me-2"></i>Fee Configuration</div>
      <div class="card-body">
        <div class="alert alert-info mb-3">
          <i class="bi bi-info-circle me-2"></i>
          Current: <strong><?= FREE_DAYS ?></strong> free days → Base fee: <strong>RM<?= BASE_FEE ?></strong> → Late: <strong>RM<?= LATE_FEE_PER_DAY ?>/day</strong>
        </div>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Free Storage Days</label>
            <div class="input-group">
              <input type="number" class="form-control" name="free_days"
                     value="<?= e($settings['free_days'] ?? FREE_DAYS) ?>"
                     min="1" max="30">
              <span class="input-group-text">days</span>
            </div>
            <div class="form-text">Days before late fees start</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Base Collection Fee</label>
            <div class="input-group">
              <span class="input-group-text">RM</span>
              <input type="number" class="form-control" name="base_fee"
                     value="<?= e($settings['base_fee'] ?? BASE_FEE) ?>"
                     step="0.50" min="0">
            </div>
            <div class="form-text">Charged at collection</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Late Fee Per Day</label>
            <div class="input-group">
              <span class="input-group-text">RM</span>
              <input type="number" class="form-control" name="late_fee_per_day"
                     value="<?= e($settings['late_fee_per_day'] ?? LATE_FEE_PER_DAY) ?>"
                     step="0.50" min="0">
            </div>
            <div class="form-text">Per overdue day</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Email Settings -->
    <div class="card-masmed mb-4">
      <div class="card-header"><i class="bi bi-envelope me-2"></i>Email / SMTP (Optional)</div>
      <div class="card-body">
        <div class="alert alert-warning mb-3">
          <i class="bi bi-exclamation-triangle me-2"></i>
          Leave blank to disable email notifications (demo uses in-app notifications only).
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">SMTP Host</label>
            <input type="text" class="form-control" name="smtp_host"
                   value="<?= e($settings['smtp_host'] ?? '') ?>"
                   placeholder="smtp.gmail.com">
          </div>
          <div class="col-md-6">
            <label class="form-label">SMTP Username</label>
            <input type="text" class="form-control" name="smtp_user"
                   value="<?= e($settings['smtp_user'] ?? '') ?>"
                   placeholder="user@gmail.com">
          </div>
        </div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary btn-lg">
      <i class="bi bi-check2 me-2"></i>Save All Settings
    </button>
  </form>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
