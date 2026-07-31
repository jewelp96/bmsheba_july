<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ১. ডাটাবেজ কানেকশন (পাথ এবং পোর্ট ফিক্স করা হয়েছে)
$host = '127.0.0.1'; $dbname = 'school_finance'; $user = 'root'; $pass = ''; $port = '3307';

try {
    // সরাসরি PDO কানেকশন ব্যবহার করা হয়েছে যাতে এরর হওয়ার সম্ভাবনা না থাকে
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("<h2 style='text-align:center; color:red;'>Database connection failed: " . $e->getMessage() . "</h2>"); 
}

// ২. ইউআরএল থেকে প্যারামিটার ধরা (sid খালি থাকলে এরর দিবে না)
$sid = $_GET['sid'] ?? ''; 
$txn = $_GET['txn'] ?? '';

// যদি sid বা txn খালি থাকে
if(empty($sid) || empty($txn)) {
    die("<div style='text-align:center; padding:50px;'><h2 style='color:red;'>ভুল রিকোয়েস্ট! প্রয়োজনীয় তথ্য (Student ID বা Transaction ID) পাওয়া যায়নি।</h2><p>অনুগ্রহ করে আপনার প্রোফাইল থেকে পুনরায় চেষ্টা করুন।</p></div>");
}

// ৩. ডাটাবেজ থেকে পেমেন্ট ও স্টুডেন্ট তথ্য তোলা
try {
    $stmt = $pdo->prepare("
        SELECT p.*, f.student_name, f.class, f.student_id as official_id 
        FROM payment_records p
        JOIN fees_management f ON p.student_id = f.student_id
        WHERE p.student_id = ? AND p.transaction_id = ?
    ");
    $stmt->execute([$sid, $txn]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Query Error: " . $e->getMessage());
}

if (!$payments) {
    die("<div style='text-align:center; padding:50px;'><h2 style='color:red;'>পেমেন্ট রেকর্ড পাওয়া যায়নি।</h2><p>সঠিক ট্রানজেকশন আইডি ব্যবহার করুন।</p></div>");
}

$first_row = $payments[0];
$total_paid = 0;

$fee_labels = [
    'jan' => 'জানুয়ারি বেতন', 'feb' => 'ফেব্রুয়ারি বেতন', 'mar' => 'মার্চ বেতন',
    'apr' => 'এপ্রিল বেতন', 'may' => 'মে বেতন', 'jun' => 'জুন বেতন',
    'jul' => 'জুলাই বেতন', 'aug' => 'আগস্ট বেতন', 'sep' => 'সেপ্টেম্বর বেতন',
    'oct' => 'অক্টোবর বেতন', 'nov' => 'নভেম্বর বেতন', 'dec' => 'ডিসেম্বর বেতন',
    'exam_1st_eval' => '১ম মূল্যায়ন ফি', 'exam_2nd_eval' => '২য় মূল্যায়ন ফি',
    'exam_half_yearly' => 'অর্ধ-বার্ষিকী পরীক্ষা ফি', 'exam_yearly' => 'বার্ষিক পরীক্ষা ফি',
    'attendance_fine' => 'অনুপস্থিতি জরিমানা', 'others_fee' => 'অন্যান্য ফি'
];
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>মানি রিসিট - <?php echo htmlspecialchars($txn); ?></title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f7f6; padding: 20px; }
        .receipt-card { max-width: 650px; margin: auto; background: #fff; padding: 40px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); border-top: 8px solid #0056b3; }
        .school-header { text-align: center; margin-bottom: 30px; }
        .info-section { display: flex; justify-content: space-between; margin-bottom: 25px; padding: 15px; background: #f9f9f9; border-radius: 8px; border: 1px solid #eee; }
        .fee-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .fee-table th, .fee-table td { border-bottom: 1px solid #eee; padding: 12px; text-align: left; }
        .total-row { background: #0056b3; color: #fff; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
    <div id="redirect-msg" style="margin-top: 20px; padding: 15px; background-color: #d4edda; color: #155724; border-radius: 8px; border: 1px solid #c3e6cb; text-align: center;">
    <i class="fas fa-check-circle"></i> 
    <strong>আপনার পেমেন্টটি সফল হয়েছে!</strong> <br>
    <small> ২০ সেকেন্ডের এর মধ্যে আপনাকে প্রোফাইল পেজে রিডাইরেক্ট করা হবে । প্রোফাইল পেজ থেকে আপনার রিসিপ ডাউনলোড করুন । অথবা <a href="../student_panel/student_profile.php" style="color: #155724; font-weight: bold;">এখানে ক্লিক করুন</a>।</small>
</div>

<script>
    setTimeout(function() {
        // শিক্ষার্থী প্রোফাইল পেজের সঠিক পাথ
        window.location.href = "../student_panel/student_profile.php?payment=success";
    }, 20000); // ৫০০০ মিলিসেকেন্ড = ৫ সেকেন্ড
</script>
</head>
<body>

<div class="receipt-card">
    <div class="school-header">
        <h1 style="color:#0056b3;">BM UNION SCHOOL AND COLLEGE</h1>
        <p>Bandar, Narayanganj</p>
        <div style="background:#0056b3; color:#fff; display:inline-block; padding:5px 20px; border-radius:20px;">Money Receipt</div>
    </div>

    <div class="info-section">
        <div>
            <strong>নাম:</strong> <?php echo htmlspecialchars($first_row['student_name']); ?><br>
            <strong>রোল/আইডি:</strong> <?php echo htmlspecialchars($first_row['official_id']); ?>
        </div>
        <div style="text-align:right;">
            <strong>তারিখ:</strong> <?php echo date('d-m-Y', strtotime($first_row['payment_date'])); ?><br>
            <strong>ক্লাস:</strong> <?php echo htmlspecialchars($first_row['class']); ?>
        </div>
    </div>

    <table class="fee-table">
        <thead>
            <tr>
                <th>বিবরণ</th>
                <th style="text-align:right;">পরিমাণ</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments as $pay): $total_paid += $pay['amount']; ?>
            <tr>
                <td><?php echo $fee_labels[$pay['fee_head']] ?? $pay['fee_head']; ?></td>
                <td style="text-align:right;">৳<?php echo number_format($pay['amount'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td style="text-align:right;">সর্বমোট:</td>
                <td style="text-align:right;">৳<?php echo number_format($total_paid, 2); ?></td>
            </tr>
        </tbody>
    </table>

    <div style="text-align:center; margin-top:30px;" class="no-print">
        <button onclick="window.print()" style="padding:10px 25px; background:#000; color:#fff; border:none; border-radius:5px; cursor:pointer;">রিসিট প্রিন্ট করুন</button>
    </div>
</div>

</body>
</html>