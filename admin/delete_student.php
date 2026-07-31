<?php
session_start();
// ১. পাথ পরিবর্তন: রুট ফোল্ডারে থাকা config.php কে খুঁজে পেতে
require '../config.php'; 

if (!isset($_SESSION['user_id'])) {
    // ২. পাথ পরিবর্তন: লগইন পেজ রুটে আছে
    header("Location: ../login.php");
    exit();
}

$id = $_GET['id'] ?? 0;

if ($id > 0) {
    try {
        // Attendance চেক করা
        $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE student_id = ?");
        $stmtCheck->execute([$id]);
        $count = $stmtCheck->fetchColumn();

        if ($count > 0) {
            $_SESSION['error'] = "❌ Student এর attendance record আছে, আগে তা delete করুন।";
        } else {
            // Student ডিলিট করা
            $stmtDelete = $pdo->prepare("DELETE FROM students WHERE id = ?");
            $stmtDelete->execute([$id]);
            $_SESSION['success'] = "✅ Student সফলভাবে delete হয়েছে!";
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = "❌ Student delete করার সময় সমস্যা হয়েছে।";
    }
} else {
    $_SESSION['error'] = "❌ Invalid Student ID!";
}

// ৩. রিডাইরেক্ট পাথ: manage_students.php এখন একই admin ফোল্ডারে আছে
header("Location: manage_students.php");
exit();