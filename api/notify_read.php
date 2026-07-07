<?php
/**
 * MASMED Parcel Hub System
 * api/notify_read.php — Mark a notification as read (AJAX)
 * POST: notification_id
 * Returns: JSON
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$notifId = (int)($_POST['notification_id'] ?? $_GET['id'] ?? 0);
$userId  = getUserId();

if (!$notifId) {
    echo json_encode(['success' => false, 'message' => 'Invalid notification ID.']);
    exit;
}

$pdo  = getDB();
$stmt = $pdo->prepare(
    'UPDATE notifications SET is_read = 1 WHERE notification_id = :nid AND user_id = :uid'
);
$ok = $stmt->execute([':nid' => $notifId, ':uid' => $userId]);

$unread = getUnreadCount($userId);

echo json_encode([
    'success'      => $ok && $stmt->rowCount() > 0,
    'unread_count' => $unread,
]);
