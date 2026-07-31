<?php
// cURL Test Script
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://www.google.com");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
// SSL সার্টিফিকেট এর সমস্যা হলে নিচের লাইন দুটি ব্যবহার করতে পারেন
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
$response = curl_exec($ch);
$error = curl_error($ch);
curl_close($ch);

if ($response === false) {
    echo "cURL failed with error: " . $error;
} else {
    echo "cURL is working. Response length: " . strlen($response);
}
?>