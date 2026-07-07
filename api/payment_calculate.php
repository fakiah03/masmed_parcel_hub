<?php
/**
 * MASMED Parcel Hub System
 * api/payment_calculate.php — Real-time payment calculation (AJAX)
 * GET: parcel_id  OR  GET: arrived_at (date string)
 * Returns: JSON with fee breakdown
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

$parcelId  = (int)($_GET['parcel_id'] ?? 0);
$arrivedAt = clean($_GET['arrived_at'] ?? '');

if ($parcelId) {
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT arrived_at FROM parcels WHERE parcel_id = :id LIMIT 1');
    $stmt->execute([':id' => $parcelId]);
    $row = $stmt->fetch();
    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Parcel not found.']);
        exit;
    }
    $arrivedAt = $row['arrived_at'];
}

if (!$arrivedAt) {
    echo json_encode(['success' => false, 'message' => 'Arrival date is required.']);
    exit;
}

$pay = calculatePayment($arrivedAt);

echo json_encode([
    'success'   => true,
    'days_held' => $pay['days_held'],
    'free_days' => FREE_DAYS,
    'late_days' => $pay['late_days'],
    'base_fee'  => $pay['base_fee'],
    'late_fee'  => $pay['late_fee'],
    'total'     => $pay['total'],
    'is_overdue'=> $pay['late_days'] > 0,
    'formatted' => [
        'base_fee'  => 'RM ' . number_format($pay['base_fee'], 2),
        'late_fee'  => 'RM ' . number_format($pay['late_fee'], 2),
        'total'     => 'RM ' . number_format($pay['total'], 2),
    ],
]);
