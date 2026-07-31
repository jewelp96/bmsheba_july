<?php
// ফাইল: Result_system/logout.php
session_start();

// ১. ডাটাবেস এবং লগ ফাংশন ফাইল ইনক্লুড করা
include 'db_config.php';

// আপনি ফাইলের নাম যা দিয়েছেন সেটি ইনক্লুড করুন (log_function.php অথবা log_helper.php)
if(file_exists('log_function.php')) {
    include 'log_function.php';
} elseif(file_exists('log_helper.php')) {
    include 'log_helper.php';
}

// ২. সেশন ধ্বংস করার **আগে** লগ সেভ করা
// কারণ সেশন ডিলিট করলে আমরা আর ইউজার আইডি পাবো না
if(isset($_SESSION['user_id'])) {
    if(function_exists('saveLog')) {
        saveLog($pdo_result, 'Logout', 'User Logged Out Successfully');
    } else {
        // যদি ফাংশন ফাইল না পায়, তবে ম্যানুয়ালি সেভ করার চেষ্টা (ব্যাকআপ)
        try {
            $u_id = $_SESSION['user_id'];
            $u_name = $_SESSION['username'];
            $u_role = $_SESSION['user_type'] ?? 'User';
            $ip = $_SERVER['REMOTE_ADDR'];
            
            $sql = "INSERT INTO activity_logs (user_id, username, role, action, details, ip_address) 
                    VALUES (?, ?, ?, 'Logout', 'User Logged Out Successfully', ?)";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$u_id, $u_name, $u_role, $ip]);
        } catch(Exception $e) {}
    }
}

// ৩. এখন সেশন ধ্বংস করা
session_unset();
session_destroy();

// ৪. লগইন পেজে পাঠানো
header("Location: login.php");
exit;
?>