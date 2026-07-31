<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// ১. নিরাপত্তা চেক: স্টুডেন্ট লগইন করা না থাকলে বের করে দেবে
if (!isset($_SESSION['student_logged_in'])) {
    header("Location: login.php");
    exit();
}

require 'db_config.php'; // স্টুডেন্ট প্যানেলের কনফিগ ফাইল

$student_id = $_SESSION['student_id']; 

try {
    // ২. ডাটাবেস থেকে তথ্য আনা
    $sql = "SELECT s.*, f.* FROM attendance.students s 
            LEFT JOIN school_finance.fees_management f ON s.id = f.student_id 
            WHERE s.id = :sid LIMIT 1";
    $stmt = $pdo_finance->prepare($sql);
    $stmt->execute([':sid' => $student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        die("<div class='container mt-5 alert alert-danger text-center'>শিক্ষার্থী পাওয়া যায়নি।</div>");
    }

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

$months = [
    'jan' => 'January', 'feb' => 'February', 'mar' => 'March', 'apr' => 'April', 
    'may' => 'May', 'jun' => 'June', 'jul' => 'July', 'aug' => 'August', 
    'sep' => 'September', 'oct' => 'October', 'nov' => 'November', 'dec' => 'December'
];

$exam_fees = [
    'exam_1st_eval' => '১ম মূল্যায়ন ফি',
    'exam_2nd_eval' => '২য় মূল্যায়ন ফি',
    'exam_half_yearly' => 'অর্ধ-বার্ষিকী পরীক্ষা ফি',
    'exam_yearly' => 'বার্ষিক পরীক্ষা ফি'
];

include 'student_header.php'; 
?>

<style>
    .profile-card { border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); }
    .month-box, .exam-box, .others-box { border: 1px solid #eee; padding: 10px; border-radius: 8px; transition: 0.3s; height: 100%; background: #fff; }
    .month-box:hover, .exam-box:hover, .others-box:hover { background: #fdfdfd; border-color: #4e73df; }
    .status-paid { color: #198754; font-weight: bold; font-size: 14px; }
    .receipt-list { max-height: 350px; overflow-y: auto; }
    .section-title { font-size: 16px; color: #4e73df; border-left: 5px solid #4e73df; padding-left: 10px; margin-bottom: 20px; font-weight: bold; }
</style>

<div class="container-fluid mb-5">
    <div class="row">
        <div class="col-lg-4">
            <div class="card profile-card p-4 text-center bg-white border-0 shadow-sm">
                <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($student['student_name']); ?>&background=random&size=100" class="rounded-circle mx-auto mb-3 shadow-sm">
                <h4 class="fw-bold"><?php echo htmlspecialchars($student['student_name']); ?></h4>
                <p class="text-muted small">ID: <?php echo htmlspecialchars($student['student_id'] ?? $student['id']); ?></p>
                
                <p class="badge bg-primary px-3 py-2 w-100 mb-3" style="font-size: 0.9rem;">
                    ক্লাস: <?php echo htmlspecialchars($student['class']); ?> | 
                    সেকশন: <?php echo htmlspecialchars($student['section'] ?? 'N/A'); ?>
                </p>
                
                <div class="p-3 bg-light rounded-3 mb-3 border text-center">
                    <span class="small text-muted d-block fw-bold">মোট পেমেন্ট সিলেকশন</span>
                    <span class="h3 text-primary fw-bold" id="displayTotal">৳0</span>
                </div>

                <form id="paymentForm" action="../payment/checkout_hosted.php" method="POST">
                    <input type="hidden" name="sid" value="<?php echo $student_id; ?>">
                    <input type="hidden" name="total_amount" id="finalAmount" value="0">
                    <input type="hidden" name="fee_head" id="feeHead" value=""> 
                    
                    <input type="hidden" name="cus_name" value="<?php echo htmlspecialchars($student['student_name']); ?>">
                    <input type="hidden" name="cus_phone" value="<?php echo htmlspecialchars($student['mobile'] ?? '01700000000'); ?>">

                    <button type="submit" id="payBtn" class="btn btn-success w-100 fw-bold py-2 shadow-sm mb-3" disabled>
                        <i class="fas fa-credit-card me-2"></i> পেমেন্ট সম্পন্ন করুন (SSLCommerz)
                    </button>
                </form>

                <div class="mt-4 border-top pt-3 text-start">
                    <h6 class="fw-bold mb-3 small text-uppercase text-muted"><i class="fas fa-file-invoice me-2"></i> সাম্প্রতিক রিসিট</h6>
                    <div class="receipt-list">
                    <?php
                    $rec_sql = "SELECT * FROM school_finance.payment_records WHERE student_id = :sid ORDER BY id DESC";
                    $rec_stmt = $pdo_finance->prepare($rec_sql);
                    $rec_stmt->execute([':sid' => $student_id]);
                    $receipts = $rec_stmt->fetchAll();

                    if ($receipts): 
                        foreach ($receipts as $rcp): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2 p-2 bg-light rounded border shadow-sm">
                                <div style="line-height: 1.2;">
                                    <small class="d-block fw-bold text-primary" style="font-size: 11px;"><?php echo strtoupper($rcp['fee_head']); ?></small>
                                    <small class="text-muted" style="font-size: 10px;"><?php echo date('d M Y', strtotime($rcp['payment_date'])); ?></small>
                                </div>
                                <a href="../payment/receipt.php?sid=<?php echo $rcp['student_id']; ?>&txn=<?php echo $rcp['transaction_id']; ?>" 
                                   target="_blank" class="btn btn-sm btn-outline-primary rounded-circle">
                                   <i class="fas fa-download" style="font-size: 10px;"></i>
                                </a>
                            </div>
                        <?php endforeach; 
                    else: ?>
                        <p class="small text-muted text-center italic">কোনো রেকর্ড নেই</p>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card profile-card p-4 bg-white border-0 shadow-sm mb-4">
                <h5 class="section-title text-uppercase">মাসিক বেতন (Monthly Fees)</h5>
                <div class="row g-3 mb-5">
                    <?php foreach($months as $key => $label): 
                        $fee = (float)($student[$key] ?? 0); 
                        $is_paid = ($fee <= 0);
                    ?>
                    <div class="col-md-4 col-6">
                        <div class="month-box <?php echo $is_paid ? 'bg-light bg-opacity-50' : ''; ?>">
                            <div class="form-check">
                                <?php if($is_paid): ?>
                                    <span class="status-paid text-success small"><i class="fas fa-check-circle"></i> <?php echo $label; ?> (Paid)</span>
                                <?php else: ?>
                                    <input class="form-check-input fee-checkbox monthly-fee" type="checkbox" 
                                           id="check_<?php echo $key; ?>" 
                                           value="<?php echo $fee; ?>" 
                                           data-head="<?php echo $key; ?>"> 
                                    <label class="form-check-label fw-bold small" for="check_<?php echo $key; ?>">
                                        <?php echo $label; ?> - ৳<?php echo number_format($fee, 0); ?>
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h5 class="section-title text-uppercase">পরীক্ষা ও মূল্যায়ন ফি (Exam Fees)</h5>
                <div class="row g-3 mb-4">
                    <?php foreach($exam_fees as $col => $exam_label): 
                        $ex_fee = (float)($student[$col] ?? 0);
                        $ex_paid = ($ex_fee <= 0);
                    ?>
                    <div class="col-md-6">
                        <div class="exam-box <?php echo $ex_paid ? 'bg-light bg-opacity-50' : ''; ?>">
                            <div class="form-check">
                                <?php if($ex_paid): ?>
                                    <span class="status-paid text-success"><i class="fas fa-check-circle"></i> <?php echo $exam_label; ?> (Paid)</span>
                                <?php else: ?>
                                    <input class="form-check-input fee-checkbox" type="checkbox" 
                                           id="check_<?php echo $col; ?>" 
                                           value="<?php echo $ex_fee; ?>" 
                                           data-head="<?php echo $col; ?>">
                                    <label class="form-check-label fw-bold small" for="check_<?php echo $col; ?>">
                                        <?php echo $exam_label; ?> - ৳<?php echo number_format($ex_fee, 0); ?>
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h5 class="section-title text-uppercase">অন্যান্য ও জরিমানা</h5>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?php 
                        $others_val = (float)($student['others_fee'] ?? 0); 
                        $others_paid = ($others_val <= 0);
                        ?>
                        <div class="others-box p-3 border rounded-3 <?php echo $others_paid ? 'bg-light' : 'bg-primary bg-opacity-10'; ?>">
                            <div class="form-check">
                                <?php if($others_paid): ?>
                                    <span class="status-paid text-success">অন্যান্য ফি (Paid)</span>
                                <?php else: ?>
                                    <input class="form-check-input fee-checkbox" type="checkbox" id="others" value="<?php echo $others_val; ?>" data-head="others_fee">
                                    <label class="form-check-label fw-bold text-primary" for="others">অন্যান্য ফি - ৳<?php echo number_format($others_val, 0); ?></label>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <?php 
                        $fine_val = (float)($student['attendance_fine'] ?? 0); 
                        $fine_paid = ($fine_val <= 0);
                        ?>
                        <div class="p-3 border rounded-3 <?php echo $fine_paid ? 'bg-light' : 'bg-danger bg-opacity-10'; ?>">
                            <div class="form-check">
                                <?php if($fine_paid): ?>
                                    <span class="status-paid text-success">জরিমানা (Paid)</span>
                                <?php else: ?>
                                    <input class="form-check-input fee-checkbox" type="checkbox" id="fine" value="<?php echo $fine_val; ?>" data-head="attendance_fine">
                                    <label class="form-check-label fw-bold text-danger" for="fine">অনুপস্থিতি জরিমানা - ৳<?php echo number_format($fine_val, 0); ?></label>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// ভেরিয়েবল গুলো ঠিকমতো ধরা হয়েছে
const fineCheckbox = document.getElementById('fine');
const monthlyCheckboxes = document.querySelectorAll('.monthly-fee');
const allCheckboxes = document.querySelectorAll('.fee-checkbox');

function updateLogic() {
    let total = 0;
    let selectedHeads = [];
    
    // জরিমানার কন্ডিশন চেক
    let finePending = (fineCheckbox && !fineCheckbox.checked && parseFloat(fineCheckbox.value) > 0);

    allCheckboxes.forEach(cb => {
        // জরিমানা থাকলে বাকি সব ইনপুট ডিসেবল থাকবে
        if (cb.id !== 'fine') {
            cb.disabled = finePending;
            if(finePending) cb.checked = false;
        }

        // মাসের সিরিয়াল লজিক (এক মাস বাদ দিয়ে পরের মাস সিলেক্ট করা যাবে না)
        if (cb.classList.contains('monthly-fee') && !finePending) {
            let idx = Array.from(monthlyCheckboxes).indexOf(cb);
            if (idx === 0) {
                cb.disabled = false;
            } else {
                cb.disabled = !monthlyCheckboxes[idx - 1].checked;
            }
            if (cb.disabled) cb.checked = false;
        }

        if(cb.checked) {
            total += parseFloat(cb.value);
            selectedHeads.push(cb.dataset.head); 
        }
    });

    // বাটন এনাবেল/ডিসেবল এবং ভ্যালু সেট করা
    const payBtn = document.getElementById('payBtn');
    payBtn.disabled = (total <= 0);
    document.getElementById('displayTotal').innerText = '৳' + total.toLocaleString();
    document.getElementById('finalAmount').value = total;
    document.getElementById('feeHead').value = selectedHeads.join(',');
}

// প্রতিবার চ্যাঞ্জ করলে আপডেট হবে
allCheckboxes.forEach(checkbox => {
    checkbox.addEventListener('change', updateLogic);
});

// পেজ লোড হওয়ার সময় একবার কল হবে
document.addEventListener('DOMContentLoaded', updateLogic);
</script>

<?php 
include 'student_footer.php'; 
?>