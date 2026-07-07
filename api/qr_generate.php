<?php
/**
 * MASMED Parcel Hub System
 * api/qr_generate.php — Generate QR code image for a parcel
 * Returns: PNG image
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['student','staff','admin']);

$parcelId = (int)($_GET['parcel_id'] ?? 0);
if (!$parcelId) {
    http_response_code(400);
    exit('Invalid parcel ID');
}

$pdo = getDB();

// Verify parcel access
$userId = getUserId();
$role   = getUserRole();

if ($role === 'student') {
    $stmt = $pdo->prepare(
        "SELECT parcel_id, qr_token, tracking_number FROM parcels
         WHERE parcel_id = :pid AND student_id = :uid AND status IN ('stored','pending') LIMIT 1"
    );
    $stmt->execute([':pid' => $parcelId, ':uid' => $userId]);
} else {
    $stmt = $pdo->prepare(
        "SELECT parcel_id, qr_token, tracking_number FROM parcels
         WHERE parcel_id = :pid AND status IN ('stored','pending') LIMIT 1"
    );
    $stmt->execute([':pid' => $parcelId]);
}

$parcel = $stmt->fetch();
if (!$parcel) {
    http_response_code(404);
    exit('Parcel not found');
}

// Generate/refresh token
$token = generateQrToken($parcelId);

// QR content: JSON payload
$qrContent = json_encode([
    'token'     => $token,
    'parcel_id' => $parcelId,
    'uid'       => $userId,
    'ts'        => time(),
    'tracking'  => $parcel['tracking_number'],
]);

// For DEMO purposes: Output a static local QR Code image
// This ensures it works offline without relying on external APIs (Google Charts) or external libraries.
$demoImagePath = __DIR__ . '/../assets/images/demo_qr.jpg';

if (file_exists($demoImagePath)) {
    header('Content-Type: image/jpeg');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    readfile($demoImagePath);
    exit;
} else {
    http_response_code(404);
    exit('Demo QR image not found');
}
