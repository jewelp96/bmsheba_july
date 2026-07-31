<?php
// ফাইল: Finance_system/config_fees.php

// ১. অটোমেটিক সার্ভার ডিটেকশন
$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');

if ($is_localhost) {
    // ==========================================
    // 🏠 LOCALHOST SETTINGS (আপনার পিসির জন্য)
    // ==========================================
    $host = 'localhost';
    $db   = 'school_finance';
    $user = 'root';
    $pass = '';
    $port = '3307'; // আপনার লোকাল পোর্ট
} else {
    // ==========================================
    // 🌐 LIVE SERVER SETTINGS (লাইভ সাইটের জন্য)
    // ==========================================
    $host = 'localhost';
    $db   = 'mytkxyz1_school_finance';
    $user = 'mytkxyz1_school_finance'; // আগের স্ক্রিনশট থেকে পাওয়া ইউজারনেম
    $pass = 'আপনার_লাইভ_ডাটাবেসের_পাসওয়ার্ড_এখানে_দিন'; // ⚠️ এখানে আসল পাসওয়ার্ড দিন
    $port = '3306'; // লাইভ সার্ভারে সাধারণত 3306 থাকে
}

$charset = 'utf8mb4';
$dsn = "mysql:host=$host;dbname=$db;port=$port;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo_finance = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    // কানেকশন এরর হলে পরিষ্কার বার্তা
    die("<div style='color:red; text-align:center; padding:20px; font-family:sans-serif;'>
            <h3>Database Connection Error!</h3>
            <p><strong>Message:</strong> " . $e->getMessage() . "</p>
            <p><strong>Note:</strong> যদি লাইভ সার্ভারে থাকেন, তবে 'config_fees.php' ফাইলে সঠিক পাসওয়ার্ড দিয়েছেন কিনা চেক করুন।</p>
         </div>");
}
?>