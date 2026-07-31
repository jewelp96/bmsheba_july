<?php
session_start();
require 'db_config.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = trim($_POST['student_id']);
    $password = trim($_POST['password']); // এটি হবে মোবাইল নাম্বার

    if (!empty($student_id) && !empty($password)) {
        // ১. অ্যাটেনডেন্স ডাটাবেজ থেকে আইডি এবং মোবাইল নাম্বার চেক করা
        $stmt = $pdo_attendance->prepare("SELECT id, name, parent_phone FROM students WHERE id = :id AND parent_phone = :phone");
        $stmt->execute([':id' => $student_id, ':phone' => $password]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($student) {
            // ২. সেশন সেট করা
            $_SESSION['student_logged_in'] = true;
            $_SESSION['student_id'] = $student['id'];
            $_SESSION['student_name'] = $student['name'];
            
            header("Location: dashboard.php");
            exit();
        } else {
            $error = "ভুল স্টুডেন্ট আইডি অথবা মোবাইল নাম্বার!";
        }
    } else {
        $error = "সবগুলো ঘর পূরণ করুন।";
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>স্টুডেন্ট লগইন | BM Union School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f7f6; display: flex; align-items: center; justify-content: center; height: 100vh; }
        .login-card { width: 100%; max-width: 400px; padding: 30px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); background: #fff; }
    </style>
</head>
<body>
    <div class="login-card">
        <h3 class="text-center mb-4 text-primary fw-bold">স্টুডেন্ট পোর্টাল</h3>
        <?php if($error): ?>
            <div class="alert alert-danger text-center small"><?php echo $error; ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label">স্টুডেন্ট আইডি (Student ID)</label>
                <input type="text" name="student_id" class="form-control" placeholder="যেমন: 316" required>
            </div>
            <div class="mb-4">
                <label class="form-label">পাসওয়ার্ড (মোবাইল নম্বর)</label>
                <input type="password" name="password" class="form-control" placeholder="আপনার দেওয়া মোবাইল নাম্বার" required>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">লগইন করুন</button>
        </form>
    </div>
</body>
</html>