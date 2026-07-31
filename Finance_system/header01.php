<?php
// ১. সেশন শুরু
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ২. লগইন সুরক্ষা
if (!isset($_SESSION['admin_auth']) || $_SESSION['admin_auth'] !== true) {
    header("Location: login.php");
    exit();
}

require 'config_fees.php'; 
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>স্মার্ট স্কুল অ্যাডমিন প্যানেল</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <style>
        body { font-family: 'Hind Siliguri', sans-serif; background-color: #f4f7f6; overflow-x: hidden; }
        
        /* সাইডবার ডিজাইন */
        .sidebar {
            width: 250px;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            background: #2c3e50;
            color: #fff;
            z-index: 1050;
            transition: all 0.3s ease;
        }
        
        /* মোবাইল ভিউতে সাইডবার শুরুতে বামে লুকিয়ে থাকবে */
        @media (max-width: 991.98px) {
            .sidebar { left: -250px; }
            .sidebar.active { left: 0; }
            .main-content { margin-left: 0 !important; }
        }

        .sidebar .nav-link {
            color: #bdc3c7;
            padding: 12px 20px;
            font-weight: 500;
        }
        
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            color: #fff;
            background: #34495e;
            border-left: 4px solid #3498db;
        }
        
        .sidebar-heading {
            padding: 20px;
            font-size: 1.2rem;
            font-weight: bold;
            text-align: center;
            background: #1a252f;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 15px;
            min-height: 100vh;
            transition: all 0.3s ease;
        }
        
        .top-nav {
            background: #fff;
            padding: 10px 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            border-radius: 8px;
        }

        /* মোবাইল ড্রপশ্যাডো যখন মেনু ওপেন হবে */
        .overlay {
            display: none;
            position: fixed;
            width: 100vw;
            height: 100vh;
            background: rgba(0,0,0,0.5);
            z-index: 1040;
        }
        .overlay.active { display: block; }
    </style>
</head>
<body>

<div class="overlay" id="overlay"></div>

<div class="d-flex">
    <div class="sidebar" id="sidebar">
        <div class="sidebar-heading">
            <i class="fas fa-graduation-cap me-2"></i> স্মার্ট প্যানেল
        </div>
        <ul class="nav flex-column mt-3">
            <li class="nav-item">
                <a href="indexx.php" class="nav-link"><i class="fas fa-tachometer-alt me-2"></i> ড্যাশবোর্ড</a>
            </li>
            <li class="nav-item">
                <a href="http://localhost/bmsheba/login.php" class="nav-link"><i class="fas fa-user-check me-2"></i> স্টুডেন্ট হাজিরা</a>
            </li>
            <li class="nav-item">
                <a href="master_report.php" class="nav-link"><i class="fas fa-file-invoice-dollar me-2"></i> ফি মাস্টার রিপোর্ট</a>
            </li>
            <hr class="mx-3 opacity-25 text-white">
            <li class="nav-item">
                <a href="bulk_promotion.php" class="nav-link"><i class="fas fa-users me-2"></i> Promotion Generate</a>
            </li>
            <li class="nav-item">
                <a href="attendance_fine_sync.php" class="nav-link"><i class="fas fa-wallet me-2"></i> বাল্ক জরিমানা জেনারেটর</a>
            </li>
            <li class="nav-item">
    <a href="bulk_fee_generator.php" class="nav-link">
        <i class="fas fa-layer-group me-2"></i> বাল্ক বেতন জেনারেটর
    </a>
</li>
 <li class="nav-item">
    <a href="edit_student_fees.php" class="nav-link">
        <i class="fas fa-layer-group me-2"></i> Individual Fee Generator
    </a>
</li>

<li class="nav-item">
    <a href="daily_collection_report.php" class="nav-link">
        <i class="fas fa-chart-line me-2"></i> আজকের আদায় রিপোর্ট
    </a>
</li>
<li class="nav-item">
    <a href="payment_report.php" class="nav-link">
        <i class="fas fa-chart-line me-2"></i> পেমেন্ট রিপোর্ট
    </a>
</li>

<li class="nav-item">
    <a href="fees_setup.php" class="nav-link">
        <i class="fas fa-cog me-2"></i> ফি সেটআপ
    </a>
</li>

<li class="nav-item">
    <a href="edit_student_fees.php" class="nav-link">
        <i class="fas fa-user-edit me-2"></i> স্টুডেন্ট ফি এডিট
    </a>
</li>
<li class="nav-item">
    <a href="../student_panel/login.php" class="nav-link">
        <i class="fas fa-user-edit me-2"></i> স্টুডেন্ট পেমেন্ট
    </a>
</li>

<li class="nav-item">
    <a href="payment_ledger.php" class="nav-link">
        <i class="fas fa-book me-2"></i> পেমেন্ট লেজার
    </a>
</li>
<li class="nav-item">
    <a href="db_backup_restore.php" class="nav-link text-white">
        <i class="fas fa-database nav-icon"></i>
        <p>ডাটাবেস ব্যাকআপ</p>
    </a>
</li>
            <li class="nav-item mt-5">
                <a href="logout.php" class="nav-link text-danger fw-bold"><i class="fas fa-sign-out-alt me-2"></i> লগআউট</a>
            </li>
            <li class="nav-item">
    <a href="change_password.php" class="nav-link"><i class="fas fa-key me-2"></i> পাসওয়ার্ড পরিবর্তন</a>
</li>
        </ul>
    </div>

    <div class="main-content w-100">
        <div class="top-nav d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <button class="btn btn-light border d-lg-none me-3" id="menuBtn">
                    <i class="fas fa-bars"></i>
                </button>
                <h5 class="m-0 d-none d-md-block fw-bold">স্কুল ম্যানেজমেন্ট</h5>
            </div>
            
            <div class="user-info d-flex align-items-center">
                <div class="text-end me-2 d-none d-sm-block">
                    <span class="d-block small fw-bold text-primary">স্বাগতম</span>
                    <span class="small text-muted"><?php echo $_SESSION['admin_name'] ?? 'অ্যাডমিন'; ?></span>
                </div>
                <img src="https://ui-avatars.com/api/?name=Admin&background=4e73df&color=fff" width="40" class="rounded-circle shadow-sm border">
            </div>
        </div>

<script>
    const menuBtn = document.getElementById('menuBtn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('overlay');

    menuBtn.addEventListener('click', () => {
        sidebar.classList.add('active');
        overlay.classList.add('active');
    });

    overlay.addEventListener('click', () => {
        sidebar.classList.remove('active');
        overlay.classList.remove('active');
    });
</script>