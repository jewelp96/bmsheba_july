<?php
// File: result_system/header_teacher.php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Panel - School Result System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; }
        .navbar-teacher { background: #2c3e50; }
        .navbar-teacher .navbar-brand,
        .navbar-teacher .nav-link { color: #ecf0f1; }
        .navbar-teacher .nav-link:hover { color: #f1c40f; }
        @media print { .navbar, .no-print { display: none !important; } }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-teacher shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="teacher_dashboard.php">
            <i class="fas fa-chalkboard-teacher"></i> টিচার প্যানেল
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon" style="filter: invert(1);"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link" href="teacher_dashboard.php"><i class="fas fa-home"></i> ড্যাশবোর্ড</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="mark_entry_subject.php"><i class="fas fa-edit"></i> বিষয়ভিত্তিক মার্ক</a>
                </li>

                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-tie"></i> ক্লাস টিচার জোন
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="mark_entry_class_teacher.php">মার্কস আপডেট</a></li>
                        <li><a class="dropdown-item" href="print_marksheet_ct.php">মার্কশিট প্রিন্ট</a></li>
                        <li><a class="dropdown-item" href="print_tabulation_ct.php">ট্যাবুলেশন শিট</a></li>
                        <li><a class="dropdown-item" href="2result_analysis.php">রেজাল্ট বিশ্লেষণ</a></li>
                    </ul>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="profile.php">
                        <i class="fas fa-user-circle"></i> আমার প্রোফাইল
                    </a>
                </li>

                <li class="nav-item ms-lg-2">
                    <a class="nav-link btn btn-danger btn-sm text-white px-3" href="logout.php">
                        <i class="fas fa-sign-out-alt"></i> লগআউট
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>
<div class="container-fluid mt-4">
