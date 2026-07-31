<?php
session_start(); // সেশন শুরু করুন

// ১. সব সেশন ভেরিয়েবল খালি করুন
$_SESSION = array();

// ২. সেশনটি পুরোপুরি ধ্বংস করুন
if (session_id() != "" || isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 2592000, '/');
}
session_destroy();

// ৩. লগইন পেজে রিডাইরেক্ট করুন
header("Location: login.php");
exit();
?>