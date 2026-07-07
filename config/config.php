<?php
/**
 * MASMED Parcel Hub System
 * Application Constants & Global Configuration
 */

// ── App Info ─────────────────────────────────────────────────
define('APP_NAME',    'MASMED Parcel Hub');
define('APP_VERSION', '1.0.0');
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('APP_URL', $protocol . $host . '/masmed_parcel_hub');

// ── Paths ────────────────────────────────────────────────────
define('BASE_PATH',    dirname(__DIR__));
define('UPLOAD_PATH',  BASE_PATH . '/uploads');
define('LIB_PATH',     BASE_PATH . '/lib');
define('QR_PATH',      UPLOAD_PATH . '/qrcodes');
define('PROFILE_PATH', UPLOAD_PATH . '/profile_pictures');

// ── Session ──────────────────────────────────────────────────
define('SESSION_TIMEOUT',    1800);   // 30 minutes inactivity
define('SESSION_NAME',       'MASMED_SESSION');

// ── Business Rules ───────────────────────────────────────────
define('FREE_DAYS',          7);      // Days before late fee kicks in
define('BASE_FEE',           1.50);   // RM — base collection fee
define('LATE_FEE_PER_DAY',   1.00);   // RM per overdue day
define('QR_REFRESH_SECONDS', 60);     // QR token refresh interval

// ── Password Policy ──────────────────────────────────────────
define('PASSWORD_MIN_LENGTH', 8);
define('BCRYPT_COST',         12);

// ── File Uploads ─────────────────────────────────────────────
define('MAX_UPLOAD_SIZE',     2 * 1024 * 1024); // 2 MB
define('ALLOWED_IMG_TYPES',   ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

// ── Pagination ───────────────────────────────────────────────
define('ITEMS_PER_PAGE', 15);

// ── Environment ──────────────────────────────────────────────
define('APP_DEBUG', true);   // Set false in production

// ── Error Reporting ──────────────────────────────────────────
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// ── Timezone ─────────────────────────────────────────────────
date_default_timezone_set('Asia/Kuala_Lumpur');
