<?php
// আপনার ডাটাবেজ ইনফরমেশন অনুযায়ী আপডেট করা হয়েছে
$host = 'localhost';
$user = 'root'; // '<DB_USERNAME>' এর বদলে এটি দিন
$pass = '';     // আপনার পাসওয়ার্ড খালি, তাই এটি দিন
$db   = 'school_finance'; // আপনার ডাটাবেজের নাম
$port = '3307'; // আপনার বর্তমান পোর্ট নাম্বার

// mysqli কানেকশন (পোর্টের তথ্য সহ)
$conn = mysqli_connect($host, $user, $pass, $db, $port);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}
?>