<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// নিরাপত্তা চেক
if (!isset($_SESSION['student_logged_in'])) {
    header("Location: login.php");
    exit();
}

// পাথ সংশোধন: আপনার ড্যাশবোর্ড যে কানেকশন ফাইল ব্যবহার করে সেটি দিন
require 'db_config.php'; 

$s_id = $_SESSION['student_id'];
$year = date('Y');
$student_data = null;
$error = "";

try {
    // ডাটাবেস থেকে তথ্য আনা
    $sql = "SELECT * FROM fees_management WHERE student_id = :sid AND academic_year = :year LIMIT 1";
    $stmt = $pdo_finance->prepare($sql);
    $stmt->execute([':sid' => $s_id, ':year' => $year]);
    $student_data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student_data) {
        $error = "আপনার কোনো ফি এর তথ্য পাওয়া যায়নি!";
    }
} catch (PDOException $e) {
    $error = "ডাটাবেস এরর: " . $e->getMessage();
}

// হেডার ইনক্লুড করা (আপনার সাইডবার মেনু এখানে চলে আসবে)
include 'student_header.php'; 
?>

<style>
    .card { border-radius: 15px; border: none; }
    .table thead { background: #4e73df; color: white; }
    .grand-total-section { background: #1a202c; color: #ffc107; padding: 25px; border-radius: 15px; margin-top: 20px; }
    .status-badge { font-size: 0.85rem; padding: 5px 12px; border-radius: 50px; }
</style>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="h4 text-gray-800 fw-bold"><i class="fas fa-file-invoice-dollar me-2"></i>বকেয়া রিপোর্ট - <?php echo $year; ?></h4>
        <button class="btn btn-sm btn-primary shadow-sm" onclick="window.print()"><i class="fas fa-print me-1"></i> প্রিন্ট করুন</button>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger shadow-sm border-0"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($student_data): ?>
    <div class="card p-4 mb-4 shadow-sm border-start border-primary border-5">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h5 class="mb-1 fw-bold text-primary"><?php echo $student_data['student_name']; ?></h5>
                <p class="mb-0 text-muted small">ID: <?php echo $student_data['student_id']; ?> | ক্লাস: <?php echo $student_data['class']; ?> | সেশন: <?php echo $student_data['academic_year']; ?></p>
            </div>
        </div>
    </div>

    <div class="card shadow-sm overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="text-center">
                    <tr>
                        <th class="text-start ps-4">ফি এর বিবরণ</th>
                        <th>পরিমাণ</th>
                        <th>অবস্থা (Status)</th>
                    </tr>
                </thead>
                <tbody class="text-center">
                    <?php 
                    $months = ['jan'=>'জানুয়ারি', 'feb'=>'ফেব্রুয়ারি', 'mar'=>'মার্চ', 'apr'=>'এপ্রিল', 'may'=>'মে', 'jun'=>'জুন', 'jul'=>'জুলাই', 'aug'=>'আগস্ট', 'sep'=>'সেপ্টেম্বর', 'oct'=>'অক্টোবর', 'nov'=>'নভেম্বর', 'dec'=>'ডিসেম্বর'];
                    $grand_total = 0;

                    foreach ($months as $key => $name): 
                        $amount = (float)($student_data[$key] ?? 0);
                        $grand_total += $amount;
                    ?>
                    <tr>
                        <td class="text-start ps-4 fw-medium"><?php echo $name; ?> মাসের বেতন</td>
                        <td class="fw-bold text-dark">৳ <?php echo number_format($amount, 2); ?></td>
                        <td>
                            <?php if ($amount <= 0): ?>
                                <span class="badge bg-success-subtle text-success border border-success status-badge">Paid</span>
                            <?php else: ?>
                                <span class="badge bg-danger status-badge">Due</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php 
                    $other_fees = [
                        'exam_1st_eval' => '১ম মূল্যায়ন পরীক্ষা ফি', 
                        'exam_2nd_eval' => '২য় মূল্যায়ন পরীক্ষা ফি', 
                        'exam_half_yearly' => 'অর্ধ-বার্ষিকী পরীক্ষা ফি', 
                        'exam_yearly' => 'বার্ষিকী পরীক্ষা ফি', 
                        'attendance_fine' => 'হাজিরা জরিমানা',
                        'others_fee' => 'অন্যান্য ফি'
                    ];
                    foreach ($other_fees as $col => $label):
                        $amount = (float)($student_data[$col] ?? 0);
                        $grand_total += $amount;
                    ?>
                    <tr>
                        <td class="text-start ps-4 fw-medium"><?php echo $label; ?></td>
                        <td class="fw-bold text-dark">৳ <?php echo number_format($amount, 2); ?></td>
                        <td>
                            <?php if ($amount <= 0): ?>
                                <span class="badge bg-success-subtle text-success border border-success status-badge">Paid</span>
                            <?php else: ?>
                                <span class="badge bg-danger status-badge">Due</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grand-total-section d-flex justify-content-between align-items-center shadow-lg">
        <div>
            <p class="mb-0 small text-uppercase opacity-75">মোট বকেয়া (Grand Total Due)</p>
            <h2 class="fw-bold mb-0 text-warning">৳ <?php echo number_format($grand_total, 2); ?></h2>
        </div>
        <div class="text-end">
            <p class="small mb-0 opacity-75">নির্ভুল তথ্যের জন্য অফিস যোগাযোগ করুন</p>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php 
// ফুটার ইনক্লুড করা
include 'student_footer.php'; 
?>