<?php
session_start();
if (!isset($_SESSION['student_logged_in'])) {
    header("Location: login.php");
    exit();
}

// ১. প্রথমে ডাটাবেস এবং ডাটা ক্যালকুলেশন করুন
require 'db_config.php';

$s_id = $_SESSION['student_id'] ?? 'N/A';
$s_name = $_SESSION['student_name'] ?? 'Student';

// ডাটাবেস থেকে তথ্য আনা
$stmt = $pdo_finance->prepare("SELECT * FROM fees_management WHERE student_id = :sid");
$stmt->execute([':sid' => $s_id]);
$fees = $stmt->fetch(PDO::FETCH_ASSOC);

// ভেরিয়েবলগুলো আগে ডিফাইন (Initialize) করে নিন
$grand_total_due = 0;
$total_paid_months = 0;
$exam_fees_due = 0;
$fine_due = 0;

if ($fees) {
    // জরিমানা সেট করা
    $fine_due = (float)($fees['attendance_fine'] ?? 0);
    
    $months = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
    foreach($months as $m) {
        if((float)($fees[$m] ?? 0) <= 0) {
            $total_paid_months++;
        } else {
            $grand_total_due += (float)$fees[$m];
        }
    }

    $exams = ['exam_1st_eval', 'exam_2nd_eval', 'exam_half_yearly', 'exam_yearly'];
    foreach($exams as $ex) {
        $exam_val = (float)($fees[$ex] ?? 0);
        $exam_fees_due += $exam_val;
        $grand_total_due += $exam_val;
    }
    
    // গ্র্যান্ড টোটালে জরিমানা এবং অন্যান্য ফি যোগ করা
    $grand_total_due += $fine_due + (float)($fees['others_fee'] ?? 0);
}

// ২. সব ক্যালকুলেশন শেষ হওয়ার পর হেডার ইনক্লুড করুন
include 'student_header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 px-2">
    <h4 class="h4 text-gray-800 fw-bold mb-2 mb-md-0">স্বাগতম, <?php echo htmlspecialchars($s_name); ?>!</h4>
    <span class="badge bg-white text-primary shadow-sm p-2 border align-self-start">আইডি: <?php echo htmlspecialchars($s_id); ?></span>
</div>

<div class="row g-3 mb-4 px-2">
    <div class="col-6 col-md-4 col-xl-3">
        <div class="card shadow-sm border-start border-warning border-4 h-100 py-2">
            <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1" style="font-size: 0.7rem;">মোট বকেয়া</div>
                <div class="h5 mb-0 fw-bold text-gray-800">৳<?php echo number_format($grand_total_due); ?></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <div class="card shadow-sm border-start border-success border-4 h-100 py-2">
            <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-success text-uppercase mb-1" style="font-size: 0.7rem;">পরিশোধিত মাস</div>
                <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_paid_months; ?> মাস</div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <div class="card shadow-sm border-start border-danger border-4 h-100 py-2">
            <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-danger text-uppercase mb-1" style="font-size: 0.7rem;">জরিমানা (Fine)</div>
                <div class="h5 mb-0 fw-bold text-gray-800">৳<?php echo number_format($fine_due); ?></div>
            </div>
        </div>
    </div>
    
    <div class="col-6 col-md-4 col-xl-3">
        <div class="card shadow-sm border-start border-info border-4 h-100 py-2">
            <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-info text-uppercase mb-1" style="font-size: 0.7rem;">পরীক্ষার ফি</div>
                <div class="h5 mb-0 fw-bold text-gray-800">৳<?php echo number_format($exam_fees_due); ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4 border-0 mx-2">
    <div class="card-header py-3 bg-white">
        <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-info-circle me-2"></i>নির্দেশিকা</h6>
    </div>
    <div class="card-body">
        <p class="mb-0 text-muted small">আপনার বিস্তারিত ফি রিপোর্ট দেখতে বাম পাশের <b>"পুরো রিপোর্ট"</b> মেনুতে ক্লিক করুন।</p>
    </div>
</div>

<?php include 'student_footer.php'; ?>

<script>
    if(document.getElementById('sidebarToggle')){
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebarMenu').classList.toggle('active');
        });
    }
</script>