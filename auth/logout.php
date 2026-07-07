<?php
/**
 * MASMED Parcel Hub System
 * auth/logout.php — Destroys session and redirects to login
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$token = $_GET['token'] ?? '';
if (isLoggedIn()) {
    if (hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        logActivity('logout', getUserName() . ' logged out.');
        logoutUser();
        setFlash('success', 'You have been logged out successfully.');
    } else {
        setFlash('error', 'Invalid logout token.');
    }
}
header('Location: ' . APP_URL . '/auth/login.php');
exit;
