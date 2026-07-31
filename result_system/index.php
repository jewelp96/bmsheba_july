<?php
// ফাইল: Result_system/index.php
session_start();

// ১. লগইন চেক
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// ২. রোল চেক করে পাঠানো
$user_type = $_SESSION['user_type'] ?? 'teacher';

if($user_type == 'admin') {
    // অ্যাডমিন হলে অ্যাডমিন প্যানেলে যাবে (অ্যাডমিন ড্যাশবোর্ড ফাইলটি admin_dashboard.php নামে বানাতে পারেন অথবা আগের কোড রাখতে পারেন)
    header("Location: admin_dashboard.php"); 
} else {
    // টিচার হলে টিচার ড্যাশবোর্ডে যাবে
    header("Location: teacher_dashboard.php");
}
exit;
?>