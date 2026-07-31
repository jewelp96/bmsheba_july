<?php
session_start();
// কনফিগ ফাইল ইনক্লুড
require '../config_fees.php';

// ========================================================
// 🔴 অটোমেটিক ডাটাবেস নাম ডিটেকশন (Localhost vs Live)
// ========================================================
$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');

$db_fin = $is_localhost ? 'school_finance' : 'mytkxyz1_school_finance';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance'; // স্টুডেন্ট ডাটার জন্য
// ========================================================

$id = $_GET['id'] ?? 0;
$data = null;

if($id) {
    try {
        // পেমেন্ট রেকর্ড + ফিস ম্যানেজমেন্ট (নাম/ক্লাস) + স্টুডেন্টস (সেকশন/রোল)
        // আমরা ৩টি টেবিল জয়েন করছি যাতে সব তথ্য পাওয়া যায়
        $sql = "SELECT p.*, 
                       f.student_name, f.class, 
                       st.section, st.roll_number as roll
                FROM $db_fin.payment_records p 
                JOIN $db_fin.fees_management f ON p.student_id = f.student_id 
                LEFT JOIN $db_att.students st ON p.student_id = st.id
                WHERE p.id = :id";
                
        $stmt = $pdo_finance->prepare($sql);
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch(PDOException $e) {
        die("Error: " . $e->getMessage());
    }
}

if(!$data) {
    die("<h3 style='color:red; text-align:center; margin-top:50px;'>দুঃখিত! এই রিসিটটি খুঁজে পাওয়া যায়নি।</h3>");
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Money Receipt - <?= $data['student_id'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #eef2f7; font-family: 'Segoe UI', sans-serif; }
        .receipt-box {
            max-width: 800px;
            margin: 30px auto;
            background: #fff;
            padding: 40px;
            border: 1px solid #ddd;
            box-shadow: 0 0 20px rgba(0,0,0,0.05);
            position: relative;
        }
        .school-header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #eee; padding-bottom: 20px; }
        .school-header h2 { font-weight: 800; color: #2c3e50; text-transform: uppercase; margin-bottom: 5px; }
        .school-header p { margin: 0; color: #7f8c8d; }
        
        .info-table td { padding: 5px 10px; font-size: 15px; }
        .fw-bold { font-weight: 700; color: #34495e; }
        
        .amount-box {
            border: 2px dashed #3498db;
            padding: 15px;
            text-align: center;
            background: #f0f8ff;
            margin: 20px 0;
            border-radius: 8px;
        }
        .signature-area { margin-top: 60px; display: flex; justify-content: space-between; }
        .sig-line { border-top: 1px solid #333; width: 200px; text-align: center; padding-top: 5px; font-size: 13px; }
        
        .badge-status {
            font-size: 14px; padding: 5px 12px; border-radius: 20px; 
            background: #e1f6e8; color: #27ae60; border: 1px solid #27ae60;
        }

        @media print {
            body { background: #fff; }
            .receipt-box { box-shadow: none; border: none; margin: 0; padding: 20px; }
            .no-print { display: none !important; }
            .amount-box { border: 2px solid #000; background: #fff !important; }
        }
    </style>
</head>
<body>

<div class="receipt-box">
    <div class="school-header">
        <h2>BM UNION SCHOOL & COLLEGE</h2>
        <p>Bandar, Narayanganj</p>
        <span class="badge bg-dark mt-2 px-3">MONEY RECEIPT</span>
    </div>

    <div class="row">
        <div class="col-md-7">
            <table class="info-table">
                <tr>
                    <td class="fw-bold">Student Name</td>
                    <td>: <?= htmlspecialchars($data['student_name']) ?></td>
                </tr>
                <tr>
                    <td class="fw-bold">Student ID</td>
                    <td>: <?= htmlspecialchars($data['student_id']) ?></td>
                </tr>
                <tr>
                    <td class="fw-bold">Class</td>
                    <td>: <?= htmlspecialchars($data['class']) ?></td>
                </tr>
                <tr>
                    <td class="fw-bold">Section</td>
                    <td>: <?= htmlspecialchars($data['section'] ?? 'N/A') ?></td>
                </tr>
                <tr>
                    <td class="fw-bold">Roll</td>
                    <td>: <?= htmlspecialchars($data['roll'] ?? 'N/A') ?></td>
                </tr>
            </table>
        </div>
        <div class="col-md-5 text-end">
            <table class="info-table" align="right">
                <tr>
                    <td class="fw-bold">Receipt No</td>
                    <td>: #<?= str_pad($data['id'], 6, '0', STR_PAD_LEFT) ?></td>
                </tr>
                <tr>
                    <td class="fw-bold">Date</td>
                    <td>: <?= date('d M Y', strtotime($data['payment_date'])) ?></td>
                </tr>
                <tr>
                    <td class="fw-bold">Status</td>
                    <td><span class="badge-status">PAID</span></td>
                </tr>
            </table>
        </div>
    </div>

    <hr class="my-4 text-muted">

    <div class="row justify-content-center">
        <div class="col-md-8">
            <table class="table table-bordered text-center align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Description (Fee Type)</th>
                        <th>Amount (BDT)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="text-start ps-4 py-3 text-uppercase">
                            <?= str_replace('_', ' ', $data['fee_head'] ?? $data['fee_type'] ?? 'Tuition Fee') ?>
                        </td>
                        <td class="fw-bold py-3">
                            <?= number_format($data['amount'], 2) ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="amount-box">
        <h3 class="m-0 fw-bold text-primary">Total Paid: ৳<?= number_format($data['amount'], 2) ?></h3>
        <small class="text-muted">( In Taka Only )</small>
    </div>

    <div class="signature-area">
        <div class="sig-line">
            Deposited By<br>(Student/Guardian)
        </div>
        <div class="sig-line">
            Received By<br>(Accounts Officer)
        </div>
    </div>
    
    <div class="text-center mt-5 no-print">
        <button onclick="window.print()" class="btn btn-primary px-4 fw-bold"><i class="fas fa-print me-2"></i> Print Receipt</button>
        <button onclick="window.close()" class="btn btn-secondary px-4 fw-bold ms-2">Close</button>
    </div>

</div>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

</body>
</html>