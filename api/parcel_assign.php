<?php
/**
 * MASMED Parcel Hub System
 * api/parcel_assign.php — Handles manual linking of an unassigned parcel to a registered student.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('Invalid request method.');
}

if (!validateCsrf()) {
    die('Security error (CSRF token mismatch).');
}

$parcelId     = (int)($_POST['parcel_id'] ?? 0);
$newStudentId = (int)($_POST['new_student_id'] ?? 0);
$userId       = getUserId();

if (!$parcelId || !$newStudentId) {
    die('Missing required parameters.');
}

$pdo = getDB();

try {
    $pdo->beginTransaction();

    // 1. Verify the new student exists and is active
    $stChk = $pdo->prepare("SELECT user_id, full_name, student_id FROM users WHERE user_id = :id AND role = 'student' AND status = 'active'");
    $stChk->execute([':id' => $newStudentId]);
    $student = $stChk->fetch();
    if (!$student) {
        throw new Exception('Selected student is invalid or inactive.');
    }

    // 2. Fetch the parcel and ensure it belongs to the UNASSIGNED user
    $unassignedId = (int)$pdo->query("SELECT user_id FROM users WHERE student_id = 'UNASSIGNED'")->fetchColumn();
    
    $pChk = $pdo->prepare("SELECT p.*, ls.slot_code FROM parcels p LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id WHERE p.parcel_id = :pid");
    $pChk->execute([':pid' => $parcelId]);
    $parcel = $pChk->fetch();

    if (!$parcel) {
        throw new Exception('Parcel not found.');
    }
    if ($parcel['student_id'] != $unassignedId) {
        throw new Exception('This parcel is already assigned to a registered student.');
    }

    // 3. Update the parcel to point to the new student
    $upd = $pdo->prepare("UPDATE parcels SET student_id = :sid WHERE parcel_id = :pid");
    $upd->execute([':sid' => $newStudentId, ':pid' => $parcelId]);

    // 4. Update the payment record to point to the new student
    $updPay = $pdo->prepare("UPDATE payments SET student_id = :sid WHERE parcel_id = :pid");
    $updPay->execute([':sid' => $newStudentId, ':pid' => $parcelId]);

    // 5. Notify the student
    $tracking = $parcel['tracking_number'];
    $courier  = $parcel['courier'];
    $slotCode = $parcel['slot_code'] ?? 'Unknown';
    
    sendNotification(
        $newStudentId,
        'Parcel Assigned to You! 📦',
        "An unverified parcel with tracking number {$tracking} from {$courier} has been successfully linked to your account. It is stored in locker {$slotCode}. Please check your dashboard for details.",
        'parcel_arrived'
    );

    // 6. Log activity
    logActivity('parcel_linked',
        "Linked unassigned parcel {$tracking} to {$student['full_name']} ({$student['student_id']})."
    );

    $pdo->commit();
    setFlash('success', "Parcel successfully assigned to {$student['full_name']}!");
} catch (Exception $e) {
    $pdo->rollBack();
    setFlash('error', $e->getMessage());
}

// Redirect back to search
header('Location: ' . APP_URL . '/staff/parcel_search.php');
exit;
