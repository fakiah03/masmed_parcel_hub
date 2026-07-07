<?php
/**
 * MASMED Parcel Hub System
 * Session Management & Role-Based Access Control
 */

require_once __DIR__ . '/config.php';

// Start session with secure settings
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,           // Browser session cookie
        'path'     => '/',
        'domain'   => '',
        'secure'   => false,       // Set true on HTTPS
        'httponly' => true,        // Prevent JS access
        'samesite' => 'Strict',
    ]);
    session_start();
}

// ── Session Regeneration (CSRF & Fixation protection) ────────
if (!isset($_SESSION['initiated'])) {
    session_regenerate_id(true);
    $_SESSION['initiated'] = true;
}

// ── Inactivity Timeout ───────────────────────────────────────
if (isset($_SESSION['last_activity'])) {
    if ((time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        session_start();
        session_regenerate_id(true);
        $_SESSION['timeout_message'] = 'Your session has expired due to inactivity. Please log in again.';
    }
}
$_SESSION['last_activity'] = time();

// ── CSRF Token ────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ════════════════════════════════════════════════════════════
// Auth Helper Functions
// ════════════════════════════════════════════════════════════

/**
 * Check if user is logged in.
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get the role of the currently logged-in user.
 */
function getUserRole(): ?string {
    return $_SESSION['user_role'] ?? null;
}

/**
 * Get the user_id of the currently logged-in user.
 */
function getUserId(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/**
 * Get the full name of the currently logged-in user.
 */
function getUserName(): ?string {
    return $_SESSION['user_name'] ?? null;
}

/**
 * Require any authenticated user. Redirect to login if not.
 */
function requireLogin(string $redirect = '/auth/login.php'): void {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . $redirect);
        exit;
    }
}

/**
 * Require a specific role. Redirect to appropriate dashboard if unauthorized.
 *
 * @param string|array $roles  Allowed role(s)
 */
function requireRole($roles): void {
    requireLogin();
    $roles = (array)$roles;
    if (!in_array(getUserRole(), $roles, true)) {
        // Redirect to appropriate dashboard based on actual role
        $dashboard = match(getUserRole()) {
            'admin'   => APP_URL . '/admin/dashboard.php',
            'staff'   => APP_URL . '/staff/dashboard.php',
            'student' => APP_URL . '/student/dashboard.php',
            default   => APP_URL . '/auth/login.php',
        };
        header('Location: ' . $dashboard);
        exit;
    }
}

/**
 * Log in a user — set session variables.
 */
function loginUser(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']     = (int)$user['user_id'];
    $_SESSION['user_name']   = $user['full_name'];
    $_SESSION['user_email']  = $user['email'];
    $_SESSION['user_role']   = $user['role'];
    $_SESSION['student_id']  = $user['student_id'] ?? null;
    $_SESSION['last_activity'] = time();
}

/**
 * Destroy session and log out.
 */
function logoutUser(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Validate CSRF token from POST data.
 */
function validateCsrf(): bool {
    $token = $_POST['csrf_token'] ?? '';
    return hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

/**
 * Get and display a one-time flash message.
 */
function getFlash(string $key): ?string {
    if (isset($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}

/**
 * Set a one-time flash message.
 */
function setFlash(string $key, string $message): void {
    $_SESSION['flash'][$key] = $message;
}
