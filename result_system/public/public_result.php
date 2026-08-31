<?php
// ফাইল: result_system/public/public_result.php
// Public Result Search -> মূল/আসল marksheet engine ব্যবহার করবে।
// Result calculation বা marksheet design এখানে duplicate করা হয়নি।

session_start();
error_reporting(0);

require_once __DIR__ . '/../db_config.php';

$host_name   = $_SERVER['HTTP_HOST'] ?? '';
$is_localhost = ($host_name === 'localhost' || $host_name === '127.0.0.1');
$db_res      = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att      = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

$error_msg = '';

$result_type = trim((string)($_POST['result_type'] ?? 'single'));
$class_name  = trim((string)($_POST['class_name'] ?? ''));
$section_name = trim((string)($_POST['section_name'] ?? ''));
$student_id  = trim((string)($_POST['student_id'] ?? ''));
$roll_number = ''; // Student ID verify হওয়ার পর database থেকে নেওয়া হবে
$exam_id     = trim((string)($_POST['exam_id'] ?? ''));
$prev_exam_id = trim((string)($_POST['prev_exam_id'] ?? ''));

if (isset($_POST['search_result'])) {
    if ($class_name === '' || $section_name === '' || $student_id === '' || $exam_id === '') {
        $error_msg = 'ক্লাস, সেকশন, Student ID এবং পরীক্ষা সঠিকভাবে নির্বাচন করুন।';
    } elseif (!ctype_digit($student_id)) {
        $error_msg = 'Student ID শুধু সংখ্যা হবে।';
    } elseif ($result_type === 'grand_final' && $prev_exam_id === '') {
        $error_msg = 'Grand Final Result-এর জন্য পূর্বের পরীক্ষা নির্বাচন করুন।';
    } else {
        try {
            $stmt = $pdo_att->prepare(
                "SELECT id, name, class, section, roll_number
                 FROM $db_att.students
                 WHERE id = ?
                   AND TRIM(class) = ?
                   AND TRIM(section) = ?
                 LIMIT 1"
            );
            $stmt->execute([(int)$student_id, $class_name, $section_name]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                $error_msg = 'ছাত্র খুঁজে পাওয়া যায়নি। Class, Section এবং Student ID আবার যাচাই করুন।';
            } else {
                $examStmt = $pdo_result->prepare(
                    "SELECT id, exam_name, session_year
                     FROM $db_res.exams
                     WHERE id = ?
                     LIMIT 1"
                );
                $examStmt->execute([$exam_id]);
                $examInfo = $examStmt->fetch(PDO::FETCH_ASSOC);

                if (!$examInfo) {
                    $error_msg = 'নির্বাচিত পরীক্ষা পাওয়া যায়নি।';
                } elseif ($result_type === 'grand_final') {
                    $prevStmt = $pdo_result->prepare(
                        "SELECT id FROM $db_res.exams WHERE id = ? LIMIT 1"
                    );
                    $prevStmt->execute([$prev_exam_id]);

                    if (!$prevStmt->fetchColumn()) {
                        $error_msg = 'পূর্বের পরীক্ষা পাওয়া যায়নি।';
                    }
                }

                if ($error_msg === '') {
                    $roll_number = trim((string)($student['roll_number'] ?? ''));
                    if ($roll_number === '') {
                        $error_msg = 'এই Student ID-এর Roll Number পাওয়া যায়নি।';
                    } else {
                        $open_real_marksheet = true;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Public result search error: ' . $e->getMessage());
            $error_msg = 'ফলাফল খুঁজতে সমস্যা হয়েছে। পরে আবার চেষ্টা করুন।';
        }
    }
}

$classes = [];
$exams = [];

try {
    $classes = $pdo_att->query(
        "SELECT DISTINCT TRIM(class) AS class
         FROM $db_att.students
         WHERE TRIM(class) <> ''
         ORDER BY CAST(class AS UNSIGNED) ASC, class ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $classes = [];
}

try {
    $exams = $pdo_result->query(
        "SELECT id, exam_name, session_year
         FROM $db_res.exams
         ORDER BY id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exams = [];
}

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Public Result - BM Union School & College</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            background: #f5f8fb;
            font-family: Arial, Helvetica, sans-serif;
            color: #1d2731;
        }
        .public-result-wrap { max-width: 760px; margin: 35px auto; padding: 0 14px; }
        .result-card { border: 0; border-radius: 18px; overflow: hidden; box-shadow: 0 12px 38px rgba(25,46,65,.14); }
        .school-head { background: #263746; color: #fff; text-align: center; padding: 24px 20px 20px; }
        .school-logo { width: 76px; height: 76px; object-fit: contain; background: #fff; border-radius: 50%; padding: 5px; margin-bottom: 8px; }
        .school-name { margin: 0; font-family: "Times New Roman", Georgia, serif; font-size: 28px; line-height: 1.1; font-weight: 900; text-transform: uppercase; letter-spacing: .3px; }
        .school-address { margin: 4px 0 0; font-size: 14px; font-weight: 700; }
        .page-title { margin-top: 12px; display: inline-block; border: 1px solid rgba(255,255,255,.65); border-radius: 6px; padding: 5px 14px; font-size: 14px; font-weight: 800; letter-spacing: .4px; }
        .card-body { padding: 28px; background: #fff; }
        .form-label { font-weight: 800; font-size: 13px; margin-bottom: 6px; }
        .form-select, .form-control { min-height: 46px; border-radius: 9px; border: 1px solid #cfd7df; font-weight: 600; }
        .form-select:focus, .form-control:focus { border-color: #263746; box-shadow: 0 0 0 .2rem rgba(38,55,70,.12); }
        .result-type-box .btn { min-height: 46px; display: flex; align-items: center; justify-content: center; font-weight: 800; }
        .search-btn { min-height: 50px; border: 0; border-radius: 9px; background: #263746; font-size: 16px; font-weight: 900; }
        .search-btn:hover { background: #17242f; }
        .help-note { margin-top: 18px; background: #f1f5f8; border-left: 4px solid #263746; padding: 11px 13px; border-radius: 6px; font-size: 12.5px; color: #4d5c69; }
        @media (max-width: 576px) {
            .public-result-wrap { margin-top: 15px; }
            .card-body { padding: 20px 16px; }
            .school-name { font-size: 22px; }
            .school-logo { width: 65px; height: 65px; }
        }
    </style>
</head>
<body>

<?php
$noticeFile = __DIR__ . '/public_notice_bar.php';
if (file_exists($noticeFile)) {
    include $noticeFile;
}
?>

<div class="public-result-wrap">
    <div class="card result-card">
        <div class="school-head">
            <img src="../../assets/logo.png" alt="School Logo" class="school-logo">
            <h1 class="school-name">BM UNION SCHOOL &amp; COLLEGE</h1>
            <div class="school-address">Bandar, Narayanganj</div>
            <div class="page-title"><i class="fa-solid fa-file-lines me-1"></i> ONLINE RESULT / ACADEMIC TRANSCRIPT</div>
        </div>

        <div class="card-body">
            <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger text-center fw-bold">
                    <i class="fa-solid fa-circle-exclamation me-1"></i> <?= h($error_msg) ?>
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label">রেজাল্টের ধরন</label>
                    <div class="row g-2 result-type-box">
                        <div class="col-6">
                            <input type="radio" class="btn-check" name="result_type" id="single" value="single" <?= $result_type !== 'grand_final' ? 'checked' : '' ?> onchange="toggleExams()">
                            <label class="btn btn-outline-primary w-100" for="single">Single Result</label>
                        </div>
                        <div class="col-6">
                            <input type="radio" class="btn-check" name="result_type" id="grand" value="grand_final" <?= $result_type === 'grand_final' ? 'checked' : '' ?> onchange="toggleExams()">
                            <label class="btn btn-outline-success w-100" for="grand">Grand Final</label>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">বর্তমান পরীক্ষা</label>
                        <select name="exam_id" class="form-select" required>
                            <option value="">Select Exam</option>
                            <?php foreach ($exams as $ex): ?>
                                <?php
                                $examLabel = trim((string)$ex['exam_name']);
                                if (!empty($ex['session_year'])) $examLabel .= ' - ' . $ex['session_year'];
                                ?>
                                <option value="<?= h($ex['id']) ?>" <?= (string)$exam_id === (string)$ex['id'] ? 'selected' : '' ?>><?= h($examLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6" id="prev_exam_box" style="<?= $result_type === 'grand_final' ? '' : 'display:none;' ?>">
                        <label class="form-label text-danger">পূর্বের পরীক্ষা</label>
                        <select name="prev_exam_id" id="prev_exam_id" class="form-select">
                            <option value="">Select Previous Exam</option>
                            <?php foreach ($exams as $ex): ?>
                                <?php
                                $examLabel = trim((string)$ex['exam_name']);
                                if (!empty($ex['session_year'])) $examLabel .= ' - ' . $ex['session_year'];
                                ?>
                                <option value="<?= h($ex['id']) ?>" <?= (string)$prev_exam_id === (string)$ex['id'] ? 'selected' : '' ?>><?= h($examLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">ক্লাস</label>
                        <select name="class_name" id="p_class" class="form-select" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= h($c['class']) ?>" <?= $class_name === (string)$c['class'] ? 'selected' : '' ?>>Class <?= h($c['class']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">সেকশন</label>
                        <select name="section_name" id="p_section" class="form-select" data-selected="<?= h($section_name) ?>" required>
                            <option value="">Select Section</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Student ID</label>
                        <input type="text" name="student_id" class="form-control" value="<?= h($student_id) ?>" placeholder="মার্কশিটে থাকা Student ID লিখুন (যেমন: 4286)" inputmode="numeric" pattern="[0-9]+" required>
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" name="search_result" value="1" class="btn btn-primary search-btn w-100">
                            <i class="fa-solid fa-magnifying-glass me-2"></i> আসল মার্কশিট দেখুন
                        </button>
                    </div>
                </div>
            </form>

            <div class="help-note">মার্কশিটে থাকা Student ID ব্যবহার করুন। এই Public page-এ আলাদা GPA/Total/Pass-Fail হিসাব করা হয় না; মূল Marksheet Engine-এর result-ই দেখানো হবে।</div>
        </div>
    </div>
</div>

<?php if (!empty($open_real_marksheet)): ?>
    <form id="openRealMarksheet" method="POST" action="../view_marksheet_print.php" style="display:none;">
        <input type="hidden" name="class_name" value="<?= h($class_name) ?>">
        <input type="hidden" name="section_name" value="<?= h($section_name) ?>">
        <input type="hidden" name="roll_number" value="<?= h($roll_number) ?>">
        <input type="hidden" name="exam_id" value="<?= h($exam_id) ?>">
        <input type="hidden" name="prev_exam_id" value="<?= h($prev_exam_id) ?>">
        <input type="hidden" name="result_type" value="<?= h($result_type) ?>">
    </form>
    <script>document.getElementById('openRealMarksheet').submit();</script>
<?php endif; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
function toggleExams() {
    const isGrand = document.getElementById('grand').checked;
    const prevBox = document.getElementById('prev_exam_box');
    const prevExam = document.getElementById('prev_exam_id');
    prevBox.style.display = isGrand ? '' : 'none';
    prevExam.required = isGrand;
    if (!isGrand) prevExam.value = '';
}

function loadSections(className, selectedSection = '') {
    const sectionSelect = $('#p_section');
    if (!className) {
        sectionSelect.html('<option value="">Select Section</option>');
        return;
    }
    sectionSelect.html('<option value="">Loading...</option>');
    $.ajax({
        url: "../get_dropdown_data.php",
        method: "POST",
        data: { action: "get_sections", class_name: className },
        success: function(data) {
            sectionSelect.html(data);
            if (selectedSection) sectionSelect.val(selectedSection);
        },
        error: function() {
            sectionSelect.html('<option value="">Section load failed</option>');
        }
    });
}

$(document).ready(function() {
    toggleExams();
    const classSelect = $('#p_class');
    const oldSection = $('#p_section').data('selected') || '';
    if (classSelect.val()) loadSections(classSelect.val(), oldSection);
    classSelect.on('change', function() { loadSections($(this).val(), ''); });
});
</script>
</body>
</html>
