<?php
session_start();
require '../config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id'])) {
    $ids = explode(',', $_POST['student_id']);
    $from = $_POST['from_date'];
    $to   = $_POST['to_date'];
    $m_status = $_POST['morning_status'];
    $a_status = $_POST['afternoon_status'];

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    try {
        $pdo->beginTransaction();

        // সকালের সেশন আপডেট
        if ($m_status === 'present') {
            $sql = "UPDATE attendance SET status='present', fine_amount=0, fine_status='paid' 
                    WHERE student_id IN ($placeholders) AND (attendance_date BETWEEN ? AND ?) 
                    AND (LOWER(attendance_session)='morning' OR attendance_session IS NULL OR attendance_session='')";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($ids, [$from, $to]));
        }

        // বিকালের সেশন আপডেট
        if ($a_status === 'present') {
            $sql = "UPDATE attendance SET status='present', fine_amount=0, fine_status='paid' 
                    WHERE student_id IN ($placeholders) AND (attendance_date BETWEEN ? AND ?) 
                    AND LOWER(attendance_session)='afternoon'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($ids, [$from, $to]));
        }

        $pdo->commit();
        echo "সফলভাবে " . count($ids) . " জনের ডাটা আপডেট হয়েছে!";
    } catch (Exception $e) {
        $pdo->rollBack(); echo "ভুল: " . $e->getMessage();
    }
}