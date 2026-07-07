<?php
/**
 * Student Navbar — Top navigation bar for student pages.
 * Expects: $currentPage (string), $unreadCount (int), $user (array)
 */
$currentPage = $currentPage ?? '';
?>
<nav class="navbar navbar-masmed navbar-expand-lg">
  <div class="container-fluid">
    <!-- Brand -->
    <a class="navbar-brand" href="<?= APP_URL ?>/student/dashboard.php">
      <div class="brand-icon">📦</div>
      <span><?= APP_NAME ?></span>
    </a>

    <!-- Mobile Toggle -->
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#studentNav">
      <i class="bi bi-list text-white fs-5"></i>
    </button>

    <div class="collapse navbar-collapse" id="studentNav">
      <ul class="navbar-nav me-auto ms-3 gap-1">
        <li class="nav-item">
          <a class="nav-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/student/dashboard.php">
            <i class="bi bi-speedometer2 me-1"></i>Dashboard
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $currentPage === 'parcels' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/student/parcels.php">
            <i class="bi bi-box-seam me-1"></i>My Parcels
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $currentPage === 'history' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/student/history.php">
            <i class="bi bi-clock-history me-1"></i>History
          </a>
        </li>
      </ul>

      <ul class="navbar-nav ms-auto align-items-center gap-1">
        <!-- Notification Bell -->
        <li class="nav-item">
          <a class="nav-link position-relative px-2"
             href="<?= APP_URL ?>/student/notifications.php"
             data-bs-toggle="tooltip" title="Notifications">
            <i class="bi bi-bell fs-5"></i>
            <?php if ($unreadCount > 0): ?>
              <span id="notifBadge" class="notif-badge"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
            <?php else: ?>
              <span id="notifBadge" class="notif-badge" style="display:none;">0</span>
            <?php endif; ?>
          </a>
        </li>

        <!-- Profile Dropdown -->
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#"
             data-bs-toggle="dropdown">
            <div style="width:30px;height:30px;background:rgba(255,255,255,.2);border-radius:50%;
                        display:flex;align-items:center;justify-content:center;
                        font-size:.75rem;font-weight:800;color:#fff;flex-shrink:0;">
              <?= strtoupper(substr($user['full_name'] ?? 'U', 0, 1)) ?>
            </div>
            <span class="d-none d-md-inline" style="font-size:.82rem;max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
              <?= e($user['full_name'] ?? 'Student') ?>
            </span>
          </a>
          <ul class="dropdown-menu dropdown-menu-end">
            <li>
              <div class="px-3 py-2 border-bottom">
                <div class="fw-700 small"><?= e($user['full_name'] ?? '') ?></div>
                <div class="text-muted" style="font-size:.75rem;"><?= e($user['email'] ?? '') ?></div>
              </div>
            </li>
            <li>
              <a class="dropdown-item" href="<?= APP_URL ?>/student/profile.php">
                <i class="bi bi-person me-2 text-green"></i>My Profile
              </a>
            </li>
            <li>
              <a class="dropdown-item" href="<?= APP_URL ?>/student/notifications.php">
                <i class="bi bi-bell me-2 text-green"></i>Notifications
                <?php if ($unreadCount > 0): ?>
                  <span class="badge bg-danger ms-1"><?= $unreadCount ?></span>
                <?php endif; ?>
              </a>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item text-danger" href="<?= APP_URL ?>/auth/logout.php">
                <i class="bi bi-box-arrow-right me-2"></i>Logout
              </a>
            </li>
          </ul>
        </li>
      </ul>
    </div>
  </div>
</nav>
