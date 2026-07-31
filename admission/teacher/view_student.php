<?php
session_start();
require_once "../includes/config.php";

// --- Check Login & Role ---
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    header("Location: ../login.php");
    exit;
}

if (!isset($_GET['id'])) {
    die("Invalid Student ID");
}

$student_id = $_GET['id'];

// --- Fetch Student Data ---
$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch();

if (!$student) {
    die("Student not found!");
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Student Details</title>
    <style>
        body {font-family: Arial, sans-serif; margin: 20px;}
        .box {background: #f9f9f9; padding: 20px; border-radius: 10px;}
        img {max-width: 120px; border-radius: 6px;}
    </style>
</head>
<body>
    <h2>📄 Student Admission Details</h2>
    <div class="box">
        <p><b>Name (BN):</b> <?php echo $student['student_name_bn']; ?></p>
        <p><b>Name (EN):</b> <?php echo $student['student_name_en']; ?></p>
        <p><b>Father (BN):</b> <?php echo $student['father_name_bn']; ?></p>
        <p><b>Mother (BN):</b> <?php echo $student['mother_name_bn']; ?></p>
        <p><b>Date of Birth:</b> <?php echo $student['dob']; ?></p>
        <p><b>Religion:</b> <?php echo $student['religion']; ?></p>
        <p><b>Nationality:</b> <?php echo $student['nationality']; ?></p>
        <p><b>Guardian:</b> <?php echo $student['guardian_name']; ?> (<?php echo $student['guardian_occupation']; ?>)</p>
        <p><b>Guardian Phone:</b> <?php echo $student['guardian_mobile']; ?></p>
        <p><b>Present Address:</b> <?php echo $student['present_address']; ?></p>
        <p><b>Permanent Address:</b> <?php echo $student['permanent_address']; ?></p>
        <p><b>Previous School:</b> <?php echo $student['prev_school_name']; ?> (Session: <?php echo $student['prev_class_session']; ?>)</p>
        <p><b>Documents:</b> <a href="../uploads/<?php echo $student['documents']; ?>" target="_blank">View</a></p>
        <p><b>Photo:</b><br><img src="../uploads/<?php echo $student['photo']; ?>" alt="Photo"></p>
    </div>

    <p><a href="dashboard.php">⬅ Back to Dashboard</a></p>
</body>
</html>
