<?php
session_start();

// যদি ডেটা না থাকে, dashboard এ ফেরত পাঠাও
if (!isset($_SESSION['attendance_success'])) {
    header("Location: dashboard.php");
    exit;
}

$data = $_SESSION['attendance_success'];
unset($_SESSION['attendance_success']); // একবার দেখানোর পর মুছে দাও
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>সফলভাবে সেভ হয়েছে</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="alert alert-success text-center shadow-sm">
        <h3>✅ অ্যাটেনডেন্স সফলভাবে সেভ হয়েছে</h3>
        <p>ক্লাস: <b><?php echo htmlspecialchars($data['class']); ?></b>, 
           সেকশন: <b><?php echo htmlspecialchars($data['section']); ?></b>, 
           সেশন: <b><?php echo htmlspecialchars($data['session']); ?></b>, 
           তারিখ: <b><?php echo htmlspecialchars($data['date']); ?></b></p>
        <p>মোট <?php echo $data['sms_count']; ?> জন শিক্ষার্থীর অভিভাবককে SMS পাঠানো হয়েছে।</p>
    </div>

    <div class="card mt-4">
        <div class="card-header">📩 SMS API Responses</div>
        <div class="card-body">
            <?php if (!empty($data['api_responses'])): ?>
                <ul class="list-group">
                    <?php foreach ($data['api_responses'] as $res): ?>
                        <li class="list-group-item">
                            <strong>Number:</strong> <?php echo htmlspecialchars($res['number']); ?><br>
                            <strong>Response:</strong> <?php echo htmlspecialchars($res['response']); ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="text-muted">কোনো SMS পাঠানো হয়নি।</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="text-center mt-4">
        <a href="dashboard.php" class="btn btn-primary">⬅ ড্যাশবোর্ডে ফিরে যান</a>
    </div>
</div>

</body>
</html>
