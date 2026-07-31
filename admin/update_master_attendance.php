<?php
session_start();
require_once '../config.php';

// লগইন করা ইউজারের আইডি নেওয়া
$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    echo "এরর: দয়া করে আবার লগইন করুন। সেশন পাওয়া যায়নি।";
    exit;
}

$student_id = $_POST['student_id'] ?? '';
$date       = $_POST['date'] ?? '';
$morning    = $_POST['morning'] ?? '';
$afternoon  = $_POST['afternoon'] ?? '';
$fine       = $_POST['fine'] ?? 0;

// তথ্য না পাওয়া গেলে এই এররটি আসে
if (empty($student_id) || empty($date)) {
    echo "ভুল হয়েছে: প্রয়োজনীয় তথ্য (ছাত্রের আইডি বা তারিখ) পাওয়া যায়নি।";
    exit;
}

try {
    $pdo->beginTransaction();

    // সকালের হাজিরা আপডেট (morning)
    $m_stmt = $pdo->prepare("INSERT INTO attendance (student_id, attendance_date, attendance_session, status, teacher_id) 
                            VALUES (?, ?, 'morning', ?, ?) 
                            ON DUPLICATE KEY UPDATE status = ?, teacher_id = ?");
    $m_stmt->execute([$student_id, $date, $morning, $user_id, $morning, $user_id]);

    // বিকেলের হাজিরা আপডেট (afternoon)
    $a_stmt = $pdo->prepare("INSERT INTO attendance (student_id, attendance_date, attendance_session, status, teacher_id) 
                            VALUES (?, ?, 'afternoon', ?, ?) 
                            ON DUPLICATE KEY UPDATE status = ?, teacher_id = ?");
    $a_stmt->execute([$student_id, $date, $afternoon, $user_id, $afternoon, $user_id]);

    // জরিমানা আপডেট (fines টেবিল)
    $f_stmt = $pdo->prepare("INSERT INTO fines (student_id, amount, fine_date) 
                            VALUES (?, ?, ?) 
                            ON DUPLICATE KEY UPDATE amount = ?");
    $f_stmt->execute([$student_id, $fine, $date, $fine]);

    $pdo->commit();
    echo "success";

} catch (PDOException $e) {
    $pdo->rollBack();
    // Foreign key এরর হলে এখানে ধরা পড়বে
    echo "ডাটাবেজ এরর: " . $e->getMessage();
}