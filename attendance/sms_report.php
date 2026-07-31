<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$sms_log = $_SESSION['sms_log'] ?? null;
unset($_SESSION['sms_log']);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>এসএমএস রিপোর্ট</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <h2 class="mb-4 text-center">📩 এসএমএস রিপোর্ট</h2>

    <?php if ($sms_log && !empty($sms_log['students'])): ?>
        <div class="alert alert-info text-center">
            <?php echo htmlspecialchars($sms_log['summary']); ?>
        </div>

        <table class="table table-bordered table-striped">
            <thead class="table-dark">
                <tr>
                    <th>শিক্ষার্থীর নাম</th>
                    <th>রোল</th>
                    <th>ক্লাস</th>
                    <th>শাখা</th>
                    <th>অভিভাবকের নাম্বার</th>
                    <th>স্ট্যাটাস</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sms_log['students'] as $student): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($student['name']); ?></td>
                        <td><?php echo htmlspecialchars($student['roll_number']); ?></td>
                        <td><?php echo htmlspecialchars($student['class']); ?></td>
                        <td><?php echo htmlspecialchars($student['section']); ?></td>
                        <td><?php echo htmlspecialchars($student['parent_phone']); ?></td>
                        <td>
                            <?php if ($student['status'] == 'success'): ?>
                                <span class="badge bg-success">✅ SMS সফল</span>
                            <?php else: ?>
                                <span class="badge bg-danger">❌ SMS ব্যর্থ</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="text-center mt-3">
            <a href="dashboard.php" class="btn btn-primary">⬅ ড্যাশবোর্ডে ফিরে যান</a>
            <button onclick="window.print()" class="btn btn-success">🖨 প্রিন্ট</button>
        </div>

    <?php else: ?>
        <div class="alert alert-warning text-center">🚫 কোনো SMS রিপোর্ট পাওয়া যায়নি।</div>
        <div class="text-center">
            <a href="dashboard.php" class="btn btn-primary">⬅ ড্যাশবোর্ডে ফিরে যান</a>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
