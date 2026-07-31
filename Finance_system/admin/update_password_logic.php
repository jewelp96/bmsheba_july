<?php
session_start();
require '../config_fees.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $admin_id = $_SESSION['admin_id'];
    $old_pass = $_POST['old_password'];
    $new_pass = password_hash($_POST['new_password'], PASSWORD_DEFAULT);

    // বর্তমান পাসওয়ার্ড চেক করা
    $stmt = $pdo_finance->prepare("SELECT password FROM admin_users WHERE id = :id");
    $stmt->execute(['id' => $admin_id]);
    $user = $stmt->fetch();

    if ($user && password_verify($old_pass, $user['password'])) {
        // নতুন পাসওয়ার্ড আপডেট করা
        $update = $pdo_finance->prepare("UPDATE admin_users SET password = :p WHERE id = :id");
        $update->execute(['p' => $new_pass, 'id' => $admin_id]);
        
        header("Location: change_password.php?success=1");
    } else {
        header("Location: change_password.php?error=1");
    }
    exit();
}
?>