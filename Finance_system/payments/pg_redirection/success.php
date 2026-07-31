<?php
session_start();
require '../../config_fees.php'; // রুট ফোল্ডারের কনফিগ

// SSLCommerz থেকে আসা ডাটা চেক করা
$tran_id = $_POST['tran_id'];
$amount = $_POST['amount'];
$status = $_POST['status'];

if ($status == 'VALID' || $status == 'Completed') {
    $p_data = $_SESSION['temp_payment'];

    try {
        // ১. পেমেন্ট রেকর্ড টেবিলে ডাটা ইনসার্ট
        $stmt = $pdo_finance->prepare("INSERT INTO payment_records (student_id, fee_head, amount, transaction_id, status, payment_date) VALUES (?, ?, ?, ?, 'Paid', NOW())");
        $stmt->execute([$p_data['sid'], $p_data['head'], $amount, $tran_id]);

        // ২. সরাসরি মানি রিসিপ্ট পেজে পাঠিয়ে দেওয়া
        header("Location: ../../payments/receipt.php?sid=" . $p_data['sid'] . "&txn=" . $tran_id);
        exit();

    } catch (Exception $e) {
        die("Database Update Failed: " . $e->getMessage());
    }
} else {
    echo "Payment Validation Failed!";
}
?>