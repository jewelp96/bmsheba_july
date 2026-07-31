<?php
require 'config.php';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $page_title ?? 'BM UNION SCHOOL AND COLLEGE'; ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
/* Mobile-friendly navbar adjustments */
.navbar-nav .nav-link { padding: .5rem 1rem; }
@media (max-width: 576px){
    .container { padding-left: 0.5rem; padding-right:0.5rem; }
}
</style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-3">
<div class="container">
  <a class="navbar-brand" href="dashboard.php">Digital Attendance System</a>
  <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
  </button>
  <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
          <li class="nav-item"><a class="nav-link" href="dashboard.php">Dahsboard</a></li>
          <li class="nav-item"><a class="nav-link" href="afternoon_attendance.php">Afternoon Absent</a></li>
          <li class="nav-item"><a class="nav-link" href="monthly_report.php">Monthly Report</a></li>
          <li class="nav-item"><a class="nav-link" href="dashboard.php">Fine Settings</a></li>
          <li class="nav-item">
              <span class="nav-link disabled">স্বাগতম, <?php echo htmlspecialchars($_SESSION['username']); ?></span>
          </li>
          <li class="nav-item">
              <a class="nav-link" href="../logout.php" onclick="return confirm('লগআউট নিশ্চিত?');">লগআউট</a>
          </li>
      </ul>
  </div>
</div>
</nav>

<div class="container">
