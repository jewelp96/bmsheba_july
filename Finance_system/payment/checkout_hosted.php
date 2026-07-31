<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

require_once(__DIR__ . "/lib/SslCommerzNotification.php");
include("db_connection.php"); 
include("OrderTransaction.php");

use SslCommerz\SslCommerzNotification;

$conn_integration = $conn; 

$student_id = $_POST['sid'] ?? '';
$total_amount = $_POST['total_amount'] ?? 0;
$fee_heads = $_POST['fee_head'] ?? 'General';

# সেশন ড্রপ সমস্যা সমাধানের জন্য value_a এবং value_b ব্যবহার
$post_data = array();
$post_data['total_amount'] = $total_amount;
$post_data['currency'] = "BDT";
$post_data['tran_id'] = "SSLCZ_" . uniqid();
$post_data['value_a'] = $student_id; 
$post_data['value_b'] = $fee_heads;

# কাস্টমার ও প্রোডাক্ট ইনফো
$post_data['cus_name'] = $_POST['cus_name'] ?? 'Student';
$post_data['cus_phone'] = $_POST['cus_phone'] ?? '01700000000';
$post_data['cus_email'] = "student@school.com";
$post_data['cus_add1'] = "Dhaka";
$post_data['cus_city'] = "Dhaka";
$post_data['cus_country'] = "Bangladesh";
$post_data["shipping_method"] = "NO";
$post_data["product_category"] = "Education";
$post_data["product_profile"] = "non-physical-goods";
$post_data["product_name"] = "School Fees";

# 🔴🔴🔴 লিংক আপডেট (attendancesystem -> bmsheba) 🔴🔴🔴
$post_data['success_url'] = "http://localhost/bmsheba/Finance_system/payment/pg_redirection/success.php";
$post_data['fail_url']    = "http://localhost/bmsheba/Finance_system/payment/pg_redirection/fail.php";
$post_data['cancel_url']  = "http://localhost/bmsheba/Finance_system/payment/pg_redirection/cancel.php";
# 🔴🔴🔴---------------------------------------------🔴🔴🔴

$query = new OrderTransaction();
$sql = $query->saveTransactionQuery($post_data);

if ($conn_integration->query($sql) === TRUE) {
    $sslcz = new SslCommerzNotification();
    $sslcz->makePayment($post_data, 'hosted');
} else {
    echo "Error: " . $sql . "<br>" . $conn_integration->error;
}
?>