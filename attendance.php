<?php
require 'config.php';

// ধরুন SMS API কল হচ্ছে এখানে
function sendSMS($phone, $message) {
    $api_url = "http://bulksmsbd.net/api/smsapi";
    $api_key = "API_KEY";
    $sender_id = "SENDER_ID";

    $data = [
        "api_key" => $api_key,
        "senderid" => $sender_id,
        "number" => $phone,
        "message" => $message
    ];

    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    $response = curl_exec($ch);
    curl_close($ch);

    // ✅ SMS status check
    $status = (strpos($response, "SMS SUBMITTED") !== false) ? "SUCCESS" : "FAILED";

    return $status;
}

// Attendance থেকে SMS পাঠানোর সময়
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = $_POST['student_id'];
    $phone = $_POST['phone'];
    $message = "Dear Parent, your child was absent today.";

    // ✅ SMS পাঠানো
    $status = sendSMS($phone, $message);

    // ✅ লগ সেভ করা
    $stmt = $pdo->prepare("INSERT INTO sms_logs (student_id, phone, message, status) VALUES (?, ?, ?, ?)");
    $stmt->execute([$student_id, $phone, $message, $status]);

    echo "SMS sent with status: " . $status;
}
?>
