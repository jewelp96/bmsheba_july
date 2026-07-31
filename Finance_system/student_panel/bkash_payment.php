<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ১. প্যারামিটার সংগ্রহ
$amount = $_GET['amount'] ?? 0;
$student_id = $_GET['sid'] ?? '';

if (empty($student_id) || $amount <= 0) {
    die("Error: অবৈধ পেমেন্ট রিকোয়েস্ট।");
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>bKash Payment Simulation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #e2136e; color: white; height: 100vh; display: flex; align-items: center; justify-content: center; }
        .bkash-card { background: white; color: #333; border-radius: 15px; padding: 30px; width: 100%; max-width: 400px; text-align: center; }
        .bkash-logo { width: 150px; margin-bottom: 20px; }
    </style>
</head>
<body>

<div class="bkash-card shadow-lg">
    <img src="https://logos-download.com/wp-content/uploads/2022/01/BKash_Logo-700x286.png" class="bkash-logo">
    <h5 class="mb-3">Merchant: BM UNION SCHOOL</h5>
    <div class="alert alert-light border">
        <small class="text-muted d-block">প্রদেয় পরিমাণ</small>
        <span class="h3 fw-bold text-dark">৳<?php echo number_format($amount, 2); ?></span>
    </div>
    
    <p class="small text-muted mb-4">এটি একটি ডামি পেমেন্ট গেটওয়ে ইন্টারফেস। কনফার্ম বাটনে ক্লিক করলে ডাটাবেস আপডেট হবে।</p>
    
    <form action="payment_success_handler.php" method="POST">
        <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
        <input type="hidden" name="amount" value="<?php echo $amount; ?>">
        <input type="hidden" name="method" value="bKash">
        
        <div class="mb-3">
            <input type="text" class="form-control text-center" placeholder="আপনার বিকাশ নম্বর দিন" maxlength="11">
        </div>
        
        <button type="submit" class="btn btn-lg w-100 fw-bold" style="background: #e2136e; color: white;">
            CONFIRM PAYMENT
        </button>
    </form>
    
    <a href="student_profile.php?student_id=<?php echo $student_id; ?>" class="d-block mt-3 text-decoration-none text-muted small">ফিরে যান</a>
</div>

</body>
</html>