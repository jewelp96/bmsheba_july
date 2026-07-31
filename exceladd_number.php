<?php
session_start();
require 'config.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

// যদি লগইন করা না থাকে তাহলে login.php এ রিডাইরেক্ট করবে
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'teacher')) {
    header('Location: login.php');
    exit;
}

// Excel Upload কোড
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['excel_file']['tmp_name'];

        // PhpSpreadsheet লোড করতে হবে
        require 'vendor/autoload.php';

        $spreadsheet = IOFactory::load($fileTmpPath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();

        $inserted = 0;

        // প্রথম সারি সাধারণত হেডার থাকে (Name, Roll, Class, Section, Phone)
        for ($i = 1; $i < count($rows); $i++) {
            $name = trim($rows[$i][0] ?? '');
            $roll_number = trim($rows[$i][1] ?? '');
            $class = trim($rows[$i][2] ?? '');
            $section = trim($rows[$i][3] ?? '');
            $parent_phone = trim($rows[$i][4] ?? '');

            if ($name && $class) {
                // মোবাইল নাম্বার 01 দিয়ে শুরু হলে 88 যোগ করা হবে
                if (substr($parent_phone, 0, 2) == '01' && strlen($parent_phone) == 11) {
                    $parent_phone_formatted = '88' . substr($parent_phone, 1);
                } else {
                    $parent_phone_formatted = $parent_phone;
                }

                $stmt = $pdo->prepare("INSERT INTO students (name, roll_number, class, section, parent_phone) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$name, $roll_number, $class, $section, $parent_phone_formatted]);

                $inserted++;
            }
        }

        header("Location: upload_excel.php?success=$inserted");
        exit;
    } else {
        $error = "ফাইল আপলোডে সমস্যা হয়েছে!";
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Excel থেকে শিক্ষার্থী যোগ করুন</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-4">
    <h2 class="mb-4 text-center">📥 Excel থেকে শিক্ষার্থী যোগ করুন</h2>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($_GET['success']) ?> জন শিক্ষার্থী সফলভাবে যোগ হয়েছে ✅
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="" enctype="multipart/form-data" class="p-4 shadow bg-white rounded">
        <div class="mb-3">
            <label for="excel_file" class="form-label">Excel ফাইল নির্বাচন করুন</label>
            <input type="file" name="excel_file" id="excel_file" class="form-control" accept=".xls,.xlsx" required>
        </div>

        <div class="text-center">
            <button type="submit" class="btn btn-primary px-5">আপলোড করুন</button>
        </div>
    </form>

    <div class="mt-4 text-center">
        <a href="dashboard.php" class="btn btn-secondary">&larr; ড্যাশবোর্ডে ফিরে যান</a>
    </div>

    <div class="mt-5">
        <h5>📑 Excel ফাইল ফরম্যাট (হেডার সহ):</h5>
        <table class="table table-bordered">
            <thead class="table-light">
                <tr>
                    <th>Name</th>
                    <th>Roll</th>
                    <th>Class</th>
                    <th>Section</th>
                    <th>Phone</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Rahim Uddin</td>
                    <td>1</td>
                    <td>Five</td>
                    <td>A</td>
                    <td>01711111111</td>
                </tr>
                <tr>
                    <td>Karim Ali</td>
                    <td>2</td>
                    <td>Five</td>
                    <td>A</td>
                    <td>01822222222</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
