<?php
/**
 * MASMED Parcel Hub System
 * api/student_search.php — Search students for staff/admin autocomplete
 * GET: q (query string)
 * Returns: JSON array of matching students
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

requireRole(['staff', 'admin']);

$q = clean($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

$pdo  = getDB();
$stmt = $pdo->prepare(
    "SELECT user_id, student_id, full_name, email, phone
     FROM users
     WHERE role = 'student' AND status = 'active'
       AND (full_name LIKE :q OR student_id LIKE :q OR email LIKE :q)
     ORDER BY full_name
     LIMIT 10"
);
$stmt->execute([':q' => "%{$q}%"]);
$students = $stmt->fetchAll();

echo json_encode($students);
