<?php
// ফাইল: Result_system/print_tabulation_admin.php
session_start();

// ১. সিকিউরিটি চেক: শুধু অ্যাডমিন এক্সেস পাবে
if(!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') != 'admin') {
    header("Location: login.php");
    exit;
}

include 'header.php'; 
include 'db_config.php';

// ২. ড্রপডাউনের জন্য ডাটা আনা
$exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
$classes = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC")->fetchAll();
$sections = $pdo_att->query("SELECT DISTINCT section FROM students ORDER BY section ASC")->fetchAll();
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow border-0">
                <div class="card-header bg-dark text-white text-center py-3">
                    <h4 class="m-0"><i class="fas fa-user-shield"></i> ট্যাবুলেশন শিট প্রিন্ট (অ্যাডমিন)</h4>
                    <small>যেকোনো ক্লাসের ফলাফল দেখুন</small>
                </div>
                <div class="card-body p-4">
                    
                    <form action="view_result.php" method="POST" target="_blank">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">রেজাল্ট টাইপ</label>
                                <select name="result_type" id="res_type" class="form-control form-select" onchange="toggleHalf()">
                                    <option value="single">Single Exam</option>
                                    <option value="grand_final">Grand Final (Average)</option>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">বর্তমান পরীক্ষা</label>
                                <select name="exam_id" class="form-control form-select" required>
                                    <option value="">Select Exam</option>
                                    <?php foreach($exams as $e) echo "<option value='{$e['id']}'>{$e['exam_name']} ({$e['session_year']})</option>"; ?>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3" id="prev_exam_div" style="display:none;">
                            <label class="form-label fw-bold text-danger">পূর্বের পরীক্ষা (For Average)</label>
                            <select name="prev_exam_id" id="prev_exam_select" class="form-control form-select">
                                <option value="">Select Previous Exam</option>
                                <?php foreach($exams as $e) echo "<option value='{$e['id']}'>{$e['exam_name']}</option>"; ?>
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">ক্লাস</label>
                                <select name="class_name" class="form-control form-select" required>
                                    <option value="">Select Class</option>
                                    <?php foreach($classes as $c) echo "<option value='{$c['class']}'>{$c['class']}</option>"; ?>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">সেকশন</label>
                                <select name="section_name" class="form-control form-select" required>
                                    <option value="">Select Section</option>
                                    <?php foreach($sections as $s) echo "<option value='{$s['section']}'>{$s['section']}</option>"; ?>
                                </select>
                            </div>
                        </div>

                        <div class="d-grid mt-3">
                            <button type="submit" name="search" class="btn btn-dark btn-lg fw-bold">
                                <i class="fas fa-file-alt"></i> ট্যাবুলেশন শিট দেখুন
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleHalf() {
    var type = document.getElementById('res_type').value;
    var div = document.getElementById('prev_exam_div');
    var sel = document.getElementById('prev_exam_select');
    
    if(type === 'grand_final') {
        div.style.display = 'block';
        sel.setAttribute('required', 'required');
    } else {
        div.style.display = 'none';
        sel.removeAttribute('required');
    }
}
</script>

<?php include 'footer.php'; ?>