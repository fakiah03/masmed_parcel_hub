<?php
/**
 * MASMED Parcel Hub System
 * api/parcel_barcode.php — Lookup parcel by tracking number (staff barcode scan)
 * POST: tracking_number
 * Returns: JSON with parcel info
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

requireRole(['staff', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method.']);
    exit;
}

$tracking = clean($_POST['tracking_number'] ?? '');
if (empty($tracking)) {
    echo json_encode(['success' => false, 'message' => 'Tracking number is required.']);
    exit;
}

try {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_number, p.courier, p.size, p.status, p.arrived_at, p.qr_token,
                u.full_name AS student_name, u.student_id AS student_matric,
                ls.slot_code, py.payment_status, py.total_amount
         FROM parcels p
         JOIN users u ON p.student_id = u.user_id
         LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
         LEFT JOIN payments py ON p.parcel_id = py.parcel_id
         WHERE p.tracking_number = :t
         LIMIT 1"
    );
    $stmt->execute([':t' => $tracking]);
    $parcel = $stmt->fetch();

    if ($parcel) {
        if (in_array($parcel['status'], ['stored', 'pending'])) {
            $parcel['qr_token'] = generateQrToken($parcel['parcel_id']);
        }
        // Calculate days held
        $arrival = new DateTime($parcel['arrived_at']);
        $now = new DateTime();
        $parcel['days_held'] = (int)$arrival->diff($now)->days;
    }

    if (!$parcel) {
        echo json_encode(['success' => false, 'message' => "Parcel with tracking number '{$tracking}' not found."]);
        exit;
    }

    // Check collection date (Not allowed on same day as arrival)
    $arrivedDate = (new DateTime($parcel['arrived_at']))->format('Y-m-d');
    $today       = (new DateTime())->format('Y-m-d');
    if ($arrivedDate === $today) {
        echo json_encode([
            'success' => false,
            'message' => 'This parcel can only be collected starting tomorrow.',
        ]);
        exit;
    }

    echo json_encode(['success' => true, 'parcel' => $parcel]);
} catch (Exception $e) {
    error_log('Parcel barcode API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error.']);
}
