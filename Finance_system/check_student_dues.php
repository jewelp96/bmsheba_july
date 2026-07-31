<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require 'config_fees.php';

$student_data = null;
$error = "";

if (isset($_GET['student_id'])) {
    $s_id = trim($_GET['student_id']);
    $year = date('Y');

    try {
        $sql = "SELECT * FROM fees_management WHERE student_id = :sid AND academic_year = :year LIMIT 1";
        $stmt = $pdo_finance->prepare($sql);
        $stmt->execute([':sid' => $s_id, ':year' => $year]);
        $student_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student_data) {
            $error = "ছাত্রের কোনো তথ্য পাওয়া যায়নি!";
        }
    } catch (PDOException $e) {
        $error = "ডাটাবেস এরর: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>বকেয়া রিপোর্ট | BM Union School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; }
        .card { border-radius: 12px; border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .table thead { background: #0d6efd; color: white; }
        .grand-total-section { background: #212529; color: #ffc107; padding: 25px; border-radius: 12px; margin-top: 20px; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="card p-4 mb-4 text-center">
        <h3 class="mb-4 fw-bold">শিক্ষার্থীর বকেয়া চেক</h3>
        <form method="GET" class="row g-2 justify-content-center">
            <div class="col-md-6">
                <input type="text" name="student_id" class="form-control form-control-lg" placeholder="Student ID লিখুন" required value="<?php echo htmlspecialchars($_GET['student_id'] ?? ''); ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-lg w-100">খুঁজুন</button>
            </div>
        </form>
    </div>

    <?php if ($student_data): ?>
    <div class="card p-4 mb-4 border-primary border-start border-5">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h4 class="mb-1 text-primary"><?php echo $student_data['student_name']; ?></h4>
                <p class="mb-0 text-muted">ID: <?php echo $student_data['student_id']; ?> | ক্লাস: <?php echo $student_data['class']; ?> | বছর: <?php echo $student_data['academic_year']; ?></p>
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover text-center align-middle mb-0">
                <thead>
                    <tr>
                        <th class="text-start ps-4">ফি এর বিবরণ</th>
                        <th>পরিমাণ</th>
                        <th>অবস্থা (Status)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $months = ['jan'=>'জানুয়ারি', 'feb'=>'ফেব্রুয়ারি', 'mar'=>'মার্চ', 'apr'=>'এপ্রিল', 'may'=>'মে', 'jun'=>'জুন', 'jul'=>'জুলাই', 'aug'=>'আগস্ট', 'sep'=>'সেপ্টেম্বর', 'oct'=>'অক্টোবর', 'nov'=>'নভেম্বর', 'dec'=>'ডিসেম্বর'];
                    $grand_total = 0;

                    foreach ($months as $key => $name): 
                        // সংশোধন: $key.'_salary' এর বদলে শুধু $key ব্যবহার করা হয়েছে
                        $amount = (float)($student_data[$key] ?? 0);
                        $grand_total += $amount;
                    ?>
                    <tr>
                        <td class="text-start ps-4"><?php echo $name; ?> মাসের বেতন</td>
                        <td class="fw-bold">৳<?php echo number_format($amount, 2); ?></td>
                        <td>
                            <?php if ($amount <= 0): ?>
                                <span class="badge bg-success-subtle text-success border border-success px-3">Paid</span>
                            <?php else: ?>
                                <span class="badge bg-danger px-3">Due</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php 
                    $other_fees = [
                        'exam_1st_eval' => '১ম মূল্যায়ন পরীক্ষা ফি', 
                        'exam_2nd_eval' => '২য় মূল্যায়ন পরীক্ষা ফি', 
                        'exam_half_yearly' => 'অর্ধ-বার্ষিকী পরীক্ষা ফি', 
                        'exam_yearly' => 'বার্ষিকী পরীক্ষা ফি', 
                        'others_fee' => 'অন্যান্য ফি', 
                        'attendance_fine' => 'হাজিরা জরিমানা'
                    ];
                    foreach ($other_fees as $col => $label):
                        $amount = (float)($student_data[$col] ?? 0);
                        $grand_total += $amount;
                    ?>
                    <tr>
                        <td class="text-start ps-4"><?php echo $label; ?></td>
                        <td class="fw-bold">৳<?php echo number_format($amount, 2); ?></td>
                        <td>
                            <?php if ($amount <= 0): ?>
                                <span class="badge bg-success-subtle text-success border border-success px-3">Paid</span>
                            <?php else: ?>
                                <span class="badge bg-danger px-3">Due</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grand-total-section d-flex justify-content-between align-items-center shadow">
        <div>
            <h5 class="mb-0">মোট বকেয়া পরিমাণ:</h5>
            <h2 class="fw-bold mb-0 text-warning">৳<?php echo number_format($grand_total, 2); ?></h2>
        </div>
        <button class="btn btn-warning btn-lg fw-bold px-4 rounded-pill" onclick="window.print()"><i class="fas fa-print me-2"></i>প্রিন্ট রিপোর্ট</button>
    </div>
    <?php endif; ?>
</div>

</body>
</html>