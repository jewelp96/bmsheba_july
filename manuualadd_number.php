<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'teacher')) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $names = $_POST['name'];
    $roll_numbers = $_POST['roll_number'];
    $classes = $_POST['class'];
    $sections = $_POST['section'];
    $parent_phones = $_POST['parent_phone'];

    for ($i = 0; $i < count($names); $i++) {
        $name = trim($names[$i]);
        $roll_number = trim($roll_numbers[$i]);
        $class = trim($classes[$i]);
        $section = trim($sections[$i]);
        $parent_phone = trim($parent_phones[$i]);

        if ($name && $class) {
            if (substr($parent_phone, 0, 2) == '01' && strlen($parent_phone) == 11) {
                $parent_phone_formatted = '88' . substr($parent_phone, 1);
            } else {
                $parent_phone_formatted = $parent_phone;
            }

            $stmt = $pdo->prepare("INSERT INTO students (name, roll_number, class, section, parent_phone) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $roll_number, $class, $section, $parent_phone_formatted]);
        }
    }

    header('Location: manual_add.php?success=1');
    exit;
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8" />
    <title>ম্যানুয়ালি শিক্ষার্থী যোগ করুন</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <script>
        function addRow() {
            const container = document.getElementById('students-container');
            const row = document.createElement('div');
            row.classList.add('row', 'mb-3');
            row.innerHTML = `
                <div class="col-md-3">
                    <input type="text" name="name[]" class="form-control" placeholder="নাম" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="roll_number[]" class="form-control" placeholder="রোল নম্বর" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="class[]" class="form-control" placeholder="ক্লাস" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="section[]" class="form-control" placeholder="সেকশন" required>
                </div>
                <div class="col-md-3">
                    <input type="text" name="parent_phone[]" class="form-control" placeholder="অভিভাবকের ফোন" required>
                </div>
            `;
            container.appendChild(row);
        }
    </script>
</head>
<body class="bg-light">
<div class="container mt-4">
    <h2 class="mb-4 text-center">📝 ম্যানুয়ালি শিক্ষার্থী যোগ করুন</h2>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success text-center">✅ শিক্ষার্থী যোগ হয়েছে</div>
    <?php endif; ?>

    <form method="post" action="">
        <div id="students-container">
            <div class="row mb-3">
                <div class="col-md-3">
                    <input type="text" name="name[]" class="form-control" placeholder="নাম" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="roll_number[]" class="form-control" placeholder="রোল নম্বর" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="class[]" class="form-control" placeholder="ক্লাস" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="section[]" class="form-control" placeholder="সেকশন" required>
                </div>
                <div class="col-md-3">
                    <input type="text" name="parent_phone[]" class="form-control" placeholder="অভিভাবকের ফোন" required>
                </div>
            </div>
        </div>

        <div class="text-center mb-3">
            <button type="button" class="btn btn-secondary" onclick="addRow()">➕ আরো যোগ করুন</button>
        </div>

        <div class="text-center">
            <button type="submit" class="btn btn-success px-5">সেভ করুন</button>
        </div>
    </form>

    <div class="mt-3 text-center">
        <a href="dashboard.php" class="btn btn-secondary">&larr; ড্যাশবোর্ড</a>
    </div>
</div>
</body>
</html>
