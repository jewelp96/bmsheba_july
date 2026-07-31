<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অ্যাডমিন প্যানেল | School Finance</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f8f9fa;
        }
        .navbar {
            background-color: #1e293b; /* প্রফেশনাল ডার্ক ব্লু */
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .nav-link {
            color: rgba(255,255,255,0.8) !important;
            font-weight: 500;
        }
        .nav-link:hover, .nav-link.active {
            color: #fff !important;
        }
        .offcanvas {
            background-color: #1e293b;
            color: #fff;
        }
        .offcanvas .nav-link {
            padding: 12px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark sticky-top py-3">
    <div class="container">
        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar">
            <span class="navbar-toggler-icon"></span>
        </button>

        <a class="navbar-brand fw-bold" href="dashboard.php">
            <i class="fas fa-graduation-cap me-2 text-primary"></i> FINANCE PANEL
        </a>

        <div class="collapse navbar-collapse d-none d-lg-block" id="desktopMenu">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link" href="fees_setup.php"><i class="fas fa-cog me-1"></i> Setup</a></li>
                <li class="nav-item"><a class="nav-link" href="fees_master_list.php"><i class="fas fa-file-invoice me-1"></i> Reports</a></li>
                <li class="nav-item"><a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-1"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="offcanvas offcanvas-start" tabindex="-1" id="adminSidebar">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold"><i class="fas fa-user-shield me-2"></i> অ্যাডমিন মেনু</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-0">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-home me-3"></i> ড্যাশবোর্ড</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="fees_setup.php"><i class="fas fa-coins me-3"></i> ফি সেটিংস</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="generate_monthly_fees.php"><i class="fas fa-sync me-3"></i> ফি জেনারেট</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="fees_master_list.php"><i class="fas fa-list me-3"></i> মাস্টার রিপোর্ট</a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-danger" href="logout.php"><i class="fas fa-power-off me-3"></i> লগআউট</a>
            </li>
        </ul>
    </div>
</div>