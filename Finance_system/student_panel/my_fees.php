<?php
session_start();
require '../config_fees.php';

// স্টুডেন্ট আইডি সেশন থেকে নেওয়া (লগইন করা না থাকলে ২৫৬০ দিয়ে টেস্ট করুন)
if (!isset($_SESSION['student_id'])) {
    $_SESSION['student_id'] = 2560; 
}
$student_id = $_SESSION['student_id'];

try {
    $stmt = $pdo_finance->prepare("SELECT * FROM fees_management WHERE student_id = :sid");
    $stmt->execute([':sid' => $student_id]);
    $fees = $stmt->fetch();

    // মোট বকেয়া ক্যালকুলেট করা (ডাটাবেজে কলাম না থাকলেও এরর আসবে না)
    $calculated_total = 0;
    if ($fees) {
        $month_cols = ['jan_salary','feb_salary','mar_salary','apr_salary','may_salary','jun_salary','jul_salary','aug_salary','sep_salary','oct_salary','nov_salary','dec_salary'];
        foreach($month_cols as $m) {
            $calculated_total += (float)($fees[$m] ?? 0);
        }
        $calculated_total += (float)($fees['attendance_fine'] ?? 0);
        $calculated_total += (float)($fees['exam_1st_eval'] ?? 0);
        $calculated_total += (float)($fees['exam_half_yearly'] ?? 0);
        $calculated_total += (float)($fees['exam_yearly'] ?? 0);
        $calculated_total += (float)($fees['others_fee'] ?? 0);
    }

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>আমার ফি রিপোর্ট</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .fee-card { border-radius: 15px; border: none; transition: 0.3s; }
        .fee-card:hover { transform: translateY(-5px); }
        .status-badge { font-size: 0.7rem; padding: 5px 12px; }
        .profile-card { background: linear-gradient(45deg, #212529, #343a40); border-radius: 20px; }
    </style>
</head>
<body>

<div class="container py-4">
    <?php if (!$fees): ?>
        <div class="text-center py-5">
            <i class="fas fa-exclamation-triangle text-warning fa-3x mb-3"></i>
            <h4 class="text-muted">আপনার ফি সংক্রান্ত কোনো তথ্য ডাটাবেজে নেই।</h4>
            <a href="dashboard.php" class="btn btn-primary mt-3 rounded-pill px-4">ফিরে যান</a>
        </div>
    <?php else: ?>
        
        <div class="card fee-card profile-card text-white mb-4 shadow">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h3 class="mb-1 fw-bold"><?php echo htmlspecialchars($fees['student_name']); ?></h3>
                        <p class="mb-0 opacity-75">আইডি: <?php echo $student_id; ?> | ক্লাস: <?php echo $fees['class']; ?></p>
                    </div>
                    <div class="text-end">
                        <small class="opacity-75">সর্বমোট বকেয়া</small>
                        <h2 class="fw-bold text-warning mb-0">৳<?php echo number_format($calculated_total, 2); ?></h2>
                    </div>
                </div>
            </div>
        </div>

        <h5 class="fw-bold mb-3 text-secondary"><i class="fas fa-file-invoice-dollar me-2 text-primary"></i> বকেয়া ফির তালিকা (Due List)</h5>
        
        <div class="row g-3">
            <?php 
            $has_due = false;

            // ১. ১২ মাসের বেতন লুপ
            $months = [
                'jan' => 'জানুয়ারি', 'feb' => 'ফেব্রুয়ারি', 'mar' => 'মার্চ', 'apr' => 'এপ্রিল', 
                'may' => 'মে', 'jun' => 'জুন', 'jul' => 'জুলাই', 'aug' => 'আগস্ট', 
                'sep' => 'সেপ্টেম্বর', 'oct' => 'অক্টোবর', 'nov' => 'নভেম্বর', 'dec' => 'ডিসেম্বর'
            ];

            foreach($months as $key => $name): 
                $amt = (float)($fees[$key.'_salary'] ?? 0);
                if($amt > 0): 
                    $has_due = true;
            ?>
                <div class="col-md-4">
                    <div class="card fee-card shadow-sm bg-white h-100 border-start border-primary border-4">
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-3">
                                <span class="fw-bold"><?php echo $name; ?> বেতন</span>
                                <span class="badge bg-danger status-badge rounded-pill shadow-sm">বকেয়া</span>
                            </div>
                            <h3 class="fw-bold text-dark">৳<?php echo number_format($amt, 2); ?></h3>
                            <button class="btn btn-sm btn-outline-primary w-100 mt-2 rounded-pill">Pay Now</button>
                        </div>
                    </div>
                </div>
            <?php endif; endforeach; ?>

            <?php 
            $fine = (float)($fees['attendance_fine'] ?? 0);
            if($fine > 0): 
                $has_due = true;
            ?>
                <div class="col-md-4">
                    <div class="card fee-card shadow-sm bg-white h-100 border-start border-danger border-4">
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-3">
                                <span class="fw-bold text-danger">অনুপস্থিতি জরিমানা</span>
                                <span class="badge bg-danger status-badge rounded-pill">Due</span>
                            </div>
                            <h3 class="fw-bold text-danger">৳<?php echo number_format($fine, 2); ?></h3>
                            <p class="small text-muted mb-0">অ্যাটেনডেন্স থেকে যুক্ত</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php 
            $exam_fees = ['exam_1st_eval' => '১ম মূল্যায়ন', 'exam_half_yearly' => 'অর্ধ-বার্ষিক', 'exam_yearly' => 'বার্ষিক পরীক্ষা'];
            foreach($exam_fees as $col => $label):
                $e_amt = (float)($fees[$col] ?? 0);
                if($e_amt > 0):
                    $has_due = true;
            ?>
                <div class="col-md-4">
                    <div class="card fee-card shadow-sm bg-white h-100 border-start border-info border-4">
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-3">
                                <span class="fw-bold"><?php echo $label; ?> ফি</span>
                                <span class="badge bg-warning text-dark status-badge rounded-pill">Unpaid</span>
                            </div>
                            <h3 class="fw-bold text-dark">৳<?php echo number_format($e_amt, 2); ?></h3>
                        </div>
                    </div>
                </div>
            <?php endif; endforeach; ?>

            <?php if(!$has_due): ?>
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4 bg-success bg-opacity-10 text-center py-5">
                        <i class="fas fa-check-circle text-success fa-4x mb-3"></i>
                        <h4 class="text-success fw-bold">চমৎকার! আপনার কোনো বকেয়া নেই।</h4>
                        <p class="text-secondary">আপনি সব ফি সময়মতো পরিশোধ করেছেন।</p>
                        <a href="../dashboard.php" class="btn btn-success rounded-pill px-4 mt-2">ড্যাশবোর্ডে ফিরে যান</a>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>