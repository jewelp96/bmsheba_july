<?php
require_once __DIR__ . '/../config/database.php';

// SSLCommerz ফেইল বা ক্যানসেল করলে POST মেথডে tran_id পাঠায়
if (isset($_POST['tran_id'])) {
    $tran_id = $_POST['tran_id']; // এটিই আমাদের application_no

    try {
        // পেমেন্ট স্ট্যাটাস 'Failed' করে দেওয়া হচ্ছে
        $stmt = $pdo->prepare("UPDATE students SET payment_status = 'Failed' WHERE application_no = ?");
        $stmt->execute([$tran_id]);
        
    } catch (Exception $e) {
        // এরর থাকলে লগ করা যেতে পারে
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Failed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .fail-card {
            max-width: 500px;
            margin: 80px auto;
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            background: white;
        }
        .icon-box {
            font-size: 60px;
            color: #dc3545;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="card fail-card text-center p-5">
        <div class="icon-box">❌</div>
        
        <h2 class="text-danger fw-bold">পেমেন্ট ব্যর্থ হয়েছে!</h2>
        <p class="text-muted">
            দুঃখিত! পেমেন্ট সম্পন্ন করা সম্ভব হয়নি অথবা আপনি বাতিল করেছেন।<br>
            আপনার আবেদনের পেমেন্ট স্ট্যাটাস <b>Failed</b> হিসেবে মার্ক করা হয়েছে।
        </p>
        
        <hr>

        <div class="d-grid gap-2">
            <a href="application_form.php" class="btn btn-warning fw-bold text-white">
                আবার চেষ্টা করুন
            </a>
            <a href="../index.php" class="btn btn-outline-secondary">
                হোমে ফিরে যান
            </a>
        </div>
    </div>
</div>

</body>
</html>