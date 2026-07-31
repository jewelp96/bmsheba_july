<?php
// ১. সেশন শুরু এবং নিরাপত্তা চেক
session_start();

// অ্যাডমিন অথেনটিকেশন চেক (আপনার সিস্টেম অনুযায়ী)
// if (!isset($_SESSION['admin_auth']) || $_SESSION['admin_auth'] !== true) { header("Location: login.php"); exit(); }

// ২. কনফিগ ফাইল লোড করা (সবচেয়ে গুরুত্বপূর্ণ ধাপ)
require '../config_fees.php'; 

// ৩. অটোমেটিক ডাটাবেস নাম ডিটেকশন (Localhost vs Live)
$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');

// ডাটাবেস নাম নির্ধারণ
$db_fin = $is_localhost ? 'school_finance' : 'mytkxyz1_school_finance';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

// ৪. ভেরিয়েবল ডিফাইন করা
$months_list = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
$message = "";

// ৫. বাটন ক্লিক করলে লজিক রান হবে
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_fees'])) {
    $selected_col = isset($_POST['fee_column']) ? $_POST['fee_column'] : '';
    $academic_year = date('Y');

    if (empty($selected_col)) {
        $message = "danger|অনুগ্রহ করে একটি মাস বা ফি ক্যাটাগরি সিলেক্ট করুন।";
    } else {
        try {
            // যদি মাস হয় তবে 'monthly_salary' থেকে ডাটা নেবে, অন্যথায় সরাসরি ওই কলাম থেকে নেবে
            $source_col = in_array($selected_col, $months_list) ? 'monthly_salary' : $selected_col;

            // কলাম চেক করা (ডাটাবেস কানেকশন $pdo_finance কনফিগ ফাইল থেকে আসছে)
            $check_col = $pdo_finance->query("SHOW COLUMNS FROM $db_fin.fees_settings LIKE '$source_col'")->fetch();
            if (!$check_col) {
                throw new Exception("আপনার সেটিংস টেবিলে '$source_col' নামে কোনো কলাম নেই।");
            }

            // আগের ডাটা রিসেট (সেই বছরের জন্য)
            $reset_sql = "UPDATE $db_fin.fees_management SET `$selected_col` = 0 WHERE academic_year = :year";
            $pdo_finance->prepare($reset_sql)->execute([':year' => $academic_year]);

            // ফি রুলস এবং স্টুডেন্ট লিস্ট আনা (JOIN ব্যবহার করা ভালো, তবে এখানে আলাদা কুয়েরি রাখা হলো)
            $fee_rules = $pdo_finance->query("SELECT class_name, `$source_col` FROM $db_fin.fees_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            
            // Attendance ডাটাবেস থেকে স্টুডেন্ট আনা (এখানেও ডাইনামিক নাম ব্যবহার করা হয়েছে)
            // নোট: $pdo_finance দিয়েই অন্য ডাটাবেস এক্সেস করা সম্ভব যদি ইউজার পারমিশন থাকে (Localhost এ থাকে)
            $students = $pdo_finance->query("SELECT id, name, class FROM $db_att.students")->fetchAll(PDO::FETCH_ASSOC);

            $pdo_finance->beginTransaction();

            $upsert_sql = "INSERT INTO $db_fin.fees_management (student_id, student_name, class, academic_year, `$selected_col`) 
                           VALUES (:sid, :name, :class, :year, :salary) 
                           ON DUPLICATE KEY UPDATE 
                           `$selected_col` = VALUES(`$selected_col`)";
            
            $stmt = $pdo_finance->prepare($upsert_sql);

            $count = 0;
            foreach ($students as $student) {
                $s_class = trim($student['class']);
                $salary = isset($fee_rules[$s_class]) ? (float)$fee_rules[$s_class] : 0;

                if ($salary > 0) {
                    $stmt->execute([
                        ':sid'   => $student['id'],
                        ':name'  => $student['name'],
                        ':class' => $s_class,
                        ':year'  => $academic_year,
                        ':salary'=> $salary
                    ]);
                    $count++;
                }
            }

            $pdo_finance->commit();
            $message = "success|অভিনন্দন! $count জন ছাত্রের জন্য $selected_col ফি জেনারেট হয়েছে।";

        } catch (Exception $e) {
            if ($pdo_finance->inTransaction()) $pdo_finance->rollBack();
            $message = "danger|ত্রুটি: " . $e->getMessage();
        }
    }
}

require '../header01.php'; 
?>

<style>
    .gen-card { border-radius: 15px; box-shadow: 0 5px 25px rgba(0,0,0,0.1); background: #fff; padding: 30px; border-top: 5px solid #0d6efd; }
    .section-title { font-size: 13px; font-weight: bold; color: #666; text-transform: uppercase; margin-bottom: 15px; border-bottom: 2px solid #eee; padding-bottom: 5px; }
</style>

<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-md-10 col-lg-8">
            <div class="gen-card">
                <h3 class="text-center mb-4 text-primary fw-bold">বাল্ক ফি জেনারেটর টুল</h3>
                
                <?php if($message): $msg = explode('|', $message); ?>
                    <div class="alert alert-<?php echo $msg[0]; ?> alert-dismissible fade show text-center rounded-3">
                        <i class="fas <?php echo ($msg[0] == 'success') ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?> me-2"></i>
                        <?php echo $msg[1]; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-4">
                        <label class="section-title d-block"><i class="fas fa-calendar-alt me-2"></i>মাসিক বেতন নির্বাচন করুন</label>
                        <div class="row g-2">
                            <?php foreach($months_list as $m): ?>
                                <div class="col-4 col-sm-3 col-md-2">
                                    <input type="radio" class="btn-check" name="fee_column" id="btn-<?php echo $m; ?>" value="<?php echo $m; ?>">
                                    <label class="btn btn-outline-primary w-100 text-uppercase btn-sm py-2" for="btn-<?php echo $m; ?>"><?php echo $m; ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="section-title d-block text-danger"><i class="fas fa-file-invoice-dollar me-2"></i>পরীক্ষা ও অন্যান্য ফি নির্বাচন করুন</label>
                        <div class="row g-2">
                            <?php 
                            $exams = [
                                'exam_1st_eval' => '1st Eval',
                                'exam_2nd_eval' => '2nd Eval',
                                'exam_half_yearly' => 'Half Yearly',
                                'exam_yearly' => 'Yearly',
                                'others_fee' => 'Others'
                            ];
                            foreach($exams as $col => $label): ?>
                                <div class="col-6 col-sm-3">
                                    <input type="radio" class="btn-check" name="fee_column" id="btn-<?php echo $col; ?>" value="<?php echo $col; ?>">
                                    <label class="btn btn-outline-danger w-100 btn-sm py-2" for="btn-<?php echo $col; ?>"><?php echo $label; ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <button type="submit" name="generate_fees" class="btn btn-primary w-100 fw-bold py-3 shadow rounded-pill">
                        <i class="fas fa-cog fa-spin me-2"></i> ফি জেনারেট করুন
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require '../footer_dash.php'; ?>