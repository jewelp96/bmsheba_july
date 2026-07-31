<?php
session_start();
// ১. ডাটাবেজ কানেকশন ফাইল লিঙ্ক করা
require '../config_fees.php'; 

// ২. ইউআরএল থেকে পেমেন্ট ডাটা গ্রহণ করা
$student_id = $_GET['sid'] ?? ''; 
$amount = $_GET['amount'] ?? 0;
$fee_head = $_GET['head'] ?? 'Monthly Fee'; 

if (empty($student_id) || $amount <= 0) {
    die("<h3 style='color:red; text-align:center;'>ভুল পেমেন্ট রিকোয়েস্ট!</h3>");
}

// ৩. সেশনে ডাটা সেভ রাখা (সাফল্যের পর ডাটাবেজ আপডেট করতে লাগবে)
$_SESSION['temp_payment'] = [
    'sid' => $student_id,
    'amount' => $amount,
    'head' => $fee_head
];

// ৪. SSLCommerz এর হোস্ট করা পেমেন্ট পেজে রিডাইরেক্ট করা
// এটি স্বয়ংক্রিয়ভাবে আপনার config.php থেকে Store ID এবং Password নিয়ে নিবে
header("Location: ../payment/example_hosted.php?amount=$amount&sid=$student_id");
exit();
?>