<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if(!isset($_SESSION['admin_logged_in'])){
    header("Location: ../../login.php");
    exit;
}

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);

    // Delete query
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    if ($stmt->execute([$id])) {
        $_SESSION['message'] = "✅ User deleted successfully!";
    } else {
        $_SESSION['message'] = "❌ Failed to delete user.";
    }

    header("Location: users_list.php");
    exit;
}
?>
