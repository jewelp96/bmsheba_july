<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function sendSMS($phone, $message) {
    $api_info = [
        'url'       => 'http://bulksmsbd.net/api/smsapi',
        'api_key'   => 'jTwFY0duEJSLBlXQpnbi',
        'sender_id' => '8809617623972'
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
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    curl_close($ch);

    return $response;
}

// পুরোনো পেমেন্ট কোড ভাঙবে না
function sendPaymentSMS($phone, $message) {
    return sendSMS($phone, $message);
}
?>
