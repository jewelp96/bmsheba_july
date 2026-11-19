<?php
// ফাইল: Result_system/mark_entry.php
session_start();
error_reporting(0);
ini_set('display_errors', '0');

// 🔒 শুধুমাত্র লগইন চেক থাকবে
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'header.php';
include 'db_config.php';
require_once __DIR__ . '/blind_entry_interceptor.php';
require_once __DIR__ . '/blind_teacher_privacy_guard.php';

// db_config.php থেকে Local/Live database name নেওয়া হবে
$db_res = $db_result_name;
$db_att = $db_att_name;
$safe_db_res = str_replace('`', '``', $db_res);
$safe_db_att = str_replace('`', '``', $db_att);

$user_type = $_SESSION['user_type'] ?? 'teacher';
$message = "";
$students = [];

// হেল্পার ফাংশন
function processMarkInput($val) {
    $val = trim((string)$val);
    if ($val === "") return 0;
    if (strtoupper($val) === 'A') return -1;
    return (float)$val;
}

function showMark($val) {
    if ($val === null || $val === "") return "";
    if ($val == -1) return "A";
    return (float)$val;
}

function getMarkEntryClassNumber($className) {
    return preg_match('/\d+/', (string)$className, $match)
        ? (int)$match[0]
        : 0;
}

function isJuniorMarkEntryClass($className) {
    return in_array(
        getMarkEntryClassNumber($className),
        [6, 7, 8],
        true
    );
}

function isJuniorIctSubject($pdoResult, $className, $subjectId) {
    $classNumber = getMarkEntryClassNumber($className);

    if (!in_array($classNumber, [6, 7, 8], true)) {
        return false;
    }

    try {
        $stmt = $pdoResult->prepare(
            "SELECT subject_name
             FROM subjects
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([(int)$subjectId]);

        $subjectName = strtolower(
            trim((string)$stmt->fetchColumn())
        );

        return (
            strpos($subjectName, 'ict') !== false ||
            strpos(
                $subjectName,
                'information and communication technology'
            ) !== false
        );
    } catch (Throwable $e) {
        error_log(
            'Junior ICT detection failed: ' .
            $e->getMessage()
        );
        return false;
    }
}

function isSeniorIctSubject($pdoResult, $className, $subjectId) {
    $classNumber = getMarkEntryClassNumber($className);

    if (!in_array($classNumber, [9, 10], true)) {
        return false;
    }

    try {
        $stmt = $pdoResult->prepare(
            "SELECT subject_name
             FROM subjects
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([(int)$subjectId]);

        $subjectName = strtolower(
            trim((string)$stmt->fetchColumn())
        );

        return (
            strpos($subjectName, 'ict') !== false ||
            strpos(
                $subjectName,
                'information and communication technology'
            ) !== false
        );
    } catch (Throwable $e) {
        error_log(
            'Senior ICT detection failed: ' .
            $e->getMessage()
        );
        return false;
    }
}

function showJuniorIctWritten($mcqMark, $writtenMark) {
    if ($mcqMark == -1 || $writtenMark == -1) {
        return 'A';
    }

    $mcq = (
        $mcqMark === null ||
        $mcqMark === ''
    ) ? 0 : (float)$mcqMark;

    $written = (
        $writtenMark === null ||
        $writtenMark === ''
    ) ? 0 : (float)$writtenMark;

    $total = $mcq + $written;

    return $total == 0 ? '' : $total;
}


/**
 * Subject name normalize করে Mark Entry column rule নির্ধারণ করা হবে।
 */
function normalizeMarkEntrySubjectName($subjectName) {
    $subjectName = strtolower(trim((string)$subjectName));
    $subjectName = str_replace(
        ['&', '_', '-', '/', '.', '(', ')'],
        [' and ', ' ', ' ', ' ', ' ', ' ', ' '],
        $subjectName
    );
    return preg_replace('/\s+/', ' ', $subjectName);
}

function getMarkEntrySubjectName($pdoResult, $subjectId) {
    try {
        $stmt = $pdoResult->prepare(
            "SELECT subject_name
             FROM subjects
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([(int)$subjectId]);

        return trim((string)$stmt->fetchColumn());
    } catch (Throwable $e) {
        error_log(
            'Mark Entry subject name load failed: '
            . $e->getMessage()
        );

        return '';
    }
}

/**
 * Final column rules:
 *
 * Class 6/7/8:
 *   ICT                 = Combined Written (MCQ + Written) + Practical
 *   English I/II        = Written only
 *   Class 6/7 PE/Agri   = Practical only
 *   Class 8 Agriculture = Practical only
 *   Other               = Written + MCQ
 *
 * Class 9/10:
 *   Written + MCQ (No Practical):
 *     Accounting, Bangla I/II, BGS,
 *     Business Entrepreneurship, Civics, Finance & Banking,
 *     History, Mathematics, Religion, Geography.
 *
 *   English I/II:
 *     Written only (No MCQ, No Practical).
 *
 *   Practical Only:
 *     Career Education, Physical Education & Health.
 *
 *   Science:
 *     Written + MCQ (No Practical).
 *
 *   All 3:
 *     Agriculture, Physics, Chemistry, Higher Math, Biology.
 *
 *   ICT:
 *     MCQ + Practical.
 *
 * Unlisted senior subject existing behaviour অনুযায়ী
 * Written + MCQ + Practical রাখবে।
 */
function getMarkEntrySubjectLayout(
    $pdoResult,
    $className,
    $subjectId
) {
    $classNumber =
        getMarkEntryClassNumber($className);

    $subjectName =
        getMarkEntrySubjectName(
            $pdoResult,
            $subjectId
        );

    $normalized =
        normalizeMarkEntrySubjectName(
            $subjectName
        );

    $layout = [
        'subject_name' => $subjectName,
        'normalized_name' => $normalized,
        'show_written' => true,
        'show_mcq' => true,
        'show_practical' => true,
        'junior_ict_combined' => false,
        'type' => 'default_all_three',
    ];

    // Class 6-8
    if (in_array($classNumber, [6, 7, 8], true)) {
        $isIct = (
            strpos($normalized, 'ict') !== false
            ||
            strpos(
                $normalized,
                'information and communication technology'
            ) !== false
        );

        /*
         * Junior ICT:
         * Combined Written (MCQ + Written) + Practical.
         * Existing rule unchanged.
         */
        if ($isIct) {
            $layout['show_written'] = true;
            $layout['show_mcq'] = false;
            $layout['show_practical'] = true;
            $layout['junior_ict_combined'] = true;
            $layout['type'] = 'junior_ict';

            return $layout;
        }

        /*
         * Class 6/7/8 English-I / English-II:
         * শুধু Written থাকবে।
         * MCQ এবং Practical থাকবে না।
         */
        $isJuniorEnglish =
            strpos($normalized, 'english') !== false;

        if ($isJuniorEnglish) {
            $layout['show_written'] = true;
            $layout['show_mcq'] = false;
            $layout['show_practical'] = false;
            $layout['type'] = 'junior_english_written_only';

            return $layout;
        }

        /*
         * Junior Physical Education / Agriculture detection.
         * "PHYSICAL EDUCATION / AGRICULTURE" combined name-ও match করবে।
         */
        $isJuniorPhysicalEducation =
            strpos($normalized, 'physical education') !== false;

        $isJuniorAgriculture = (
            strpos($normalized, 'agriculture') !== false
            ||
            strpos($normalized, 'agri studies') !== false
            ||
            $normalized === 'agri'
        );

        /*
         * Class 6/7:
         * Physical Education / Agriculture = Practical only.
         *
         * Class 8:
         * Agriculture = Practical only.
         */
        $isJuniorPracticalOnly = (
            (
                in_array($classNumber, [6, 7], true)
                &&
                (
                    $isJuniorPhysicalEducation
                    ||
                    $isJuniorAgriculture
                )
            )
            ||
            (
                $classNumber === 8
                &&
                $isJuniorAgriculture
            )
        );

        if ($isJuniorPracticalOnly) {
            $layout['show_written'] = false;
            $layout['show_mcq'] = false;
            $layout['show_practical'] = true;
            $layout['type'] = 'junior_practical_only';

            return $layout;
        }

        /*
         * Other Class 6/7/8 subjects:
         * Written + MCQ, Practical নেই।
         */
        $layout['show_written'] = true;
        $layout['show_mcq'] = true;
        $layout['show_practical'] = false;
        $layout['type'] = 'junior_normal';

        return $layout;
    }

    // Class 9-10
    if (in_array($classNumber, [9, 10], true)) {
        $isIct = (
            strpos($normalized, 'ict') !== false
            ||
            strpos(
                $normalized,
                'information and communication technology'
            ) !== false
        );

        if ($isIct) {
            $layout['show_written'] = false;
            $layout['show_mcq'] = true;
            $layout['show_practical'] = true;
            $layout['type'] = 'senior_ict';

            return $layout;
        }

        /*
         * Class 9-10 English-I / English-II:
         * শুধু Written input থাকবে।
         * MCQ এবং Practical থাকবে না।
         */
        if (strpos($normalized, 'english') !== false) {
            $layout['show_written'] = true;
            $layout['show_mcq'] = false;
            $layout['show_practical'] = false;
            $layout['type'] = 'senior_english_written_only';

            return $layout;
        }

        $isPracticalOnly = (
            strpos($normalized, 'career education') !== false
            ||
            (
                strpos($normalized, 'physical education') !== false
                &&
                (
                    strpos($normalized, 'health') !== false
                    || $normalized === 'physical education'
                )
            )
        );

        if ($isPracticalOnly) {
            $layout['show_written'] = false;
            $layout['show_mcq'] = false;
            $layout['show_practical'] = true;
            $layout['type'] = 'senior_practical_only';

            return $layout;
        }

        /*
         * Class 9-10 SCIENCE:
         * Written + MCQ, Practical থাকবে না।
         */
        $isSeniorScience =
            ($normalized === 'science')
            || ($normalized === 'general science');

        if ($isSeniorScience) {
            $layout['show_written'] = true;
            $layout['show_mcq'] = true;
            $layout['show_practical'] = false;
            $layout['type'] = 'senior_science_no_practical';

            return $layout;
        }

        /*
         * Class 9-10 practical subjects:
         * Agriculture / Physics / Chemistry /
         * Higher Math / Biology = Written + MCQ + Practical.
         */
        $allThreePatterns = [
            'agriculture',
            'agri studies',
            'physics',
            'chemistry',
            'higher math',
            'higher mathematics',
            'biology',
        ];

        foreach ($allThreePatterns as $pattern) {
            if (strpos($normalized, $pattern) !== false) {
                $layout['show_written'] = true;
                $layout['show_mcq'] = true;
                $layout['show_practical'] = true;
                $layout['type'] = 'senior_all_three';

                return $layout;
            }
        }

        $noPracticalPatterns = [
            'accounting',
            'bangla',
            'bgs',
            'business entrepreneurship',
            'civics',
            'finance and banking',
            'history',
            'mathematics',
            'math',
            'religion',
            'geography',
        ];

        foreach ($noPracticalPatterns as $pattern) {
            if (strpos($normalized, $pattern) !== false) {
                $layout['show_written'] = true;
                $layout['show_mcq'] = true;
                $layout['show_practical'] = false;
                $layout['type'] = 'senior_no_practical';

                return $layout;
            }
        }
    }

    return $layout;
}

// Browser bypass হলেও 3 digit numeric mark server-side-এ save হবে না।
function hasThreeDigitMarkInput($value) {
    $value = trim((string)$value);

    if ($value === '' || strtoupper($value) === 'A') {
        return false;
    }

    if (!is_numeric($value)) {
        return false;
    }

    return abs((float)$value) >= 100;
}

// ==========================================
// 1. মার্ক সেভ লজিক
// ==========================================
if (isset($_POST['save_marks'])) {
    $p_exam_id = $_POST['exam_id'] ?? '';
    $p_class_name = $_POST['class_name'] ?? '';
    $p_section_name = $_POST['section_name'] ?? '';
    $p_subject_id = $_POST['subject_id'] ?? '';

    $student_ids = $_POST['student_ids'] ?? [];
    $success_count = 0;
    $failed_count = 0;

    $save_is_junior_class = isJuniorMarkEntryClass(
        $p_class_name
    );

    $save_is_junior_ict = isJuniorIctSubject(
        $pdo_result,
        $p_class_name,
        $p_subject_id
    );

    $save_is_senior_ict = isSeniorIctSubject(
        $pdo_result,
        $p_class_name,
        $p_subject_id
    );

    $save_subject_layout = getMarkEntrySubjectLayout(
        $pdo_result,
        $p_class_name,
        $p_subject_id
    );

    if (empty($student_ids)) {
        $message = "<div class='alert alert-danger'>কোনো ছাত্রের তথ্য পাওয়া যায়নি। আবার তালিকা লোড করে সেভ করুন।</div>";
    } else {
        // 3 digit protection: visible/relevant input-গুলিই check হবে।
        $three_digit_found = false;

        foreach ($student_ids as $sid) {
            $valuesToCheck = [];

            if (!empty($save_subject_layout['show_written'])) {
                $valuesToCheck[] =
                    $_POST['written'][$sid]
                    ?? '';
            }

            if (!empty($save_subject_layout['show_mcq'])) {
                $valuesToCheck[] =
                    $_POST['mcq'][$sid]
                    ?? '';
            }

            if (!empty($save_subject_layout['show_practical'])) {
                $valuesToCheck[] =
                    $_POST['practical'][$sid]
                    ?? '';
            }

            foreach ($valuesToCheck as $checkValue) {
                if (hasThreeDigitMarkInput($checkValue)) {
                    $three_digit_found = true;
                    break 2;
                }
            }
        }

        if ($three_digit_found) {
            $message = "<div class='alert alert-danger shadow-sm border-0'><i class='fas fa-exclamation-triangle me-1'></i> ৩ digit-এর নম্বর দেওয়া যাবে না। ভুল নম্বর ঠিক করে আবার Save করুন।</div>";
        } else {
            $sql = "INSERT INTO marks
                    (exam_id, student_id, class_name, subject_id, mcq_mark, written_mark, practical_mark, total_mark, grade_point, letter_grade)
                    VALUES
                    (:eid, :sid, :cls, :sub, :mcq, :wri, :prac, :tot, :gpa, :grade)
                    ON DUPLICATE KEY UPDATE
                    class_name = :u_cls,
                    mcq_mark = :u_mcq,
                    written_mark = :u_wri,
                    practical_mark = :u_prac,
                    total_mark = :u_tot,
                    grade_point = :u_gpa,
                    letter_grade = :u_grade";

            $stmt = $pdo_result->prepare($sql);

            foreach ($student_ids as $sid) {
                /*
                 * শুধু visible column-এর value save হবে।
                 * Hidden/disabled component 0 রাখা হবে, যাতে পুরোনো
                 * practical/CQ/MCQ ভুল করে Total-এ যোগ না হয়।
                 */
                if (!empty($save_subject_layout['show_written'])) {
                    $written = processMarkInput(
                        $_POST['written'][$sid] ?? ''
                    );
                } else {
                    $written = 0;
                }

                if (!empty($save_subject_layout['show_mcq'])) {
                    $mcq = processMarkInput(
                        $_POST['mcq'][$sid] ?? ''
                    );
                } else {
                    $mcq = 0;
                }

                if (!empty($save_subject_layout['show_practical'])) {
                    $practical = processMarkInput(
                        $_POST['practical'][$sid] ?? ''
                    );
                } else {
                    $practical = 0;
                }

                /*
                 * Class 6-8 ICT:
                 * UI-তে MCQ + Written একটি combined Written field।
                 * Combined value written_mark-এ save হবে, mcq_mark = 0।
                 */
                if (!empty($save_subject_layout['junior_ict_combined'])) {
                    $mcq = 0;
                }

                // A হলে total-এর জন্য 0 ধরা হবে
                $calc_mcq = ($mcq == -1) ? 0 : $mcq;
                $calc_written = ($written == -1) ? 0 : $written;
                $calc_practical = ($practical == -1) ? 0 : $practical;
                $total = $calc_mcq + $calc_written + $calc_practical;

                $gpa = 0.00;
                $grade = 'F';

                if ($total >= 80) {
                    $gpa = 5.00;
                    $grade = 'A+';
                } elseif ($total >= 70) {
                    $gpa = 4.00;
                    $grade = 'A';
                } elseif ($total >= 60) {
                    $gpa = 3.50;
                    $grade = 'A-';
                } elseif ($total >= 50) {
                    $gpa = 3.00;
                    $grade = 'B';
                } elseif ($total >= 40) {
                    $gpa = 2.00;
                    $grade = 'C';
                } elseif ($total >= 33) {
                    $gpa = 1.00;
                    $grade = 'D';
                }

                try {
                    $stmt->execute([
                        ':eid' => $p_exam_id,
                        ':sid' => $sid,
                        ':cls' => $p_class_name,
                        ':sub' => $p_subject_id,
                        ':mcq' => $mcq,
                        ':wri' => $written,
                        ':prac' => $practical,
                        ':tot' => $total,
                        ':gpa' => $gpa,
                        ':grade' => $grade,
                        ':u_cls' => $p_class_name,
                        ':u_mcq' => $mcq,
                        ':u_wri' => $written,
                        ':u_prac' => $practical,
                        ':u_tot' => $total,
                        ':u_gpa' => $gpa,
                        ':u_grade' => $grade,
                    ]);

                    $success_count++;
                } catch (PDOException $e) {
                    $failed_count++;
                    error_log(
                        'Mark save failed for student ID ' .
                        $sid . ': ' . $e->getMessage()
                    );
                }
            }

            if ($failed_count === 0) {
                $message = "<div class='alert alert-success shadow-sm border-0'><i class='fas fa-check-circle'></i> সফলভাবে {$success_count} জন ছাত্রের মার্ক সেভ হয়েছে!</div>";
            } elseif ($success_count > 0) {
                $message = "<div class='alert alert-warning shadow-sm border-0'>সফলভাবে {$success_count} জনের মার্ক সেভ হয়েছে, {$failed_count} জনের সেভ হয়নি।</div>";
            } else {
                $message = "<div class='alert alert-danger shadow-sm border-0'>মার্ক সেভ হয়নি। Database user-এর INSERT/UPDATE privilege পরীক্ষা করুন।</div>";
            }
        }
    }
}

// ==========================================
// 2. ছাত্র খোঁজার লজিক
// ==========================================
if (isset($_POST['search'])) {
    $exam_id = $_POST['exam_id'];
    $class_name = $_POST['class_name'];
    $section_name = $_POST['section_name'];
    $subject_id = $_POST['subject_id'];

    $sql = "SELECT s.id, s.name, s.roll_number,
            m.mcq_mark, m.written_mark, m.practical_mark, m.total_mark
            FROM `{$safe_db_att}`.`students` s
            LEFT JOIN `{$safe_db_res}`.`marks` m
            ON s.id = m.student_id
            AND m.exam_id = :eid
            AND m.subject_id = :sub
            WHERE s.class = :cls
            AND s.section = :sec
            ORDER BY s.roll_number ASC";

    try {
        $stmt = $pdo_att->prepare($sql);
        $stmt->execute([
            ':cls' => $class_name,
            ':sec' => $section_name,
            ':eid' => $exam_id,
            ':sub' => $subject_id
        ]);

        $students = $stmt->fetchAll();

        $is_junior_class = isJuniorMarkEntryClass(
            $class_name
        );

        $is_junior_ict = isJuniorIctSubject(
            $pdo_result,
            $class_name,
            $subject_id
        );

        $is_senior_ict = isSeniorIctSubject(
            $pdo_result,
            $class_name,
            $subject_id
        );

        $subject_layout = getMarkEntrySubjectLayout(
            $pdo_result,
            $class_name,
            $subject_id
        );
    } catch (PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}

$is_junior_class = $is_junior_class ?? false;
$is_junior_ict = $is_junior_ict ?? false;
$is_senior_ict = $is_senior_ict ?? false;

$subject_layout = $subject_layout ?? [
    'subject_name' => '',
    'normalized_name' => '',
    'show_written' => true,
    'show_mcq' => true,
    'show_practical' => true,
    'junior_ict_combined' => false,
    'type' => 'default_all_three',
];
?>

<style>
    .box-input {
        border: 1px solid #d1d3e2;
        border-radius: 5px;
        padding: 8px;
        text-align: center;
        font-weight: 600;
        color: #5a5c69;
        background-color: #fff;
        width: 100%;
        transition: all 0.2s;
        font-size: 1rem;
    }

    .box-input:focus {
        border-color: #4e73df;
        box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.15);
        outline: none;
    }

    .table-box thead th {
        background-color: #f8f9fc;
        color: #4e73df;
        font-weight: 700;
        border-bottom: 2px solid #e3e6f0;
        text-transform: uppercase;
        font-size: 0.8rem;
    }

    .student-info {
        font-weight: 600;
        color: #2e2f3e;
    }

    .total-badge {
        font-size: 1.1rem;
        font-weight: bold;
        color: #2e2f3e;
        background: #eaecf4;
        padding: 5px 15px;
        border-radius: 20px;
    }
</style>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="text-gray-800">
            <i class="fas fa-edit text-primary"></i> মার্ক এন্ট্রি
        </h3>

        <a href="index.php" class="btn btn-sm btn-secondary shadow-sm">
            ড্যাশবোর্ড
        </a>
    </div>

    <?php echo $message; ?>

    <div class="card shadow mb-4 border-0">
        <div class="card-body bg-light rounded border-bottom-primary">
            <form method="POST" class="row g-3">

                <div class="col-md-3">
                    <label class="fw-bold small text-muted">পরীক্ষা</label>
                    <select name="exam_id" class="form-control" required>
                        <option value="">নির্বাচন করুন...</option>
                        <?php
                        $exams = $pdo_result->query(
                            "SELECT * FROM exams ORDER BY id DESC"
                        )->fetchAll();

                        foreach ($exams as $ex) {
                            $sel = (
                                isset($exam_id) &&
                                $ex['id'] == $exam_id
                            ) ? 'selected' : '';

                            echo "<option value='{$ex['id']}' $sel>{$ex['exam_name']} ({$ex['session_year']})</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="fw-bold small text-muted">ক্লাস</label>
                    <select name="class_name" id="class_select" class="form-control" required>
                        <option value="">ক্লাস নির্বাচন করুন...</option>
                        <?php
                        $classes = $pdo_att->query(
                            "SELECT DISTINCT class FROM students ORDER BY class ASC"
                        )->fetchAll();

                        foreach ($classes as $cls) {
                            $sel = (
                                isset($class_name) &&
                                $cls['class'] == $class_name
                            ) ? 'selected' : '';

                            echo "<option value='{$cls['class']}' $sel>{$cls['class']}</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold small text-muted">সেকশন</label>
                    <select name="section_name" id="section_select" class="form-control" required>
                        <option value="">প্রথমে ক্লাস বাছুন</option>
                        <?php
                        if (isset($section_name) && $section_name != "") {
                            $safeSection = htmlspecialchars(
                                (string)$section_name,
                                ENT_QUOTES,
                                'UTF-8'
                            );
                            echo "<option value='{$safeSection}' selected>{$safeSection}</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold small text-muted">বিষয়</label>
                    <select name="subject_id" id="subject_select" class="form-control" required>
                        <option value="">প্রথমে সেকশন বাছুন</option>
                        <?php
                        if (isset($subject_id) && $subject_id != "") {
                            $sub_q = $pdo_result->prepare(
                                "SELECT * FROM subjects WHERE id = ?"
                            );
                            $sub_q->execute([$subject_id]);
                            $f_sub = $sub_q->fetch();

                            if ($f_sub) {
                                $safeSubject = htmlspecialchars(
                                    (string)$f_sub['subject_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );

                                echo "<option value='" . (int)$subject_id . "' selected>{$safeSubject}</option>";
                            }
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" name="search" class="btn btn-primary w-100 fw-bold shadow-sm">
                        <i class="fas fa-search"></i> লোড করুন
                    </button>
                </div>

            </form>
        </div>
    </div>

    <?php if (!empty($students)): ?>
    <form method="POST" id="markEntryForm">

        <input type="hidden" name="exam_id" value="<?php echo htmlspecialchars((string)$exam_id, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="class_name" value="<?php echo htmlspecialchars((string)$class_name, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="section_name" value="<?php echo htmlspecialchars((string)$section_name, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="subject_id" value="<?php echo (int)$subject_id; ?>">

        <div class="card shadow mb-4 border-0">

            <div class="card-header py-3 bg-white d-flex justify-content-between align-items-center">
                <h6 class="m-0 font-weight-bold text-primary">
                    নম্বর ইনপুট প্যানেল
                </h6>

                <span class="badge bg-secondary">
                    Total: <?php echo count($students); ?>
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-box align-middle mb-0">

                    <thead>
                        <tr>
                            <th class="ps-4" width="30%">
                                স্টুডেন্ট ইনফো
                            </th>

                            <?php if (!empty($subject_layout['show_written'])): ?>
                                <th class="text-center">
                                    Written

                                    <?php if (!empty($subject_layout['junior_ict_combined'])): ?>
                                        <small class="d-block text-muted text-capitalize">
                                            MCQ + Written
                                        </small>
                                    <?php endif; ?>
                                </th>
                            <?php endif; ?>

                            <?php if (!empty($subject_layout['show_mcq'])): ?>
                                <th class="text-center">
                                    MCQ
                                </th>
                            <?php endif; ?>

                            <?php if (!empty($subject_layout['show_practical'])): ?>
                                <th class="text-center">
                                    Practical
                                </th>
                            <?php endif; ?>

                            <th class="text-center" width="15%">
                                মোট
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($students as $stu): ?>
                        <tr>

                            <td class="ps-4">
                                <input
                                    type="hidden"
                                    name="student_ids[]"
                                    value="<?php echo (int)$stu['id']; ?>"
                                >

                                <div class="student-info">
                                    <?php
                                    echo htmlspecialchars(
                                        (string)$stu['name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                    ?>
                                </div>

                                <div class="small text-muted d-flex gap-2">
                                    <span>
                                        ID:
                                        <?php echo (int)$stu['id']; ?>
                                    </span>
                                    |
                                    <span class="fw-bold text-primary">
                                        Roll:
                                        <?php
                                        echo htmlspecialchars(
                                            (string)$stu['roll_number'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>
                                    </span>
                                </div>
                            </td>

                            <?php if (!empty($subject_layout['show_written'])): ?>
                                <td class="p-2">
                                    <input
                                        type="text"
                                        name="written[<?php echo (int)$stu['id']; ?>]"
                                        class="box-input mark-input"
                                        inputmode="decimal"
                                        data-last-valid=""
                                        oninput="validateMarkAndCalculate(this, <?php echo (int)$stu['id']; ?>)"
                                        onfocus="this.select()"
                                        id="written_<?php echo (int)$stu['id']; ?>"
                                        placeholder="0"
                                        value="<?php
                                            echo !empty($subject_layout['junior_ict_combined'])
                                                ? showJuniorIctWritten(
                                                    $stu['mcq_mark'],
                                                    $stu['written_mark']
                                                )
                                                : showMark(
                                                    $stu['written_mark']
                                                );
                                        ?>"
                                    >
                                </td>
                            <?php endif; ?>

                            <?php if (!empty($subject_layout['show_mcq'])): ?>
                                <td class="p-2">
                                    <input
                                        type="text"
                                        name="mcq[<?php echo (int)$stu['id']; ?>]"
                                        class="box-input mark-input"
                                        inputmode="decimal"
                                        data-last-valid=""
                                        oninput="validateMarkAndCalculate(this, <?php echo (int)$stu['id']; ?>)"
                                        onfocus="this.select()"
                                        id="mcq_<?php echo (int)$stu['id']; ?>"
                                        placeholder="0"
                                        value="<?php echo showMark($stu['mcq_mark']); ?>"
                                    >
                                </td>
                            <?php endif; ?>

                            <?php if (!empty($subject_layout['show_practical'])): ?>
                                <td class="p-2">
                                    <input
                                        type="text"
                                        name="practical[<?php echo (int)$stu['id']; ?>]"
                                        class="box-input mark-input"
                                        inputmode="decimal"
                                        data-last-valid=""
                                        oninput="validateMarkAndCalculate(this, <?php echo (int)$stu['id']; ?>)"
                                        onfocus="this.select()"
                                        id="prac_<?php echo (int)$stu['id']; ?>"
                                        placeholder="0"
                                        value="<?php echo showMark($stu['practical_mark']); ?>"
                                    >
                                </td>
                            <?php endif; ?>

                            <td class="text-center">
                                <span
                                    class="total-badge"
                                    id="total_<?php echo (int)$stu['id']; ?>"
                                >
                                    <?php
                                    $displayWritten =
                                        $stu['written_mark'] == -1
                                            ? 0
                                            : (float)$stu['written_mark'];

                                    $displayMcq =
                                        $stu['mcq_mark'] == -1
                                            ? 0
                                            : (float)$stu['mcq_mark'];

                                    $displayPractical =
                                        $stu['practical_mark'] == -1
                                            ? 0
                                            : (float)$stu['practical_mark'];

                                    if (!empty($subject_layout['junior_ict_combined'])) {
                                        /*
                                         * পুরোনো row-তে MCQ + Written আলাদা থাকলেও
                                         * combined Written value + Practical total দেখাবে।
                                         */
                                        $displayTotal =
                                            $displayWritten
                                            + $displayMcq
                                            + $displayPractical;
                                    } else {
                                        $displayTotal = 0;

                                        if (!empty($subject_layout['show_written'])) {
                                            $displayTotal += $displayWritten;
                                        }

                                        if (!empty($subject_layout['show_mcq'])) {
                                            $displayTotal += $displayMcq;
                                        }

                                        if (!empty($subject_layout['show_practical'])) {
                                            $displayTotal += $displayPractical;
                                        }
                                    }

                                    echo $displayTotal;
                                    ?>
                                </span>
                            </td>

                        </tr>
                        <?php endforeach; ?>
                    </tbody>

                </table>
            </div>

            <div class="card-footer bg-white p-3 sticky-bottom">
                <button
                    type="submit"
                    name="save_marks"
                    class="btn btn-success w-100 fw-bold py-2 shadow"
                >
                    <i class="fas fa-save me-2"></i> সেভ করুন
                </button>
            </div>

        </div>
    </form>
    <?php endif; ?>

</div>

<script>
/*
|--------------------------------------------------------------------------
| 3 digit input warning
|--------------------------------------------------------------------------
| A / blank / 0-99.99 allowed.
| 100 বা তার বেশি লিখলে warning দিয়ে আগের valid value ফিরবে।
|--------------------------------------------------------------------------
*/
function validateMarkAndCalculate(input, sid) {
    let value = input.value.trim().toUpperCase();
    let previousValid = input.dataset.lastValid || '';

    if (value === '' || value === 'A') {
        // user a/A যেভাবেই লিখুক, input-এ A দেখাবে।
        if (value === 'A') {
            input.value = 'A';
        }

        input.dataset.lastValid = value;
        calculateTotal(sid);
        return;
    }

    if (!isNaN(value)) {
        let numericValue = Math.abs(parseFloat(value));

        if (
            Number.isFinite(numericValue) &&
            numericValue >= 100
        ) {
            alert(
                'সতর্কতা: ৩ digit-এর নম্বর দেওয়া যাবে না। অনুগ্রহ করে সঠিক নম্বর লিখুন।'
            );

            input.value = previousValid;
            input.focus();
            input.select();

            calculateTotal(sid);
            return;
        }
    }

    input.dataset.lastValid = value;
    calculateTotal(sid);
}

function calculateTotal(sid) {
    let writtenInput =
        document.getElementById('written_' + sid);

    let mcqInput =
        document.getElementById('mcq_' + sid);

    let pracInput =
        document.getElementById('prac_' + sid);

    let writtenVal = writtenInput
        ? writtenInput.value.trim().toUpperCase()
        : '';

    let mcqVal = mcqInput
        ? mcqInput.value.trim().toUpperCase()
        : '';

    let pracVal = pracInput
        ? pracInput.value.trim().toUpperCase()
        : '';

    let written =
        (writtenVal === 'A')
            ? 0
            : (parseFloat(writtenVal) || 0);

    let mcq =
        (mcqVal === 'A')
            ? 0
            : (parseFloat(mcqVal) || 0);

    let prac =
        (pracVal === 'A')
            ? 0
            : (parseFloat(pracVal) || 0);

    if (writtenInput) {
        updateStyle(writtenInput, writtenVal);
    }

    if (mcqInput) {
        updateStyle(mcqInput, mcqVal);
    }

    if (pracInput) {
        updateStyle(pracInput, pracVal);
    }

    let total = mcq + written + prac;
    let totalSpan =
        document.getElementById('total_' + sid);

    if (!totalSpan) {
        return;
    }

    totalSpan.innerText = total;

    if (total >= 33) {
        totalSpan.style.color = "#1cc88a";
        totalSpan.style.background = "#e6fffa";
    } else {
        totalSpan.style.color = "#e74a3b";
        totalSpan.style.background = "#ffe5e5";
    }
}

function updateStyle(element, val) {
    if (val === 'A') {
        element.style.color = 'red';
        element.style.fontWeight = 'bold';
        element.style.borderColor = 'red';
    } else {
        element.style.color = '#5a5c69';
        element.style.fontWeight = '600';
        element.style.borderColor = '#d1d3e2';
    }
}

$(document).ready(function() {
    $('.box-input').each(function() {
        let val = $(this).val().trim().toUpperCase();

        // Existing value-ই initial last valid value।
        this.dataset.lastValid = val;

        updateStyle(this, val);
    });

    $('#class_select').change(function() {
        var class_name = $(this).val();

        $('#subject_select').html(
            '<option value="">প্রথমে সেকশন বাছুন</option>'
        );

        if (class_name != '') {
            $.ajax({
                url: "get_dropdown_data.php",
                method: "POST",
                data: {
                    action: 'get_sections',
                    class_name: class_name
                },
                success: function(data) {
                    $('#section_select').html(data);
                }
            });
        }
    });

    $('#section_select').change(function() {
        var section_name = $(this).val();
        var class_name = $('#class_select').val();

        if (
            section_name != '' &&
            class_name != ''
        ) {
            $.ajax({
                url: "get_dropdown_data.php",
                method: "POST",
                data: {
                    action: 'get_subjects',
                    class_name: class_name,
                    section_name: section_name
                },
                success: function(data) {
                    $('#subject_select').html(data);
                }
            });
        }
    });
});
</script>

<?php include 'footer.php'; ?>
