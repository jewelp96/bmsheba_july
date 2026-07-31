<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ১. common_links.php ইনক্লুড করা (এটি রুট ফোল্ডারে আছে)
require_once dirname(__DIR__) . '/common_links.php';

// ২. অথেন্টিকেশন চেক (যদি সেশন না থাকে তবে রুটে থাকা login.php তে পাঠাবে)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . ROOT_URL . 'login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f4f6f9;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="<?= ADMIN_URL ?>admin_dashboard.php">
            Admin Panel
        </a>

        <div class="ms-auto">
            <span class="text-white me-3">
                👤 <?php echo htmlspecialchars($_SESSION['username']); ?>
            </span>
            <a href="<?= ROOT_URL ?>logout.php" class="btn btn-sm btn-danger">Logout</a>
        </div>
    </div>
</nav>

<div class="container">

<?php if (!empty($message)): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>