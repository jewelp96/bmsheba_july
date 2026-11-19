<?php
// File: result_system/blind_mark_entry.php
//
// FINAL PERMISSION VERSION
// ------------------------------------------------------------
// Admin:
//   - All Blind Test sections + all subjects.
//
// Class Teacher:
//   - Only own assigned Class/Section.
//   - All subjects of that Class/Section.
//
// Subject Teacher:
//   - Only assigned Class/Section/Subject.
//
// IMPORTANT:
//   - This page is ONLY for Class 10 exams where Admin enabled Blind Mode.
//   - Class 6-9 and normal Class 10 exams (Half Yearly/Annual/etc.)
//     continue through the old mark-entry system unchanged.
//   - Teacher never receives Student Name/Roll/Student ID in HTML.
//   - Code Number is resolved to student_id only on the server.
// ------------------------------------------------------------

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
require_once __DIR__ . '/blind_exam_helper.php';

$loginId = $_SESSION['user_id'];
$loginName = trim((string)($_SESSION['username'] ?? ''));

$userType = strtolower(
    trim((string)(
        $_SESSION['user_type']
        ?? $_SESSION['role']
        ?? 'teacher'
    ))
);

$isAdmin = in_array(
    $userType,
    ['admin', 'administrator'],
    true
);

if ($isAdmin) {
    include __DIR__ . '/header.php';
} else {
    include __DIR__ . '/header_teacher.php';

    if (file_exists(__DIR__ . '/teacher_presence_tracker.php')) {
        require_once __DIR__ . '/teacher_presence_tracker.php';
    }
}

if (file_exists(__DIR__ . '/log_function.php')) {
    require_once __DIR__ . '/log_function.php';
} elseif (file_exists(__DIR__ . '/log_helper.php')) {
    require_once __DIR__ . '/log_helper.php';
}


/* ============================================================
 * GENERAL HELPERS
 * ============================================================ */

function blindEntryE($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function blindEntryNormalizeMark($value)
{
    $value = strtoupper(
        trim((string)$value)
    );

    if ($value === 'A') {
        return -1;
    }

    if ($value === '' || !is_numeric($value)) {
        return 0;
    }

    return (float)$value;
}

function blindEntryShowMark($value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    if ((float)$value === -1.0) {
        return 'A';
    }

    $number = (float)$value;

    if (floor($number) == $number) {
        return (string)(int)$number;
    }

    return rtrim(
        rtrim(
            number_format($number, 2, '.', ''),
            '0'
        ),
        '.'
    );
}

function blindEntryHasThreeDigit($value): bool
{
    $value = trim((string)$value);

    if (
        $value === ''
        || strtoupper($value) === 'A'
        || !is_numeric($value)
    ) {
        return false;
    }

    return abs((float)$value) >= 100;
}

function blindEntryGrade(float $total): array
{
    if ($total >= 80) return [5.00, 'A+'];
    if ($total >= 70) return [4.00, 'A'];
    if ($total >= 60) return [3.50, 'A-'];
    if ($total >= 50) return [3.00, 'B'];
    if ($total >= 40) return [2.00, 'C'];
    if ($total >= 33) return [1.00, 'D'];

    return [0.00, 'F'];
}

function blindEntryTableExists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare(
            "SHOW TABLES LIKE ?"
        );
        $stmt->execute([$table]);

        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function blindEntryTableColumns(PDO $pdo, string $table): array
{
    try {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return [];
        }

        $rows = $pdo->query(
            "SHOW COLUMNS FROM `{$table}`"
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            static function ($row) {
                return (string)$row['Field'];
            },
            $rows
        );
    } catch (Throwable $e) {
        return [];
    }
}

function blindEntryFindColumn(
    array $columns,
    array $candidates
): string {
    foreach ($candidates as $candidate) {
        if (in_array($candidate, $columns, true)) {
            return $candidate;
        }
    }

    return '';
}

function blindEntryNormalizeSubjectName($subjectName): string
{
    $subjectName = strtolower(
        trim((string)$subjectName)
    );

    $subjectName = str_replace(
        ['&', '_', '-', '/', '.', '(', ')'],
        [' and ', ' ', ' ', ' ', ' ', ' ', ' '],
        $subjectName
    );

    return preg_replace(
        '/\s+/',
        ' ',
        $subjectName
    );
}

function blindEntrySubjectName(
    PDO $pdoResult,
    int $subjectId
): string {
    if ($subjectId <= 0) {
        return '';
    }

    try {
        $stmt = $pdoResult->prepare(
            "SELECT subject_name
             FROM subjects
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([$subjectId]);

        return trim(
            (string)$stmt->fetchColumn()
        );
    } catch (Throwable $e) {
        return '';
    }
}


/* ============================================================
 * CLASS 10 SUBJECT INPUT LAYOUT
 * This follows the existing senior mark-entry rules.
 * ============================================================ */

function blindEntrySubjectLayout(
    PDO $pdoResult,
    int $subjectId
): array {
    $subjectName = blindEntrySubjectName(
        $pdoResult,
        $subjectId
    );

    $name = blindEntryNormalizeSubjectName(
        $subjectName
    );

    $layout = [
        'subject_name' => $subjectName,
        'show_written' => true,
        'show_mcq' => true,
        'show_practical' => true,
        'type' => 'all_three',
    ];

    $isIct = (
        strpos($name, 'ict') !== false
        ||
        strpos(
            $name,
            'information and communication technology'
        ) !== false
    );

    // Class 9-10 ICT = MCQ + Practical
    if ($isIct) {
        $layout['show_written'] = false;
        $layout['show_mcq'] = true;
        $layout['show_practical'] = true;
        $layout['type'] = 'ict';

        return $layout;
    }

    // English I / II = Written only
    if (strpos($name, 'english') !== false) {
        $layout['show_written'] = true;
        $layout['show_mcq'] = false;
        $layout['show_practical'] = false;
        $layout['type'] = 'english_written_only';

        return $layout;
    }

    // Extra subjects = Practical only
    if (
        strpos($name, 'career education') !== false
        ||
        strpos($name, 'physical education') !== false
    ) {
        $layout['show_written'] = false;
        $layout['show_mcq'] = false;
        $layout['show_practical'] = true;
        $layout['type'] = 'practical_only';

        return $layout;
    }

    // Agriculture / Physics / Chemistry / Higher Math / Biology
    // = Written + MCQ + Practical
    foreach (
        [
            'agriculture',
            'agri studies',
            'physics',
            'chemistry',
            'higher math',
            'higher mathematics',
            'biology',
        ]
        as $pattern
    ) {
        if (strpos($name, $pattern) !== false) {
            return $layout;
        }
    }

    // Written + MCQ, no Practical
    foreach (
        [
            'accounting',
            'bangla',
            'bgs',
            'bangladesh and global studies',
            'business entrepreneurship',
            'civics',
            'finance and banking',
            'history',
            'mathematics',
            'math',
            'religion',
            'geography',
            'science',
            'general science',
        ]
        as $pattern
    ) {
        if (strpos($name, $pattern) !== false) {
            $layout['show_written'] = true;
            $layout['show_mcq'] = true;
            $layout['show_practical'] = false;
            $layout['type'] = 'written_mcq';

            return $layout;
        }
    }

    return $layout;
}


/* ============================================================
 * GROUP / SUBJECT FILTER FALLBACK
 * Used only when subject_teachers has no subject rows for a section.
 * ============================================================ */

function blindEntrySectionGroup(string $sectionName): string
{
    $key = blindNormalizeSection($sectionName);

    if (in_array($key, ['SCA1', 'SCA2'], true)) {
        return 'Science';
    }

    if (in_array($key, ['BSA', 'BSB', 'BSC'], true)) {
        return 'Commerce';
    }

    if (
        in_array(
            $key,
            [
                'HUMA',
                'HUMB',
                'HUMANITIESA',
                'HUMANITIESB',
                'ARTSA',
                'ARTSB',
            ],
            true
        )
    ) {
        return 'Arts';
    }

    return '';
}

function blindEntrySubjectAllowedForSection(
    string $subjectName,
    string $sectionName
): bool {
    $name = blindEntryNormalizeSubjectName(
        $subjectName
    );

    $group = blindEntrySectionGroup(
        $sectionName
    );

    // Common subjects
    $commonPatterns = [
        'bangla',
        'english',
        'mathematics',
        'math',
        'ict',
        'information and communication technology',
        'religion',
        'islam',
        'hindu',
        'buddhist',
        'christian',
        'physical education',
        'career education',
    ];

    foreach ($commonPatterns as $pattern) {
        if (strpos($name, $pattern) !== false) {
            return true;
        }
    }

    if ($group === 'Science') {
        foreach (
            [
                'bgs',
                'bangladesh and global studies',
                'higher math',
                'higher mathematics',
                'biology',
                'chemistry',
                'physics',
            ]
            as $pattern
        ) {
            if (strpos($name, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    if ($group === 'Commerce') {
        foreach (
            [
                'science',
                'general science',
                'accounting',
                'business entrepreneurship',
                'entrepreneurship',
                'finance and banking',
                'finance',
                'banking',
                'agri studies',
                'agriculture',
            ]
            as $pattern
        ) {
            if (strpos($name, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    if ($group === 'Arts') {
        foreach (
            [
                'science',
                'general science',
                'civics',
                'geography',
                'history',
                'agri studies',
                'agriculture',
            ]
            as $pattern
        ) {
            if (strpos($name, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    return false;
}


/* ============================================================
 * TEACHER ID RESOLUTION
 * Matches the same multi-ID approach used in old subject mark entry.
 * ============================================================ */

function blindEntryPossibleTeacherIds(
    PDO $pdoAtt,
    PDO $pdoResult,
    $loginId,
    string $loginName
): array {
    $ids = [
        (string)$loginId,
    ];

    if ($loginName !== '') {
        $ids[] = $loginName;
    }

    try {
        $stmt = $pdoAtt->prepare(
            "SELECT id
             FROM teachers
             WHERE name = ?"
        );
        $stmt->execute([$loginName]);

        foreach (
            $stmt->fetchAll(PDO::FETCH_COLUMN)
            as $id
        ) {
            $ids[] = (string)$id;
        }
    } catch (Throwable $e) {
    }

    try {
        $stmt = $pdoResult->prepare(
            "SELECT id
             FROM users
             WHERE username = ?"
        );
        $stmt->execute([$loginName]);

        foreach (
            $stmt->fetchAll(PDO::FETCH_COLUMN)
            as $id
        ) {
            $ids[] = (string)$id;
        }
    } catch (Throwable $e) {
    }

    return array_values(
        array_unique(
            array_filter(
                $ids,
                static function ($value) {
                    return trim((string)$value) !== '';
                }
            )
        )
    );
}


/* ============================================================
 * CLASS TEACHER ASSIGNMENT DETECTION
 *
 * Supports common table names / column names.
 * Current project can continue using its existing table.
 * ============================================================ */

function blindEntryClassTeacherAssignments(
    PDO $pdoResult,
    array $possibleIds,
    string $loginName
): array {
    $tableCandidates = [
        'class_teachers',
        'class_teacher_assignments',
        'class_teacher_assignment',
    ];

    $result = [];

    foreach ($tableCandidates as $table) {
        if (!blindEntryTableExists($pdoResult, $table)) {
            continue;
        }

        $columns = blindEntryTableColumns(
            $pdoResult,
            $table
        );

        $classCol = blindEntryFindColumn(
            $columns,
            [
                'class_name',
                'class',
            ]
        );

        $sectionCol = blindEntryFindColumn(
            $columns,
            [
                'section_name',
                'section',
            ]
        );

        $teacherIdCol = blindEntryFindColumn(
            $columns,
            [
                'teacher_id',
                'user_id',
                'assigned_teacher_id',
                'class_teacher_id',
            ]
        );

        $teacherNameCol = blindEntryFindColumn(
            $columns,
            [
                'teacher_name',
                'username',
                'name',
            ]
        );

        if ($classCol === '' || $sectionCol === '') {
            continue;
        }

        try {
            if ($teacherIdCol !== '' && !empty($possibleIds)) {
                $placeholders = implode(
                    ',',
                    array_fill(
                        0,
                        count($possibleIds),
                        '?'
                    )
                );

                $sql =
                    "SELECT DISTINCT
                        `{$classCol}` AS class_name,
                        `{$sectionCol}` AS section_name
                     FROM `{$table}`
                     WHERE `{$teacherIdCol}` IN ({$placeholders})";

                $stmt = $pdoResult->prepare($sql);
                $stmt->execute($possibleIds);

                foreach (
                    $stmt->fetchAll(PDO::FETCH_ASSOC)
                    as $row
                ) {
                    $result[] = $row;
                }
            }

            if (
                $teacherNameCol !== ''
                && $loginName !== ''
            ) {
                $sql =
                    "SELECT DISTINCT
                        `{$classCol}` AS class_name,
                        `{$sectionCol}` AS section_name
                     FROM `{$table}`
                     WHERE `{$teacherNameCol}` = ?";

                $stmt = $pdoResult->prepare($sql);
                $stmt->execute([$loginName]);

                foreach (
                    $stmt->fetchAll(PDO::FETCH_ASSOC)
                    as $row
                ) {
                    $result[] = $row;
                }
            }
        } catch (Throwable $e) {
            error_log(
                'Blind class teacher lookup: '
                . $e->getMessage()
            );
        }
    }

    $unique = [];

    foreach ($result as $row) {
        $className = trim(
            (string)($row['class_name'] ?? '')
        );

        $sectionName = trim(
            (string)($row['section_name'] ?? '')
        );

        if (
            blindClassNumber($className) !== 10
            || !blindAllowedSection($sectionName)
        ) {
            continue;
        }

        $key =
            $className
            . '||'
            . $sectionName;

        $unique[$key] = [
            'class_name' => $className,
            'section_name' => $sectionName,
        ];
    }

    return array_values($unique);
}


/* ============================================================
 * SUBJECT TEACHER ASSIGNMENTS
 * ============================================================ */

function blindEntrySubjectTeacherAssignments(
    PDO $pdoResult,
    array $possibleIds
): array {
    if (empty($possibleIds)) {
        return [];
    }

    try {
        $placeholders = implode(
            ',',
            array_fill(
                0,
                count($possibleIds),
                '?'
            )
        );

        $sql =
            "SELECT DISTINCT
                st.class_name,
                st.section_name,
                st.subject_id,
                s.subject_name
             FROM subject_teachers st
             INNER JOIN subjects s
                ON s.id = st.subject_id
             WHERE st.teacher_id IN ({$placeholders})";

        $stmt = $pdoResult->prepare($sql);
        $stmt->execute($possibleIds);

        $rows = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        return array_values(
            array_filter(
                $rows,
                static function ($row) {
                    return (
                        blindClassNumber(
                            (string)($row['class_name'] ?? '')
                        ) === 10
                        &&
                        blindAllowedSection(
                            (string)($row['section_name'] ?? '')
                        )
                    );
                }
            )
        );
    } catch (Throwable $e) {
        error_log(
            'Blind subject teacher lookup: '
            . $e->getMessage()
        );

        return [];
    }
}


/* ============================================================
 * GET ALL SUBJECTS FOR A CLASS/SECTION
 *
 * First preference:
 *   subject_teachers rows for that section.
 *
 * Fallback:
 *   subjects.class_name + group filter.
 * ============================================================ */

function blindEntrySectionSubjects(
    PDO $pdoResult,
    string $className,
    string $sectionName
): array {
    $subjects = [];

    try {
        $stmt = $pdoResult->prepare(
            "SELECT DISTINCT
                st.subject_id AS id,
                s.subject_name
             FROM subject_teachers st
             INNER JOIN subjects s
                ON s.id = st.subject_id
             WHERE TRIM(st.class_name) = ?
               AND TRIM(st.section_name) = ?
             ORDER BY s.subject_name ASC"
        );

        $stmt->execute([
            trim($className),
            trim($sectionName),
        ]);

        $subjects = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );
    } catch (Throwable $e) {
        $subjects = [];
    }

    if (!empty($subjects)) {
        return $subjects;
    }

    // Fallback if assignment rows are not available.
    try {
        $stmt = $pdoResult->prepare(
            "SELECT
                id,
                subject_name
             FROM subjects
             WHERE TRIM(class_name) = ?
             ORDER BY id ASC"
        );

        $stmt->execute([
            trim($className),
        ]);

        foreach (
            $stmt->fetchAll(PDO::FETCH_ASSOC)
            as $subject
        ) {
            if (
                blindEntrySubjectAllowedForSection(
                    (string)$subject['subject_name'],
                    $sectionName
                )
            ) {
                $subjects[] = $subject;
            }
        }
    } catch (Throwable $e) {
        $subjects = [];
    }

    return $subjects;
}


/* ============================================================
 * BUILD FINAL PERMISSION MAP
 * ============================================================ */

$possibleTeacherIds = blindEntryPossibleTeacherIds(
    $pdo_att,
    $pdo_result,
    $loginId,
    $loginName
);

$classTeacherAssignments = $isAdmin
    ? []
    : blindEntryClassTeacherAssignments(
        $pdo_result,
        $possibleTeacherIds,
        $loginName
    );

$subjectTeacherAssignments = $isAdmin
    ? []
    : blindEntrySubjectTeacherAssignments(
        $pdo_result,
        $possibleTeacherIds
    );

$permissionMap = [];
$userIsClassTeacher = false;
$userIsSubjectTeacher = false;


/*
 * Admin:
 * All Class 10 allowed sections.
 */
if ($isAdmin) {
    try {
        $stmt = $pdo_att->query(
            "SELECT DISTINCT
                class,
                section
             FROM students
             WHERE CAST(class AS UNSIGNED) = 10
             ORDER BY section ASC"
        );

        foreach (
            $stmt->fetchAll(PDO::FETCH_ASSOC)
            as $row
        ) {
            $className = trim(
                (string)$row['class']
            );

            $sectionName = trim(
                (string)$row['section']
            );

            if (!blindAllowedSection($sectionName)) {
                continue;
            }

            foreach (
                blindEntrySectionSubjects(
                    $pdo_result,
                    $className,
                    $sectionName
                )
                as $subject
            ) {
                $permissionMap[
                    $className
                ][
                    $sectionName
                ][
                    (int)$subject['id']
                ] = (string)$subject['subject_name'];
            }
        }
    } catch (Throwable $e) {
        error_log(
            'Blind admin permissions: '
            . $e->getMessage()
        );
    }
}


/*
 * Class Teacher:
 * Own Class/Section + ALL section subjects.
 */
foreach (
    $classTeacherAssignments
    as $assignment
) {
    $userIsClassTeacher = true;

    $className = trim(
        (string)$assignment['class_name']
    );

    $sectionName = trim(
        (string)$assignment['section_name']
    );

    foreach (
        blindEntrySectionSubjects(
            $pdo_result,
            $className,
            $sectionName
        )
        as $subject
    ) {
        $permissionMap[
            $className
        ][
            $sectionName
        ][
            (int)$subject['id']
        ] = (string)$subject['subject_name'];
    }
}


/*
 * Subject Teacher:
 * Only assigned subjects.
 */
foreach (
    $subjectTeacherAssignments
    as $assignment
) {
    $userIsSubjectTeacher = true;

    $className = trim(
        (string)$assignment['class_name']
    );

    $sectionName = trim(
        (string)$assignment['section_name']
    );

    $subjectId = (int)$assignment['subject_id'];

    $permissionMap[
        $className
    ][
        $sectionName
    ][
        $subjectId
    ] = (string)$assignment['subject_name'];
}


/*
 * Sort permission map for clean dropdown.
 */
foreach ($permissionMap as $classKey => &$sections) {
    ksort($sections, SORT_NATURAL);

    foreach ($sections as &$subjects) {
        asort($subjects, SORT_NATURAL | SORT_FLAG_CASE);
    }
    unset($subjects);
}
unset($sections);


/* ============================================================
 * ENABLED BLIND EXAMS ONLY
 * Normal Half Yearly / Annual exams do not appear here.
 * ============================================================ */

$blindExams = [];

try {
    $stmt = $pdo_result->query(
        "SELECT
            e.id,
            e.exam_name,
            e.session_year,
            b.class_name
         FROM exams e
         INNER JOIN exam_blind_settings b
            ON b.exam_id = e.id
         WHERE b.enabled = 1
         ORDER BY e.id DESC"
    );

    foreach (
        $stmt->fetchAll(PDO::FETCH_ASSOC)
        as $exam
    ) {
        if (
            blindClassNumber(
                (string)$exam['class_name']
            ) === 10
        ) {
            $blindExams[] = $exam;
        }
    }
} catch (Throwable $e) {
    $blindExams = [];
}


/* ============================================================
 * SELECTED VALUES
 * ============================================================ */

$examId = (int)($_REQUEST['exam_id'] ?? 0);
$className = trim(
    (string)($_REQUEST['class_name'] ?? '')
);
$sectionName = trim(
    (string)($_REQUEST['section_name'] ?? '')
);
$subjectId = (int)($_REQUEST['subject_id'] ?? 0);

/*
 * Dashboard / Subject-wise link সাধারণত GET parameter দিয়ে আসে:
 *
 * blind_mark_entry.php?exam_id=6&class_name=10&section_name=SC-A2&subject_id=57
 *
 * আগের code শুধু POST search হলে Candidate load করত।
 * তাই প্রথম click-এ page খুলত, কিন্তু Mark Entry table আসত না।
 *
 * এখন valid GET link হলে প্রথম request-এই auto-load হবে।
 */
$isDirectLinkLoad = (
    strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET'
    &&
    $examId > 0
    &&
    $className !== ''
    &&
    $sectionName !== ''
    &&
    $subjectId > 0
);

$message = '';
$students = [];

$layout = blindEntrySubjectLayout(
    $pdo_result,
    $subjectId
);


/*
 * If only one class exists for the logged in teacher,
 * preselect it.
 */
if (
    $className === ''
    && count($permissionMap) === 1
) {
    $className = (string)array_key_first(
        $permissionMap
    );
}


/* ============================================================
 * SERVER-SIDE PERMISSION CHECK
 * ============================================================ */

function blindEntryPermissionAllows(
    array $permissionMap,
    string $className,
    string $sectionName,
    int $subjectId
): bool {
    return isset(
        $permissionMap[
            $className
        ][
            $sectionName
        ][
            $subjectId
        ]
    );
}


/* ============================================================
 * GLOBAL / SECTION LOCK HELPERS
 * ============================================================ */

function blindEntryGlobalTeacherLocked(
    PDO $pdoResult,
    bool $isClassTeacherForSection
): bool {
    try {
        $columns = blindEntryTableColumns(
            $pdoResult,
            'result_global_control'
        );

        if (empty($columns)) {
            return false;
        }

        $statusColumn = '';

        if (
            $isClassTeacherForSection
            && in_array('ct_status', $columns, true)
        ) {
            $statusColumn = 'ct_status';
        } elseif (
            in_array('st_status', $columns, true)
        ) {
            $statusColumn = 'st_status';
        }

        if ($statusColumn === '') {
            return false;
        }

        $stmt = $pdoResult->query(
            "SELECT `{$statusColumn}`
             FROM result_global_control
             WHERE id = 1
             LIMIT 1"
        );

        return strtolower(
            trim((string)$stmt->fetchColumn())
        ) === 'closed';

    } catch (Throwable $e) {
        return false;
    }
}

function blindEntryDeadlineStatus(
    PDO $pdoResult,
    int $examId,
    string $className,
    string $sectionName,
    bool $isClassTeacherForSection
): array {
    $result = [
        'expired' => false,
        'locked' => false,
        'last_date' => '',
    ];

    try {
        $columns = blindEntryTableColumns(
            $pdoResult,
            'exam_deadlines'
        );

        if (empty($columns)) {
            return $result;
        }

        $stmt = $pdoResult->prepare(
            "SELECT *
             FROM exam_deadlines
             WHERE exam_id = ?
               AND class_name = ?
               AND section_name = ?
             LIMIT 1"
        );

        $stmt->execute([
            $examId,
            $className,
            $sectionName,
        ]);

        $row = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        if (!$row) {
            return $result;
        }

        $lastDate = trim(
            (string)($row['last_date'] ?? '')
        );

        $result['last_date'] = $lastDate;

        if (
            $lastDate !== ''
            && date('Y-m-d H:i:s') > $lastDate
        ) {
            $result['expired'] = true;
        }

        $statusColumn = '';

        if (
            $isClassTeacherForSection
            && array_key_exists('ct_status', $row)
        ) {
            $statusColumn = 'ct_status';
        } elseif (
            array_key_exists('st_status', $row)
        ) {
            $statusColumn = 'st_status';
        }

        if (
            $statusColumn !== ''
            && strtolower(
                trim(
                    (string)$row[$statusColumn]
                )
            ) === 'closed'
        ) {
            $result['locked'] = true;
        }

        return $result;

    } catch (Throwable $e) {
        return $result;
    }
}


/*
 * Is logged-in teacher the class teacher of selected class/section?
 */
$isClassTeacherForSelectedSection = false;

if (!$isAdmin && $className !== '' && $sectionName !== '') {
    foreach (
        $classTeacherAssignments
        as $assignment
    ) {
        if (
            trim((string)$assignment['class_name']) === $className
            &&
            trim((string)$assignment['section_name']) === $sectionName
        ) {
            $isClassTeacherForSelectedSection = true;
            break;
        }
    }
}


/* ============================================================
 * SECURITY / LOCK CHECK ON SEARCH OR SAVE
 * ============================================================ */

if (
    $isDirectLinkLoad
    || isset($_POST['search'])
    || isset($_POST['save_marks'])
) {
    if (
        blindClassNumber($className) !== 10
        || !blindAllowedSection($sectionName)
    ) {
        $message =
            "<div class='alert alert-danger shadow-sm'>
                এই page শুধুমাত্র Class 10 Blind Test-এর জন্য।
            </div>";
    } elseif (
        !blindExamEnabled(
            $pdo_result,
            $examId,
            $className,
            $sectionName
        )
    ) {
        $message =
            "<div class='alert alert-danger shadow-sm'>
                Admin এই Exam-এর Blind Mode enable করেননি।
            </div>";
    } elseif (
        !blindEntryPermissionAllows(
            $permissionMap,
            $className,
            $sectionName,
            $subjectId
        )
    ) {
        http_response_code(403);

        $message =
            "<div class='alert alert-danger shadow-sm'>
                এই Class / Section / Subject-এ আপনার Mark Entry permission নেই।
            </div>";
    } elseif (
        !$isAdmin
        && blindMarksLocked(
            $pdo_result,
            $examId,
            $className
        )
    ) {
        echo "
        <div class='container mt-5'>
            <div class='alert alert-danger text-center shadow p-5'>
                <h2>
                    <i class='fas fa-lock'></i>
                    Blind Test Mark Entry Locked
                </h2>
                <p>
                    Admin এই Blind Test-এর mark entry বন্ধ করেছেন।
                </p>
            </div>
        </div>";

        include __DIR__ . '/footer_teacher.php';
        exit;

    } elseif (!$isAdmin) {
        if (
            blindEntryGlobalTeacherLocked(
                $pdo_result,
                $isClassTeacherForSelectedSection
            )
        ) {
            echo "
            <div class='container mt-5'>
                <div class='alert alert-danger text-center shadow p-5'>
                    <h2>
                        <i class='fas fa-user-lock'></i>
                        Mark Entry Closed
                    </h2>
                    <p>
                        Admin mark entry access বন্ধ রেখেছেন।
                    </p>
                </div>
            </div>";

            include __DIR__ . '/footer_teacher.php';
            exit;
        }

        $deadlineStatus = blindEntryDeadlineStatus(
            $pdo_result,
            $examId,
            $className,
            $sectionName,
            $isClassTeacherForSelectedSection
        );

        if ($deadlineStatus['expired']) {
            $lastDateText = $deadlineStatus['last_date'] !== ''
                ? date(
                    'd-M-Y h:i A',
                    strtotime($deadlineStatus['last_date'])
                )
                : '';

            echo "
            <div class='container mt-5'>
                <div class='alert alert-warning text-center shadow p-5'>
                    <h2 class='text-danger'>
                        <i class='fas fa-clock'></i>
                        সময় শেষ
                    </h2>
                    <p>
                        এই Section-এর mark entry deadline শেষ।
                    </p>
                    <strong>
                        Last Date: "
                        . blindEntryE($lastDateText)
                        . "
                    </strong>
                </div>
            </div>";

            include __DIR__ . '/footer_teacher.php';
            exit;
        }

        if ($deadlineStatus['locked']) {
            echo "
            <div class='container mt-5'>
                <div class='alert alert-danger text-center shadow p-5'>
                    <h2>
                        <i class='fas fa-lock'></i>
                        Access Closed
                    </h2>
                    <p>
                        Admin এই Section-এর mark entry access বন্ধ করেছেন।
                    </p>
                </div>
            </div>";

            include __DIR__ . '/footer_teacher.php';
            exit;
        }
    }
}


/* ============================================================
 * SEARCH / LOAD ANONYMOUS CANDIDATES
 * ============================================================ */

if (
    isset($_POST['search'])
    || $isDirectLinkLoad
) {
    if (
        $message === ''
        && $examId > 0
        && $className !== ''
        && $sectionName !== ''
        && $subjectId > 0
    ) {
        $codeRows = blindGetCodeRows(
            $pdo_result,
            $examId,
            $className,
            $sectionName
        );

        if (empty($codeRows)) {
            $message =
                "<div class='alert alert-warning shadow-sm'>
                    এই Section-এর Code Number এখনো generate করা হয়নি।
                    Admin প্রথমে Blind Test Manager থেকে Code Generate করবেন।
                </div>";
        } else {
            $markStmt = $pdo_result->prepare(
                "SELECT
                    mcq_mark,
                    written_mark,
                    practical_mark,
                    total_mark
                 FROM marks
                 WHERE exam_id = ?
                   AND student_id = ?
                   AND subject_id = ?
                 LIMIT 1"
            );

            foreach ($codeRows as $row) {
                $studentId = (int)$row['student_id'];

                $markStmt->execute([
                    $examId,
                    $studentId,
                    $subjectId,
                ]);

                $mark = $markStmt->fetch(
                    PDO::FETCH_ASSOC
                ) ?: [];

                /*
                 * IMPORTANT:
                 * student_id is NOT added to $students.
                 * HTML only receives code_number + marks.
                 */
                $students[] = [
                    'code_number' => (string)$row['code_number'],
                    'mcq_mark' => $mark['mcq_mark'] ?? null,
                    'written_mark' => $mark['written_mark'] ?? null,
                    'practical_mark' => $mark['practical_mark'] ?? null,
                    'total_mark' => $mark['total_mark'] ?? null,
                ];
            }
        }
    }
}


/* ============================================================
 * SAVE MARKS
 * ============================================================ */

if (isset($_POST['save_marks'])) {
    $codes = $_POST['blind_codes'] ?? [];

    if ($message !== '') {
        // Existing permission/lock error remains.
    } elseif (empty($codes)) {
        $message =
            "<div class='alert alert-danger shadow-sm'>
                কোনো Candidate Code পাওয়া যায়নি।
            </div>";
    } else {
        $threeDigitFound = false;

        foreach ($codes as $code) {
            $code = trim((string)$code);

            $valuesToCheck = [];

            if (!empty($layout['show_written'])) {
                $valuesToCheck[] =
                    $_POST['written'][$code]
                    ?? '';
            }

            if (!empty($layout['show_mcq'])) {
                $valuesToCheck[] =
                    $_POST['mcq'][$code]
                    ?? '';
            }

            if (!empty($layout['show_practical'])) {
                $valuesToCheck[] =
                    $_POST['practical'][$code]
                    ?? '';
            }

            foreach ($valuesToCheck as $value) {
                if (blindEntryHasThreeDigit($value)) {
                    $threeDigitFound = true;
                    break 2;
                }
            }
        }

        if ($threeDigitFound) {
            $message =
                "<div class='alert alert-danger shadow-sm'>
                    ৩ digit-এর নম্বর দেওয়া যাবে না।
                    ভুল নম্বর ঠিক করে আবার Save করুন।
                </div>";
        } else {
            $saveStmt = $pdo_result->prepare(
                "INSERT INTO marks
                (
                    exam_id,
                    student_id,
                    class_name,
                    subject_id,
                    mcq_mark,
                    written_mark,
                    practical_mark,
                    total_mark,
                    grade_point,
                    letter_grade
                )
                VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)

                ON DUPLICATE KEY UPDATE
                    class_name = VALUES(class_name),
                    mcq_mark = VALUES(mcq_mark),
                    written_mark = VALUES(written_mark),
                    practical_mark = VALUES(practical_mark),
                    total_mark = VALUES(total_mark),
                    grade_point = VALUES(grade_point),
                    letter_grade = VALUES(letter_grade)"
            );

            $successCount = 0;
            $failedCount = 0;
            $changeLogs = [];

            foreach ($codes as $code) {
                $code = trim((string)$code);

                /*
                 * Code -> Student ID is resolved ONLY on server.
                 */
                $studentId = blindResolveStudentId(
                    $pdo_result,
                    $examId,
                    $className,
                    $sectionName,
                    $code
                );

                if ($studentId <= 0) {
                    $failedCount++;
                    continue;
                }

                $written =
                    !empty($layout['show_written'])
                        ? blindEntryNormalizeMark(
                            $_POST['written'][$code]
                            ?? ''
                        )
                        : 0;

                $mcq =
                    !empty($layout['show_mcq'])
                        ? blindEntryNormalizeMark(
                            $_POST['mcq'][$code]
                            ?? ''
                        )
                        : 0;

                $practical =
                    !empty($layout['show_practical'])
                        ? blindEntryNormalizeMark(
                            $_POST['practical'][$code]
                            ?? ''
                        )
                        : 0;

                $total =
                    ($written < 0 ? 0 : $written)
                    +
                    ($mcq < 0 ? 0 : $mcq)
                    +
                    ($practical < 0 ? 0 : $practical);

                [$gradePoint, $letterGrade] =
                    blindEntryGrade(
                        (float)$total
                    );

                try {
                    /*
                     * Old values only for activity log.
                     * No Roll/Name is exposed.
                     */
                    $oldStmt = $pdo_result->prepare(
                        "SELECT
                            mcq_mark,
                            written_mark,
                            practical_mark
                         FROM marks
                         WHERE exam_id = ?
                           AND student_id = ?
                           AND subject_id = ?
                         LIMIT 1"
                    );

                    $oldStmt->execute([
                        $examId,
                        $studentId,
                        $subjectId,
                    ]);

                    $old = $oldStmt->fetch(
                        PDO::FETCH_ASSOC
                    ) ?: [];

                    $saveStmt->execute([
                        $examId,
                        $studentId,
                        $className,
                        $subjectId,
                        $mcq,
                        $written,
                        $practical,
                        $total,
                        $gradePoint,
                        $letterGrade,
                    ]);

                    $diff = [];

                    if (
                        (float)($old['written_mark'] ?? 0)
                        != (float)$written
                    ) {
                        $diff[] =
                            'Wr: '
                            . ($old['written_mark'] ?? 0)
                            . '->'
                            . $written;
                    }

                    if (
                        (float)($old['mcq_mark'] ?? 0)
                        != (float)$mcq
                    ) {
                        $diff[] =
                            'MCQ: '
                            . ($old['mcq_mark'] ?? 0)
                            . '->'
                            . $mcq;
                    }

                    if (
                        (float)($old['practical_mark'] ?? 0)
                        != (float)$practical
                    ) {
                        $diff[] =
                            'Pr: '
                            . ($old['practical_mark'] ?? 0)
                            . '->'
                            . $practical;
                    }

                    if (!empty($diff)) {
                        $changeLogs[] =
                            'Code '
                            . $code
                            . ' ('
                            . implode(', ', $diff)
                            . ')';
                    }

                    $successCount++;

                } catch (Throwable $e) {
                    $failedCount++;

                    error_log(
                        'Blind mark save Code '
                        . $code
                        . ': '
                        . $e->getMessage()
                    );
                }
            }

            if (!empty($changeLogs)) {
                $details =
                    "Blind Test Update | Class {$className}"
                    . " | Section {$sectionName}"
                    . " | Subject ID {$subjectId}"
                    . " | "
                    . implode(' | ', $changeLogs);

                try {
                    if (function_exists('saveLog')) {
                        saveLog(
                            $pdo_result,
                            'Blind Test Marks',
                            $details
                        );
                    } elseif (
                        blindEntryTableExists(
                            $pdo_result,
                            'activity_logs'
                        )
                    ) {
                        $ip =
                            $_SERVER['REMOTE_ADDR']
                            ?? '';

                        $stmtLog = $pdo_result->prepare(
                            "INSERT INTO activity_logs
                            (
                                user_id,
                                username,
                                role,
                                action,
                                details,
                                ip_address
                            )
                            VALUES
                            (?, ?, ?, ?, ?, ?)"
                        );

                        $stmtLog->execute([
                            $loginId,
                            $loginName,
                            $userType,
                            'Blind Test Marks',
                            $details,
                            $ip,
                        ]);
                    }
                } catch (Throwable $e) {
                    error_log(
                        'Blind activity log: '
                        . $e->getMessage()
                    );
                }
            }

            if ($failedCount === 0) {
                $message =
                    "<div class='alert alert-success shadow-sm'>
                        {$successCount} জন Candidate-এর Marks সফলভাবে Save হয়েছে।
                    </div>";
            } elseif ($successCount > 0) {
                $message =
                    "<div class='alert alert-warning shadow-sm'>
                        Success: {$successCount},
                        Failed: {$failedCount}
                    </div>";
            } else {
                $message =
                    "<div class='alert alert-danger shadow-sm'>
                        Marks Save হয়নি।
                    </div>";
            }

            /*
             * Reload rows after save.
             */
            $students = [];

            $codeRows = blindGetCodeRows(
                $pdo_result,
                $examId,
                $className,
                $sectionName
            );

            $markStmt = $pdo_result->prepare(
                "SELECT
                    mcq_mark,
                    written_mark,
                    practical_mark,
                    total_mark
                 FROM marks
                 WHERE exam_id = ?
                   AND student_id = ?
                   AND subject_id = ?
                 LIMIT 1"
            );

            foreach ($codeRows as $row) {
                $studentId = (int)$row['student_id'];

                $markStmt->execute([
                    $examId,
                    $studentId,
                    $subjectId,
                ]);

                $mark = $markStmt->fetch(
                    PDO::FETCH_ASSOC
                ) ?: [];

                $students[] = [
                    'code_number' => (string)$row['code_number'],
                    'mcq_mark' => $mark['mcq_mark'] ?? null,
                    'written_mark' => $mark['written_mark'] ?? null,
                    'practical_mark' => $mark['practical_mark'] ?? null,
                    'total_mark' => $mark['total_mark'] ?? null,
                ];
            }
        }
    }
}


/* ============================================================
 * JS DATA
 * Only permitted Class/Section/Subject is sent to browser.
 * ============================================================ */

$browserPermissionData = [];

foreach (
    $permissionMap
    as $allowedClass => $sections
) {
    foreach (
        $sections
        as $allowedSection => $subjects
    ) {
        foreach (
            $subjects
            as $allowedSubjectId => $allowedSubjectName
        ) {
            $browserPermissionData[
                $allowedClass
            ][
                $allowedSection
            ][] = [
                'id' => (int)$allowedSubjectId,
                'name' => (string)$allowedSubjectName,
            ];
        }
    }
}
?>

<style>
.blind-entry-wrap {
    max-width: 1450px;
    margin: 0 auto;
}

.blind-entry-card {
    border: 0;
    border-radius: 14px;
}

.blind-code-box {
    font-size: 20px;
    font-weight: 900;
    letter-spacing: 1.5px;
}

.blind-mark-table-wrap {
    width: 100%;
    overflow-x: auto !important;
    -webkit-overflow-scrolling: touch;
}

.blind-mark-table {
    width: 100%;
    min-width: 720px;
    table-layout: fixed;
}

.blind-mark-table th,
.blind-mark-table td {
    vertical-align: middle;
}

.blind-mark-table th:first-child,
.blind-mark-table td:first-child {
    width: 220px;
    min-width: 220px;
}

.blind-mark-input {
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
}

.blind-total {
    font-size: 17px;
    font-weight: 900;
}

.permission-note {
    border-left: 5px solid #4e73df;
}

@media (max-width: 767.98px) {
    .blind-mark-table {
        min-width: 680px;
    }

    .blind-mark-table th:first-child,
    .blind-mark-table td:first-child {
        width: 190px;
        min-width: 190px;
    }

    .blind-mark-input {
        height: 46px;
        min-width: 86px;
    }
}
</style>

<div class="container-fluid px-4 mt-4 mb-5 blind-entry-wrap">

    <div class="d-flex flex-column flex-md-row
                justify-content-between align-items-md-center
                gap-3 mb-4">

        <div>
            <h3 class="fw-bold text-primary mb-1">
                <i class="fas fa-user-secret"></i>
                Blind Test Mark Entry
            </h3>

            <small class="text-muted">
                Student identity hidden — enter marks using Code Number.
            </small>
        </div>

        <a
            href="<?= $isAdmin
                ? 'admin_dashboard.php'
                : 'teacher_dashboard.php' ?>"
            class="btn btn-secondary"
        >
            Dashboard
        </a>

    </div>

    <?php if (!$isAdmin): ?>

        <div class="alert alert-light shadow-sm permission-note">

            <?php if ($userIsClassTeacher && $userIsSubjectTeacher): ?>

                <strong>Your Access:</strong>
                Class Teacher হিসেবে নিজের section-এর সব subject
                এবং Subject Teacher হিসেবে assigned subject।

            <?php elseif ($userIsClassTeacher): ?>

                <strong>Your Access:</strong>
                Class Teacher হিসেবে নিজের Class/Section-এর সব subject।

            <?php elseif ($userIsSubjectTeacher): ?>

                <strong>Your Access:</strong>
                Subject Teacher হিসেবে শুধু assigned subject।

            <?php else: ?>

                <strong>⚠️ কোনো Class/Subject assignment পাওয়া যায়নি।</strong>

            <?php endif; ?>

        </div>

    <?php endif; ?>

    <?= $message ?>

    <div class="card shadow blind-entry-card mb-4">

        <div class="card-body">

            <form method="POST">

                <div class="row g-3">

                    <div class="col-md-3">

                        <label class="fw-bold">
                            Exam
                        </label>

                        <select
                            name="exam_id"
                            class="form-control"
                            required
                        >
                            <option value="">
                                Select Blind Exam
                            </option>

                            <?php foreach ($blindExams as $exam): ?>

                                <option
                                    value="<?= (int)$exam['id'] ?>"
                                    <?= $examId === (int)$exam['id']
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= blindEntryE(
                                        $exam['exam_name']
                                    ) ?>
                                    (<?= blindEntryE(
                                        $exam['session_year']
                                    ) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2">

                        <label class="fw-bold">
                            Class
                        </label>

                        <select
                            name="class_name"
                            id="blind_class"
                            class="form-control"
                            required
                        >
                            <option value="">
                                Select Class
                            </option>

                            <?php foreach (
                                array_keys($permissionMap)
                                as $allowedClass
                            ): ?>

                                <option
                                    value="<?= blindEntryE((string)$allowedClass) ?>"
                                    <?= (string)$className === (string)$allowedClass
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= blindEntryE($allowedClass) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <label class="fw-bold">
                            Section
                        </label>

                        <select
                            name="section_name"
                            id="blind_section"
                            class="form-control"
                            required
                        >
                            <option value="">
                                Select Section
                            </option>
                        </select>

                    </div>

                    <div class="col-md-3">

                        <label class="fw-bold">
                            Subject
                        </label>

                        <select
                            name="subject_id"
                            id="blind_subject"
                            class="form-control"
                            required
                        >
                            <option value="">
                                Select Subject
                            </option>
                        </select>

                    </div>

                    <div class="col-md-1 d-flex align-items-end">

                        <button
                            type="submit"
                            name="search"
                            class="btn btn-primary w-100"
                        >
                            Load
                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <?php if (!empty($students)): ?>

        <form method="POST">

            <input
                type="hidden"
                name="exam_id"
                value="<?= $examId ?>"
            >

            <input
                type="hidden"
                name="class_name"
                value="<?= blindEntryE($className) ?>"
            >

            <input
                type="hidden"
                name="section_name"
                value="<?= blindEntryE($sectionName) ?>"
            >

            <input
                type="hidden"
                name="subject_id"
                value="<?= $subjectId ?>"
            >

            <div class="card shadow blind-entry-card">

                <div class="card-header bg-dark text-white
                            d-flex justify-content-between
                            align-items-center">

                    <strong>
                        <?= blindEntryE(
                            $layout['subject_name']
                        ) ?>
                    </strong>

                    <span>
                        Candidates:
                        <?= count($students) ?>
                    </span>

                </div>

                <div class="blind-mark-table-wrap">

                    <table class="table table-bordered
                                  align-middle text-center
                                  mb-0 blind-mark-table">

                        <thead class="table-light">

                            <tr>

                                <th>
                                    Code Number
                                </th>

                                <?php if (!empty($layout['show_written'])): ?>
                                    <th>
                                        Written / CQ
                                    </th>
                                <?php endif; ?>

                                <?php if (!empty($layout['show_mcq'])): ?>
                                    <th>
                                        MCQ
                                    </th>
                                <?php endif; ?>

                                <?php if (!empty($layout['show_practical'])): ?>
                                    <th>
                                        Practical
                                    </th>
                                <?php endif; ?>

                                <th>
                                    Total
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($students as $student): ?>

                            <?php
                            $codeNumber =
                                (string)$student[
                                    'code_number'
                                ];
                            ?>

                            <tr>

                                <td>

                                    <input
                                        type="hidden"
                                        name="blind_codes[]"
                                        value="<?= blindEntryE(
                                            $codeNumber
                                        ) ?>"
                                    >

                                    <div class="blind-code-box text-primary">
                                        <i class="fas fa-user-secret"></i>
                                        <?= blindEntryE(
                                            $codeNumber
                                        ) ?>
                                    </div>

                                    <small class="text-muted">
                                        Anonymous Candidate
                                    </small>

                                </td>

                                <?php if (!empty($layout['show_written'])): ?>

                                    <td>

                                        <input
                                            type="text"
                                            name="written[<?= blindEntryE(
                                                $codeNumber
                                            ) ?>]"
                                            class="form-control blind-mark-input"
                                            data-code="<?= blindEntryE(
                                                $codeNumber
                                            ) ?>"
                                            value="<?= blindEntryShowMark(
                                                $student['written_mark']
                                            ) ?>"
                                            placeholder="-"
                                            onfocus="this.select()"
                                        >

                                    </td>

                                <?php endif; ?>

                                <?php if (!empty($layout['show_mcq'])): ?>

                                    <td>

                                        <input
                                            type="text"
                                            name="mcq[<?= blindEntryE(
                                                $codeNumber
                                            ) ?>]"
                                            class="form-control blind-mark-input"
                                            data-code="<?= blindEntryE(
                                                $codeNumber
                                            ) ?>"
                                            value="<?= blindEntryShowMark(
                                                $student['mcq_mark']
                                            ) ?>"
                                            placeholder="-"
                                            onfocus="this.select()"
                                        >

                                    </td>

                                <?php endif; ?>

                                <?php if (!empty($layout['show_practical'])): ?>

                                    <td>

                                        <input
                                            type="text"
                                            name="practical[<?= blindEntryE(
                                                $codeNumber
                                            ) ?>]"
                                            class="form-control blind-mark-input"
                                            data-code="<?= blindEntryE(
                                                $codeNumber
                                            ) ?>"
                                            value="<?= blindEntryShowMark(
                                                $student['practical_mark']
                                            ) ?>"
                                            placeholder="-"
                                            onfocus="this.select()"
                                        >

                                    </td>

                                <?php endif; ?>

                                <td>

                                    <span
                                        class="blind-total"
                                        id="blind_total_<?= blindEntryE(
                                            $codeNumber
                                        ) ?>"
                                    >
                                        <?= number_format(
                                            (float)(
                                                $student['total_mark']
                                                ?? 0
                                            ),
                                            2
                                        ) ?>
                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="card-footer bg-white p-3">

                    <button
                        type="submit"
                        name="save_marks"
                        class="btn btn-success w-100 fw-bold py-2 shadow-sm"
                    >
                        <i class="fas fa-save me-1"></i>
                        Save Marks
                    </button>

                </div>

            </div>

        </form>

    <?php endif; ?>

</div>


<script>
const blindPermissionData =
    <?= json_encode(
        $browserPermissionData,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    ) ?>;

const selectedClass =
    <?= json_encode((string)$className) ?>;

const selectedSection =
    <?= json_encode($sectionName) ?>;

const selectedSubject =
    <?= json_encode((string)$subjectId) ?>;

const classSelect =
    document.getElementById('blind_class');

const sectionSelect =
    document.getElementById('blind_section');

const subjectSelect =
    document.getElementById('blind_subject');


function loadBlindSections() {

    sectionSelect.innerHTML =
        '<option value="">Select Section</option>';

    subjectSelect.innerHTML =
        '<option value="">Select Subject</option>';

    const className =
        classSelect.value;

    if (
        !className
        ||
        !blindPermissionData[className]
    ) {
        return;
    }

    Object.keys(
        blindPermissionData[className]
    ).forEach(function(sectionName) {

        const option =
            document.createElement('option');

        option.value =
            sectionName;

        option.textContent =
            sectionName;

        if (
            sectionName
            === selectedSection
        ) {
            option.selected = true;
        }

        sectionSelect.appendChild(
            option
        );
    });

    if (
        className === selectedClass
        &&
        selectedSection
    ) {
        loadBlindSubjects();
    }
}


function loadBlindSubjects() {

    subjectSelect.innerHTML =
        '<option value="">Select Subject</option>';

    const className =
        classSelect.value;

    const sectionName =
        sectionSelect.value;

    if (
        !blindPermissionData[className]
        ||
        !blindPermissionData[className][sectionName]
    ) {
        return;
    }

    blindPermissionData[
        className
    ][
        sectionName
    ].forEach(function(subject) {

        const option =
            document.createElement('option');

        option.value =
            String(subject.id);

        option.textContent =
            subject.name;

        if (
            String(subject.id)
            === String(selectedSubject)
        ) {
            option.selected = true;
        }

        subjectSelect.appendChild(
            option
        );
    });
}


classSelect.addEventListener(
    'change',
    loadBlindSections
);

sectionSelect.addEventListener(
    'change',
    loadBlindSubjects
);

loadBlindSections();


function blindParseMark(value) {

    value = String(value || '')
        .trim()
        .toUpperCase();

    if (
        value === ''
        ||
        value === 'A'
    ) {
        return 0;
    }

    const number =
        parseFloat(value);

    return Number.isFinite(number)
        ? number
        : 0;
}


function blindUpdateTotal(codeNumber) {

    let total = 0;

    document
        .querySelectorAll(
            '.blind-mark-input[data-code="'
            + codeNumber
            + '"]'
        )
        .forEach(function(input) {

            total += blindParseMark(
                input.value
            );
        });

    const totalElement =
        document.getElementById(
            'blind_total_'
            + codeNumber
        );

    if (totalElement) {
        totalElement.textContent =
            total.toFixed(2);
    }
}


document
    .querySelectorAll(
        '.blind-mark-input[data-code]'
    )
    .forEach(function(input) {

        input.dataset.lastValid =
            input.value
                .trim()
                .toUpperCase();

        input.addEventListener(
            'input',
            function() {

                let value =
                    input.value
                        .trim()
                        .toUpperCase();

                const previousValid =
                    input.dataset.lastValid
                    || '';

                if (value === 'A') {
                    input.value = 'A';
                    input.dataset.lastValid = 'A';
                    blindUpdateTotal(
                        input.dataset.code
                    );
                    return;
                }

                if (value === '') {
                    input.dataset.lastValid = '';
                    blindUpdateTotal(
                        input.dataset.code
                    );
                    return;
                }

                if (!isNaN(value)) {

                    const number =
                        Math.abs(
                            parseFloat(value)
                        );

                    if (
                        Number.isFinite(number)
                        &&
                        number >= 100
                    ) {
                        alert(
                            '৩ digit-এর নম্বর দেওয়া যাবে না।'
                        );

                        input.value =
                            previousValid;

                        input.focus();
                        input.select();

                        blindUpdateTotal(
                            input.dataset.code
                        );

                        return;
                    }
                }

                input.dataset.lastValid =
                    value;

                blindUpdateTotal(
                    input.dataset.code
                );
            }
        );
    });
</script>

<?php
if ($isAdmin) {
    include __DIR__ . '/footer.php';
} else {
    include __DIR__ . '/footer_teacher.php';
}
?>
