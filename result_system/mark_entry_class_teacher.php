<?php
// File: result_system/mark_entry_class_teacher.php
session_start();

// Production server: browser-এ PHP error দেখানো হবে না।
error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/blind_teacher_privacy_guard.php';

$my_id    = $_SESSION['user_id'];
$my_name  = $_SESSION['username'] ?? '';
$user_type = $_SESSION['user_type'] ?? 'teacher';

/*
|--------------------------------------------------------------------------
| Global Class Teacher Lock
|--------------------------------------------------------------------------
| Helper file প্রয়োজন নেই।
| Table না থাকলে page Open থাকবে।
*/
$global_ct_status = 'open';
$global_lock_message = 'Time is over. Please contact your admin.';

try {
    $global_stmt = $pdo_result->query(
        "SELECT ct_status, lock_message
         FROM result_global_control
         WHERE id = 1
         LIMIT 1"
    );

    $global_row = $global_stmt->fetch(PDO::FETCH_ASSOC);

    if ($global_row) {
        $global_ct_status =
            ($global_row['ct_status'] ?? 'open') === 'closed'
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
        'CT global lock check: ' . $e->getMessage()
    );
}

if (
    $user_type !== 'admin' &&
    $global_ct_status === 'closed'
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

$ct_data      = [];
$all_subjects = [];
$subject_options = [];
$exams        = [];
$students     = [];
$msg          = '';
$blocked_html = '';

$selected_subject_name = '';
$is_junior_ict = false;
$is_senior_ict = false;

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function showMark($value): string
{
    if ((int)$value === -1) {
        return 'A';
    }

    if ($value === null || $value === '' || (float)$value == 0.0) {
        return '';
    }

    return e($value);
}

function getGradeByTotal(float $total): array
{
    if ($total >= 80) return [5.00, 'A+'];
    if ($total >= 70) return [4.00, 'A'];
    if ($total >= 60) return [3.50, 'A-'];
    if ($total >= 50) return [3.00, 'B'];
    if ($total >= 40) return [2.00, 'C'];
    if ($total >= 33) return [1.00, 'D'];

    return [0.00, 'F'];
}

function normalizeMark($value): int
{
    $value = strtoupper(trim((string)$value));

    if ($value === 'A') {
        return -1;
    }

    if ($value === '') {
        return 0;
    }

    return max(0, (int)$value);
}

function getClassNumber(string $className): int
{
    return preg_match('/\d+/', $className, $match) ? (int)$match[0] : 0;
}

function isIctSubjectName(string $subjectName): bool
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

function getClassTeacherIctMode(
    string $className,
    string $subjectName
): string {
    if (!isIctSubjectName($subjectName)) {
        return 'normal';
    }

    $classNumber = getClassNumber($className);

    if (in_array($classNumber, [6, 7, 8], true)) {
        return 'junior';
    }

    if (in_array($classNumber, [9, 10], true)) {
        return 'senior';
    }

    return 'normal';
}

function showJuniorIctWritten(
    $mcqMark,
    $writtenMark
): string {
    if ((int)$mcqMark === -1 || (int)$writtenMark === -1) {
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

    $combined = $mcq + $written;

    if ($combined == 0.0) {
        return '';
    }

    return e($combined);
}

function classTeacherDisplayTotal(
    array $student,
    bool $isJuniorIct,
    bool $isSeniorIct
): string {
    if ($isJuniorIct) {
        $mcq = (int)($student['mcq_mark'] ?? 0);
        $written = (int)($student['written_mark'] ?? 0);
        $practical = (int)($student['practical_mark'] ?? 0);

        $total =
            max(0, $mcq) +
            max(0, $written) +
            max(0, $practical);

        return $total > 0 ? e($total) : '-';
    }

    if ($isSeniorIct) {
        $mcq = (int)($student['mcq_mark'] ?? 0);
        $practical = (int)($student['practical_mark'] ?? 0);

        $total =
            max(0, $mcq) +
            max(0, $practical);

        return $total > 0 ? e($total) : '-';
    }

    $total = (float)($student['total_mark'] ?? 0);

    return $total == 0.0 ? '-' : e($total);
}

function getClassKey(string $className): string
{
    $classNumber = getClassNumber($className);

    if ($classNumber > 0) {
        return (string)$classNumber;
    }

    return strtolower(trim($className));
}

function normalizeGroupName(string $group): string
{
    $group = strtolower(trim($group));

    if (in_array($group, ['science', 'sci'], true)) {
        return 'Science';
    }

    if (in_array($group, ['commerce', 'business studies', 'business', 'com'], true)) {
        return 'Commerce';
    }

    if (in_array($group, ['arts', 'humanities', 'humanity'], true)) {
        return 'Arts';
    }

    return 'Common';
}

function normalizeSubjectName(string $subjectName): string
{
    $subjectName = strtolower(trim($subjectName));
    $subjectName = str_replace(['&', '_'], [' and ', ' '], $subjectName);
    $subjectName = preg_replace('/\s+/', ' ', $subjectName);
    return $subjectName;
}

function subjectContainsAny(string $subjectName, array $keywords): bool
{
    $subjectName = normalizeSubjectName($subjectName);

    foreach ($keywords as $keyword) {
        if (strpos($subjectName, strtolower($keyword)) !== false) {
            return true;
        }
    }

    return false;
}

function isCommonSeniorSubject(string $subjectName): bool
{
    $normalized = normalizeSubjectName($subjectName);

    if (str_starts_with($normalized, 'bangla') || str_starts_with($normalized, 'english')) {
        return true;
    }

    if (in_array($normalized, ['math', 'mathematics'], true)) {
        return true;
    }

    return subjectContainsAny($normalized, [
        'ict',
        'information and communication technology',
        'religion',
        'islam',
        'hindu',
        'buddhist',
        'christian',
        'physical education',
        'career education',
    ]);
}

function isSubjectAllowedForGroup(string $subjectName, string $className, string $groupName): bool
{
    $classNumber = getClassNumber($className);

    if (!in_array($classNumber, [9, 10], true)) {
        return true;
    }

    if (isCommonSeniorSubject($subjectName)) {
        return true;
    }

    $groupName = normalizeGroupName($groupName);

    if ($groupName === 'Science') {
        return subjectContainsAny($subjectName, [
            // BGS শুধু Science group-এর জন্য
            'bgs',
            'bangladesh and global',
            'bangladesh and global studies',

            'physics',
            'chemistry',
            'biology',
            'higher math',
        ]);
    }

    if ($groupName === 'Commerce') {
        return subjectContainsAny($subjectName, [
            // Commerce-এ BGS থাকবে না
            'science',
            'general science',
            'accounting',
            'finance',
            'banking',
            'entrepreneurship',
            'agri',
            'agriculture',
        ]);
    }

    if ($groupName === 'Arts') {
        return subjectContainsAny($subjectName, [
            // Arts-এ BGS থাকবে না
            'science',
            'general science',
            'history',
            'civics',
            'geography',
            'agri',
            'agriculture',
        ]);
    }

    return false;
}

function getAssignmentGroup(
    PDO $pdoResult,
    int $userId,
    string $userType,
    string $className,
    string $sectionName
): string {
    if ($userType === 'admin') {
        return 'Admin';
    }

    $stmt = $pdoResult->prepare(
        "SELECT group_name
         FROM class_teachers
         WHERE teacher_id = ? AND class_name = ? AND section_name = ?
         LIMIT 1"
    );
    $stmt->execute([$userId, $className, $sectionName]);
    $groupName = $stmt->fetchColumn();

    if ($groupName === false) {
        throw new RuntimeException('এই ক্লাস ও সেকশনের জন্য আপনার Class Teacher permission নেই।');
    }

    $groupName = normalizeGroupName((string)$groupName);

    if (in_array(getClassNumber($className), [9, 10], true) && $groupName === 'Common') {
        throw new RuntimeException('এই Class Teacher assignment-এ group সেট করা হয়নি। Admin panel থেকে Science, Commerce অথবা Arts নির্বাচন করুন।');
    }

    return $groupName;
}

function validateSubjectPermission(
    PDO $pdoResult,
    int $subjectId,
    string $className,
    string $groupName,
    string $userType
): array {
    $stmt = $pdoResult->prepare(
        "SELECT id, subject_name, class_name
         FROM subjects
         WHERE id = ?
         LIMIT 1"
    );
    $stmt->execute([$subjectId]);
    $subject = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$subject) {
        throw new RuntimeException('নির্বাচিত subject পাওয়া যায়নি।');
    }

    if (getClassKey((string)$subject['class_name']) !== getClassKey($className)) {
        throw new RuntimeException('নির্বাচিত subject এই class-এর নয়।');
    }

    if ($userType !== 'admin' && !isSubjectAllowedForGroup(
        (string)$subject['subject_name'],
        $className,
        $groupName
    )) {
        throw new RuntimeException('এই subject আপনার assigned group-এর অন্তর্ভুক্ত নয়।');
    }

    return $subject;
}

function validateStudentIdsForSection(
    PDO $pdoAtt,
    array $studentIds,
    string $className,
    string $sectionName
): array {
    $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds))));

    if (!$studentIds) {
        throw new RuntimeException('সেভ করার জন্য কোনো ছাত্র পাওয়া যায়নি।');
    }

    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    $stmt = $pdoAtt->prepare(
        "SELECT id
         FROM students
         WHERE class = ? AND section = ? AND id IN ($placeholders)"
    );
    $stmt->execute(array_merge([$className, $sectionName], $studentIds));
    $validIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    sort($studentIds);
    sort($validIds);

    if ($studentIds !== $validIds) {
        throw new RuntimeException('Student list পরিবর্তন করা হয়েছে অথবা অন্য section-এর student পাঠানো হয়েছে।');
    }

    return $validIds;
}

function loadStudentsWithMarks(
    PDO $pdo_att,
    PDO $pdo_result,
    int $exam_id,
    int $subject_id,
    string $class_name,
    string $section_name
): array {
    // Attendance DB থেকে ছাত্র নেওয়া হচ্ছে। Cross-database JOIN ব্যবহার করা হয়নি।
    $student_stmt = $pdo_att->prepare(
        "SELECT id, name, roll_number
         FROM students
         WHERE class = ? AND section = ?
         ORDER BY CAST(roll_number AS UNSIGNED) ASC, roll_number ASC"
    );
    $student_stmt->execute([$class_name, $section_name]);
    $student_rows = $student_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$student_rows) {
        return [];
    }

    $student_ids = array_map('intval', array_column($student_rows, 'id'));
    $placeholders = implode(',', array_fill(0, count($student_ids), '?'));

    // Result DB থেকে marks আলাদাভাবে নেওয়া হচ্ছে।
    $mark_sql = "SELECT student_id, mcq_mark, written_mark, practical_mark, total_mark
                 FROM marks
                 WHERE exam_id = ?
                   AND subject_id = ?
                   AND student_id IN ($placeholders)";

    $mark_stmt = $pdo_result->prepare($mark_sql);
    $mark_stmt->execute(array_merge([$exam_id, $subject_id], $student_ids));

    $marks_by_student = [];
    foreach ($mark_stmt->fetchAll(PDO::FETCH_ASSOC) as $mark) {
        $marks_by_student[(int)$mark['student_id']] = $mark;
    }

    foreach ($student_rows as &$student) {
        $mark = $marks_by_student[(int)$student['id']] ?? [];
        $student['mcq_mark']       = $mark['mcq_mark'] ?? null;
        $student['written_mark']   = $mark['written_mark'] ?? null;
        $student['practical_mark'] = $mark['practical_mark'] ?? null;
        $student['total_mark']     = $mark['total_mark'] ?? null;
    }
    unset($student);

    return $student_rows;
}

function getDeadlineBlock(
    PDO $pdo_result,
    int $exam_id,
    string $class_name,
    string $section_name
): string {
    $stmt = $pdo_result->prepare(
        "SELECT last_date, ct_status
         FROM exam_deadlines
         WHERE exam_id = ? AND class_name = ? AND section_name = ?
         LIMIT 1"
    );
    $stmt->execute([$exam_id, $class_name, $section_name]);
    $deadline = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$deadline) {
        return '';
    }

    $last_timestamp = strtotime($deadline['last_date'] . ' 23:59:59');

    if ($last_timestamp !== false && time() > $last_timestamp) {
        return "<div class='alert alert-warning text-center shadow p-5 border border-danger'>
                    <h2 class='text-danger'><i class='fas fa-clock'></i> সময় শেষ!</h2>
                    <p class='lead'>এই সেকশনের মার্ক এন্ট্রির সময়সীমা পার হয়ে গেছে।</p>
                    <strong>Last Date: " . e(date('d-M-Y', $last_timestamp)) . "</strong>
                </div>";
    }

    if (($deadline['ct_status'] ?? 'open') === 'closed') {
        return "<div class='alert alert-danger text-center shadow p-5'>
                    <h2><i class='fas fa-user-lock'></i> অ্যাক্সেস বন্ধ!</h2>
                    <p class='lead'>এডমিন এই ক্লাস ও সেকশনের Class Teacher panel বন্ধ রেখেছেন।</p>
                </div>";
    }

    return '';
}

function writeActivityLog(
    PDO $pdo_result,
    int $user_id,
    string $username,
    string $role,
    string $details
): void {
    try {
        $stmt = $pdo_result->prepare(
            "INSERT INTO activity_logs
             (user_id, username, role, action, details, ip_address)
             VALUES (?, ?, ?, 'Update Marks', ?, ?)"
        );
        $stmt->execute([
            $user_id,
            $username,
            $role,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('Activity log error: ' . $e->getMessage());
    }
}

try {
    // Class Teacher assignment Result DB থেকে load হবে।
    if ($user_type === 'admin') {
        $stmt = $pdo_result->query(
            "SELECT DISTINCT class_name, section_name, COALESCE(group_name, 'Common') AS group_name
             FROM class_teachers
             ORDER BY CAST(class_name AS UNSIGNED), section_name"
        );
    } else {
        $stmt = $pdo_result->prepare(
            "SELECT DISTINCT class_name, section_name, COALESCE(group_name, 'Common') AS group_name
             FROM class_teachers
             WHERE teacher_id = ?
             ORDER BY CAST(class_name AS UNSIGNED), section_name"
        );
        $stmt->execute([(int)$my_id]);
    }

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $className = (string)$row['class_name'];
        $sectionName = (string)$row['section_name'];
        $groupName = normalizeGroupName((string)($row['group_name'] ?? 'Common'));
        $ct_data[$className][$sectionName] = $groupName;
    }

    // Subject Result DB থেকে load হবে।
    $subject_stmt = $pdo_result->query(
        "SELECT id, subject_name, class_name
         FROM subjects
         ORDER BY id ASC"
    );

    foreach ($subject_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $subjectClassKey = getClassKey((string)$row['class_name']);

        $all_subjects[$subjectClassKey][] = [
            'id'         => (int)$row['id'],
            'name'       => trim((string)$row['subject_name']),
            'class_name' => (string)$row['class_name'],
        ];
    }

    // প্রতিটি assigned class/section-এর জন্য filtered subject list তৈরি।
    // 9, Class 9, 9 (Science)—সব format একই class হিসেবে ধরা হবে।
    foreach ($ct_data as $className => $sectionRows) {
        $assignedClassKey = getClassKey((string)$className);

        foreach ($sectionRows as $sectionName => $groupName) {
            foreach ($all_subjects[$assignedClassKey] ?? [] as $subject) {
                if (
                    $user_type === 'admin' ||
                    isSubjectAllowedForGroup(
                        (string)$subject['name'],
                        (string)$className,
                        (string)$groupName
                    )
                ) {
                    $subject_options[$className][$sectionName][] = $subject;
                }
            }
        }
    }

    // Exam Result DB থেকে load হবে।
    $exams = $pdo_result->query(
        "SELECT id, exam_name
         FROM exams
         ORDER BY id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $is_search = isset($_POST['search']);
    $is_save   = isset($_POST['save_marks']);

    if ($is_search || $is_save) {
        $exam_id     = (int)($_POST['exam_id'] ?? 0);
        $subject_id  = (int)($_POST['subject_id'] ?? 0);
        $class_name  = trim((string)($_POST['class_name'] ?? ''));
        $section_name = trim((string)($_POST['section_name'] ?? ''));

        if ($exam_id < 1 || $subject_id < 1 || $class_name === '' || $section_name === '') {
            throw new RuntimeException('পরীক্ষা, ক্লাস, সেকশন ও বিষয় সঠিকভাবে নির্বাচন করুন।');
        }

        $assignment_group = getAssignmentGroup(
            $pdo_result,
            (int)$my_id,
            (string)$user_type,
            $class_name,
            $section_name
        );

        $selected_subject_row = validateSubjectPermission(
            $pdo_result,
            $subject_id,
            $class_name,
            $assignment_group,
            (string)$user_type
        );

        $selected_subject_name = trim(
            (string)($selected_subject_row['subject_name'] ?? '')
        );

        $ict_mode = getClassTeacherIctMode(
            $class_name,
            $selected_subject_name
        );

        $is_junior_ict = ($ict_mode === 'junior');
        $is_senior_ict = ($ict_mode === 'senior');

        $blocked_html = getDeadlineBlock(
            $pdo_result,
            $exam_id,
            $class_name,
            $section_name
        );

        if ($blocked_html === '' && $is_save) {
            $student_ids = $_POST['student_ids'] ?? [];

            if (!is_array($student_ids)) {
                throw new RuntimeException('Invalid student list.');
            }

            $student_ids = validateStudentIdsForSection(
                $pdo_att,
                $student_ids,
                $class_name,
                $section_name
            );

            $change_logs = [];
            $saved_count = 0;

            $select_old = $pdo_result->prepare(
                "SELECT mcq_mark, written_mark, practical_mark
                 FROM marks
                 WHERE exam_id = ? AND student_id = ? AND subject_id = ?
                 LIMIT 1"
            );

            $upsert = $pdo_result->prepare(
                "INSERT INTO marks
                 (exam_id, student_id, class_name, subject_id,
                  mcq_mark, written_mark, practical_mark,
                  total_mark, grade_point, letter_grade)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    class_name = VALUES(class_name),
                    mcq_mark = VALUES(mcq_mark),
                    written_mark = VALUES(written_mark),
                    practical_mark = VALUES(practical_mark),
                    total_mark = VALUES(total_mark),
                    grade_point = VALUES(grade_point),
                    letter_grade = VALUES(letter_grade)"
            );

            $pdo_result->beginTransaction();

            foreach ($student_ids as $student_id_raw) {
                $student_id = (int)$student_id_raw;
                if ($student_id < 1) {
                    continue;
                }

                if ($is_junior_ict) {
                    /*
                     * Class 6-8 ICT:
                     * Browser-এ একটি combined Written field থাকবে।
                     * Save হবে written_mark-এ, mcq_mark হবে 0।
                     */
                    $mcq = 0;

                    $written = normalizeMark(
                        $_POST['written'][$student_id] ?? ''
                    );
                } elseif ($is_senior_ict) {
                    /*
                     * Class 9-10 ICT:
                     * Written column নেই।
                     * Save হবে MCQ + Practical, written_mark হবে 0।
                     */
                    $mcq = normalizeMark(
                        $_POST['mcq'][$student_id] ?? ''
                    );

                    $written = 0;
                } else {
                    /*
                     * অন্যান্য সব Subject:
                     * Written → MCQ → Practical
                     */
                    $written = normalizeMark(
                        $_POST['written'][$student_id] ?? ''
                    );

                    $mcq = normalizeMark(
                        $_POST['mcq'][$student_id] ?? ''
                    );
                }

                $practical = normalizeMark(
                    $_POST['practical'][$student_id] ?? ''
                );

                $total =
                    max(0, $mcq) +
                    max(0, $written) +
                    max(0, $practical);
                $has_absent = ($mcq === -1 || $written === -1 || $practical === -1);

                if ($has_absent) {
                    $grade_point = 0.00;
                    $letter_grade = 'F';
                } else {
                    [$grade_point, $letter_grade] = getGradeByTotal($total);
                }

                $select_old->execute([$exam_id, $student_id, $subject_id]);
                $old = $select_old->fetch(PDO::FETCH_ASSOC) ?: [
                    'mcq_mark' => 0,
                    'written_mark' => 0,
                    'practical_mark' => 0,
                ];

                $changes = [];
                if ((int)$old['mcq_mark'] !== $mcq) {
                    $changes[] = "MCQ: {$old['mcq_mark']}->{$mcq}";
                }
                if ((int)$old['written_mark'] !== $written) {
                    $changes[] = "Written: {$old['written_mark']}->{$written}";
                }
                if ((int)$old['practical_mark'] !== $practical) {
                    $changes[] = "Practical: {$old['practical_mark']}->{$practical}";
                }

                if ($changes) {
                    $roll = $_POST['roll'][$student_id] ?? $student_id;
                    $change_logs[] = 'Roll ' . $roll . ' (' . implode(', ', $changes) . ')';
                }

                $upsert->execute([
                    $exam_id,
                    $student_id,
                    $class_name,
                    $subject_id,
                    $mcq,
                    $written,
                    $practical,
                    $total,
                    $grade_point,
                    $letter_grade,
                ]);

                $saved_count++;
            }

            $pdo_result->commit();

            if ($change_logs) {
                writeActivityLog(
                    $pdo_result,
                    (int)$my_id,
                    (string)$my_name,
                    (string)$user_type,
                    "CT Update in Class {$class_name} ({$section_name}). Changes: " . implode(' | ', $change_logs)
                );
            }

            $msg = "<div class='alert alert-success'>{$saved_count} জন ছাত্রের মার্কস আপডেট হয়েছে!</div>";
        }

        if ($blocked_html === '') {
            $students = loadStudentsWithMarks(
                $pdo_att,
                $pdo_result,
                $exam_id,
                $subject_id,
                $class_name,
                $section_name
            );

            if (!$students && $msg === '') {
                $msg = "<div class='alert alert-warning'>কোনো ছাত্র পাওয়া যায়নি!</div>";
            }
        }
    }
} catch (Throwable $e) {
    if (isset($pdo_result) && $pdo_result instanceof PDO && $pdo_result->inTransaction()) {
        $pdo_result->rollBack();
    }

    error_log('mark_entry_class_teacher.php: ' . $e->getMessage());
    $msg = "<div class='alert alert-danger'><strong>সমস্যা:</strong> " . e($e->getMessage()) . "</div>";
}

include __DIR__ . '/header_teacher.php';
require_once __DIR__ . '/teacher_presence_tracker.php';
$selected_exam    = (string)($_POST['exam_id'] ?? '');
$selected_class   = (string)($_POST['class_name'] ?? '');
$selected_section = (string)($_POST['section_name'] ?? '');
$selected_subject = (string)($_POST['subject_id'] ?? '');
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
    <h3 class="text-success border-bottom pb-2">শ্রেণি শিক্ষকের প্যানেল</h3>

    <?= $msg ?>

    <?php if ($blocked_html !== ''): ?>
        <?= $blocked_html ?>
        <a href="teacher_dashboard.php" class="btn btn-dark">ড্যাশবোর্ড</a>
    <?php else: ?>
        <div class="card shadow bg-light">
            <div class="card-body">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">পরীক্ষা</label>
                            <select name="exam_id" class="form-control" required>
                                <option value="">Select Exam</option>
                                <?php foreach ($exams as $exam): ?>
                                    <option value="<?= e($exam['id']) ?>" <?= $selected_exam === (string)$exam['id'] ? 'selected' : '' ?>>
                                        <?= e($exam['exam_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">ক্লাস</label>
                            <select name="class_name" id="ct_class" class="form-control" required>
                                <option value="">Select Class</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">সেকশন</label>
                            <select name="section_name" id="ct_section" class="form-control" required>
                                <option value="">Select Class First</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label text-danger fw-bold">বিষয় (ID সহ)</label>
                            <select name="subject_id" id="ct_subject" class="form-control" required>
                                <option value="">Select Class First</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <button type="submit" name="search" class="btn btn-success w-100">ডাটা লোড করুন</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($students): ?>
            <form method="POST">
                <input type="hidden" name="exam_id" value="<?= e($selected_exam) ?>">
                <input type="hidden" name="class_name" value="<?= e($selected_class) ?>">
                <input type="hidden" name="section_name" value="<?= e($selected_section) ?>">
                <input type="hidden" name="subject_id" value="<?= e($selected_subject) ?>">

                <div class="table-responsive card mt-4 shadow border-0 teacher-mark-table-wrap">
                    <div class="card-header bg-white">
                        <h6 class="m-0 fw-bold text-success">মার্কস এন্ট্রি (Absent হলে A লিখুন)</h6>
                    </div>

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
                                    <th width="30%">Name</th>
                                    <th>Written</th>
                                    <th>MCQ</th>
                                    <th>Practical</th>
                                    <th>Total</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td class="text-start ps-3">
                                        <input type="hidden" name="student_ids[]" value="<?= e($student['id']) ?>">
                                        <input type="hidden" name="roll[<?= e($student['id']) ?>]" value="<?= e($student['roll_number']) ?>">
                                        <b><?= e($student['name']) ?></b><br>
                                        <small class="text-muted">Roll: <?= e($student['roll_number']) ?></small>
                                    </td>
                                    <?php if ($is_junior_ict): ?>
                                        <td>
                                            <input
                                                type="text"
                                                name="written[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showJuniorIctWritten(
                                                    $student['mcq_mark'],
                                                    $student['written_mark']
                                                ) ?>"
                                            >
                                        </td>

                                        <td>
                                            <input
                                                type="text"
                                                name="practical[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showMark(
                                                    $student['practical_mark']
                                                ) ?>"
                                            >
                                        </td>

                                    <?php elseif ($is_senior_ict): ?>
                                        <td>
                                            <input
                                                type="text"
                                                name="mcq[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showMark(
                                                    $student['mcq_mark']
                                                ) ?>"
                                            >
                                        </td>

                                        <td>
                                            <input
                                                type="text"
                                                name="practical[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showMark(
                                                    $student['practical_mark']
                                                ) ?>"
                                            >
                                        </td>

                                    <?php else: ?>
                                        <td>
                                            <input
                                                type="text"
                                                name="written[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showMark(
                                                    $student['written_mark']
                                                ) ?>"
                                            >
                                        </td>

                                        <td>
                                            <input
                                                type="text"
                                                name="mcq[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showMark(
                                                    $student['mcq_mark']
                                                ) ?>"
                                            >
                                        </td>

                                        <td>
                                            <input
                                                type="text"
                                                name="practical[<?= e($student['id']) ?>]"
                                                class="form-control text-center fw-bold ct-mark-input"
                                                data-student="<?= e($student['id']) ?>"
                                                placeholder="-"
                                                value="<?= showMark(
                                                    $student['practical_mark']
                                                ) ?>"
                                            >
                                        </td>
                                    <?php endif; ?>

                                    <td class="fw-bold text-primary">
                                        <span id="ct_total_<?= e($student['id']) ?>">
                                            <?= classTeacherDisplayTotal(
                                                $student,
                                                $is_junior_ict,
                                                $is_senior_ict
                                            ) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="card-footer bg-white p-3">
                        <button type="submit" name="save_marks" class="btn btn-success w-100 fw-bold">Update Marks</button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
const ctData = <?= json_encode($ct_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const subjectOptions = <?= json_encode($subject_options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

const selectedClass = <?= json_encode($selected_class) ?>;
const selectedSection = <?= json_encode($selected_section) ?>;
const selectedSubject = <?= json_encode($selected_subject) ?>;

const classSelect = document.getElementById('ct_class');
const sectionSelect = document.getElementById('ct_section');
const subjectSelect = document.getElementById('ct_subject');

function fillSubjects(className, sectionName) {
    subjectSelect.innerHTML = '<option value="">Select Subject</option>';
    const subjects = (((subjectOptions[className] || {})[sectionName]) || []);

    subjects.forEach(function (subject) {
        const option = document.createElement('option');
        option.value = subject.id;
        option.textContent = subject.name + ' (ID: ' + subject.id + ')';
        option.selected = String(subject.id) === String(selectedSubject);
        subjectSelect.appendChild(option);
    });

    if (!subjects.length) {
        subjectSelect.innerHTML = '<option value="">No permitted subject</option>';
    }
}

function fillSections(className) {
    sectionSelect.innerHTML = '<option value="">Select Section</option>';
    subjectSelect.innerHTML = '<option value="">Select Section First</option>';
    const sections = ctData[className] || {};

    Object.keys(sections).forEach(function (sectionName) {
        const groupName = sections[sectionName] || 'Common';
        const option = document.createElement('option');
        option.value = sectionName;
        option.textContent = sectionName + (groupName !== 'Common' ? ' (' + groupName + ')' : '');
        option.selected = String(sectionName) === String(selectedSection);
        sectionSelect.appendChild(option);
    });

    if (selectedSection && Object.prototype.hasOwnProperty.call(sections, selectedSection)) {
        fillSubjects(className, selectedSection);
    }
}

Object.keys(ctData).forEach(function (className) {
    const option = document.createElement('option');
    option.value = className;
    option.textContent = className;
    option.selected = String(className) === String(selectedClass);
    classSelect.appendChild(option);
});

if (selectedClass) {
    fillSections(selectedClass);
}

classSelect.addEventListener('change', function () {
    fillSections(this.value);
});

sectionSelect.addEventListener('change', function () {
    fillSubjects(classSelect.value, this.value);
});

function ctParseMarkValue(value) {
    const normalized = String(value || '').trim().toUpperCase();

    if (normalized === '' || normalized === 'A') {
        return 0;
    }

    const number = parseFloat(normalized);
    return Number.isFinite(number) ? number : 0;
}

function ctFormatTotal(total) {
    if (!Number.isFinite(total) || total === 0) {
        return '-';
    }

    return Number.isInteger(total)
        ? String(total)
        : total.toFixed(2);
}

function updateClassTeacherTotal(studentId) {
    const inputs = document.querySelectorAll(
        '.ct-mark-input[data-student="' + studentId + '"]'
    );

    let total = 0;

    inputs.forEach(function (input) {
        total += ctParseMarkValue(input.value);
    });

    const totalElement = document.getElementById(
        'ct_total_' + studentId
    );

    if (totalElement) {
        totalElement.textContent = ctFormatTotal(total);
    }
}

const classTeacherMarkInputs = document.querySelectorAll(
    '.ct-mark-input[data-student]'
);

const classTeacherStudentIds = new Set();

classTeacherMarkInputs.forEach(function (input) {
    const studentId = input.dataset.student;
    classTeacherStudentIds.add(studentId);

    input.addEventListener('input', function () {
        updateClassTeacherTotal(studentId);
    });
});

classTeacherStudentIds.forEach(function (studentId) {
    updateClassTeacherTotal(studentId);
});
</script>

<?php include __DIR__ . '/footer_teacher.php'; ?>