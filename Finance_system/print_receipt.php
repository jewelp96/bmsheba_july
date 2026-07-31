<?php
session_start();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { die("সরাসরি অ্যাক্সেস নিষেধ!"); }

require 'config_fees.php';

$sid = $_POST['student_id'];
$desc = $_POST['description'];
$amt = $_POST['amount'];
$method = $_POST['method'];

// শিক্ষার্থীর তথ্য আনা
$stmt = $pdo_finance->prepare("SELECT * FROM fees_management WHERE student_id = :sid");
$stmt->execute([':sid' => $sid]);
$student = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Money Receipt - <?php echo $sid; ?></title>
    <style>
        body { font-family: 'Arial', sans-serif; background: #fff; margin: 0; padding: 20px; }
        .receipt-box { max-width: 600px; margin: auto; border: 2px solid #333; padding: 20px; position: relative; }
        .header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 20px; }
        .school-name { font-size: 24px; font-weight: bold; text-transform: uppercase; }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 10px; }
        .table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .table th, .table td { border: 1px solid #333; padding: 10px; text-align: left; }
        .footer { margin-top: 50px; display: flex; justify-content: space-between; }
        .signature { border-top: 1px solid #333; width: 150px; text-align: center; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body onload="window.print()">

<div class="receipt-box">
    <div class="header">
        <div class="school-name">আপনার স্কুলের নাম</div>
        <div>ঠিকানা: আপনার এলাকা, ঢাকা, বাংলাদেশ</div>
        <div style="font-weight: bold; margin-top: 5px; text-decoration: underline;">MONEY RECEIPT</div>
    </div>

    <div class="info-row">
        <span><strong>রিসিট নং:</strong> <?php echo time(); ?></span>
        <span><strong>তারিখ:</strong> <?php echo date('d/m/Y'); ?></span>
    </div>

    <div class="info-row">
        <span><strong>আইডি:</strong> <?php echo $student['student_id']; ?></span>
        <span><strong>নাম:</strong> <?php echo $student['student_name']; ?></span>
    </div>

    <div class="info-row">
        <span><strong>ক্লাস:</strong> <?php echo $student['class']; ?></span>
        <span><strong>পেমেন্ট মেথড:</strong> <?php echo $method; ?></span>
    </div>

    <table class="table">
        <thead>
            <tr>
                <th>বিবরণ (Description)</th>
                <th style="text-align: right;">পরিমাণ (Amount)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><?php echo $desc; ?></td>
                <td style="text-align: right;">৳<?php echo number_format($amt, 2); ?></td>
            </tr>
            <tr>
                <td style="text-align: right; font-weight: bold;">মোট টাকা:</td>
                <td style="text-align: right; font-weight: bold;">৳<?php echo number_format($amt, 2); ?></td>
            </tr>
        </tbody>
    </table>

    <div style="margin-top: 20px; font-style: italic;">
        কথায়: .........................................................................................
    </div>

    <div class="footer">
        <div class="signature">শিক্ষার্থীর স্বাক্ষর</div>
        <div class="signature">অফিসার স্বাক্ষর</div>
    </div>
</div>

<div style="text-align: center; margin-top: 20px;" class="no-print">
    <button onclick="window.print()" style="padding: 10px 20px; cursor: pointer;">প্রিন্ট করুন</button>
    <a href="generate_receipt.php" style="text-decoration: none; padding: 10px 20px; background: #eee; color: #000; border: 1px solid #ccc; margin-left: 10px;">ফিরে যান</a>
</div>

</body>
</html>