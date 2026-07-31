<?php
// যদি আগে সেশন স্টার্ট না থাকে
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function sendPaymentSMS($phone, $message) {
    $api_info = [
        'url'       => 'http://bulksmsbd.net/api/smsapi',
        'api_key'   => 'jTwFY0duEJSLBlXQpnbi', // আপনার API Key
        'sender_id' => '8809617623972'         // আপনার Sender ID
    ];

    $params = [
        'api_key'   => $api_info['api_key'],
        'senderid'  => $api_info['sender_id'],
        'number'    => $phone,
        'type'      => 'text',
        'message'   => $message
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_info['url'] . '?' . http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);

    return $response;
}
?>