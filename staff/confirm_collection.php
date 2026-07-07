<?php
/**
 * MASMED Parcel Hub System
 * staff/confirm_collection.php — Final collection confirmation handler
 * Validates QR + payment → marks parcel collected → releases locker → sends notification
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . APP_URL . '/staff/scan_qr.php');
    exit;
}

if (!validateCsrf()) {
    setFlash('error', 'Security token mismatch.');
    header('Location: ' . APP_URL . '/staff/scan_qr.php');
    exit;
}

$staffUser = getCurrentUser();
$staffId   = getUserId();
$parcelId  = (int)($_POST['parcel_id'] ?? 0);
$qrToken   = trim($_POST['qr_token'] ?? '');
$payConfirmed = isset($_POST['payment_confirmed']);
$payMethod    = in_array($_POST['payment_method'] ?? '', ['cash','online']) ? $_POST['payment_method'] : 'cash';

if (!$parcelId || !$qrToken) {
    setFlash('error', 'Invalid request.');
    header('Location: ' . APP_URL . '/staff/scan_qr.php');
    exit;
}

$pdo = getDB();

try {
    $pdo->beginTransaction();

    // ── Validate parcel & QR ──────────────────────────────
    $stmt = $pdo->prepare(
        "SELECT p.*, ls.slot_id as locker_id, ls.slot_code,
                u.full_name AS student_name, u.student_id AS student_matric, u.email,
                py.payment_id, py.payment_status, py.total_amount, py.base_fee,
                py.late_days, py.late_fee
         FROM parcels p
         JOIN users u ON p.student_id = u.user_id
         LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
         LEFT JOIN payments py ON p.parcel_id = py.parcel_id
         WHERE p.parcel_id = :pid
           AND p.qr_token = :token
           AND p.status IN ('stored','pending')
         LIMIT 1
         FOR UPDATE"
    );
    $stmt->execute([':pid' => $parcelId, ':token' => $qrToken]);
    $parcel = $stmt->fetch();

    if (!$parcel) {
        $pdo->rollBack();
        setFlash('error', 'Invalid or expired QR token. The parcel may already be collected.');
        header('Location: ' . APP_URL . '/staff/scan_qr.php');
        exit;
    }

    // Check QR expiry
    if ($parcel['qr_expires_at'] && strtotime($parcel['qr_expires_at']) < time()) {
        $pdo->rollBack();
        setFlash('error', 'QR code has expired. Ask the student to refresh their QR code.');
        header('Location: ' . APP_URL . '/staff/scan_qr.php');
        exit;
    }

    // ── Handle Payment ───────────────────────────────────
    $pay         = calculatePayment($parcel['arrived_at']);
    $payStatus   = $parcel['payment_status'];
    $receiptNum  = null;

    // If payment is still pending, process it now
    if ($payStatus !== 'paid' && $payStatus !== 'waived') {
        $receiptNum = generateReceiptNumber();

        if ($parcel['payment_id']) {
            // Update existing payment record
            $pdo->prepare(
                "UPDATE payments SET
                    late_days = :ld, late_fee = :lf, total_amount = :tot,
                    payment_method = :method, payment_status = 'paid',
                    paid_at = NOW(), receipt_number = :rcpt, processed_by = :staff
                 WHERE payment_id = :pid"
            )->execute([
                ':ld'     => $pay['late_days'],
                ':lf'     => $pay['late_fee'],
                ':tot'    => $pay['total'],
                ':method' => $payMethod,
                ':rcpt'   => $receiptNum,
                ':staff'  => $staffId,
                ':pid'    => $parcel['payment_id'],
            ]);
        } else {
            // Create new payment record
            $pdo->prepare(
                "INSERT INTO payments
                    (parcel_id, student_id, base_fee, late_days, late_fee, total_amount,
                     payment_method, payment_status, paid_at, receipt_number, processed_by)
                 VALUES (:pid, :sid, :bf, :ld, :lf, :tot, :method, 'paid', NOW(), :rcpt, :staff)"
            )->execute([
                ':pid'    => $parcelId,
                ':sid'    => $parcel['student_id'],
                ':bf'     => BASE_FEE,
                ':ld'     => $pay['late_days'],
                ':lf'     => $pay['late_fee'],
                ':tot'    => $pay['total'],
                ':method' => $payMethod,
                ':rcpt'   => $receiptNum,
                ':staff'  => $staffId,
            ]);
        }
    }

    // ── Mark parcel as collected ─────────────────────────
    $pdo->prepare(
        "UPDATE parcels SET
            status = 'collected',
            collected_at = NOW(),
            qr_token = NULL,
            qr_expires_at = NULL
         WHERE parcel_id = :id"
    )->execute([':id' => $parcelId]);

    // ── Release locker ────────────────────────────────────
    if ($parcel['locker_id']) {
        $pdo->prepare("UPDATE locker_slots SET status = 'available' WHERE slot_id = :id")
            ->execute([':id' => $parcel['locker_id']]);
    }

    // ── Send notification to student ────────────────────
    sendNotification(
        (int)$parcel['student_id'],
        'Parcel Collected ✅',
        "Your parcel {$parcel['tracking_number']} from {$parcel['courier']} has been successfully collected from locker {$parcel['slot_code']}. " .
        ($receiptNum ? "Receipt: {$receiptNum}. Total paid: RM" . number_format($pay['total'], 2) . "." : "Thank you!"),
        'collected'
    );

    // ── Log activity ──────────────────────────────────────
    logActivity('collection_confirmed',
        "Parcel {$parcel['tracking_number']} collected by {$parcel['student_name']} ({$parcel['student_matric']}). " .
        "Staff: {$staffUser['full_name']}. " .
        "Payment: RM" . number_format($pay['total'], 2) . " ({$payMethod}). " .
        "Locker {$parcel['slot_code']} released."
    );

    $pdo->commit();

    // Success — show confirmation page
    $_SESSION['collection_confirm'] = [
        'tracking'    => $parcel['tracking_number'],
        'student'     => $parcel['student_name'],
        'matric'      => $parcel['student_matric'],
        'locker'      => $parcel['slot_code'],
        'total'       => $pay['total'],
        'receipt_num' => $receiptNum ?? $parcel['receipt_number'] ?? null,
        'method'      => $payMethod,
    ];

    header('Location: ' . APP_URL . '/staff/confirm_collection.php?done=1');
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    error_log('Collection confirm error: ' . $e->getMessage());
    setFlash('error', 'An error occurred during collection. Please try again.');
    header('Location: ' . APP_URL . '/staff/scan_qr.php');
    exit;
}
