<?php
// File: result_system/header.php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user_type = $_SESSION['user_type'] ?? 'teacher';
?>

<!DOCTYPE html>
<html lang="bn">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Result Management System</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Hind Siliguri', sans-serif;
            background-color: #f8f9fc;
        }

        .navbar-custom {
            background: linear-gradient(90deg, #1a237e, #283593);
            box-shadow: 0 2px 10px rgba(0,0,0,.1);
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
            color: #fff !important;
        }

        .nav-link {
            color: rgba(255,255,255,.9) !important;
            font-weight: 500;
            transition: .3s;
        }

        .nav-link:hover {
            color: #ffc107 !important;
            transform: translateY(-2px);
        }

        .dropdown-menu {
            border: none;
            box-shadow: 0 4px 8px rgba(0,0,0,.1);
        }

        @media print {
            .navbar,
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>

<?php
/*
|--------------------------------------------------------------------------
| LIVE TEACHER PRESENCE TRACKER
|--------------------------------------------------------------------------
| এই include header.php-এ রাখা হয়েছে যাতে mark_entry.php সহ
| header.php ব্যবহার করা সকল logged-in page থেকে heartbeat যায়।
| Server-side teacher_presence_ping.php users.role check করে
| শুধু Teacher account-কে track করবে।
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/teacher_presence_tracker.php';
?>

<nav class="navbar navbar-expand-lg navbar-custom sticky-top">

    <div class="container-fluid px-4">

        <a class="navbar-brand" href="index.php">
            <i class="fas fa-graduation-cap me-2"></i>রেজাল্ট সিস্টেম
        </a>

        <button
            class="navbar-toggler text-white"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarNav"
        >
            <span
                class="navbar-toggler-icon"
                style="filter: invert(1);"
            ></span>
        </button>

        <div
            class="collapse navbar-collapse"
            id="navbarNav"
        >
            <ul class="navbar-nav ms-auto align-items-center">

                <li class="nav-item">
                    <a
                        class="nav-link"
                        href="index.php"
                    >
                        <i class="fas fa-home me-1"></i>
                        ড্যাশবোর্ড
                    </a>
                </li>

                <li class="nav-item">
                    <a
                        class="nav-link"
                        href="mark_entry.php"
                    >
                        <i class="fas fa-edit me-1"></i>
                        মার্ক এন্ট্রি
                    </a>
                </li>

                <li class="nav-item">
                    <a
                        class="nav-link"
                        href="view_result.php"
                    >
                        <i class="fas fa-table me-1"></i>
                        রেজাল্ট শিট
                    </a>
                </li>

                <li class="nav-item dropdown">

                    <a
                        class="nav-link dropdown-toggle"
                        href="#"
                        role="button"
                        data-bs-toggle="dropdown"
                    >
                        <i class="fas fa-print me-1"></i>
                        রিপোর্টস
                    </a>

                    <ul class="dropdown-menu dropdown-menu-end">

                        <li>
                            <a
                                class="dropdown-item"
                                href="print_marksheet.php"
                            >
                                মার্কশিট প্রিন্ট
                            </a>
                        </li>

                        <li>
                            <a
                                class="dropdown-item"
                                href="class_merit_list.php"
                            >
                                মেরিট লিস্ট
                            </a>
                        </li>

                    </ul>
                </li>

                <?php if ($user_type === 'admin'): ?>

                    <li class="nav-item dropdown">

                        <a
                            class="nav-link dropdown-toggle text-warning"
                            href="#"
                            role="button"
                            data-bs-toggle="dropdown"
                        >
                            <i class="fas fa-cogs me-1"></i>
                            সেটিংস
                        </a>

                        <ul class="dropdown-menu dropdown-menu-end">

                            <li>
                                <a
                                    class="dropdown-item"
                                    href="exam_setup.php"
                                >
                                    পরীক্ষা সেটআপ
                                </a>
                            </li>

                            <li>
                                <a
                                    class="dropdown-item"
                                    href="subject_setup.php"
                                >
                                    বিষয় সেটআপ
                                </a>
                            </li>

                            <li>
                                <a
                                    class="dropdown-item"
                                    href="grade_setup.php"
                                >
                                    গ্রেড সেটআপ
                                </a>
                            </li>

                            <li>
                                <hr class="dropdown-divider">
                            </li>

                            <li>
                                <a
                                    class="dropdown-item"
                                    href="assign_teacher.php"
                                >
                                    শিক্ষক নিয়োগ
                                </a>
                            </li>

                            <li>
                                <a
                                    class="dropdown-item"
                                    href="manage_teachers.php"
                                >
                                    টিচার ম্যানেজমেন্ট
                                </a>
                            </li>

                        </ul>
                    </li>

                <?php endif; ?>

                <li class="nav-item">
                    <a
                        class="nav-link"
                        href="profile.php"
                    >
                        <i class="fas fa-user-circle me-1"></i>
                        প্রোফাইল
                    </a>
                </li>

                <li class="nav-item ms-3">
                    <a
                        href="logout.php"
                        class="btn btn-danger btn-sm fw-bold shadow-sm"
                    >
                        <i class="fas fa-sign-out-alt me-1"></i>
                        লগআউট
                    </a>
                </li>

            </ul>
        </div>

    </div>

</nav>