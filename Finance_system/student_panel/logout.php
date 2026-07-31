<?php
// ১. সেশন শুরু করা
session_start();

// ২. সেশনের সব ডাটা মুছে ফেলা
$_SESSION = array();

// ৩. সেশন কুকি ডিলিট করা (ব্রাউজারের জন্য অতিরিক্ত নিরাপত্তা)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// ৪. সেশন ধ্বংস করা
session_destroy();

// ৫. লগইন পেজে রিডাইরেক্ট করা
header("Location: login.php");
exit();
?>