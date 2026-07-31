<?php
require 'config.php';  // ডাটাবেস কানেকশন

// নতুন ইউজারের ডাটা
$username = 'teacher1';
$password = 'teacher123';  // তোমার পছন্দমতো পাসওয়ার্ড
$role = 'teacher';         // 'admin' অথবা 'teacher'

// পাসওয়ার্ড হ্যাশ করা
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// ডাটাবেসে ইনসার্ট করা
$stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
try {
    $stmt->execute([$username, $hashed_password, $role]);
    echo "User created successfully.";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
