<?php
session_start();
// ১. পাথ নিশ্চিত করুন: config.php এবং logout.php সাধারণত একই (রুট) ফোল্ডারে থাকে
require 'config.php';

if (isset($_SESSION['user_id'])) {
    try {
        // ✅ লগআউট টাইম আপডেট করা
        $stmt = $pdo->prepare("UPDATE login_logs SET logout_time = NOW() WHERE user_id = ? AND logout_time IS NULL ORDER BY login_time DESC LIMIT 1");
        $stmt->execute([$_SESSION['user_id']]);
    } catch (PDOException $e) {
        // এরর হলে লগ ফাইলে জমা থাকবে
        error_log("Logout Error: " . $e->getMessage());
    }
}

// ২. সব সেশন ডাটা মুছে ফেলা
$_SESSION = array();
session_destroy();

// ৩. লগইন পেজে রিডাইরেক্ট করা
// যেহেতু এটি রুটে আছে, তাই সরাসরি login.php দিলেই হবে
header('Location: login.php');
exit;
?>