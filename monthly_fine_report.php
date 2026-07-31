<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$selected_month = $_GET['month'] ?? date('Y-m');
$selected_class = $_GET['class'] ?? '';
$selected_section = $_GET['section'] ?? '';

$month_start = $selected_month . "-01";
$month_end   = date("Y-m-t", strtotime($month_start));

// =========================
//   FILTER QUERY BUILD
// =========================
$query = "
    SELECT s.id, s.name, s.class, s.section, 
           COUNT(a.id) AS total_days,
           SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS total_absent,
           SUM(a.fine_amount) AS total_fine
    FROM students s
    LEFT JOIN attendance a 
        ON s.id = a.student_id 
        AND a.attendance_date BETWEEN :start AND :end
";

$conditions = [];
$params = [
    ':start' => $month_start,
    ':end' => $month_end
];

if (!empty($selected_class)) {
    $conditions[] = "s.class = :class";
    $params[':class'] = $selected_class;
}

if (!empty($selected_section)) {
    $conditions[] = "s.section = :section";
    $params[':section'] = $selected_section;
}

if ($conditions) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " GROUP BY s.id ORDER BY s.class, s.section, s.roll_number ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<title>Monthly Fine Report</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-4">

    <h2 class="mb-4">📅 মাসিক ফাইন রিপোর্ট</h2>

    <!-- Filter Form -->
    <form class="row g-3 mb-4" method="GET">
        <div class="col-md-4">
            <label class="form-label">Month</label>
            <input type="month" name="month" class="form-control" value="<?= $selected_month ?>" required>
        </div>

        <div class="col-md-3">
            <label class="form-label">Class</label>
            <input type="number" name="class" class="form-control" placeholder="6,7,8,9,10" value="<?= $selected_class ?>">
        </div>

        <div class="col-md-3">
            <label class="form-label">Section</label>
            <input type="text" name="section" class="form-control" placeholder="A,B,C" value="<?= $selected_section ?>">
        </div>

        <div class="col-md-2 d-flex align-items-end">
            <button class="btn btn-primary w-100">Search</button>
        </div>
    </form>

    <!-- Report Table -->
    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead class="table-dark">
                <tr>
                    <th>নাম</th>
                    <th>ক্লাস</th>
                    <th>সেকশন</th>
                    <th>Absent Days</th>
                    <th>Total Fine (৳)</th>
                </tr>
            </thead>

            <tbody>
                <?php 
                $grand_total_fine = 0;

                if ($results):
                    foreach ($results as $row):
                        $grand_total_fine += $row['total_fine'];
                ?>
                <tr>
                    <td><?= htmlspecialchars($row['name']) ?></td>
                    <td><?= $row['class'] ?></td>
                    <td><?= $row['section'] ?></td>
                    <td><?= $row['total_absent'] ?></td>
                    <td><?= number_format($row['total_fine']) ?></td>
                </tr>
                <?php endforeach; else: ?>
                <tr><td colspan="5" class="text-center">কোনো ডেটা পাওয়া যায়নি</td></tr>
                <?php endif; ?>
            </tbody>

        </table>
    </div>

    <!-- Summary -->
    <div class="alert alert-info fs-5 mt-3">
        মোট ফাইন: <strong><?= number_format($grand_total_fine) ?> টাকা</strong>
    </div>

    <a href="dashboard.php" class="btn btn-secondary mt-2">⬅ ড্যাশবোর্ডে ফিরে যান</a>

</div>

</body>
</html>
