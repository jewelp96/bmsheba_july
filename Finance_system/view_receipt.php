<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'config_fees.php';

// ১. ইউআরএল থেকে ডাটা নেওয়া
$student_id = isset($_GET['student_id']) ? htmlspecialchars($_GET['student_id']) : '';
$trx = isset($_GET['trx']) ? htmlspecialchars($_GET['trx']) : '';

if (empty($trx)) {
    die("<div class='alert alert-danger'>ত্রুটি: ট্রানজেকশন আইডি পাওয়া যায়নি।</div>");
}

// ২. ডাটাবেস থেকে পেমেন্টের বিস্তারিত তথ্য আনা
try {
    $stmt = $pdo_finance->prepare("SELECT * FROM payment_logs WHERE trx_id = ? LIMIT 1");
    $stmt->execute([$trx]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        die("<div class='container mt-5 text-center'>
                <h3 class='text-danger'>পেমেন্টের তথ্য খুঁজে পাওয়া যায়নি!</h3>
                <p>সম্ভবত ডাটাবেসে ট্রানজেকশন আইডিটি সেভ হয়নি।</p>
                <a href='check_student_dues.php' class='btn btn-primary'>ফিরে যান</a>
            </div>");
    }
} catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - BM UNION SCHOOL</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f8f9fa; font-family: 'Segoe UI', sans-serif; }
        .receipt-card { max-width: 750px; margin: 40px auto; background: white; border-radius: 15px; box-shadow: 0 5px 25px rgba(0,0,0,0.1); border: none; }
        .header-section { background: #1a2a6c; color: white; padding: 30px; border-radius: 15px 15px 0 0; text-align: center; }
        .body-section { padding: 40px; }
        .table-bordered { border: 1px solid #dee2e6; }
        .amount-footer { background: #f8f9fc; padding: 15px; border: 1px solid #dee2e6; border-radius: 8px; font-weight: bold; font-size: 20px; }
        @media print { .no-print { display: none; } .receipt-card { box-shadow: none; margin: 0; width: 100%; border: 1px solid #eee; } }
    </style>
</head>
<body>

<div class="container">
    <div class="receipt-card">
        <div class="header-section">
            <h2 class="fw-bold mb-1">BM UNION SCHOOL AND COLLEGE</h2>
            <p class="mb-0">Bandar, Narayanganj | Payment Receipt</p>
        </div>

        <div class="body-section">
            <div class="row mb-4">
                <div class="col-sm-6">
                    <p class="mb-1 text-muted">শিক্ষার্থীর আইডি:</p>
                    <h5 class="fw-bold"><?php echo $payment['student_id']; ?></h5>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <p class="mb-1 text-muted">তারিখ ও সময়:</p>
                    <h6 class="fw-bold"><?php echo date('d M Y, h:i A', strtotime($payment['payment_date'])); ?></h6>
                </div>
                <div class="col-12 mt-2">
                    <p class="mb-1 text-muted">ট্রানজেকশন আইডি:</p>
                    <span class="badge bg-light text-dark border p-2"><?php echo $payment['trx_id']; ?></span>
                </div>
            </div>

            <h6 class="fw-bold text-primary mb-3">পরিশোধিত ফি সমূহের বিবরণ (Itemized Breakdown):</h6>
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>বিবরণ (Particulars)</th>
                        <th class="text-end">পরিমাণ (Amount)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    if (!empty($payment['details'])) {
                        $items = explode(", ", $payment['details']); 
                        foreach ($items as $item) {
                            $parts = explode(": ", $item);
                            echo "<tr>
                                    <td>" . ($parts[0] ?? 'N/A') . "</td>
                                    <td class='text-end'>৳ " . number_format($parts[1] ?? 0, 2) . "</td>
                                  </tr>";
                        }
                    } else {
                        echo "<tr><td colspan='2' class='text-center text-muted'>কোনো বিস্তারিত তথ্য পাওয়া যায়নি।</td></tr>";
                    }
                    ?>
                </tbody>
            </table>

            <div class="amount-footer d-flex justify-content-between align-items-center mt-4">
                <span class="text-dark">সর্বমোট পরিশোধিত (Paid):</span>
                <span class="text-success">৳ <?php echo number_format($payment['amount'], 2); ?></span>
            </div>

            <div class="text-center mt-5 text-muted small">
                <p>এটি একটি ডিজিটাল পেমেন্ট রিসিট। কম্পিউটার জেনারেটেড কপির জন্য স্বাক্ষরের প্রয়োজন নেই।</p>
            </div>

            <div class="mt-4 d-flex gap-2 no-print">
                <button onclick="window.print()" class="btn btn-primary flex-grow-1 fw-bold p-2"><i class="fas fa-print me-2"></i>প্রিন্ট করুন</button>
                <a href="check_student_dues.php" class="btn btn-outline-secondary px-4 fw-bold">ফিরে যান</a>
            </div>
        </div>
    </div>
</div>

</body>
</html>