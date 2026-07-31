<?php
session_start();
require 'config_fees.php';

$student = null;
$error = "";

if (isset($_GET['student_id'])) {
    $sid = $_GET['student_id'];
    $stmt = $pdo_finance->prepare("SELECT * FROM fees_management WHERE student_id = :sid");
    $stmt->execute([':sid' => $sid]);
    $student = $stmt->fetch();
    
    if (!$student) { $error = "শিক্ষার্থী পাওয়া যায়নি!"; }
}

require 'header_admin.php';
?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 text-center">
                    <h5 class="fw-bold"><i class="fas fa-print me-2 text-primary"></i> মানি রিসিট তৈরি করুন</h5>
                    <form method="GET" class="mt-3">
                        <div class="input-group">
                            <input type="text" name="student_id" class="form-control" placeholder="শিক্ষার্থীর আইডি দিন..." required>
                            <button class="btn btn-primary" type="submit">খুঁজুন</button>
                        </div>
                    </form>
                    <?php if($error) echo "<p class='text-danger mt-2'>$error</p>"; ?>
                </div>
            </div>

            <?php if ($student): ?>
            <div class="card shadow border-0 rounded-4">
                <div class="card-header bg-success text-white">
                    <h6 class="mb-0">শিক্ষার্থীর তথ্য: <?php echo htmlspecialchars($student['student_name']); ?></h6>
                </div>
                <div class="card-body">
                    <form action="print_receipt.php" method="POST" target="_blank">
                        <input type="hidden" name="student_id" value="<?php echo $student['student_id']; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">পেমেন্টের বিবরণ (যেমন: জানুয়ারি বেতন)</label>
                            <input type="text" name="description" class="form-control" placeholder="যেমন: জানুয়ারি মাসের বেতন ও জরিমানা" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">টাকার পরিমাণ (৳)</label>
                            <input type="number" name="amount" class="form-control" placeholder="0.00" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">পেমেন্ট মেথড</label>
                            <select name="method" class="form-select">
                                <option value="Cash">Cash (নগদ)</option>
                                <option value="bKash">bKash</option>
                                <option value="Nagad">Nagad</option>
                                <option value="Bank">Bank</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-dark w-100 py-2 fw-bold">
                            <i class="fas fa-file-invoice me-2"></i> রিসিট প্রিন্ট করুন
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>