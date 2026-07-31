<?php
// ফাইল: Result_system/log_helper.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

function saveLog($pdo, $action, $details) {
    try {
        // ১. ইউজারের তথ্য নেওয়া
        $uid = $_SESSION['user_id'] ?? 0;
        $uname = $_SESSION['username'] ?? 'Unknown';
        $utype = $_SESSION['user_type'] ?? 'Guest';
        $ip = $_SERVER['REMOTE_ADDR'];

        // ২. ডাটাবেসে সেভ করা
        $sql = "INSERT INTO school_result_db.activity_logs (user_id, username, user_type, action_type, details, ip_address) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$uid, $uname, $utype, $action, $details, $ip]);

    } catch (Exception $e) {
        // লগ সেভ না হলে এরর দেখাবে না, যাতে মূল কাজ বন্ধ না হয়
    }
}
?>