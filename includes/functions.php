<?php
/**
 * MASMED Parcel Hub System
 * Shared Utility Functions
 * 
 * Include after config/session.php and config/db.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

// ════════════════════════════════════════════════════════════
// Output Sanitization
// ════════════════════════════════════════════════════════════

/**
 * Sanitize output — prevent XSS.
 */
function e(mixed $val): string {
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sanitize and trim input string.
 */
function clean(string $val): string {
    return trim(strip_tags($val));
}

// ════════════════════════════════════════════════════════════
// Activity Logging
// ════════════════════════════════════════════════════════════

/**
 * Log an action to the activity_log table.
 *
 * @param string   $action      Short action key (e.g. 'login', 'parcel_registered')
 * @param string   $description Human-readable description
 * @param int|null $userId      Actor user_id (null for system actions)
 */
function logActivity(string $action, string $description, ?int $userId = null): void {
    try {
        $pdo = getDB();
        $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $uid = $userId ?? (isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
        $stmt = $pdo->prepare(
            'INSERT INTO activity_log (user_id, action, description, ip_address)
             VALUES (:uid, :action, :desc, :ip)'
        );
        $stmt->execute([
            ':uid'    => $uid,
            ':action' => $action,
            ':desc'   => $description,
            ':ip'     => $ip,
        ]);
    } catch (PDOException $e) {
        error_log('Activity log error: ' . $e->getMessage());
    }
}

// ════════════════════════════════════════════════════════════
// Notification Functions
// ════════════════════════════════════════════════════════════

/**
 * Send a notification to a user.
 */
function sendNotification(int $userId, string $title, string $message, string $type = 'announcement'): void {
    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, title, message, type)
             VALUES (:uid, :title, :message, :type)'
        );
        $stmt->execute([
            ':uid'     => $userId,
            ':title'   => $title,
            ':message' => $message,
            ':type'    => $type,
        ]);
    } catch (PDOException $e) {
        error_log('Notification error: ' . $e->getMessage());
    }
}

/**
 * Get unread notification count for a user.
 */
function getUnreadCount(int $userId): int {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
    );
    $stmt->execute([':uid' => $userId]);
    return (int)$stmt->fetchColumn();
}

// ════════════════════════════════════════════════════════════
// Payment Calculation
// ════════════════════════════════════════════════════════════

/**
 * Calculate payment details for a parcel.
 *
 * @param  string $arrivedAt  MySQL DATETIME string of parcel arrival
 * @return array  ['late_days', 'base_fee', 'late_fee', 'total']
 */
function calculatePayment(string $arrivedAt): array {
    $arrival  = new DateTime($arrivedAt);
    $now      = new DateTime();
    $daysHeld = (int)$arrival->diff($now)->days;
    $lateDays = max(0, $daysHeld - FREE_DAYS);
    $lateFee  = $lateDays * LATE_FEE_PER_DAY;
    $total    = BASE_FEE + $lateFee;

    return [
        'days_held' => $daysHeld,
        'late_days' => $lateDays,
        'base_fee'  => BASE_FEE,
        'late_fee'  => round($lateFee, 2),
        'total'     => round($total, 2),
    ];
}

// ════════════════════════════════════════════════════════════
// Locker Allocation
// ════════════════════════════════════════════════════════════

/**
 * Automatically allocate an available locker slot of the given size.
 * Ignores defective and occupied slots.
 *
 * @param  string $size  'small' | 'medium' | 'large'
 * @return int|null  slot_id or null if none available
 */
function allocateLocker(string $size): ?int {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        "SELECT slot_id FROM locker_slots
         WHERE status = 'available' AND size = :size
         ORDER BY slot_id ASC
         LIMIT 1
         FOR UPDATE"
    );
    $stmt->execute([':size' => $size]);
    $row = $stmt->fetch();

    if (!$row) return null;

    $slotId = (int)$row['slot_id'];

    // Mark locker as occupied
    $upd = $pdo->prepare(
        "UPDATE locker_slots SET status = 'occupied' WHERE slot_id = :id"
    );
    $upd->execute([':id' => $slotId]);

    return $slotId;
}

/**
 * Release a locker slot back to 'available'.
 */
function releaseLocker(int $slotId): void {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        "UPDATE locker_slots SET status = 'available' WHERE slot_id = :id"
    );
    $stmt->execute([':id' => $slotId]);
}

// ════════════════════════════════════════════════════════════
// QR Token
// ════════════════════════════════════════════════════════════

/**
 * Generate a new unique QR token for a parcel and persist it.
 *
 * @param  int $parcelId
 * @return string  The new QR token
 */
function generateQrToken(int $parcelId): string {
    $token   = bin2hex(random_bytes(32)); // 64-char hex string
    $expires = date('Y-m-d H:i:s', time() + QR_REFRESH_SECONDS);
    $pdo     = getDB();

    $stmt = $pdo->prepare(
        'UPDATE parcels SET qr_token = :token, qr_expires_at = :exp WHERE parcel_id = :id'
    );
    $stmt->execute([
        ':token' => $token,
        ':exp'   => $expires,
        ':id'    => $parcelId,
    ]);

    return $token;
}

/**
 * Validate a QR token.
 * Returns the parcel row if valid, null otherwise.
 */
function validateQrToken(string $token): ?array {
    if (empty($token)) return null;
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        "SELECT p.*, u.full_name AS student_name, u.student_id AS student_matric,
                ls.slot_code, py.payment_status, py.total_amount
         FROM parcels p
         JOIN users u        ON p.student_id = u.user_id
         LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
         LEFT JOIN payments py    ON p.parcel_id = py.parcel_id
         WHERE p.qr_token = :token
           AND p.qr_expires_at > NOW()
           AND p.status IN ('stored', 'pending')
         LIMIT 1"
    );
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// ════════════════════════════════════════════════════════════
// Receipt Number Generation
// ════════════════════════════════════════════════════════════

/**
 * Generate a unique receipt number.
 */
function generateReceiptNumber(): string {
    $pdo = getDB();
    do {
        $number = 'RCP-' . date('Y') . '-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE receipt_number = :n');
        $stmt->execute([':n' => $number]);
    } while ($stmt->fetchColumn() > 0);
    return $number;
}

// ════════════════════════════════════════════════════════════
// Pagination Helper
// ════════════════════════════════════════════════════════════

/**
 * Return pagination data array.
 *
 * @param  int $total      Total number of records
 * @param  int $page       Current page (1-indexed)
 * @param  int $perPage    Records per page
 * @return array  ['total','pages','current','offset','limit']
 */
function paginate(int $total, int $page, int $perPage = ITEMS_PER_PAGE): array {
    $pages   = max(1, (int)ceil($total / $perPage));
    $current = max(1, min($page, $pages));
    $offset  = ($current - 1) * $perPage;
    return compact('total', 'pages', 'current', 'offset', 'perPage');
}

// ════════════════════════════════════════════════════════════
// Date Helpers
// ════════════════════════════════════════════════════════════

/**
 * Format a MySQL datetime string to a readable format.
 */
function formatDate(string $date, string $format = 'd M Y, h:i A'): string {
    if (empty($date) || $date === '0000-00-00 00:00:00') return '—';
    return (new DateTime($date))->format($format);
}

/**
 * Get the setting value from the database.
 */
function getSetting(string $key, string $default = ''): string {
    static $cache = [];
    if (isset($cache[$key])) return $cache[$key];
    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $val = $stmt->fetchColumn();
        $cache[$key] = ($val !== false) ? $val : $default;
    } catch (PDOException) {
        $cache[$key] = $default;
    }
    return $cache[$key];
}

/**
 * Get current user data from DB.
 */
function getCurrentUser(): ?array {
    if (!isLoggedIn()) return null;
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT user_id, student_id, full_name, email, phone, role, status, profile_picture
         FROM users WHERE user_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => getUserId()]);
    return $stmt->fetch() ?: null;
}

/**
 * Redirect with a flash message.
 */
function redirectWith(string $url, string $flashKey, string $message): never {
    setFlash($flashKey, $message);
    header('Location: ' . $url);
    exit;
}

/**
 * JSON response helper for API endpoints.
 */
function jsonResponse(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Validate CSRF or abort with JSON error.
 */
function requireCsrf(): void {
    if (!validateCsrf()) {
        jsonResponse(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
    }
}

/**
 * Send reminder notifications for overdue parcels (called by cron or admin).
 */
function sendOverdueReminders(): int {
    $pdo  = getDB();
    // Find parcels older than FREE_DAYS that are still stored and haven't had a reminder today
    $stmt = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_number, p.student_id, p.arrived_at
         FROM parcels p
         WHERE p.status = 'stored'
           AND DATEDIFF(NOW(), p.arrived_at) > :freeDays
           AND p.parcel_id NOT IN (
               SELECT n.parcel_id
               FROM (
                   SELECT CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(n2.message, 'MY', -1), ' ', 1) AS CHAR) AS parcel_id
                   FROM notifications n2
                   WHERE n2.type = 'reminder'
                     AND DATE(n2.created_at) = CURDATE()
               ) n
           )"
    );
    // Simplified: just query overdue parcels
    $stmt2 = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_number, p.student_id, p.arrived_at
         FROM parcels p
         WHERE p.status = 'stored'
           AND DATEDIFF(NOW(), p.arrived_at) > :freeDays"
    );
    $stmt2->execute([':freeDays' => FREE_DAYS]);
    $parcels = $stmt2->fetchAll();
    $count = 0;

    foreach ($parcels as $parcel) {
        $payment = calculatePayment($parcel['arrived_at']);
        $msg = sprintf(
            'Your parcel %s is overdue by %d day(s). Please collect it as soon as possible. Current penalty: RM%.2f.',
            $parcel['tracking_number'],
            $payment['late_days'],
            $payment['late_fee']
        );
        sendNotification(
            (int)$parcel['student_id'],
            'Overdue Parcel Reminder',
            $msg,
            'reminder'
        );
        $count++;
    }
    return $count;
}
