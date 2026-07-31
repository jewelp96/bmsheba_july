<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ১. ডাটাবেজ কানেকশন ফাইল কল করা
// fail.php আছে pg_redirection ফোল্ডারে, তাই এক ধাপ পেছনে (../) গিয়ে db_connection.php পাবে
require_once(__DIR__ . "/../db_connection.php"); 

// ২. ভেরিয়েবল মিসম্যাচ সমাধান
if (!isset($conn_integration)) {
    // db_connection.php ফাইলে যদি $conn থাকে, সেটাকেই $conn_integration হিসেবে সেট করা
    $conn_integration = isset($conn) ? $conn : null;
}

// কানেকশন চেক
if (!$conn_integration) {
    die("Database connection error: Variable not set.");
}

// ৩. SSLCommerz থেকে আসা ট্রানজেকশন আইডি ধরা
$tran_id = $_POST['tran_id'] ?? '';

if ($tran_id != "") {
    // ৪. লোকাল ডাটাবেসে অর্ডারের স্ট্যাটাস 'Failed' আপডেট করা
    $update_sql = "UPDATE school_finance.orders SET status = 'Failed' WHERE transaction_id = '$tran_id'";
    
    if ($conn_integration->query($update_sql) === TRUE) {
        $message = "দুঃখিত! আপনার পেমেন্টটি সফল হয়নি।";
    } else {
        $message = "Error updating record: " . $conn_integration->error;
    }
} else {
    $message = "অবৈধ্য ট্রানজেকশন রিকোয়েস্ট।";
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>পেমেন্ট ব্যর্থ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="card shadow border-0 text-center p-5" style="max-width: 600px; margin: auto; border-radius: 15px;">
            <div class="mb-4">
                <i class="fas fa-times-circle text-danger" style="font-size: 80px;"></i>
            </div>
            <h2 class="text-danger mb-3 fw-bold">পেমেন্ট ব্যর্থ হয়েছে!</h2>
            <p class="lead text-muted mb-4"><?php echo $message; ?></p>
            
            <?php if($tran_id): ?>
            <div class="alert alert-warning d-inline-block px-4 py-2 rounded-pill">
                <small class="fw-bold text-dark">ট্রানজেকশন আইডি: <?php echo htmlspecialchars($tran_id); ?></small>
            </div>
            <?php endif; ?>

            <div class="mt-5">
                <a href="../../student_panel/student_profile.php" class="btn btn-primary px-5 py-2 fw-bold shadow-sm rounded-pill">
                    <i class="fas fa-arrow-left me-2"></i> প্রোফাইলে ফিরে যান
                </a>
            </div>
        </div>
    </div>
</body>
</html>