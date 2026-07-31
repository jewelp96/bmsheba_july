<?php
// ১. এরর রিপোর্টিং জোর করে অন করা (সাদা পেজ সমস্যা ধরার জন্য)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ডিবাগ মেসেজ
echo "";

// ২. ডাটাবেজ ফাইল খোঁজা
$path = __DIR__ . "/../db_connection.php";

if (!file_exists($path)) {
    die("<h3 style='color:red'>Error: db_connection.php ফাইলটি খুঁজে পাওয়া যাচ্ছে না! <br> Path: $path</h3>");
}

require_once($path);

// ৩. কানেকশন ভেরিয়েবল চেক করা
if (!isset($conn_integration)) {
    if (isset($conn)) {
        $conn_integration = $conn;
    } elseif (isset($con)) {
        $conn_integration = $con;
    } elseif (isset($mysqli)) {
        $conn_integration = $mysqli;
    } else {
        // কানেকশন ভেরিয়েবল না পেলে ভেরিয়েবলের লিস্ট দেখানো
        echo "<pre>";
        echo "Database connected but variable name mismatch. Available variables:\n";
        print_r(array_keys(get_defined_vars()));
        echo "</pre>";
        die("<h3 style='color:red'>Error: ডাটাবেজ কানেকশন ভেরিয়েবল পাওয়া যায়নি ($conn বা $conn_integration নামে নেই)।</h3>");
    }
}

// ৪. SSLCommerz থেকে আসা তথ্য
$tran_id = $_POST['tran_id'] ?? '';
$message = "পেমেন্ট বাতিল করা হয়েছে।";

if ($tran_id != "") {
    // অর্ডার আপডেট করা
    $update_sql = "UPDATE school_finance.orders SET status = 'Cancelled' WHERE transaction_id = '$tran_id'";
    
    if ($conn_integration->query($update_sql) === TRUE) {
        $message = "আপনার পেমেন্ট রিকোয়েস্টটি সফলভাবে বাতিল করা হয়েছে।";
    } else {
        $message = "Error updating record: " . $conn_integration->error;
    }
} else {
    // ডিবাগিং এর জন্য (যদি পোস্ট রিকোয়েস্ট না থাকে)
    // $message = "সতর্কতা: কোনো ট্রানজেকশন আইডি পাওয়া যায়নি (Direct Access)।";
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>পেমেন্ট বাতিল</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="card shadow border-0 text-center p-5" style="max-width: 600px; margin: auto; border-radius: 15px;">
            <div class="mb-4">
                <i class="fas fa-ban text-warning" style="font-size: 80px;"></i>
            </div>
            <h2 class="text-warning mb-3 fw-bold">পেমেন্ট বাতিল!</h2>
            <p class="lead text-muted mb-4"><?php echo $message; ?></p>
            
            <?php if($tran_id): ?>
            <div class="alert alert-light border d-inline-block px-4 py-2 rounded-pill">
                <small class="text-muted">TXN ID: <?php echo htmlspecialchars($tran_id); ?></small>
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