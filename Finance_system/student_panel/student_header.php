<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/dist/css/all.min.css">
    <style>
        :root { --primary-color: #4e73df; }
        body { background-color: #f8f9fc; font-family: 'Nunito', sans-serif; overflow-x: hidden; }
        
        /* সাইডবার স্টাইল */
        .sidebar { min-height: 100vh; background: #4e73df; background-image: linear-gradient(180deg, #4e73df 10deg, #224abe 100%); transition: all 0.3s; z-index: 1000; }
        .nav-link { color: rgba(255,255,255,.8); font-weight: 600; padding: 15px 20px; border-bottom: 1px solid rgba(255,255,255,.1); }
        .nav-link:hover, .nav-link.active { color: #fff; background: rgba(255,255,255,.1); }

        /* মোবাইল ভিউর জন্য অফ-ক্যানভাস বা কলাপস লজিক */
        @media (max-width: 768px) {
            .sidebar { position: fixed; left: -250px; width: 250px; height: 100%; }
            .sidebar.active { left: 0; }
            .main-content { margin-left: 0 !important; }
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary d-md-none shadow-sm">
    <div class="container-fluid">
        <button class="navbar-toggler" type="button" id="sidebarToggle">
            <span class="navbar-toggler-icon"></span>
        </button>
        <a class="navbar-brand fw-bold" href="#">BM Union School</a>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <nav id="sidebarMenu" class="col-md-3 col-lg-2 d-md-block sidebar collapse px-0 shadow">
            <div class="text-white text-center py-4 d-none d-md-block">
                <i class="fas fa-university fa-2x"></i>
                <h6 class="mt-2 fw-bold">BM UNION SCHOOL</h6>
            </div>
            <div class="nav flex-column mt-3">
                <a class="nav-link active" href="dashboard.php"><i class="fas fa-fw fa-tachometer-alt me-2"></i>ড্যাশবোর্ড</a>
                <a class="nav-link" href="student_profile.php"><i class="fas fa-fw fa-file-invoice me-2"></i>Payment </a>
                <a class="nav-link" href="check_student_dues.php"><i class="fas fa-fw fa-search-dollar me-2"></i>বকেয়া চেক</a>
                <a class="nav-link" href="check_result.php"><i class="fas fa-fw fa-search-dollar me-2"></i>Result</a>
                
                <a class="nav-link text-warning" href="logout.php"><i class="fas fa-fw fa-sign-out-alt me-2"></i>লগআউট</a>
            </div>
        </nav>

        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4 main-content">