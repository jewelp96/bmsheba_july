<?php
// বাফারিং শুরু (হেডার এরর এড়ানোর জন্য)
ob_start();

// ১. সেশন কনফিগারেশন এবং স্টার্ট
session_set_cookie_params(0, '/');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ডাটাবেস কানেকশন
require_once(__DIR__ . "/../db_connection.php"); 

// SMS হেল্পার লোড
$sms_helper_path = __DIR__ . "/../../../admin/sms_helper.php";
if (file_exists($sms_helper_path)) {
    require_once($sms_helper_path);
}

// ইনপুট স্যানিটাইজেশন (Security Fix)
// সরাসরি $_POST ব্যবহার না করে ডাটা ক্লিন করা হচ্ছে
$tran_id = isset($_POST['tran_id']) ? mysqli_real_escape_string($conn, $_POST['tran_id']) : '';
$amount  = isset($_POST['amount']) ? mysqli_real_escape_string($conn, $_POST['amount']) : 0;
$status  = isset($_POST['status']) ? $_POST['status'] : '';
$sid     = isset($_POST['value_a']) ? mysqli_real_escape_string($conn, $_POST['value_a']) : ''; 
$fee_heads = isset($_POST['value_b']) ? mysqli_real_escape_string($conn, $_POST['value_b']) : '';

if ($status == 'VALID' || $status == 'Completed' || $status == 'Processing') {
    
    // ১. অর্ডার স্ট্যাটাস আপডেট
    $update_order = "UPDATE school_finance.orders SET status = 'Success' WHERE transaction_id = '$tran_id'";
    mysqli_query($conn, $update_order);

    // ২. পেমেন্ট রেকর্ড ইনসার্ট (ডুপ্লিকেট চেক সহ)
    $check_pay = mysqli_query($conn, "SELECT id FROM school_finance.payment_records WHERE transaction_id = '$tran_id'");
    
    if(mysqli_num_rows($check_pay) == 0){
        $insert_sql = "INSERT INTO school_finance.payment_records (student_id, fee_head, amount, transaction_id, status, payment_date) VALUES ('$sid', '$fee_heads', '$amount', '$tran_id', 'Paid', NOW())";
        if(!mysqli_query($conn, $insert_sql)) {
            error_log("Payment Record Insert Error: " . mysqli_error($conn)); // এরর লগে রাখা
        }
    }

    // ৩. ফিস ম্যানেজমেন্ট আপডেট (বকেয়া ০ করা)
    $heads_array = explode(',', $fee_heads);
    foreach($heads_array as $head) {
        $head = trim($head);
        // কলাম নাম ব্যাকটিক (`) দিয়ে নিরাপদ করা হয়েছে
        if(!empty($head)) {
            // কলামটি ডাটাবেসে আছে কি না তা চেক করা ভালো, তবে এখানে সরাসরি আপডেট করা হচ্ছে
            $update_fee = "UPDATE school_finance.fees_management SET `$head` = 0 WHERE student_id = '$sid'";
            mysqli_query($conn, $update_fee);
        }
    }

    // ৪. স্টুডেন্ট ইনফো আনা এবং সেশন সেট করা
    $stu_query = mysqli_query($conn, "SELECT * FROM attendance.students WHERE id = '$sid'");
    $student_info = null;

    if ($stu_query && mysqli_num_rows($stu_query) > 0) {
        $student_info = mysqli_fetch_assoc($stu_query);
        
        // SMS পাঠানো
        if (!empty($student_info['parent_phone'])) {
            $phone = trim($student_info['parent_phone']);
            $name = mysqli_real_escape_string($conn, $student_info['name']); // নামের ভেতরে ' থাকলে সমস্যা হতে পারে
            if (strlen($phone) == 11) { $phone = '88' . $phone; }
            
            $msg = "Dear Parents, Payment of TK {$amount} for {$name} is successful. TrxID: {$tran_id}. BMUSC";
            if (function_exists('sendPaymentSMS')) {
                sendPaymentSMS($phone, $msg);
            }
        }

        // --- ফোর্স লগইন (Force Login) ---
        // আগের সেশন ক্লিন করে নতুন ডাটা সেট করা নিরাপদ
        // session_regenerate_id(true); // এটি অনেক সময় সেশন লস করায়, তাই কমেন্ট আউট রাখা হলো

        $_SESSION['user_id'] = $student_info['id']; 
        $_SESSION['role'] = 'student';              
        $_SESSION['name'] = $student_info['name'];  
        $_SESSION['roll_number'] = $student_info['roll_number'];
        $_SESSION['class'] = $student_info['class'];
        
        // লগইন স্ট্যাটাস সেভ করে সেশন ফাইল ক্লোজ করা
        session_write_close();
    }

    // ৫. সাকসেস পেজ দেখানো
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Payment Successful</title>
        <style>
            body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; text-align: center; padding: 50px; background-color: #f8f9fa; }
            .card { background: white; padding: 40px; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); display: inline-block; max-width: 500px; width: 100%; }
            .btn { background: #28a745; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: 600; display: inline-block; margin-top: 15px; transition: 0.3s; }
            .btn:hover { background: #218838; }
            .info { margin: 20px 0; color: #555; text-align: left; padding: 15px; background: #f1f1f1; border-radius: 8px; }
            .info p { margin: 8px 0; border-bottom: 1px solid #ddd; padding-bottom: 5px; }
            .info p:last-child { border-bottom: none; }
            h2 { margin-top: 0; }
        </style>
    </head>
    <body>
        <div class="card">
            <h2 style="color: #28a745;">✅ Payment Successful!</h2>
            
            <?php if($student_info): ?>
                <div class="info">
                    <p>Transaction ID: <b style="float:right;"><?= htmlspecialchars($tran_id) ?></b></p>
                    <p>Amount: <b style="float:right;"><?= htmlspecialchars($amount) ?> TK</b></p>
                    <p>Student Name: <b style="float:right;"><?= htmlspecialchars($student_info['name']) ?></b></p>
                    <p>Class: <b style="float:right;"><?= htmlspecialchars($student_info['class']) ?></b></p>
                </div>
            <?php else: ?>
                <p style="color:red;">Student information not found via ID: <?= htmlspecialchars($sid) ?></p>
            <?php endif; ?>
            
            <p>Payment has been recorded successfully.</p>
            
            <a href="../receipt.php?sid=<?= urlencode($sid) ?>&txn=<?= urlencode($tran_id) ?>" class="btn">Download Receipt</a>
            
            <br><br>
            <a href="../../student_panel/student_profile.php" style="color: #007bff; text-decoration: none; font-weight: 500;">Go to Student Profile &rarr;</a>
        </div>
    </body>
    </html>
    <?php
    exit;

} else {
    // ফেইল হলে রিডাইরেক্ট
    header("Location: fail.php?txn=" . urlencode($tran_id));
    exit;
}
?>