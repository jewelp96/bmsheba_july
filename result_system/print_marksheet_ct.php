<?php
// ফাইল: Result_system/print_marksheet_ct.php
session_start();
if(!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
include 'header_teacher.php'; 
include 'db_config.php';

// ১. ক্লাস টিচারের তথ্য নেওয়া
$my_id = $_SESSION['user_id'];
$my_name = $_SESSION['username'];
$user_type = $_SESSION['user_type'] ?? 'teacher';

// ২. টিচারের এসাইন করা ক্লাস ও সেকশন বের করা
$assigned_class = '';
$assigned_section = '';

try {
    // ID বা নাম দিয়ে খোঁজা (ইউনিভার্সাল লজিক)
    $sql = "SELECT * FROM school_result_db.class_teachers WHERE teacher_id = ? OR teacher_id = ? LIMIT 1";
    $stmt = $pdo_result->prepare($sql);
    $stmt->execute([$my_id, $my_name]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if($row) {
        $assigned_class = $row['class_name'];
        $assigned_section = $row['section_name'];
    }
} catch(Exception $e) {}

// ৩. প্রিন্ট বাটনে ক্লিক করলে লজিক চেক
if(isset($_POST['print_now'])) {
    $exam_id = $_POST['exam_id'];
    $cls = $_POST['class_name'];     // অটোমেটিক আসবে
    $sec = $_POST['section_name'];   // অটোমেটিক আসবে
    
    // লজিক: ক্লাস ৬-৮ জুনিয়র, ৯-১০ সিনিয়র
    $url = "";
    
    // স্ট্রিং বা নম্বর যাই হোক, চেক করা হচ্ছে
    if($cls == '6' || $cls == '7' || $cls == '8') {
        // জুনিয়র ফাইল
        $url = "view_marksheet_print_junior.php?exam_id=$exam_id&class=$cls&section=$sec";
    } elseif($cls == '9' || $cls == '10') {
        // সিনিয়র ফাইল
        $url = "view_marksheet_print_senior.php?exam_id=$exam_id&class=$cls&section=$sec";
    } else {
        // অন্য ক্লাসের জন্য ডিফল্ট (যদি থাকে) বা এরর মেসেজ
        echo "<script>alert('এই ক্লাসের জন্য ফরম্যাট পাওয়া যায়নি (শুধুমাত্র ৬-১০)!');</script>";
    }

    if($url != "") {
        echo "<script>window.open('$url', '_blank');</script>";
    }
}
?>

<div class="container mt-5">
    <div class="card shadow border-0" style="max-width: 600px; margin: auto;">
        <div class="card-header bg-primary text-white text-center py-3">
            <h4 class="m-0"><i class="fas fa-print"></i> মার্কশিট প্রিন্ট প্যানেল</h4>
            <small>শুধুমাত্র শ্রেণি শিক্ষকের জন্য</small>
        </div>
        <div class="card-body p-4">
            
            <?php if(empty($assigned_class)): ?>
                <div class="alert alert-danger text-center">
                    <i class="fas fa-exclamation-triangle"></i> আপনার নামে কোনো ক্লাস টিচার অ্যাসাইনমেন্ট পাওয়া যায়নি।<br>
                    অনুগ্রহ করে অ্যাডমিন প্যানেল থেকে ক্লাস অ্যাসাইন করুন।
                </div>
            <?php else: ?>

                <div class="alert alert-info text-center">
                    আপনি <strong>Class: <?php echo $assigned_class; ?> (Section: <?php echo $assigned_section; ?>)</strong> এর ক্লাস টিচার।
                </div>

                <form method="POST" target="_blank">
                    <input type="hidden" name="class_name" value="<?php echo $assigned_class; ?>">
                    <input type="hidden" name="section_name" value="<?php echo $assigned_section; ?>">

                    <div class="mb-4">
                        <label class="form-label fw-bold">পরীক্ষা নির্বাচন করুন</label>
                        <select name="exam_id" class="form-control form-select-lg" required>
                            <option value="">Select Exam</option>
                            <?php 
                            $exs = $pdo_result->query("SELECT * FROM school_result_db.exams ORDER BY id DESC")->fetchAll();
                            foreach($exs as $e) {
                                echo "<option value='{$e['id']}'>{$e['exam_name']}</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <div class="d-grid">
                        <button type="submit" name="print_now" class="btn btn-primary btn-lg fw-bold">
                            <i class="fas fa-print"></i> মার্কশিট জেনারেট করুন
                        </button>
                    </div>
                </form>

            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer_teacher.php'; ?>