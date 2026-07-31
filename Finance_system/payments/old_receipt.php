<?php
// ১. ডাটাবেজ কানেকশন নিশ্চিত করুন
$host = 'localhost'; $dbname = 'school_finance'; $user = 'root'; $pass = ''; $port = '3307';
try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("Database error!"); }

// ২. ইউআরএল থেকে প্যারামিটার ধরুন
$sid = $_GET['sid'] ?? ''; 
$txn = $_GET['txn'] ?? $_GET['EPSTransactionId'] ?? $_GET['MerchantTransactionId'] ?? '';

// ৩. ডাটাবেজ থেকে পেমেন্ট তথ্য তোলা
$stmt = $pdo->prepare("
    SELECT p.*, f.student_name, f.class, f.student_id as official_id 
    FROM payment_records p
    JOIN fees_management f ON p.student_id = f.student_id
    WHERE f.student_id = ? AND p.transaction_id = ?
");
$stmt->execute([$sid, $txn]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$payments) {
    echo "<div style='text-align:center; padding:50px; font-family:sans-serif;'>";
    echo "<h2 style='color:red;'>পেমেন্ট রেকর্ড পাওয়া যায়নি।</h2>";
    exit;
}

$first_row = $payments[0];
$total_paid = 0;

// বাংলা লেবেল ম্যাপ
$fee_labels = [
    'jan' => 'জানুয়ারি বেতন', 'feb' => 'ফেব্রুয়ারি বেতন', 'mar' => 'মার্চ বেতন',
    'apr' => 'এপ্রিল বেতন', 'may' => 'মে বেতন', 'jun' => 'জুন বেতন',
    'jul' => 'জুলাই বেতন', 'aug' => 'আগস্ট বেতন', 'sep' => 'সেপ্টেম্বর বেতন',
    'oct' => 'অক্টোবর বেতন', 'nov' => 'নভেম্বর বেতন', 'dec' => 'ডিসেম্বর বেতন',
    'exam_1st_eval' => '১ম মূল্যায়ন ফি', 'exam_2nd_eval' => '২য় মূল্যায়ন ফি',
    'exam_half_yearly' => 'অর্ধ-বার্ষিকী পরীক্ষা ফি', 'exam_yearly' => 'বার্ষিক পরীক্ষা ফি',
    'attendance_fine' => 'অনুপস্থিতি জরিমানা (Fine)', 
    'others_fee' => 'অন্যান্য ফি'
];
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>মানি রিসিট - <?php echo htmlspecialchars($txn); ?></title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f7f6; color: #333; margin: 0; padding: 0; }
        .receipt-card { max-width: 650px; margin: 30px auto; background: #fff; padding: 40px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); border-top: 8px solid #0056b3; }
        .school-header { text-align: center; margin-bottom: 30px; }
        .school-name { margin: 0; color: #0056b3; font-size: 26px; font-weight: bold; text-transform: uppercase; }
        .school-address { margin: 5px 0; font-size: 14px; color: #666; }
        .receipt-title { display: inline-block; background: #0056b3; color: #fff; padding: 5px 20px; border-radius: 20px; font-size: 14px; margin-top: 10px; }
        .info-section { display: flex; justify-content: space-between; margin-bottom: 25px; padding: 15px; background: #f9f9f9; border-radius: 8px; border: 1px solid #eee; }
        .fee-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .fee-table th, .fee-table td { border-bottom: 1px solid #eee; padding: 15px 10px; text-align: left; }
        .fee-table th { background: #f8f9fa; color: #333; font-size: 14px; }
        .fine-row { background-color: #fff4f4; color: #d63031; font-weight: bold; }
        .total-row { background: #0056b3; color: #fff; font-weight: bold; }
        .status-paid { color: #198754; font-weight: bold; font-size: 13px; }
        .footer-note { text-align: center; margin-top: 30px; font-size: 12px; color: #888; border-top: 1px dashed #ccc; padding-top: 15px; }
        .print-btn { background: #000; color: #fff; padding: 12px 25px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; margin-top: 25px; transition: 0.3s; }
        .print-btn:hover { background: #333; }
        @media print { .no-print { display: none; } .receipt-card { margin: 0; border: none; max-width: 100%; width: 100%; } }
    </style>
</head>
<body>

<div class="receipt-card">
    <div class="school-header">
        <h1 class="school-name">BM UNION SCHOOL AND COLLEGE</h1>
        <p class="school-address">Bandar, Narayanganj</p>
        <div class="receipt-title">Money Receipt (অফিসিয়াল রিসিট)</div>
    </div>

    <div class="info-section">
        <div>
            <strong>নাম:</strong> <?php echo htmlspecialchars($first_row['student_name']); ?><br>
            <strong>রোল/আইডি:</strong> <?php echo htmlspecialchars($first_row['official_id']); ?>
        </div>
        <div style="text-align:right;">
            <strong>তারিখ:</strong> <?php echo date('d-m-Y', strtotime($first_row['payment_date'] ?? 'now')); ?><br>
            <strong>ক্লাস:</strong> <?php echo htmlspecialchars($first_row['class']); ?>
        </div>
    </div>

    <div style="margin-bottom:10px; font-size:13px; color:#555;">
        <strong>ট্রানজেকশন আইডি:</strong> <span style="font-family:monospace; background:#eee; padding:2px 5px;"><?php echo htmlspecialchars($txn); ?></span>
    </div>

    <table class="fee-table">
        <thead>
            <tr>
                <th>বিবরণ (Description)</th>
                <th style="text-align:right;">পরিমাণ (Amount)</th>
                <th style="text-align:center;">অবস্থা (Status)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments as $pay): 
                $total_paid += $pay['amount'];
                // জরিমানার জন্য আলাদা ক্লাস নির্ধারণ
                $is_fine = ($pay['fee_head'] == 'attendance_fine');
            ?>
            <tr class="<?php echo $is_fine ? 'fine-row' : ''; ?>">
                <td>
                    <?php echo $fee_labels[$pay['fee_head']] ?? ucwords(str_replace('_', ' ', $pay['fee_head'])); ?>
                    <?php if($is_fine) echo ' <small>(অ্যাটেনডেন্স)</small>'; ?>
                </td>
                <td style="text-align:right;">৳<?php echo number_format($pay['amount'], 2); ?></td>
                <td style="text-align:center;">
                    <span class="status-paid">PAID ✅</span>
                </td>
            </tr>
            <?php endforeach; ?>
            
            <tr class="total-row">
                <td style="text-align:right;">সর্বমোট সংগৃহীত টাকা:</td>
                <td style="text-align:right;">৳<?php echo number_format($total_paid, 2); ?></td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <div class="footer-note">
        * এটি একটি কম্পিউটার জেনারেটেড রিসিট। কোনো সীল বা স্বাক্ষরের প্রয়োজন নেই।<br>
        সফটওয়্যার দ্বারা পরিচালিত: <strong>BM Union School Management System</strong>
    </div>

    <div style="text-align:center;" class="no-print">
        <button onclick="window.print()" class="print-btn"><i class="fas fa-print"></i> রিসিট প্রিন্ট করুন</button>
        <br><br>
        <a href="../student_panel/dashboard.php" style="font-size:14px; color:#0056b3; text-decoration:none; font-weight:bold; border:1px solid #0056b3; padding:5px 15px; border-radius:5px; transition:0.3s;">
            ← পোর্টালে ফিরে যান
        </a>
    </div>
</div>

</body>
</html>