<?php
/**
 * MASMED Parcel Hub System  
 * admin/activity_log.php — Redirects to the merged admin dashboard
 */
require_once __DIR__ . '/../config/config.php';
header('Location: ' . APP_URL . '/admin/dashboard.php#activity-log');
exit;
