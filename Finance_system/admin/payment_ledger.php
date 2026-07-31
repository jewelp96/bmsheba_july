<?php
session_start();
require '../config_fees.php';

$student_id = $_GET['student_id'] ?? '';
$transactions = [];

if (!empty($student_id)) {
    try {
        // স্টুডেন্টের নাম এবং ক্লাস পাওয়ার জন্য জয়েন কুয়েরি
        $stmt = $pdo_finance->prepare("
            SELECT t.*, s.student_name, s.class 
            FROM transactions t 
            JOIN fees_management s ON t.student_id = s.student_id 
            WHERE t.student_id = :sid 
            ORDER BY t.payment_date DESC
        ");
        $stmt->execute([':sid' => $student_id]);
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        die("Error: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>পেমেন্ট লেজার - হিস্ট্রি</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background: #f4f7f6; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .ledger-card { border-radius: 15px; border: none; box-shadow: 0 5px 15px rgba(0,0,0,0.08); }
        .table thead { background: #0d6efd; color: white; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="card ledger-card mb-4">
        <div class="card-body p-4">
            <h4 class="fw-bold mb-3 text-primary"><i class="fas fa-history me-2"></i> পেমেন্ট হিস্ট্রি চেক করুন</h4>
            <form method="GET" class="row g-2">
                <div class="col-md-9">
                    <input type="text" name="student_id" class="form-control form-control-lg" placeholder="শিক্ষার্থীর আইডি লিখুন (Ex: 2001)" value="<?= htmlspecialchars($student_id) ?>" required>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-lg w-100"><i class="fas fa-search"></i> খুঁজুন</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (!empty($student_id)): ?>
    <div class="card ledger-card">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                আইডি: <span class="text-primary"><?= htmlspecialchars($student_id) ?></span> 
                <?php if(!empty($transactions)): ?>
                    | নাম: <span class="text-success"><?= $transactions[0]['student_name'] ?></span>
                <?php endif; ?>
            </h5>
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="fas fa-print"></i> পেজ প্রিন্ট</button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">তারিখ ও সময়</th>
                            <th>ফির ধরণ</th>
                            <th>পেমেন্ট মেথড</th>
                            <th class="text-end">পরিমাণ</th>
                            <th class="text-center">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr><td colspan="5" class="text-center py-5 text-muted">এই আইডিতে কোনো পেমেন্ট রেকর্ড পাওয়া যায়নি।</td></tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $t): ?>
                            <tr>
                                <td class="ps-4"><?= date('d M Y, h:i A', strtotime($t['payment_date'])) ?></td>
                                <td>
                                    <span class="badge rounded-pill bg-light text-dark border">
                                        <?= ucfirst(str_replace('_', ' ', $t['fee_type'])) ?>
                                    </span>
                                </td>
                                <td><i class="fas fa-money-bill-wave text-success me-1"></i> <?= $t['method'] ?></td>
                                <td class="text-end fw-bold text-dark">৳<?= number_format($t['amount'], 2) ?></td>
                                <td class="text-center">
                                    <a href="receipt.php?id=<?= $t['id'] ?>" target="_blank" class="btn btn-sm btn-info text-white shadow-sm">
                                        <i class="fas fa-file-invoice"></i> রিসিট
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="text-center mt-4 no-print">
    <a href="update_manual_pay.php" class="btn btn-link text-decoration-none text-secondary">
        <i class="fas fa-arrow-left"></i> ক্যাশ কাউন্টারে ফিরে যান
    </a>
</div>

</body>
</html>