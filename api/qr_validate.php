<?php
/**
 * MASMED Parcel Hub System
 * api/qr_validate.php — Validate QR token (called by staff scan page via AJAX)
 * POST: token
 * Returns: JSON
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

requireRole(['staff', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!validateCsrf()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$token = trim($_POST['token'] ?? '');
if (empty($token)) {
    echo json_encode(['success' => false, 'message' => 'No token provided.']);
    exit;
}

try {
    $pdo = getDB();

    // Try to decode JSON token if student passed the full JSON string
    $parsed = @json_decode($token, true);
    if ($parsed && isset($parsed['token'])) {
        $token    = $parsed['token'];
        $parcelId = (int)($parsed['parcel_id'] ?? 0);
    } else {
        $parcelId = 0;
    }

    // Find parcel by QR token
    $sql = "SELECT p.parcel_id, p.tracking_number, p.courier, p.size, p.arrived_at,
                    p.qr_token, p.qr_expires_at, p.status, p.slot_id,
                    u.full_name AS student_name, u.student_id AS student_matric, u.email,
                    ls.slot_code, ls.location AS locker_location,
                    py.payment_status, py.total_amount, py.payment_id
             FROM parcels p
             JOIN users u ON p.student_id = u.user_id
             LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
             LEFT JOIN payments py ON p.parcel_id = py.parcel_id
             WHERE p.qr_token = :token AND p.status IN ('stored','pending')";

    if ($parcelId > 0) {
        $sql .= ' AND p.parcel_id = :pid';
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':token', $token);
    if ($parcelId > 0) $stmt->bindValue(':pid', $parcelId, PDO::PARAM_INT);
    $stmt->execute();
    $parcel = $stmt->fetch();

    if (!$parcel) {
        echo json_encode([
            'success' => false,
            'message' => 'QR token is invalid or this parcel has already been collected.',
        ]);
        exit;
    }

    // Check token expiry
    if ($parcel['qr_expires_at'] && strtotime($parcel['qr_expires_at']) < time()) {
        echo json_encode([
            'success' => false,
            'message' => 'QR code has expired. Ask the student to refresh their QR code.',
        ]);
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

    // Calculate fee
    $pay     = calculatePayment($parcel['arrived_at']);
    $overdue = $pay['late_days'] > 0;
    $payOk   = in_array($parcel['payment_status'], ['paid', 'waived']);

    echo json_encode([
        'success'    => true,
        'parcel'     => [
            'parcel_id'      => $parcel['parcel_id'],
            'tracking_number'=> $parcel['tracking_number'],
            'courier'        => $parcel['courier'],
            'size'           => $parcel['size'],
            'student_name'   => $parcel['student_name'],
            'student_matric' => $parcel['student_matric'],
            'slot_code'      => $parcel['slot_code'],
            'status'         => $parcel['status'],
            'days_held'      => $pay['days_held'],
            'late_days'      => $pay['late_days'],
            'late_fee'       => $pay['late_fee'],
            'total_amount'   => $pay['total'],
            'payment_status' => $parcel['payment_status'],
            'payment_ok'     => $payOk,
            'qr_token'       => $token,
        ],
    ]);
} catch (Exception $e) {
    error_log('QR validate API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error.']);
}
