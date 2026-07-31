<?php

if (!defined('PROJECT_PATH')) {
    // আপনার লোকালহোস্ট পাথ অনুযায়ী আপডেট করা হয়েছে
    define('PROJECT_PATH', 'http://localhost/bmsheba/Finance_system/payment'); 
}

if (!defined('IS_SANDBOX')) {
    define('IS_SANDBOX', true); // স্যান্ডবক্স মোড সক্রিয়
}

if (!defined('STORE_ID')) {
    // আপনার নতুন স্টোর আইডি
    define('STORE_ID', 'akhps695d22f7d64ba'); 
}

if (!defined('STORE_PASSWORD')) {
    // আপনার নতুন স্টোর পাসওয়ার্ড
    define('STORE_PASSWORD', 'akhps695d22f7d64ba@ssl'); 
}

return [
    'success_url' => 'pg_redirection/success.php',
    'failed_url' => 'pg_redirection/fail.php',
    'cancel_url' => 'pg_redirection/cancel.php',
    'ipn_url' => 'pg_redirection/ipn.php',

    'projectPath' => PROJECT_PATH,
    'apiDomain' => IS_SANDBOX ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com',
    'apiCredentials' => [
        'store_id' => STORE_ID,
        'store_password' => STORE_PASSWORD,
    ],
    'apiUrl' => [
        'make_payment' => "/gwprocess/v4/api.php",
        'order_validate' => "/validator/api/validationserverAPI.php",
    ],
    // আপনি লোকাল পিসিতে XAMPP ব্যবহার করছেন, তাই এটি true করা হয়েছে
    'connect_from_localhost' => true, 
    'verify_hash' => true,
];