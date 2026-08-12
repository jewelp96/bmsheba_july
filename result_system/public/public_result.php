<?php
// ফাইল: Result_system/public/public_result.php

// ১. কনফিগ ফাইল লোড
if (file_exists('../db_config.php')) {
    require_once '../db_config.php';
} else {
    die('<div class="alert alert-danger text-center mt-5">Config file not found!</div>');
}

$result_show = false;
$error_msg = "";
$student_info = [];
$final_results = [];
$exam_title = "";

// ২. ফর্ম সাবমিট হলে
if(isset($_POST['search_result'])) {
    $result_type = $_POST['result_type']; // single or grand_final
    $class_name = $_POST['class_name'];
    $section_name = $_POST['section_name'];
    $roll_number = $_POST['roll_number'];

    // ছাত্রের তথ্য আনা
    $stmt_stu = $pdo_att->prepare("SELECT * FROM students WHERE class=? AND section=? AND roll_number=?");
    $stmt_stu->execute([$class_name, $section_name, $roll_number]);
    $student_info = $stmt_stu->fetch(PDO::FETCH_ASSOC);

    if($student_info) {
        
        // ==========================================
        // 🅰️ যদি সিঙ্গেল রেজাল্ট হয়
        // ==========================================
        if($result_type == 'single') {
            $exam_id = $_POST['exam_id_1'];
            
            // পরীক্ষার নাম আনা
            $ex_info = $pdo_result->prepare("SELECT exam_name FROM exams WHERE id=?");
            $ex_info->execute([$exam_id]);
            $exam_title = $ex_info->fetchColumn();

            // মার্কস আনা
            $sql = "SELECT m.total_mark, s.subject_name 
                    FROM marks m 
                    JOIN subjects s ON m.subject_id = s.id 
                    WHERE m.student_id = ? AND m.exam_id = ?";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$student_info['id'], $exam_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // ডাটা প্রসেসিং (গ্রেড বের করা)
            foreach($rows as $r) {
                $grade_info = getGradeFromDB($r['total_mark'], 100, $pdo_result);
                $final_results[] = [
                    'subject' => $r['subject_name'],
                    'mark'    => $r['total_mark'],
                    'grade'   => $grade_info['grade'],
                    'point'   => $grade_info['point']
                ];
            }
        } 
        // ==========================================
        // 🅱️ যদি গ্র্যান্ড ফাইনাল (Combined) হয়
        // ==========================================
        else {
            $exam1 = $_POST['exam_id_1'];
            $exam2 = $_POST['exam_id_2'];
            $exam_title = "Grand Final Result (Combined)";

            // সব বিষয় আনা (Subjects)
            $sub_stmt = $pdo_result->prepare("SELECT * FROM subjects WHERE class_name = ?");
            $sub_stmt->execute([$class_name]);
            $subjects = $sub_stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach($subjects as $sub) {
                // ১ম পরীক্ষার মার্ক
                $stm1 = $pdo_result->prepare("SELECT total_mark FROM marks WHERE student_id=? AND exam_id=? AND subject_id=?");
                $stm1->execute([$student_info['id'], $exam1, $sub['id']]);
                $m1 = $stm1->fetchColumn() ?: 0; 

                // ২য় পরীক্ষার মার্ক
                $stm2 = $pdo_result->prepare("SELECT total_mark FROM marks WHERE student_id=? AND exam_id=? AND subject_id=?");
                $stm2->execute([$student_info['id'], $exam2, $sub['id']]);
                $m2 = $stm2->fetchColumn() ?: 0;

                // গড় ক্যালকুলেশন (Average)
                $avg_mark = ($m1 + $m2) / 2;
                $avg_mark = round($avg_mark); // পূর্ণসংখ্যা করা

                // গ্রেড বের করা
                $grade_info = getGradeFromDB($avg_mark, 100, $pdo_result);

                $final_results[] = [
                    'subject' => $sub['subject_name'],
                    'mark'    => $avg_mark . " (Avg)",
                    'grade'   => $grade_info['grade'],
                    'point'   => $grade_info['point']
                ];
            }
        }

        if(count($final_results) > 0) {
            $result_show = true;
        } else {
            $error_msg = "ফলাফল পাওয়া যায়নি।";
        }

    } else {
        $error_msg = "ছাত্র খুঁজে পাওয়া যায়নি। রোল ও সেকশন চেক করুন।";
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ফলাফল অনুসন্ধান</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; }
        .search-box { max-width: 600px; margin: 50px auto; border-radius: 10px; overflow: hidden; }
        .result-box { max-width: 800px; margin: 30px auto; background: white; padding: 40px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<?php include __DIR__ . '/public_notice_bar.php'; ?>
<?php if(!$result_show): ?>
<div class="container">
    <div class="card search-box shadow border-0">
        <div class="card-header bg-primary text-white text-center py-3">
            <h4 class="m-0"><i class="fas fa-search"></i> ফলাফল অনুসন্ধান</h4>
        </div>
        <div class="card-body p-4 bg-white">
            <?php if($error_msg): ?><div class="alert alert-danger text-center"><?= $error_msg ?></div><?php endif; ?>
            
            <form method="POST">
                
                <div class="mb-3">
                    <label class="fw-bold text-muted small">রেজাল্টের ধরন</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <input type="radio" class="btn-check" name="result_type" id="single" value="single" checked onchange="toggleExams()">
                            <label class="btn btn-outline-primary w-100 fw-bold" for="single">Single Result</label>
                        </div>
                        <div class="col-6">
                            <input type="radio" class="btn-check" name="result_type" id="grand" value="grand_final" onchange="toggleExams()">
                            <label class="btn btn-outline-success w-100 fw-bold" for="grand">Grand Final</label>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12 mb-3" id="exam_1_box">
                        <label class="fw-bold small">বর্তমান পরীক্ষা (Annual)</label>
                        <select name="exam_id_1" class="form-select" required>
                            <option value="">Select Exam</option>
                            <?php
                            if(isset($pdo_result)){
                                $exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                                foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']}</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <div class="col-12 mb-3" id="exam_2_box" style="display:none;">
                        <label class="fw-bold small text-danger">পূর্বের পরীক্ষা (Half Yearly)</label>
                        <select name="exam_id_2" class="form-select">
                            <option value="">Select Previous Exam</option>
                            <?php
                            foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']}</option>";
                            ?>
                        </select>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-6 mb-3">
                        <label class="fw-bold small">ক্লাস</label>
                        <select name="class_name" id="p_class" class="form-select" required>
                            <option value="">Class</option>
                            <?php
                            if(isset($pdo_att)){
                                $cl = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC")->fetchAll();
                                foreach($cl as $c) echo "<option value='{$c['class']}'>{$c['class']}</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-6 mb-3">
                        <label class="fw-bold small">সেকশন</label>
                        <select name="section_name" id="p_section" class="form-select" required>
                            <option value="">Section</option>
                        </select>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="fw-bold small">রোল নম্বর</label>
                    <input type="number" name="roll_number" class="form-control" placeholder="Ex: 101" required>
                </div>

                <button type="submit" name="search_result" class="btn btn-primary w-100 fw-bold py-2">ফলাফল দেখুন <i class="fas fa-arrow-right ms-2"></i></button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if($result_show): ?>
<div class="container result-box">
    <div class="text-center border-bottom pb-3 mb-3">
        <h2 class="fw-bold text-uppercase text-primary">স্কুলের নাম এখানে দিন</h2>
        <h4 class="badge bg-dark fs-6 mt-2"><?= $exam_title ?></h4>
    </div>

    <div class="row mb-3">
        <div class="col-6">
            <strong>নাম:</strong> <?= htmlspecialchars($student_info['name']) ?><br>
            <strong>আইডি:</strong> <?= htmlspecialchars($student_info['id']) ?>
        </div>
        <div class="col-6 text-end">
            <strong>ক্লাস:</strong> <?= $student_info['class'] ?> (<?= $student_info['section'] ?>)<br>
            <strong>রোল:</strong> <?= $student_info['roll_number'] ?>
        </div>
    </div>

    <table class="table table-bordered text-center align-middle">
        <thead class="table-dark">
            <tr>
                <th>বিষয়</th>
                <th>প্রাপ্ত নম্বর</th>
                <th>গ্রেড</th>
                <th>পয়েন্ট</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $total_gp = 0; 
            $count = 0; 
            $has_fail = false;
            
            // 🔥 অপশনাল সাবজেক্টের লিস্ট (যেগুলো জিপিএতে যোগ হবে না)
            $optional_subjects = ['Physical Education', 'Agriculture', 'Physical Education/Agriculture', 'Arts and Crafts'];

            foreach($final_results as $fr): 
                $sub_name = $fr['subject'];
                // চেক করা হচ্ছে এটি অপশনাল সাবজেক্ট কি না
                $is_optional = false;
                foreach($optional_subjects as $opt) {
                    if (stripos($sub_name, $opt) !== false) { // নামের সাথে মিল পেলে
                        $is_optional = true;
                        break;
                    }
                }

                // যদি অপশনাল না হয়, তবেই জিপিএ যোগ হবে
                if (!$is_optional) {
                    $total_gp += $fr['point'];
                    $count++;
                    if($fr['grade'] == 'F') $has_fail = true;
                }
            ?>
            <tr>
                <td class="text-start ps-3">
                    <?= htmlspecialchars($sub_name) ?> 
                    <?php if($is_optional) echo '<small class="text-muted">(Optional)</small>'; ?>
                </td>
                <td class="fw-bold text-primary"><?= $fr['mark'] ?></td>
                <td><span class="badge bg-<?= ($fr['grade']=='F')?'danger':'secondary' ?>"><?= $fr['grade'] ?></span></td>
                <td><?= $fr['point'] ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot class="bg-light fw-bold">
            <tr>
                <td colspan="3" class="text-end pe-3">মোট জিপিএ (Average)</td>
                <td>
                    <?php 
                    if($has_fail) {
                        echo "<span class='text-danger'>0.00 (F)</span>";
                    } else {
                        echo ($count > 0) ? number_format($total_gp / $count, 2) : "0.00";
                    }
                    ?>
                </td>
            </tr>
        </tfoot>
    </table>

    <div class="text-center mt-4 no-print">
        <button onclick="window.print()" class="btn btn-success fw-bold"><i class="fas fa-print"></i> প্রিন্ট</button>
        <a href="public_result.php" class="btn btn-secondary fw-bold ms-2">আবার সার্চ করুন</a>
    </div>
</div>
<?php endif; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
// ১. Grand Final সিলেক্ট লজিক
function toggleExams() {
    // কোন রেডিও বাটন চেক করা আছে তা দেখা
    if(document.getElementById('grand').checked) {
        document.getElementById('exam_2_box').style.display = 'block';
    } else {
        document.getElementById('exam_2_box').style.display = 'none';
    }
}

// ২. সেকশন লোডার (AJAX)
$(document).ready(function() {
    $('#p_class').change(function() {
        var class_name = $(this).val();
        if(class_name) {
            $.ajax({
                url: "../get_dropdown_data.php",
                method: "POST",
                data: {action: 'get_sections', class_name: class_name},
                success: function(data) {
                    $('#p_section').html(data);
                }
            });
        }
    });
});
</script>

</body>
</html>