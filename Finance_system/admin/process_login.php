<?php
session_start();
require '../config_fees.php'; 

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $user = $_POST['username'];
    $pass = $_POST['password'];

    // ইউজার চেক করা
    $stmt = $pdo_finance->prepare("SELECT * FROM admin_users WHERE username = :u");
    $stmt->execute(['u' => $user]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($pass, $admin['password'])) {
        // সেশন ডাটা সেট করা
        $_SESSION['admin_auth'] = true;
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_name'] = $admin['full_name'];
        
        header("Location: indexx.php"); 
        exit();
    } else {
        header("Location: login.php?error=invalid");
        exit();
    }
}
?>