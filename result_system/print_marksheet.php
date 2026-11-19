<?php
// ফাইল: Result_system/print_marksheet.php
session_start();
if(!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
include 'header.php'; 
include 'db_config.php';
require_once __DIR__ . '/blind_teacher_privacy_guard.php';

// DB Config
$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';
?>

<div class="container mt-4 mb-5">
    <div class="card shadow border-0">
        <div class="card-header bg-primary text-white">
            <h5 class="m-0"><i class="fas fa-print"></i> মার্কশিট প্রিন্ট প্যানেল</h5>
        </div>
        <div class="card-body bg-light">
            <form action="view_marksheet_print.php" method="POST" target="_blank">
                
                <div class="row mb-3 p-3 border rounded bg-white mx-1 shadow-sm">
                    <div class="col-md-3 mb-2">
                        <label class="fw-bold small">রেজাল্ট এর ধরন</label>
                        <select name="result_type" class="form-control" onchange="toggleHalfYearly(this.value)">
                            <option value="single">সাধারণ রেজাল্ট (Single)</option>
                            <option value="grand_final">চূড়ান্ত রেজাল্ট (Grand Final)</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <label class="fw-bold small">বর্তমান পরীক্ষা (Annual)</label>
                        <select name="exam_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php
                            $exams = $pdo_result->query("SELECT * FROM $db_res.exams ORDER BY id DESC")->fetchAll();
                            foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']} ({$ex['session_year']})</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3 mb-2" id="halfYearlyDiv" style="display:none;">
                        <label class="fw-bold small text-danger">পূর্বের পরীক্ষা (Half Yearly)</label>
                        <select name="prev_exam_id" class="form-control">
                            <option value="">Select Previous Exam</option>
                            <?php foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']} ({$ex['session_year']})</option>"; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-3 p-3 mx-1 bg-white border rounded shadow-sm">
                    <div class="col-md-3">
                        <label class="fw-bold small">ক্লাস</label>
                        <select name="class_name" id="class_select" class="form-control" required>
                            <option value="">ক্লাস বাছুন</option>
                            <?php
                            $stmt_cls = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC");
                            while($row = $stmt_cls->fetch()) echo "<option value='{$row['class']}'>{$row['class']}</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="fw-bold small">সেকশন</label>
                        <select name="section_name" id="section_select" class="form-control">
                            <option value="">আগে ক্লাস বাছুন</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="fw-bold small">রোল (Optional)</label>
                        <input type="number" name="roll_number" class="form-control" placeholder="Ex: 1">
                    </div>
                    
                    <div class="col-12 text-center mt-4">
                        <button type="submit" class="btn btn-success fw-bold px-5 shadow">
                            <i class="fas fa-file-pdf"></i> মার্কশিট জেনারেট করুন
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
function toggleHalfYearly(val) {
    document.getElementById('halfYearlyDiv').style.display = (val === 'grand_final') ? 'block' : 'none';
}
$(document).ready(function() {
    $('#class_select').change(function() {
        var class_name = $(this).val();
        $.ajax({
            url: "get_dropdown_data.php", method: "POST",
            data: {action: 'get_sections', class_name: class_name},
            success: function(data) { $('#section_select').html(data); }
        });
    });
});
</script>
<?php include 'footer.php'; ?>