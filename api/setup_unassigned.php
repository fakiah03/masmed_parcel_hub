<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDB();
$stmt = $pdo->prepare('SELECT user_id FROM users WHERE student_id = ?');
$stmt->execute(['UNASSIGNED']);
if (!$stmt->fetch()) {
    $stmt = $pdo->prepare('INSERT INTO users (student_id, full_name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute(['UNASSIGNED', 'Unassigned Parcel', 'unassigned@masmed.edu.my', 'none', 'student', 'inactive']);
    echo 'Inserted Unassigned User';
} else {
    echo 'Already exists';
}
