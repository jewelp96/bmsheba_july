<?php
// ১. এরর রিপোর্টিং
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$user = 'root';
$pass = '';
$port = '3307';

try {
    $pdo_finance = new PDO("mysql:host=$host;port=$port;dbname=school_finance;charset=utf8mb4", $user, $pass);
    $pdo_finance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo_attendance = new PDO("mysql:host=$host;port=$port;dbname=attendance;charset=utf8mb4", $user, $pass);
    $pdo_attendance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("<h2 style='color:red'>Database Connection Error: " . $e->getMessage() . "</h2>");
}

$message = "";

// ৪. বাটন ক্লিক করলে যা হবে
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_fees'])) {
    $selected_month = $_POST['month_name'];
    $academic_year  = date('Y');
    
    // আপডেট: আপনার নতুন কলাম অনুযায়ী "_salary" বাদ দেওয়া হয়েছে
    $salary_col = $selected_month; 

    $months_bn = [
        'jan' => 'জানুয়ারি', 'feb' => 'ফেব্রুয়ারি', 'mar' => 'মার্চ', 'apr' => 'এপ্রিল',
        'may' => 'মে', 'jun' => 'জুন', 'jul' => 'জুলাই', 'aug' => 'আগস্ট',
        'sep' => 'সেপ্টেম্বর', 'oct' => 'অক্টোবর', 'nov' => 'নভেম্বর', 'dec' => 'ডিসেম্বর'
    ];
    $display_month = $months_bn[$selected_month];

    try {
        // ডুপ্লিকেট চেক (ব্যাকটিক ব্যবহার করা হয়েছে dec কলামের নিরাপত্তার জন্য)
        $check_sql = "SELECT COUNT(*) FROM fees_management WHERE academic_year = :year AND `$salary_col` > 0";
        $check_stmt = $pdo_finance->prepare($check_sql);
        $check_stmt->execute([':year' => $academic_year]);
        $already_generated = $check_stmt->fetchColumn();

        if ($already_generated > 0) {
            $message = "warning|আপনার $display_month মাসের বকেয়া ইতিমধ্যে Generate করা হয়েছে।";
        } else {
            $fee_rules = $pdo_finance->query("SELECT class_name, monthly_salary FROM fees_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            $students = $pdo_attendance->query("SELECT id, name, class FROM students")->fetchAll(PDO::FETCH_ASSOC);

            $pdo_finance->beginTransaction();

            // কলামের দুইপাশে ব্যাকটিক (`) ব্যবহার নিশ্চিত করা হয়েছে
            $upsert_sql = "INSERT INTO fees_management (student_id, student_name, class, academic_year, `$salary_col`) 
                           VALUES (:sid, :name, :class, :year, :salary) 
                           ON DUPLICATE KEY UPDATE 
                           student_name = VALUES(student_name), 
                           class = VALUES(class), 
                           `$salary_col` = VALUES(`$salary_col`)";
            
            $stmt = $pdo_finance->prepare($upsert_sql);

            $count = 0;
            foreach ($students as $student) {
                $s_class = trim($student['class']);
                $salary = isset($fee_rules[$s_class]) ? (float)$fee_rules[$s_class] : 0;

                if ($salary > 0) {
                    $stmt->execute([
                        ':sid'    => $student['id'],
                        ':name'   => $student['name'],
                        ':class'  => $s_class,
                        ':year'   => $academic_year,
                        ':salary' => $salary
                    ]);
                    $count++;
                }
            }

            $pdo_finance->commit();
            $message = "success|অভিনন্দন! $count জন ছাত্রের $display_month মাসের বকেয়া সফলভাবে তৈরি হয়েছে।";
        }

    } catch (Exception $e) {
        if ($pdo_finance->inTransaction()) $pdo_finance->rollBack();
        $message = "danger|ত্রুটি: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>বাল্ক ফি জেনারেটর</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/all.min.css">
    <style>
        body { background-color: #f4f7f6; }
        .gen-card { border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); margin-top: 50px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card gen-card p-4">
                    <h4 class="text-center mb-4 text-primary fw-bold">মাসিক ফি জেনারেটর</h4>
                    
                    <?php if($message): $msg = explode('|', $message); ?>
                        <div class="alert alert-<?php echo $msg[0]; ?> alert-dismissible fade show text-center" role="alert">
                            <?php echo $msg[1]; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-4">
                            <label class="form-label fw-bold">মাসের নাম নির্বাচন করুন</label>
                            <select name="month_name" class="form-select border-primary shadow-sm" required>
                                <option value="jan">জানুয়ারি (January)</option>
                                <option value="feb">ফেব্রুয়ারি (February)</option>
                                <option value="mar">মার্চ (March)</option>
                                <option value="apr">এপ্রিল (April)</option>
                                <option value="may">মে (May)</option>
                                <option value="jun">জুন (June)</option>
                                <option value="jul">জুলাই (July)</option>
                                <option value="aug">আগস্ট (August)</option>
                                <option value="sep">সেপ্টেম্বর (September)</option>
                                <option value="oct">অক্টোবর (October)</option>
                                <option value="nov">নভেম্বর (November)</option>
                                <option value="dec">ডিসেম্বর (December)</option>
                            </select>
                        </div>
                        <button type="submit" name="generate_fees" class="btn btn-primary w-100 fw-bold py-2 shadow">
                            <i class="fas fa-sync-alt me-2"></i> ফি জেনারেট শুরু করুন
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>