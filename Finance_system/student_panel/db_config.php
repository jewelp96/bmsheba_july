<?php
$host = 'localhost';
$user = 'root';
$pass = '';
$port = '3307';

try {
    // ফিন্যান্স ডাটাবেজ
    $pdo_finance = new PDO("mysql:host=$host;port=$port;dbname=school_finance", $user, $pass);
    // অ্যাটেনডেন্স ডাটাবেজ (যেখানে মোবাইল নাম্বার আছে)
    $pdo_attendance = new PDO("mysql:host=$host;port=$port;dbname=attendance", $user, $pass);
    
    $pdo_finance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo_attendance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>