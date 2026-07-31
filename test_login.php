<?php
require 'config.php';

$username = 'root'; // এখানে ডাটাবেজে থাকা ইউজারের নাম লিখো
$password = '';   // এখানে ডাটাবেজে থাকা ইউজারের পাসওয়ার্ড লিখো

$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user) {
    echo "User found in DB.<br>";

    // যদি পাসওয়ার্ড হ্যাশ করা থাকে
    if (password_verify($password, $user['password'])) {
        echo "✅ Password match (hashed)";
    }
    // যদি প্লেইন টেক্সট পাসওয়ার্ড হয়
    elseif ($password === $user['password']) {
        echo "✅ Password match (plain text)";
    }
    else {
        echo "❌ Password mismatch";
    }

    echo "<br>DB stored password: " . $user['password'];
} else {
    echo "❌ User not found";
}
?>
