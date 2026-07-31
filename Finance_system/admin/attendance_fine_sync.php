<?php
session_start();

// ১. সুরক্ষা স্তর
if (!isset($_SESSION['admin_auth']) || $_SESSION['admin_auth'] !== true) {
    header("Location: login.php");
    exit();
}

// ২. ডাটাবেজ কানেকশন (পোর্ট ৩৩০৭)
$host = 'localhost'; $user = 'root'; $pass = ''; $port = '3307';

try {
    $pdo_finance = new PDO("mysql:host=$host;port=$port;dbname=school_finance;charset=utf8", $user, $pass);
    $pdo_finance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo_att = new PDO("mysql:host=$host;port=$port;dbname=attendance;charset=utf8mb4", $user, $pass);
    $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("Database Connection Failed!"); 
}

$message = "";

// ৩. অটোমেটিক সিঙ্ক এবং ৭০ টাকা কারেকশন লজিক
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sync_fine'])) {
    $selected_month = $_POST['month']; // যেমন: 2026-02
    $start_date = $selected_month . "-01";
    $end_date = date("Y-m-t", strtotime($start_date));

    try {
        $pdo_finance->beginTransaction();
        $pdo_att->beginTransaction();

        // ধাপ-১: যারা টাকা পরিশোধ করেছে (Balance 0), তাদের এটেনডেন্স রিপোর্টে PAID করে দেওয়া
        $paid_check = $pdo_finance->query("SELECT student_id FROM fees_management WHERE attendance_fine <= 0");
        $paid_ids = $paid_check->fetchAll(PDO::FETCH_COLUMN);
        
        if ($paid_ids) {
            $placeholders = implode(',', array_fill(0, count($paid_ids), '?'));
            $pdo_att->prepare("UPDATE attendance SET fine_status = 'PAID' WHERE student_id IN ($placeholders) AND fine_status = 'synced'")->execute($paid_ids);
        }

        // ধাপ-২: এটেনডেন্স টেবিল থেকে বকেয়া জরিমানা সংগ্রহ (৩৫ টাকা লজিক সহ)
        $att_sql = "SELECT student_id, SUM(fine_amount) AS system_total FROM attendance 
                    WHERE status = 'absent' AND attendance_date BETWEEN :start AND :end 
                    AND (fine_status = 'unpaid' OR fine_status = 'synced') GROUP BY student_id";

        $att_stmt = $pdo_att->prepare($att_sql);
        $att_stmt->execute([':start' => $start_date, ':end' => $end_date]); 
        $students = $att_stmt->fetchAll(PDO::FETCH_ASSOC);

        $sync_count = 0;
        foreach ($students as $row) {
            $sid = $row['student_id'];
            
            // ইমেজ ১২৭ অনুযায়ী: ওভাররাইড টেবিল থেকে এডিট করা টাকা (৩৫) চেক
            $ov_stmt = $pdo_att->prepare("SELECT final_amount FROM monthly_fine_overrides WHERE student_id = :sid AND month = :month LIMIT 1");
            $ov_stmt->execute([':sid' => $sid, ':month' => $selected_month]);
            $override = $ov_stmt->fetch(PDO::FETCH_ASSOC);

            $final_amount = ($override) ? (float)$override['final_amount'] : (float)$row['system_total'];

            // ফিন্যান্স সিস্টেমে আপডেট: আমরা SET ব্যবহার করছি যাতে ৭০ টাকা থাকলে তা পুনরায় ৩৫ হয়ে যায়
            $update_fin = $pdo_finance->prepare("UPDATE fees_management SET attendance_fine = :fine WHERE student_id = :sid");
            $update_fin->execute([':fine' => $final_amount, ':sid' => $sid]);

            if ($update_fin->rowCount() >= 0) { // >= 0 দেওয়া হয়েছে যাতে ভ্যালু চেঞ্জ না হলেও synced হয়
                $pdo_att->prepare("UPDATE attendance SET fine_status = 'synced' WHERE student_id = :sid AND fine_status = 'unpaid' AND attendance_date BETWEEN :start AND :end")->execute([':sid' => $sid, ':start' => $start_date, ':end' => $end_date]);
                $sync_count++;
            }
        }

        $pdo_finance->commit();
        $pdo_att->commit();
        $message = "success|সফলভাবে অটো সিঙ্ক সম্পন্ন হয়েছে! ৭০ টাকার সমস্যা সমাধান করে সঠিক ৩৫ টাকা আপডেট করা হয়েছে।";

    } catch (Exception $e) {
        $pdo_finance->rollBack(); $pdo_att->rollBack();
        $message = "danger|ত্রুটি: " . $e->getMessage();
    }
}
require '../header01.php'; 
?>

<div class="container-fluid py-5">
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-5">
            <div class="card border-0 shadow-lg rounded-4">
                <div class="card-header bg-primary text-white text-center py-4 rounded-top-4">
                    <i class="fas fa-magic fa-2x mb-2"></i>
                    <h4 class="fw-bold mb-0">মাস্টার জরিমানা সিঙ্ক</h4>
                </div>
                
                <div class="card-body p-4">
                    <?php if($message): 
                        $msg = explode('|', $message); ?>
                        <div class="alert alert-<?= $msg[0] ?> alert-dismissible fade show" role="alert">
                            <?= $msg[1] ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-4">
                            <label class="form-label fw-bold">মাসের নাম নির্বাচন করুন</label>
                            <input type="month" name="month" class="form-control form-control-lg border-2 shadow-sm" value="2026-02" required>
                        </div>

                        <div class="alert alert-info small border-0 shadow-sm mb-4">
                            <i class="fas fa-check-circle me-2"></i>
                            এই বাটনটি চাপলে সিস্টেম ডুপ্লিকেট জরিমানা ক্লিন করবে এবং আপনার এডিট করা (৩৫ টাকা) সরাসরি ফিন্যান্সে বসাবে।
                        </div>

                        <button type="submit" name="sync_fine" class="btn btn-primary w-100 btn-lg fw-bold rounded-pill shadow">
                            <i class="fas fa-cloud-upload-alt me-2"></i> ফিক্স এবং সিঙ্ক করুন
                        </button>
                    </form>
                </div>
                <div class="card-footer bg-light text-center py-3 rounded-bottom-4">
                    <a href="indexx.php" class="text-decoration-none text-secondary small">ড্যাশবোর্ডে ফিরে যান</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require '../footer_dash.php'; ?>