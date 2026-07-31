<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

$student_id = $_SESSION['student_id'] ?? null;
$user_name  = $_SESSION['user_name'] ?? "User";

$student = null;
if ($student_id) {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>User Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background:#f4f6f9; }
.sidebar { height:100vh; position:fixed; left:0; top:0; width:240px; background:#343a40; color:#fff; padding-top:20px; }
.sidebar a { color:#ddd; text-decoration:none; display:block; padding:10px 20px; }
.sidebar a:hover { background:#495057; color:#fff; }
.content { margin-left:250px; padding:20px; }
footer { background:#343a40; color:#fff; text-align:center; padding:10px; margin-top:30px; }
@media(max-width:768px){ .sidebar { position:relative; height:auto; width:100%; } .content { margin-left:0; } }
.card-custom { background:#fff; border-radius:10px; box-shadow:0 4px 8px rgba(0,0,0,0.1); }
</style>
</head>
<body>
<div class="sidebar">
    <h4 class="text-center">User Panel</h4>
    <a href="dashboard.php">🏠 Dashboard</a>
    <a href="logout.php">🚪 Logout</a>
</div>

<div class="content">
<h2 class="mb-4">Welcome, <?= htmlspecialchars($user_name) ?></h2>

<?php if ($student): ?>
<div class="card card-custom mb-3 p-3">
    <h5 class="mb-3 text-primary">🎓 Student Details</h5>
    <p><strong>Student Name:</strong> <?= htmlspecialchars($student['student_name_en']) ?></p>
    <p><strong>Father's Name:</strong> <?= htmlspecialchars($student['father_name_en']) ?></p>
    <p><strong>Mother's Name:</strong> <?= htmlspecialchars($student['mother_name_en']) ?></p>
    <p><strong>DOB:</strong> <?= htmlspecialchars($student['dob']) ?></p>
    <p><strong>Guardian Mobile:</strong> <?= htmlspecialchars($student['guardian_mobile']) ?></p>
    <p><strong>Status:</strong> <?= htmlspecialchars($student['status']) ?></p>

    <hr>
    <h5 class="text-success">📄 Download Documents</h5>

    <?php if (!empty($student['form_pdf'])): ?>
        <a href="downloads.php?file=form_pdf" class="btn btn-success mb-2">📄 Download Form PDF</a><br>
    <?php else: ?>
        <p class="text-muted">❌ Form PDF not available yet.</p>
    <?php endif; ?>

    <?php if (!empty($student['admit_pdf'])): ?>
        <a href="downloads.php?file=admit_pdf" class="btn btn-primary mb-2">🎫 Download Admit Card</a><br>
    <?php else: ?>
        <p class="text-muted">❌ Admit Card not available yet.</p>
    <?php endif; ?>
</div>
<?php else: ?>
<div class="alert alert-warning text-center">
    ⚠️ No student data available for you.
</div>
<?php endif; ?>
</div>

<footer>
  <p>© <?= date("Y") ?> School Admission System - All Rights Reserved.</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
