<?php
// আপনার প্রজেক্টের বেস ইউআরএল নির্ধারণ করুন
// যদি লোকালহোস্টে চালান তবে নিচের মতো হবে
$base_url = "http://localhost/bmsheba/"; 

// গুরুত্বপূর্ণ ফোল্ডারের পাথগুলো ডিফাইন করা
define('ROOT_URL', $base_url);
define('ADMIN_URL', $base_url . 'admin/');
define('ATT_URL', $base_url . 'attendance/');
define('FINANCE_URL', $base_url . 'finance/');
define('ASSETS_URL', $base_url . 'assets/'); // CSS, JS এর জন্য

// ফাইল পাথের জন্য সহজ ফাংশন
function base_url($path = '') {
    return ROOT_URL . $path;
}
?>