<?php
session_start();

/* ===============================
   1️⃣ GET DATA FROM URL
================================ */
$student_id = $_GET['sid'] ?? '';
$amount     = $_GET['amount'] ?? 0;
$fee_head   = $_GET['head'] ?? 'attendance_fine';

if (empty($student_id) || $amount <= 0) {
    die("<h3>Invalid Payment Request!</h3>");
}

/* ===============================
   2️⃣ EPS CONFIG (SANDBOX)
================================ */
$userName   = "Epsdemo@gmail.com";
$password   = "Epsdemo258@";
$hashKey    = "FHZxyzeps56789gfhg678ygu876o=";
$storeId    = "d44e705f-9e3a-41de-98b1-1674631637da";
$merchantId = "29e86e70-0ac6-45eb-ba04-9fcb0aaed12a";

function generateEPSHash($data, $key) {
    return base64_encode(hash_hmac('sha512', $data, $key, true));
}

/* ===============================
   3️⃣ GET TOKEN
================================ */
$token_hash = generateEPSHash($userName, $hashKey);
$token_url  = "https://sandboxpgapi.eps.com.bd/v1/Auth/GetToken";

$ch = curl_init($token_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
        "userName" => $userName,
        "password" => $password
    ]),
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "x-hash: $token_hash"
    ],
    CURLOPT_SSL_VERIFYPEER => false
]);

$token_response = curl_exec($ch);
$token_result   = json_decode($token_response, true);
curl_close($ch);

$bearer_token = $token_result['token'] ?? null;
if (!$bearer_token) {
    die("Token Error! Response: " . htmlspecialchars($token_response));
}

/* ===============================
   4️⃣ INITIALIZE PAYMENT
================================ */
$transactionId = "TXN" . time() . rand(100, 999);
$init_hash     = generateEPSHash($transactionId, $hashKey);

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
$base_url = $protocol . "://" . $_SERVER['HTTP_HOST'] . "/bmsheba/Finance%20System/payments";

$successUrl = $base_url . "/success.php"
            . "?sid=" . urlencode($student_id)
            . "&head=" . urlencode($fee_head)
            . "&amount=" . urlencode($amount)
            . "&txn=" . urlencode($transactionId);

$failUrl   = $base_url . "/fail.php";
$cancelUrl = $base_url . "/cancel.php";

$init_params = [
    "merchantId"            => $merchantId,
    "storeId"               => $storeId,
    "merchantTransactionId" => $transactionId,
    "CustomerOrderId"       => "INV-$student_id-" . time(),
    "transactionTypeId"     => 1,
    "totalAmount"           => (float)$amount,
    "successUrl"            => $successUrl,
    "failUrl"               => $failUrl,
    "cancelUrl"             => $cancelUrl,
    "customerName"          => "Student ID $student_id",
    "productName"           => "Fees: $fee_head"
];

$ch_init = curl_init("https://sandboxpgapi.eps.com.bd/v1/EPSEngine/InitializeEPS");
curl_setopt_array($ch_init, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($init_params),
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "Authorization: Bearer $bearer_token",
        "x-hash: $init_hash"
    ],
    CURLOPT_SSL_VERIFYPEER => false
]);

$init_response = curl_exec($ch_init);
$init_result   = json_decode($init_response, true);
curl_close($ch_init);

/* ===============================
   5️⃣ REDIRECT TO EPS
================================ */
if (isset($init_result['RedirectURL'])) {
    header("Location: " . $init_result['RedirectURL']);
    exit;
}

echo "<h3>Payment Initialization Failed</h3>";
echo "<pre>" . htmlspecialchars($init_response) . "</pre>";
