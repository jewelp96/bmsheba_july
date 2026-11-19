<?php
// File: result_system/mark_entry_subject.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/blind_entry_interceptor.php';
require_once __DIR__ . '/blind_teacher_privacy_guard.php';

$login_id = $_SESSION['user_id'];
$login_name = $_SESSION['username'] ?? '';
$user_type = $_SESSION['user_type'] ?? 'teacher';

/*
|--------------------------------------------------------------------------
| Global Subject Teacher Lock
|--------------------------------------------------------------------------
| Helper file প্রয়োজন নেই।
| Table না থাকলে page Open থাকবে।
*/
$global_st_status = 'open';
$global_lock_message = 'Time is over. Please contact your admin.';

try {
    $global_stmt = $pdo_result->query(
        "SELECT st_status, lock_message
         FROM result_global_control
         WHERE id = 1
         LIMIT 1"
    );

    $global_row = $global_stmt->fetch(PDO::FETCH_ASSOC);

    if ($global_row) {
        $global_st_status =
            ($global_row['st_status'] ?? 'open') === 'closed'
                ? 'closed'
                : 'open';

        if (trim((string)($global_row['lock_message'] ?? '')) !== '') {
            $global_lock_message =
                trim((string)$global_row['lock_message']);
        }
    }
} catch (Throwable $e) {
    // Table না থাকলে বা query fail হলে mark entry Open থাকবে।
    error_log(
        'ST global lock check: ' . $e->getMessage()
    );
}

if (
    $user_type !== 'admin' &&
    $global_st_status === 'closed'
) {
    include __DIR__ . '/header_teacher.php';

    $safe_message = htmlspecialchars(
        $global_lock_message,
        ENT_QUOTES,
        'UTF-8'
    );

    echo "
        <div class='container mt-5 mb-5'>
            <div class='alert alert-danger text-center shadow p-5'>
                <h2 class='text-danger fw-bold'>
                    <i class='fas fa-lock'></i>
                    Mark Entry Closed
                </h2>

                <p class='lead mb-3'>
                    {$safe_message}
                </p>

                <a
                    href='teacher_dashboard.php'
                    class='btn btn-dark'
                >
                    ড্যাশবোর্ড
                </a>
            </div>
        </div>
    ";

    include __DIR__ . '/footer_teacher.php';
    exit;
}

include __DIR__ . '/header_teacher.php';
/* Live Teacher Tracking */
require_once __DIR__ . '/teacher_presence_tracker.php';

if (file_exists(__DIR__ . '/log_function.php')) {
    include __DIR__ . '/log_function.php';
} elseif (file_exists(__DIR__ . '/log_helper.php')) {
    include __DIR__ . '/log_helper.php';
}


function subjectTeacherEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function subjectTeacherClassNumber(string $className): int
{
    return preg_match('/\d+/', $className, $match)
        ? (int)$match[0]
        : 0;
}

function subjectTeacherIsIct(string $subjectName): bool
{
    $subjectName = strtolower(trim($subjectName));

    return (
        $subjectName === 'ict' ||
        strpos($subjectName, 'ict') !== false ||
        strpos(
            $subjectName,
            'information and communication technology'
        ) !== false
    );
}

function subjectTeacherIctMode(
    string $className,
    string $subjectName
): string {
    if (!subjectTeacherIsIct($subjectName)) {
        return 'normal';
    }

    $classNumber = subjectTeacherClassNumber($className);

    if (in_array($classNumber, [6, 7, 8], true)) {
        return 'junior';
    }

    if (in_array($classNumber, [9, 10], true)) {
        return 'senior';
    }

    return 'normal';
}

function subjectTeacherShowMark($value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    if ((int)$value === -1) {
        return 'A';
    }

    return subjectTeacherEscape($value);
}

function subjectTeacherJuniorWritten(
    $mcqMark,
    $writtenMark
): string {
    if ((int)$mcqMark === -1 || (int)$writtenMark === -1) {
        return 'A';
    }

    $mcq = ($mcqMark === null || $mcqMark === '')
        ? 0
        : (float)$mcqMark;

    $written = ($writtenMark === null || $writtenMark === '')
        ? 0
        : (float)$writtenMark;

    $combined = $mcq + $written;

    return $combined == 0.0
        ? ''
        : subjectTeacherEscape($combined);
}

function subjectTeacherNormalizeMark($value)
{
    $value = strtoupper(trim((string)$value));

    if ($value === 'A') {
        return -1;
    }

    if ($value === '' || !is_numeric($value)) {
        return 0;
    }

    return (float)$value;
}

// ২. আইডি হান্টিং লজিক
$all_possible_ids = [];
$all_possible_ids[] = $login_id;
$all_possible_ids[] = $login_name;

try {
    $stmt = $pdo_att->prepare("SELECT id FROM teachers WHERE name = ?");
    $stmt->execute([$login_name]);
    while($row = $stmt->fetch()) { $all_possible_ids[] = $row['id']; }
} catch(Exception $e) {}

try {
    $stmt = $pdo_result->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$login_name]);
    while($row = $stmt->fetch()) { $all_possible_ids[] = $row['id']; }
} catch(Exception $e) {}

$all_possible_ids = array_unique($all_possible_ids);

// ৩. ডাটা লোড
$assigned_data = [];
$found_count = 0;
try {
    if ($user_type == 'admin') {
        $sql = "SELECT st.class_name, st.section_name, st.subject_id, s.subject_name 
                FROM subject_teachers st
                JOIN subjects s ON st.subject_id = s.id";
        $stmt = $pdo_result->query($sql);
    } else {
        $placeholders = implode(',', array_fill(0, count($all_possible_ids), '?'));
        $sql = "SELECT st.class_name, st.section_name, st.subject_id, s.subject_name 
                FROM subject_teachers st
                JOIN subjects s ON st.subject_id = s.id
                WHERE st.teacher_id IN ($placeholders)";
        $stmt = $pdo_result->prepare($sql);
        $stmt->execute(array_values($all_possible_ids));
    }
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $found_count = count($rows);
    foreach($rows as $row) {
        $assigned_data[$row['class_name']][$row['section_name']][] = [
            'id' => $row['subject_id'], 'name' => $row['subject_name']
        ];
    }
} catch (Exception $e) {}

$selected_exam = trim((string)($_POST['exam_id'] ?? ''));
$selected_class = trim((string)($_POST['class_name'] ?? ''));
$selected_section = trim((string)($_POST['section_name'] ?? ''));
$selected_subject = trim((string)($_POST['subject_id'] ?? ''));

$selected_subject_name = '';
$subject_ict_mode = 'normal';
$is_junior_ict = false;
$is_senior_ict = false;

if (
    $selected_class !== '' &&
    $selected_subject !== ''
) {
    try {
        $subject_name_stmt = $pdo_result->prepare(
            "SELECT subject_name
             FROM subjects
             WHERE id = ?
             LIMIT 1"
        );

        $subject_name_stmt->execute([
            (int)$selected_subject,
        ]);

        $selected_subject_name = trim(
            (string)$subject_name_stmt->fetchColumn()
        );

        $subject_ict_mode = subjectTeacherIctMode(
            $selected_class,
            $selected_subject_name
        );

        $is_junior_ict = ($subject_ict_mode === 'junior');
        $is_senior_ict = ($subject_ict_mode === 'senior');
    } catch (Throwable $e) {
        error_log(
            'Subject teacher ICT mode: ' .
            $e->getMessage()
        );
    }
}

// =================== 🔴 DEADLINE & LOCK CHECK (Section Wise for ST) ===================
if(isset($_POST['search']) || isset($_POST['save_marks'])) {
    $chk_exam = $_POST['exam_id'];
    $chk_class = $_POST['class_name'];
    $chk_section = $_POST['section_name'];
    $current_time = date('Y-m-d H:i:s');

    $stmt_dl = $pdo_result->prepare("SELECT * FROM exam_deadlines WHERE exam_id=? AND class_name=? AND section_name=?");
    $stmt_dl->execute([$chk_exam, $chk_class, $chk_section]);
    $deadline = $stmt_dl->fetch();

    if($deadline) {
        // ১. সময় শেষ কিনা
        if($current_time > $deadline['last_date']) {
            echo "<div class='container mt-5'><div class='alert alert-warning text-center shadow p-5 border border-danger'>
                  <h2 class='display-4 text-danger'><i class='fas fa-clock'></i> সময় শেষ!</h2>
                  <p class='lead'>এই সেকশনের ({$chk_section}) মার্ক এন্ট্রির সময়সীমা পার হয়ে গেছে।</p>
                  <h5 class='bg-white d-inline-block px-3 py-1 rounded'>Last Date: ".date('d-M-Y h:i A', strtotime($deadline['last_date']))."</h5>
                  <br><br><a href='index.php' class='btn btn-dark'>ড্যাশবোর্ড</a>
                  </div></div>";
            include 'footer_teacher.php'; exit;
        }

        // ২. সাবজেক্ট টিচার লক কিনা (st_status)
        if($deadline['st_status'] == 'closed') {
            echo "<div class='container mt-5'><div class='alert alert-danger text-center shadow p-5'>
                  <h2 class='display-4'><i class='fas fa-user-lock'></i> অ্যাক্সেস বন্ধ!</h2>
                  <p class='lead'>এডমিন এই সেকশনের (Class $chk_class - Section $chk_section) জন্য <br><b>Subject Teacher</b> প্যানেল লক করে রেখেছেন।</p>
                  <a href='index.php' class='btn btn-dark'>ড্যাশবোর্ড</a>
                  </div></div>";
            include 'footer_teacher.php'; exit;
        }
    }
}
// =================== END CHECK ===================

// ৪. সার্চ লজিক
$students = [];
$msg = "";
if(isset($_POST['search'])) {
    $safeResultDb = str_replace('`', '``', $db_result_name);

    $sql = "SELECT s.id, s.name, s.roll_number,
                   m.mcq_mark, m.written_mark, m.practical_mark, m.total_mark
            FROM students s
            LEFT JOIN `{$safeResultDb}`.`marks` m
                ON s.id = m.student_id
                AND m.exam_id = ?
                AND m.subject_id = ?
            WHERE s.class = ?
              AND s.section = ?
            ORDER BY CAST(s.roll_number AS UNSIGNED) ASC";
    $stmt = $pdo_att->prepare($sql);
    $stmt->execute([
        $selected_exam,
        $selected_subject,
        $selected_class,
        $selected_section,
    ]);
    $students = $stmt->fetchAll();
    if(!$students) $msg = "<div class='alert alert-warning'>কোনো ছাত্র পাওয়া যায়নি!</div>";
}

// ৫. সেভ লজিক
if(isset($_POST['save_marks'])) {
    $c=0;
    $change_logs = []; 

    foreach($_POST['student_ids'] as $sid) {
        if ($is_junior_ict) {
            // Class 6-8 ICT: combined Written + Practical
            $m_new = 0;
            $w_new = subjectTeacherNormalizeMark(
                $_POST['written'][$sid] ?? ''
            );
        } elseif ($is_senior_ict) {
            // Class 9-10 ICT: MCQ + Practical
            $m_new = subjectTeacherNormalizeMark(
                $_POST['mcq'][$sid] ?? ''
            );
            $w_new = 0;
        } else {
            // Other subjects: Written → MCQ → Practical
            $w_new = subjectTeacherNormalizeMark(
                $_POST['written'][$sid] ?? ''
            );
            $m_new = subjectTeacherNormalizeMark(
                $_POST['mcq'][$sid] ?? ''
            );
        }

        $p_new = subjectTeacherNormalizeMark(
            $_POST['practical'][$sid] ?? ''
        );

        $t =
            ($m_new < 0 ? 0 : $m_new) +
            ($w_new < 0 ? 0 : $w_new) +
            ($p_new < 0 ? 0 : $p_new);
        $gp=0;$gl='F'; 
        if($t>=33){$gp=1;$gl='D';} if($t>=40){$gp=2;$gl='C';} if($t>=50){$gp=3;$gl='B';} 
        if($t>=60){$gp=3.5;$gl='A-';} if($t>=70){$gp=4;$gl='A';} if($t>=80){$gp=5;$gl='A+';}

        $old_sql = "SELECT mcq_mark, written_mark, practical_mark FROM marks 
                    WHERE exam_id=? AND student_id=? AND subject_id=?";
        $stmt_old = $pdo_result->prepare($old_sql);
        $stmt_old->execute([$_POST['exam_id'], $sid, $_POST['subject_id']]);
        $old_data = $stmt_old->fetch(PDO::FETCH_ASSOC);

        $diff_msg = [];
        $roll = $_POST['roll'][$sid] ?? $sid;
        
        $m_old = $old_data ? $old_data['mcq_mark'] : 0;
        $w_old = $old_data ? $old_data['written_mark'] : 0;
        $p_old = $old_data ? $old_data['practical_mark'] : 0;

        if($m_new != $m_old) $diff_msg[] = "MCQ: $m_old->$m_new";
        if($w_new != $w_old) $diff_msg[] = "Wr: $w_old->$w_new";
        if($p_new != $p_old) $diff_msg[] = "Pr: $p_old->$p_new";

        if(!empty($diff_msg)) {
            $change_logs[] = "Roll $roll (" . implode(', ', $diff_msg) . ")";
        }

        $pdo_result->prepare("INSERT INTO marks (exam_id, student_id, class_name, subject_id, mcq_mark, written_mark, practical_mark, total_mark, grade_point, letter_grade) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE mcq_mark=?, written_mark=?, practical_mark=?, total_mark=?, grade_point=?, letter_grade=?")
        ->execute([$_POST['exam_id'], $sid, $_POST['class_name'], $_POST['subject_id'], $m_new, $w_new, $p_new, $t, $gp, $gl, $m_new, $w_new, $p_new, $t, $gp, $gl]);
        $c++;
    }

    if(!empty($change_logs)) {
        $log_str = "Update in Class {$_POST['class_name']} ({$_POST['section_name']}). Changes: " . implode(' | ', $change_logs);
        
        if(function_exists('saveLog')) {
            saveLog($pdo_result, 'Update Marks', $log_str);
        } else {
            $ip = $_SERVER['REMOTE_ADDR'];
            $pdo_result->prepare("INSERT INTO activity_logs (user_id, username, role, action, details, ip_address) VALUES (?, ?, ?, 'Update Marks', ?, ?)")
            ->execute([$login_id, $login_name, $user_type, $log_str, $ip]);
        }
    }
    
    $msg = "<div class='alert alert-success'>$c জন ছাত্রের মার্কস সেভ হয়েছে!</div>";
}
?>


<style>
/*
|--------------------------------------------------------------------------
| Teacher Mark Entry - Mobile Responsive Fix
|--------------------------------------------------------------------------
| ছোট screen-এ mark input অতিরিক্ত সরু হয়ে digit কেটে যাওয়া বন্ধ করবে।
| Table horizontal scroll হবে, কিন্তু input-এর minimum width থাকবে।
*/
.teacher-mark-table-wrap {
    width: 100%;
    overflow-x: auto !important;
    overflow-y: visible;
    -webkit-overflow-scrolling: touch;
}

.teacher-mark-table {
    width: 100%;
    min-width: 720px;
    table-layout: fixed;
}

.teacher-mark-table th,
.teacher-mark-table td {
    vertical-align: middle;
}

.teacher-mark-table th:first-child,
.teacher-mark-table td:first-child {
    width: 220px;
    min-width: 220px;
}

.teacher-mark-table th:last-child,
.teacher-mark-table td:last-child {
    width: 95px;
    min-width: 95px;
}

.teacher-mark-table th:not(:first-child):not(:last-child),
.teacher-mark-table td:not(:first-child):not(:last-child) {
    width: 125px;
    min-width: 125px;
}

.teacher-mark-table .st-mark-input,
.teacher-mark-table .ct-mark-input {
    display: block;
    width: 100% !important;
    min-width: 88px;
    height: 48px;
    padding: 8px 10px !important;
    box-sizing: border-box;
    font-size: 16px !important;
    font-weight: 700;
    line-height: 1.25;
    text-align: center;
    text-overflow: clip;
}

@media (max-width: 767.98px) {
    .teacher-mark-table {
        min-width: 680px;
    }

    .teacher-mark-table th:first-child,
    .teacher-mark-table td:first-child {
        width: 190px;
        min-width: 190px;
    }

    .teacher-mark-table th:not(:first-child):not(:last-child),
    .teacher-mark-table td:not(:first-child):not(:last-child) {
        width: 115px;
        min-width: 115px;
    }

    .teacher-mark-table th:last-child,
    .teacher-mark-table td:last-child {
        width: 85px;
        min-width: 85px;
    }

    .teacher-mark-table .st-mark-input,
    .teacher-mark-table .ct-mark-input {
        min-width: 86px;
        height: 46px;
        padding-left: 8px !important;
        padding-right: 8px !important;
    }
}

@media (max-width: 420px) {
    .teacher-mark-table {
        min-width: 650px;
    }

    .teacher-mark-table th:first-child,
    .teacher-mark-table td:first-child {
        width: 180px;
        min-width: 180px;
    }

    .teacher-mark-table th:not(:first-child):not(:last-child),
    .teacher-mark-table td:not(:first-child):not(:last-child) {
        width: 110px;
        min-width: 110px;
    }
}
</style>

<div class="container mt-4">
    <?php if($found_count == 0): ?>
    <div class="alert alert-danger shadow">
        <strong>⚠️ সতর্কতা:</strong> আপনার আইডিতে কোনো সাবজেক্ট বা ক্লাস অ্যাসাইন করা নেই।
    </div>
    <?php endif; ?>

    <h3 class="text-primary border-bottom pb-2">বিষয়ভিত্তিক মার্ক এন্ট্রি</h3>
    <?php echo $msg; ?>
    
    <div class="card shadow bg-light">
        <div class="card-body">
            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label>পরীক্ষা</label>
                        <select name="exam_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php 
                            $exs = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                            foreach($exs as $e) echo "<option value='{$e['id']}'>{$e['exam_name']}</option>"; 
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3"><label>ক্লাস</label><select name="class_name" id="dd_class" class="form-control" required><option value="">Select Class</option></select></div>
                    <div class="col-md-3"><label>সেকশন</label><select name="section_name" id="dd_section" class="form-control" required><option value="">Select Section</option></select></div>
                    <div class="col-md-3"><label>বিষয়</label><select name="subject_id" id="dd_subject" class="form-control" required><option value="">Select Subject</option></select></div>
                    <div class="col-12"><button type="submit" name="search" class="btn btn-primary w-100">লোড করুন</button></div>
                </div>
            </form>
        </div>
    </div>
    
    <?php if(!empty($students)): ?>
    <form method="POST">
        <input type="hidden" name="exam_id" value="<?= subjectTeacherEscape($selected_exam) ?>">
        <input type="hidden" name="class_name" value="<?= subjectTeacherEscape($selected_class) ?>">
        <input type="hidden" name="section_name" value="<?= subjectTeacherEscape($selected_section) ?>">
        <input type="hidden" name="subject_id" value="<?= subjectTeacherEscape($selected_subject) ?>">
        
        <div class="table-responsive card mt-2 teacher-mark-table-wrap">
            <table class="table table-bordered text-center mb-0 align-middle teacher-mark-table">
                <thead class="bg-light">
                    <tr>
                        <?php if ($is_junior_ict): ?>
                            <th width="30%">Name</th>
                            <th width="30%">
                                Written
                                <small class="d-block text-muted">
                                    MCQ + Written
                                </small>
                            </th>
                            <th width="25%">Practical</th>
                            <th width="15%">Total</th>

                        <?php elseif ($is_senior_ict): ?>
                            <th width="30%">Name</th>
                            <th width="30%">MCQ</th>
                            <th width="25%">Practical</th>
                            <th width="15%">Total</th>

                        <?php else: ?>
                            <th width="25%">Name</th>
                            <th width="20%">Written</th>
                            <th width="20%">MCQ</th>
                            <th width="20%">Practical</th>
                            <th width="15%">Total</th>
                        <?php endif; ?>
                    </tr>
                </thead>

                <tbody>
                <?php foreach($students as $s): ?>
                    <tr>
                        <td class="text-start">
                            <input
                                type="hidden"
                                name="student_ids[]"
                                value="<?= subjectTeacherEscape($s['id']) ?>"
                            >

                            <input
                                type="hidden"
                                name="roll[<?= subjectTeacherEscape($s['id']) ?>]"
                                value="<?= subjectTeacherEscape($s['roll_number']) ?>"
                            >

                            <b><?= subjectTeacherEscape($s['name']) ?></b>
                            <br>
                            <small>
                                Roll:
                                <?= subjectTeacherEscape($s['roll_number']) ?>
                            </small>
                        </td>

                        <?php if ($is_junior_ict): ?>
                            <td>
                                <input
                                    type="text"
                                    name="written[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherJuniorWritten(
                                        $s['mcq_mark'],
                                        $s['written_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="practical[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherShowMark(
                                        $s['practical_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>

                        <?php elseif ($is_senior_ict): ?>
                            <td>
                                <input
                                    type="text"
                                    name="mcq[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherShowMark(
                                        $s['mcq_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="practical[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherShowMark(
                                        $s['practical_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>

                        <?php else: ?>
                            <td>
                                <input
                                    type="text"
                                    name="written[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherShowMark(
                                        $s['written_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="mcq[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherShowMark(
                                        $s['mcq_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="practical[<?= subjectTeacherEscape($s['id']) ?>]"
                                    class="form-control text-center st-mark-input"
                                    data-student="<?= subjectTeacherEscape($s['id']) ?>"
                                    value="<?= subjectTeacherShowMark(
                                        $s['practical_mark']
                                    ) ?>"
                                    placeholder="-"
                                >
                            </td>
                        <?php endif; ?>

                        <td class="fw-bold">
                            <span id="st_total_<?= subjectTeacherEscape($s['id']) ?>">
                                <?= number_format(
                                    (float)($s['total_mark'] ?? 0),
                                    2
                                ) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-2"><button type="submit" name="save_marks" class="btn btn-success w-100">Save Marks</button></div>
    </form>
    <?php endif; ?>
</div>

<script>
var dbData = <?php echo json_encode($assigned_data); ?>;
var cDD = document.getElementById('dd_class');
var sDD = document.getElementById('dd_section');
var subDD = document.getElementById('dd_subject');

window.onload = function() {
    if(Object.keys(dbData).length === 0) { console.log("No Data Found."); }
    for(var c in dbData) { 
        var o = document.createElement('option'); 
        o.value = c; o.text = c; 
        cDD.add(o); 
    }
};

cDD.addEventListener('change', function(){
    sDD.innerHTML = '<option value="">Select Section</option>'; 
    subDD.innerHTML = '<option value="">Select Subject</option>';
    if(dbData[this.value]) { 
        for(var s in dbData[this.value]) { 
            var o = document.createElement('option'); 
            o.value = s; o.text = s; 
            sDD.add(o); 
        } 
    }
});

sDD.addEventListener('change', function(){
    subDD.innerHTML = '<option value="">Select Subject</option>';
    var c = cDD.value;
    var s = this.value;
    if(dbData[c] && dbData[c][s]) { 
        dbData[c][s].forEach(function(sb){ 
            var o = document.createElement('option'); 
            o.value = sb.id; o.text = sb.name; 
            subDD.add(o); 
        }); 
    }
});

function stParseMarkValue(value) {
    const normalized = String(value || '').trim().toUpperCase();

    if (normalized === '' || normalized === 'A') {
        return 0;
    }

    const number = parseFloat(normalized);
    return Number.isFinite(number) ? number : 0;
}

function updateSubjectTeacherTotal(studentId) {
    const inputs = document.querySelectorAll(
        '.st-mark-input[data-student="' + studentId + '"]'
    );

    let total = 0;

    inputs.forEach(function (input) {
        total += stParseMarkValue(input.value);
    });

    const totalElement = document.getElementById(
        'st_total_' + studentId
    );

    if (totalElement) {
        totalElement.textContent = total.toFixed(2);
    }
}

const subjectTeacherMarkInputs = document.querySelectorAll(
    '.st-mark-input[data-student]'
);

const subjectTeacherStudentIds = new Set();

subjectTeacherMarkInputs.forEach(function (input) {
    const studentId = input.dataset.student;
    subjectTeacherStudentIds.add(studentId);

    input.addEventListener('input', function () {
        updateSubjectTeacherTotal(studentId);
    });
});

subjectTeacherStudentIds.forEach(function (studentId) {
    updateSubjectTeacherTotal(studentId);
});
</script>
<?php include 'footer_teacher.php'; ?>