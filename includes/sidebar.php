<?php
/**
 * Admin Sidebar — Left sidebar for admin/staff pages.
 * Expects: $currentPage (string), $userRole ('admin'|'staff'), $user (array)
 */
$currentPage = $currentPage ?? '';
$userRole    = $userRole    ?? getUserRole();
$isStudent   = ($userRole === 'student');

$baseUrl = APP_URL . '/' . $userRole;
$panelTitle = match($userRole) {
    'admin' => 'Admin Panel',
    'staff' => 'Staff Panel',
    'student' => 'Student Panel',
    default => 'Control Panel'
};
?>

<!-- Sidebar Toggle Button (mobile) -->
<button id="sidebarToggle" class="btn btn-primary d-lg-none"
        style="position:fixed;top:1rem;left:1rem;z-index:1040;width:40px;height:40px;padding:0;border-radius:8px;">
  <i class="bi bi-list fs-5"></i>
</button>

<!-- Sidebar -->
<div id="sidebar" class="sidebar">

  <!-- Brand -->
  <div class="sidebar-header">
    <div class="sidebar-brand">
      <div class="sidebar-brand-icon">
        <img src="<?= APP_URL ?>/assets/img/logo.png" alt="Logo" style="width:24px; height:24px; object-fit:contain;">
      </div>
      <div>
        <div style="font-size:.95rem;"><?= APP_NAME ?></div>
        <div style="font-size:.68rem;font-weight:500;color:rgba(255,255,255,.55);letter-spacing:.3px;">
          <?= $panelTitle ?>
        </div>
      </div>
    </div>
  </div>

  <!-- User Info -->
  <div class="sidebar-user-info">
    <div class="d-flex align-items-center gap-2">
      <div class="sidebar-user-avatar">
        <?= strtoupper(substr($user['full_name'] ?? 'U', 0, 1)) ?>
      </div>
      <div style="overflow:hidden;">
        <div class="sidebar-user-name"><?= e($user['full_name'] ?? '') ?></div>
        <div class="sidebar-user-role"><?= e(ucfirst($userRole)) ?></div>
      </div>
    </div>
  </div>

  <!-- Navigation -->
  <nav class="sidebar-nav">

    <?php if ($userRole === 'admin'): ?>
    <!-- ADMIN MENU -->
    <div class="sidebar-section-label">Overview</div>
    <a class="sidebar-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/dashboard.php">
      <span class="sidebar-icon"><i class="bi bi-speedometer2"></i></span>Home
    </a>

    <div class="sidebar-section-label">Manage</div>
    <a class="sidebar-link <?= $currentPage === 'users' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/users.php">
      <span class="sidebar-icon"><i class="bi bi-people"></i></span>Users
    </a>
    <a class="sidebar-link <?= $currentPage === 'parcels' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/parcels.php">
      <span class="sidebar-icon"><i class="bi bi-box-seam"></i></span>Parcels
    </a>
    <a class="sidebar-link <?= $currentPage === 'lockers' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/lockers.php">
      <span class="sidebar-icon"><i class="bi bi-grid-3x3-gap"></i></span>Locker Slots
    </a>
    <a class="sidebar-link <?= $currentPage === 'payments' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/payments.php">
      <span class="sidebar-icon"><i class="bi bi-cash-stack"></i></span>Payments
    </a>
    <a class="sidebar-link <?= $currentPage === 'financial_report' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/financial_report.php">
      <span class="sidebar-icon"><i class="bi bi-wallet2"></i></span>Financial Report
    </a>

    <div class="sidebar-section-label">System</div>
    <a class="sidebar-link <?= $currentPage === 'notifications' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/notifications.php">
      <span class="sidebar-icon"><i class="bi bi-bell"></i></span>Notifications
      <?php if ($unreadCount > 0): ?>
        <span class="badge-count"><?= $unreadCount ?></span>
      <?php endif; ?>
    </a>
    <a class="sidebar-link <?= $currentPage === 'settings' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/admin/settings.php">
      <span class="sidebar-icon"><i class="bi bi-gear"></i></span>Settings
    </a>

    <?php elseif ($userRole === 'staff'): ?>
    <!-- STAFF MENU -->
    <div class="sidebar-section-label">Overview</div>
    <a class="sidebar-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/staff/dashboard.php">
      <span class="sidebar-icon"><i class="bi bi-speedometer2"></i></span>Home
    </a>

    <div class="sidebar-section-label">Parcel Operations</div>
    <a class="sidebar-link <?= $currentPage === 'parcel_register' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/staff/parcel_register.php">
      <span class="sidebar-icon"><i class="bi bi-plus-circle"></i></span>Register Parcel
    </a>
    <a class="sidebar-link <?= $currentPage === 'parcel_search' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/staff/parcel_search.php">
      <span class="sidebar-icon"><i class="bi bi-search"></i></span>Search Parcel
    </a>
    <a class="sidebar-link <?= $currentPage === 'scan_qr' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/staff/scan_qr.php">
      <span class="sidebar-icon"><i class="bi bi-qr-code-scan"></i></span>Scan QR / Collect
    </a>

    <div class="sidebar-section-label">Other</div>
    <a class="sidebar-link <?= $currentPage === 'notifications' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/staff/notifications.php">
      <span class="sidebar-icon"><i class="bi bi-bell"></i></span>Notifications
      <?php if ($unreadCount > 0): ?>
        <span class="badge-count"><?= $unreadCount ?></span>
      <?php endif; ?>
    </a>

    <?php elseif ($userRole === 'student'): ?>
    <!-- STUDENT MENU -->
    <div class="sidebar-section-label">Overview</div>
    <a class="sidebar-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/student/dashboard.php">
      <span class="sidebar-icon"><i class="bi bi-speedometer2"></i></span>Home
    </a>

    <div class="sidebar-section-label">My Parcels</div>
    <a class="sidebar-link <?= $currentPage === 'parcels' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/student/parcels.php">
      <span class="sidebar-icon"><i class="bi bi-box-seam"></i></span>Active Parcels
    </a>
    <a class="sidebar-link <?= $currentPage === 'history' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/student/history.php">
      <span class="sidebar-icon"><i class="bi bi-clock-history"></i></span>History
    </a>
    <a class="sidebar-link <?= $currentPage === 'payments' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/student/payments.php">
      <span class="sidebar-icon"><i class="bi bi-credit-card"></i></span>Payments
    </a>

    <div class="sidebar-section-label">Account</div>
    <a class="sidebar-link <?= $currentPage === 'notifications' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/student/notifications.php">
      <span class="sidebar-icon"><i class="bi bi-bell"></i></span>Notifications
      <?php if ($unreadCount > 0): ?>
        <span class="badge-count"><?= $unreadCount ?></span>
      <?php endif; ?>
    </a>
    <a class="sidebar-link <?= $currentPage === 'profile' ? 'active' : '' ?>"
       href="<?= APP_URL ?>/student/profile.php">
      <span class="sidebar-icon"><i class="bi bi-person"></i></span>My Profile
    </a>
    <?php endif; ?>

    <!-- Logout -->
    <div class="sidebar-divider"></div>
    <a href="<?= APP_URL ?>/auth/logout.php?token=<?= e($_SESSION['csrf_token'] ?? '') ?>" class="sidebar-logout">
      <span class="sidebar-icon"><i class="bi bi-box-arrow-right"></i></span>Logout
    </a>

  </nav>

</div>
