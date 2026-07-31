<?php
// প্রোজেক্টের মেইন ফোল্ডারের পাথ (URL)
$base_url = '/bmsheba/admission/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>School Admission System</title>
  
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">

  <style>
    body { background: #f4f6f9; font-family: 'Segoe UI', sans-serif; }
    
    /* Navbar Styles */
    .navbar { box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
    .navbar-brand img { height: 40px; margin-right: 10px; border-radius: 5px; background: white; padding: 2px; }
    .nav-link { font-size: 15px; font-weight: 500; }
    
    /* মোবাইল মেনু ফিক্স */
    @media (max-width: 991px) {
        .navbar-collapse { background: #0d6efd; padding: 10px; border-radius: 0 0 10px 10px; }
    }
  </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top">
  <div class="container-fluid">
    
    <a class="navbar-brand d-flex align-items-center fw-bold" href="<?php echo $base_url; ?>admin/dashboard.php">
      <img src="<?php echo $base_url; ?>public/assets/logo.png" alt="Logo">
      BM Union School & College
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse justify-content-end" id="mainNavbar">
      <ul class="navbar-nav">
        <li class="nav-item"><a class="nav-link text-white" href="<?php echo $base_url; ?>public/index.php"><i class="bi bi-house"></i> Home</a></li>
        <li class="nav-item"><a class="nav-link text-white" href="<?php echo $base_url; ?>public/application_form.php"><i class="bi bi-file-text"></i> Admission Form</a></li>
        <li class="nav-item"><a class="nav-link text-white" href="<?php echo $base_url; ?>teacher/dashboard.php"><i class="fas fa-chalkboard-teacher"></i> Teacher</a></li>
        <li class="nav-item"><a class="nav-link text-white" href="<?php echo $base_url; ?>user/login.php"><i class="bi bi-person"></i> Student Login</a></li>
       
      </ul>
    </div>
  </div>
</nav>