<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
require '../config_fees.php';

// ১. লগইন নিরাপত্তা
if (!isset($_SESSION['admin_auth']) || $_SESSION['admin_auth'] !== true) {
    header("Location: login.php");
    exit();
}

$student = null;
$message = "";

// ২. ডাটা খুঁজে বের করা (JOIN ব্যবহার করে সেকশন নিয়ে আসা হয়েছে)
if (isset($_GET['student_id']) && !empty($_GET['student_id'])) {
    $sid = $_GET['student_id'];
    // school_finance এবং attendance ডাটাবেসের মধ্যে JOIN
    $stmt = $pdo_finance->prepare("
        SELECT f.*, s.section 
        FROM school_finance.fees_management f 
        LEFT JOIN attendance.students s ON f.student_id = s.id 
        WHERE f.student_id = :sid
    ");
    $stmt->execute([':sid' => $sid]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) { 
        $message = "danger|আইডি: $sid পাওয়া যায়নি!"; 
    }
}

// ৩. ডাটা আপডেট লজিক (অপরিবর্তিত)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_all_fees'])) {
    $sid = $_POST['student_id'];
    $fields = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec', 'exam_1st_eval', 'exam_2nd_eval', 'exam_half_yearly', 'exam_yearly', 'attendance_fine', 'others_fee'];

    $update_parts = [];
    $params = [':sid' => $sid];

    foreach ($fields as $field) {
        $update_parts[] = "`$field` = :$field";
        $params[":$field"] = (isset($_POST[$field]) && $_POST[$field] !== "") ? $_POST[$field] : 0;
    }

    try {
        $sql = "UPDATE fees_management SET " . implode(', ', $update_parts) . " WHERE student_id = :sid";
        $stmt = $pdo_finance->prepare($sql);
        $stmt->execute($params);
        $message = "success|ফি সফলভাবে আপডেট হয়েছে!";
        
        // রিফ্রেশ ডাটা
        $stmt = $pdo_finance->prepare("
            SELECT f.*, s.section 
            FROM school_finance.fees_management f 
            LEFT JOIN attendance.students s ON f.student_id = s.id 
            WHERE f.student_id = :sid
        ");
        $stmt->execute([':sid' => $sid]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $message = "danger|SQL এরর: " . $e->getMessage();
    }
}

require '../header01.php'; 
?>

<div class="container-fluid py-4">
    <div class="row justify-content-center mb-4">
        <div class="col-md-6">
            <h4 class="text-center mb-3">শিক্ষার্থীর ফি সংশোধন</h4>
            <form method="GET" class="input-group shadow-sm rounded-pill overflow-hidden">
                <input type="text" name="student_id" class="form-control border-0 px-4" placeholder="Student ID লিখুন" value="<?php echo htmlspecialchars($_GET['student_id'] ?? ''); ?>" required>
                <button class="btn btn-primary px-4" type="submit"><i class="fas fa-search"></i> খুঁজুন</button>
            </form>
        </div>
    </div>

    <?php if($message): $msg = explode('|', $message); ?>
        <div class="alert alert-<?php echo $msg[0]; ?> text-center shadow-sm">
            <?php echo $msg[1]; ?>
        </div>
    <?php endif; ?>

    <?php if ($student): ?>
    <form method="POST">
        <input type="hidden" name="student_id" value="<?php echo $student['student_id']; ?>">
        
        <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-5">
            <div class="card-header bg-dark text-white p-3 d-flex justify-content-between align-items-center">
                <div>
                    <h6 class="mb-0 fw-bold"><?php echo $student['student_name']; ?></h6>
                    <small class="text-info">
                        ক্লাস: <?php echo htmlspecialchars($student['class']); ?> | 
                        সেকশন: <?php echo htmlspecialchars($student['section'] ?? 'N/A'); ?>
                    </small>
                </div>
                <span class="badge bg-secondary">ID: <?php echo $student['student_id']; ?></span>
            </div>

            <div class="card-body p-4">
                <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">মাসিক বেতন সংশোধন</h6>
                <div class="row g-2 mb-4">
                    <?php 
                    $months = ['jan'=>'জানুয়ারি','feb'=>'ফেব্রুয়ারি','mar'=>'মার্চ','apr'=>'এপ্রিল','may'=>'মে','jun'=>'জুন','jul'=>'জুলাই','aug'=>'আগস্ট','sep'=>'সেপ্টেম্বর','oct'=>'অক্টোবর','nov'=>'নভেম্বর','dec'=>'ডিসেম্বর'];
                    foreach($months as $key => $name): ?>
                        <div class="col-6 col-sm-4 col-md-2 text-center">
                            <label class="small fw-bold"><?php echo $name; ?></label>
                            <input type="number" name="<?php echo $key; ?>" class="form-control form-control-sm text-center border-primary" value="<?php echo (int)$student[$key]; ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <h6 class="fw-bold text-danger border-bottom pb-2 mb-3">পরীক্ষা ও অন্যান্য ফি</h6>
                <div class="row g-3">
                    <div class="col-6 col-md-2">
                        <label class="small">১ম মূল্যায়ন</label>
                        <input type="number" name="exam_1st_eval" class="form-control" value="<?php echo (int)$student['exam_1st_eval']; ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="small">২য় মূল্যায়ন</label>
                        <input type="number" name="exam_2nd_eval" class="form-control" value="<?php echo (int)$student['exam_2nd_eval']; ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="small">অর্ধ-বার্ষিক</label>
                        <input type="number" name="exam_half_yearly" class="form-control" value="<?php echo (int)$student['exam_half_yearly']; ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="small">বার্ষিক পরীক্ষা</label>
                        <input type="number" name="exam_yearly" class="form-control" value="<?php echo (int)$student['exam_yearly']; ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="small text-danger fw-bold">জরিমানা (Fine)</label>
                        <input type="number" name="attendance_fine" class="form-control border-danger" value="<?php echo (int)$student['attendance_fine']; ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="small fw-bold">অন্যান্য ফি</label>
                        <input type="number" name="others_fee" class="form-control" value="<?php echo (int)$student['others_fee']; ?>">
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white p-3">
                <button type="submit" name="update_all_fees" class="btn btn-success w-100 py-3 fw-bold rounded-pill">
                    <i class="fas fa-save me-2"></i> তথ্য আপডেট করুন
                </button>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>

<?php require '../footer_dash.php'; ?>