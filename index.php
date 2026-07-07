<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/session.php';

if (isLoggedIn()) {
    $role = getUserRole();
    switch ($role) {
        case 'admin':
            header('Location: ' . APP_URL . '/admin/dashboard.php');
            break;
        case 'staff':
            header('Location: ' . APP_URL . '/staff/dashboard.php');
            break;
        default:
            header('Location: ' . APP_URL . '/student/dashboard.php');
    }
} else {
    header('Location: ' . APP_URL . '/auth/login.php');
}
exit;
