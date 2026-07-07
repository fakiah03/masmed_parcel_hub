<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';

try {
    $pdo = getDB();
    
    // Set password to Admin@123
    $password = 'Admin@123';
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    
    $stmt = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE email = 'admin@masmed.edu.my'");
    $stmt->execute([':hash' => $hash]);
    
    // Staff password
    $staffHash = password_hash('Staff@123', PASSWORD_BCRYPT, ['cost' => 12]);
    $stmt2 = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE email = 'staff@masmed.edu.my'");
    $stmt2->execute([':hash' => $staffHash]);
    
    // Student password
    $studentHash = password_hash('Student@123', PASSWORD_BCRYPT, ['cost' => 12]);
    $stmt3 = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE role = 'student'");
    $stmt3->execute([':hash' => $studentHash]);

    echo "<h1>Passwords Reset Successfully!</h1>";
    echo "<p>Admin: admin@masmed.edu.my | <b>Admin@123</b></p>";
    echo "<p>Staff: staff@masmed.edu.my | <b>Staff@123</b></p>";
    echo "<p>Student: student@masmed.edu.my | <b>Student@123</b></p>";
    echo "<p><a href='index.php'>Go to Login</a></p>";
    
    // Delete this file for security
    @unlink(__FILE__);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
