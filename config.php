<?php
// ১. সেশন সেফভাবে চালু করা
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ২. মেইনটেন্যান্স মোড কনফিগারেশন
$maintenance_mode = false; // মেইনটেন্যান্স বন্ধ করতে চাইলে এখানে false লিখে দিন

if ($maintenance_mode === true) {
    $role = $_SESSION['role'] ?? '';
    $current_page = basename($_SERVER['PHP_SELF']);
    
    // অ্যাডমিন ছাড়া অন্য কেউ লগইন থাকলে বা কেউ লগইন ছাড়া সাইটে ঢুকলে মেইনটেন্যান্স পেজে পাঠাবে
    // লগইন পেজ এবং মেইনটেন্যান্স পেজকে এই নিয়মের বাইরে রাখা হয়েছে
    if ($role !== 'admin' && $current_page !== 'maintenance.php' && $current_page !== 'login.php') {
        header("Location: " . "http://" . $_SERVER['HTTP_HOST'] . "/bmsheba/maintenance.php");
        exit;
    }
}

// ৩. ডাটাবেজ কানেকশন
$host = 'localhost';
$dbname = 'attendance';
$user = 'root';
$pass = '';
$port = '3307';

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>