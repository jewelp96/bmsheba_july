<?php
// File: result_system/class_merit_list.php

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

$current_user_id = (int) ($_SESSION['user_id'] ?? 0);
$current_username = (string) ($_SESSION['username'] ?? '');
$current_user_type = strtolower(trim((string) (
    $_SESSION['user_type']
    ?? $_SESSION['role']
    ?? 'teacher'
)));

$is_admin = in_array(
    $current_user_type,
    ['admin', 'administrator'],
    true
);

$teacher_scope = null;
$teacher_scope_error = '';

function meritE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function meritClassNumber(string $className): int
{
    return preg_match('/\d+/', $className, $match)
        ? (int) $match[0]
        : 0;
}

function normalizeMeritGroup(string $groupName): string
{
    $groupName = strtolower(trim($groupName));

    if (in_array($groupName, ['science', 'sci'], true)) {
        return 'Science';
    }

    if (in_array(
        $groupName,
        ['commerce', 'business studies', 'business', 'com'],
        true
    )) {
        return 'Commerce';
    }

    if (in_array(
        $groupName,
        ['arts', 'humanities', 'humanity'],
        true
    )) {
        return 'Arts';
    }

    return 'Common';
}


function normalizeMeritSection(string $sectionName): string
{
    return strtoupper((string) preg_replace(
        '/[^A-Z0-9]/i',
        '',
        trim($sectionName)
    ));
}

function isMeritLeadSection(
    string $groupName,
    string $sectionName
): bool {
    $groupName =
        normalizeMeritGroup($groupName);

    $sectionKey =
        normalizeMeritSection($sectionName);

    if ($groupName === 'Science') {
        return in_array(
            $sectionKey,
            ['SCA1', 'SCIENCEA1'],
            true
        );
    }

    if ($groupName === 'Commerce') {
        return in_array(
            $sectionKey,
            ['BSA', 'COMMERCEA', 'BUSINESSSTUDIESA'],
            true
        );
    }

    if ($groupName === 'Arts') {
        return in_array(
            $sectionKey,
            [
                'A',
                'HUMA',
                'ARTSA',
                'HUMANITIESA',
                'HUMANITYA',
            ],
            true
        );
    }

    return false;
}

function meritSameClass(
    string $leftClass,
    string $rightClass
): bool {
    $leftClass = trim($leftClass);
    $rightClass = trim($rightClass);

    if (
        strcasecmp(
            $leftClass,
            $rightClass
        ) === 0
    ) {
        return true;
    }

    $leftNumber =
        meritClassNumber($leftClass);

    $rightNumber =
        meritClassNumber($rightClass);

    return (
        $leftNumber > 0 &&
        $leftNumber === $rightNumber
    );
}

function meritSectionMatchesGroup(
    string $sectionName,
    string $groupName,
    array $assignmentGroupMap = []
): bool {
    $sectionKey =
        normalizeMeritSection(
            $sectionName
        );

    $groupName =
        normalizeMeritGroup(
            $groupName
        );

    if (
        isset($assignmentGroupMap[$sectionKey]) &&
        normalizeMeritGroup(
            $assignmentGroupMap[$sectionKey]
        ) === $groupName
    ) {
        return true;
    }

    if ($groupName === 'Science') {
        return (
            strpos($sectionKey, 'SC') === 0 ||
            strpos($sectionKey, 'SCIENCE') !== false
        );
    }

    if ($groupName === 'Commerce') {
        return (
            strpos($sectionKey, 'BS') === 0 ||
            strpos($sectionKey, 'COMMERCE') !== false ||
            strpos($sectionKey, 'BUSINESS') !== false
        );
    }

    if ($groupName === 'Arts') {
        return (
            strpos($sectionKey, 'HUM') === 0 ||
            strpos($sectionKey, 'ART') === 0 ||
            strpos($sectionKey, 'HUMAN') === 0
        );
    }

    return false;
}

function loadMeritActualSections(
    PDO $pdoResult,
    PDO $pdoAttendance,
    string $className,
    string $groupName = '',
    bool $filterByGroup = false
): array {
    $assignmentGroupMap = [];
    $assignmentSections = [];

    $assignmentStmt = $pdoResult->prepare(
        "SELECT
            section_name,
            COALESCE(group_name, 'Common') AS group_name
         FROM class_teachers
         WHERE
            TRIM(CAST(class_name AS CHAR)) = TRIM(?)
         ORDER BY section_name ASC"
    );

    $assignmentStmt->execute([$className]);

    foreach (
        $assignmentStmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        $sectionName =
            trim((string)$row['section_name']);

        if ($sectionName === '') {
            continue;
        }

        $sectionKey =
            normalizeMeritSection(
                $sectionName
            );

        $assignmentGroupMap[$sectionKey] =
            (string)$row['group_name'];

        $assignmentSections[] =
            $sectionName;
    }

    $studentSectionStmt =
        $pdoAttendance->query(
            "SELECT DISTINCT
                class,
                section
             FROM students
             WHERE
                section IS NOT NULL
                AND TRIM(CAST(section AS CHAR)) <> ''
             ORDER BY section ASC"
        );

    $actualSections = [];

    foreach (
        $studentSectionStmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        if (
            !meritSameClass(
                (string)$row['class'],
                $className
            )
        ) {
            continue;
        }

        $sectionName =
            trim((string)$row['section']);

        if ($sectionName === '') {
            continue;
        }

        if (
            $filterByGroup &&
            !meritSectionMatchesGroup(
                $sectionName,
                $groupName,
                $assignmentGroupMap
            )
        ) {
            continue;
        }

        $actualSections[] =
            $sectionName;
    }

    if (!$actualSections) {
        foreach (
            $assignmentSections
            as $sectionName
        ) {
            if (
                $filterByGroup &&
                !meritSectionMatchesGroup(
                    $sectionName,
                    $groupName,
                    $assignmentGroupMap
                )
            ) {
                continue;
            }

            $actualSections[] =
                $sectionName;
        }
    }

    $unique = [];

    foreach ($actualSections as $sectionName) {
        $key =
            normalizeMeritSection(
                $sectionName
            );

        if (
            $key !== '' &&
            !isset($unique[$key])
        ) {
            $unique[$key] =
                $sectionName;
        }
    }

    return array_values($unique);
}

function loadTeacherMeritScope(
    PDO $pdoResult,
    PDO $pdoAttendance,
    int $teacherId,
    string $username
): array {
    $assignmentStmt = $pdoResult->prepare(
        "SELECT
            id,
            class_name,
            section_name,
            COALESCE(group_name, 'Common') AS group_name
         FROM class_teachers
         WHERE teacher_id = ?
         ORDER BY id DESC
         LIMIT 1"
    );

    $assignmentStmt->execute([
        $teacherId
    ]);

    $assignment =
        $assignmentStmt->fetch(
            PDO::FETCH_ASSOC
        );

    if (
        !$assignment &&
        $username !== ''
    ) {
        $legacyStmt =
            $pdoResult->prepare(
                "SELECT
                    id,
                    class_name,
                    section_name,
                    COALESCE(
                        group_name,
                        'Common'
                    ) AS group_name
                 FROM class_teachers
                 WHERE
                    CAST(
                        teacher_id AS CHAR
                    ) = ?
                 ORDER BY id DESC
                 LIMIT 1"
            );

        $legacyStmt->execute([
            $username
        ]);

        $assignment =
            $legacyStmt->fetch(
                PDO::FETCH_ASSOC
            );
    }

    if (!$assignment) {
        throw new RuntimeException(
            'আপনার নামে কোনো Class Teacher assignment পাওয়া যায়নি।'
        );
    }

    $className =
        trim(
            (string)$assignment[
                'class_name'
            ]
        );

    $ownSection =
        trim(
            (string)$assignment[
                'section_name'
            ]
        );

    $groupName =
        normalizeMeritGroup(
            (string)(
                $assignment['group_name']
                ?? 'Common'
            )
        );

    $sections = [$ownSection];
    $scopeType = 'section';

    $classNumber =
        meritClassNumber($className);

    if (
        in_array(
            $classNumber,
            [9, 10],
            true
        ) &&
        in_array(
            $groupName,
            ['Science', 'Commerce', 'Arts'],
            true
        ) &&
        isMeritLeadSection(
            $groupName,
            $ownSection
        )
    ) {
        $groupSections =
            loadMeritActualSections(
                $pdoResult,
                $pdoAttendance,
                $className,
                $groupName,
                true
            );

        if ($groupSections) {
            $sections =
                $groupSections;
        }

        $scopeType = 'group';
    }

    if (
        $classNumber === 8 &&
        normalizeMeritSection(
            $ownSection
        ) === 'A'
    ) {
        $classSections =
            loadMeritActualSections(
                $pdoResult,
                $pdoAttendance,
                $className
            );

        if ($classSections) {
            $sections =
                $classSections;
        }

        $scopeType = 'class';
    }

    return [
        'class_name' => $className,
        'own_section' => $ownSection,
        'group_name' => $groupName,
        'sections' => $sections,
        'scope_type' => $scopeType,
    ];
}

if (!$is_admin) {
    try {
        $teacher_scope = loadTeacherMeritScope(
            $pdo_result,
            $pdo_att,
            $current_user_id,
            $current_username
        );
    } catch (Throwable $e) {
        error_log('Teacher merit scope: ' . $e->getMessage());
        $teacher_scope_error = $e->getMessage();
    }
}

/*
 * Merit List access policy:
 * 1. Admin সব Class/Section দেখতে পারবেন।
 * 2. Non-admin user-এর class_teachers assignment থাকতে হবে।
 * 3. শুধু subject_teachers assignment থাকলে access পাওয়া যাবে না।
 * 4. Class Teacher-এর Class/Section scope server নিজে নির্ধারণ করবে।
 */
if (!$is_admin && !$teacher_scope) {
    http_response_code(403);

    include __DIR__ . '/header_teacher.php';
    ?>
    <div class="container mt-5 mb-5">
        <div class="alert alert-danger text-center shadow">
            <h4 class="fw-bold mb-3">
                <i class="fas fa-user-lock"></i>
                Merit List Access Denied
            </h4>

            <p class="mb-3">
                এই system শুধু Admin এবং নিযুক্ত
                Class Teacher ব্যবহার করতে পারবেন।
            </p>

            <p class="small mb-3">
                Subject Teacher নিজের subject marks দিতে পারবেন,
                কিন্তু Class Merit List দেখতে পারবেন না।
            </p>

            <a
                href="teacher_dashboard.php"
                class="btn btn-dark"
            >
                Dashboard-এ ফিরে যান
            </a>
        </div>
    </div>
    <?php
    include __DIR__ . '/footer_teacher.php';
    exit;
}

if ($is_admin) {
    include __DIR__ . '/header.php';
} else {
    include __DIR__ . '/header_teacher.php';
}

// =======================================================================
// রেজাল্ট প্রসেসিং ফাংশন
// Marksheet-এর calculation rule-এর সাথে synchronized.
// =======================================================================

function meritResultGradePoint($mark, $fullMark): float
{
    $mark = (float) $mark;
    $fullMark = (float) $fullMark;

    if ($fullMark <= 0) {
        return 0.00;
    }

    $percent = ($mark / $fullMark) * 100;

    if ($percent >= 80) return 5.00;
    if ($percent >= 70) return 4.00;
    if ($percent >= 60) return 3.50;
    if ($percent >= 50) return 3.00;
    if ($percent >= 40) return 2.00;
    if ($percent >= 33) return 1.00;

    return 0.00;
}

function meritResultLetterGrade(
    $mark,
    $fullMark
): string {
    $gp = meritResultGradePoint(
        $mark,
        $fullMark
    );

    if ($gp >= 5.00) return 'A+';
    if ($gp >= 4.00) return 'A';
    if ($gp >= 3.50) return 'A-';
    if ($gp >= 3.00) return 'B';
    if ($gp >= 2.00) return 'C';
    if ($gp >= 1.00) return 'D';

    return 'F';
}

function meritResultFinalGrade(
    bool $isFail,
    float $gpa
): string {
    if ($isFail) {
        return 'F';
    }

    if ($gpa >= 5.00) return 'A+';
    if ($gpa >= 4.00) return 'A';
    if ($gpa >= 3.50) return 'A-';
    if ($gpa >= 3.00) return 'B';
    if ($gpa >= 2.00) return 'C';
    if ($gpa >= 1.00) return 'D';

    return 'F';
}

function meritResultCalculationMark($value): float
{
    return ((float) $value === -1.0)
        ? 0.0
        : (float) $value;
}

function meritResultHasAbsent($row): bool
{
    if (!is_array($row)) {
        return false;
    }

    foreach (
        [
            'written_mark',
            'mcq_mark',
            'practical_mark',
        ]
        as $field
    ) {
        if (
            isset($row[$field]) &&
            (float) $row[$field] === -1.0
        ) {
            return true;
        }
    }

    return false;
}

function meritResultSubjectName($name): string
{
    $name = strtolower(
        trim((string) $name)
    );

    $name = str_replace(
        ['&', '_'],
        [' and ', ' '],
        $name
    );

    return (string) preg_replace(
        '/\s+/',
        ' ',
        $name
    );
}

function meritResultContainsAny(
    $subjectName,
    array $keywords
): bool {
    $subjectName =
        meritResultSubjectName(
            $subjectName
        );

    foreach ($keywords as $keyword) {
        if (
            strpos(
                $subjectName,
                strtolower($keyword)
            ) !== false
        ) {
            return true;
        }
    }

    return false;
}

function meritResultPairInfo($subjectName): ?array
{
    $clean = strtolower(
        preg_replace(
            '/[^a-zA-Z0-9]/',
            '',
            (string)$subjectName
        )
    );

    $group = null;

    if (strpos($clean, 'bangla') === 0) {
        $group = 'bangla';
    } elseif (strpos($clean, 'english') === 0) {
        $group = 'english';
    }

    if ($group === null) {
        return null;
    }

    $partText = str_replace(
        [$group, 'paper', 'subject'],
        '',
        $clean
    );

    if (preg_match('/(2nd|second|ii|2)$/', $partText)) {
        return ['group' => $group, 'part' => 2];
    }

    if (preg_match('/(1st|first|i|1)$/', $partText)) {
        return ['group' => $group, 'part' => 1];
    }

    return null;
}

function meritResultCombinedGroupLabel(string $group): string
{
    if ($group === 'bangla') return 'Bangla';
    if ($group === 'english') return 'English';

    return ucfirst($group);
}

function meritResultNormalizeCombinedFailList(array $failSubjects): array
{
    $cleaned = [];
    $banglaFailed = false;
    $englishFailed = false;

    foreach ($failSubjects as $subjectName) {
        $pairInfo = meritResultPairInfo($subjectName);

        if ($pairInfo) {
            if ($pairInfo['group'] === 'bangla') {
                $banglaFailed = true;
                continue;
            }

            if ($pairInfo['group'] === 'english') {
                $englishFailed = true;
                continue;
            }
        }

        $normalized = strtolower(trim((string)$subjectName));

        if ($normalized === 'bangla') {
            $banglaFailed = true;
            continue;
        }

        if ($normalized === 'english') {
            $englishFailed = true;
            continue;
        }

        if (trim((string)$subjectName) !== '') {
            $cleaned[] = (string)$subjectName;
        }
    }

    if ($banglaFailed) $cleaned[] = 'Bangla';
    if ($englishFailed) $cleaned[] = 'English';

    return array_values(array_unique($cleaned));
}


function meritResultIsJuniorExtra(
    $subjectName
): bool {
    $name =
        meritResultSubjectName(
            $subjectName
        );

    return (
        strpos(
            $name,
            'physical education'
        ) !== false
        ||
        strpos(
            $name,
            'agriculture'
        ) !== false
        ||
        strpos(
            $name,
            'agri studies'
        ) !== false
        ||
        $name === 'agri'
    );
}

function meritResultIsSeniorExtra(
    $subjectName
): bool {
    $name =
        meritResultSubjectName(
            $subjectName
        );

    return (
        strpos(
            $name,
            'physical education'
        ) !== false
        ||
        strpos(
            $name,
            'career education'
        ) !== false
    );
}

function meritResultOptionalKey(
    $subjectName
): string {
    $name = strtolower(
        trim((string) $subjectName)
    );

    $compact = preg_replace(
        '/[^a-z0-9]/',
        '',
        $name
    );

    if (
        strpos(
            $compact,
            'biology'
        ) !== false
    ) {
        return 'biology';
    }

    if (
        strpos(
            $compact,
            'highermath'
        ) !== false
        ||
        strpos(
            $compact,
            'highermathematics'
        ) !== false
    ) {
        return 'highermath';
    }

    if (
        strpos(
            $compact,
            'agriculture'
        ) !== false
        ||
        strpos(
            $compact,
            'agristudies'
        ) !== false
        ||
        $compact === 'agri'
    ) {
        return 'agriculture';
    }

    return '';
}

function meritResultSeniorGroupFromSection(
    $sectionName
): string {
    $key = strtoupper(
        preg_replace(
            '/[^A-Z0-9]/i',
            '',
            trim((string) $sectionName)
        )
    );

    if (
        in_array(
            $key,
            ['SCA1', 'SCA2'],
            true
        )
    ) {
        return 'Science';
    }

    if (
        in_array(
            $key,
            ['BSA', 'BSB', 'BSC'],
            true
        )
    ) {
        return 'Commerce';
    }

    if (
        strpos($key, 'HUM') === 0
        ||
        strpos($key, 'ART') === 0
        ||
        strpos($key, 'HUMAN') === 0
    ) {
        return 'Arts';
    }

    return 'Common';
}

function meritResultSeniorSubjectAllowed(
    $subjectName,
    $studentGroup
): bool {
    $normalized =
        meritResultSubjectName(
            $subjectName
        );

    // Common subjects.
    if (
        meritResultContainsAny(
            $normalized,
            [
                'bangla-i',
                'bangla-ii',
                'bangla-1',
                'bangla-2',
                'bangla 1',
                'bangla 2',
                'bangla-1st',
                'bangla-2nd',

                'english-i',
                'english-ii',
                'english-1',
                'english-2',
                'english 1',
                'english 2',
                'english-1st',
                'english-2nd',

                'ict',
                'information and communication technology',

                'religion',
                'islam',
                'hindu',
                'buddhist',
                'christian',

                'physical education',
                'career education',
            ]
        )
    ) {
        return true;
    }

    if (
        in_array(
            $normalized,
            [
                'math',
                'mathematic',
                'mathematics',
            ],
            true
        )
    ) {
        return true;
    }

    if ($studentGroup === 'Science') {
        return meritResultContainsAny(
            $normalized,
            [
                'bgs',
                'bangladesh and global',
                'higher math',
                'higher mathematics',
                'biology',
                'chemistry',
                'physics',
            ]
        );
    }

    if ($studentGroup === 'Commerce') {
        return meritResultContainsAny(
            $normalized,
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
                'agri',
            ]
        );
    }

    if ($studentGroup === 'Arts') {
        return meritResultContainsAny(
            $normalized,
            [
                'science',
                'general science',
                'history',
                'civics',
                'geography',
                'agri studies',
                'agriculture',
                'agri',
            ]
        );
    }

    return false;
}

function meritResultCheckSubjectPass(
    $wr,
    $wrPass,
    $mcq,
    $mcqPass,
    $prac,
    $pracPass,
    $isCombined
): bool {
    $wr = (float) $wr;
    $mcq = (float) $mcq;
    $prac = (float) $prac;

    $wrPass = (float) $wrPass;
    $mcqPass = (float) $mcqPass;
    $pracPass = (float) $pracPass;

    if ((int) $isCombined === 1) {
        return (
            ($wr + $mcq + $prac)
            >=
            ($wrPass + $mcqPass + $pracPass)
        );
    }

    if (
        $wrPass > 0 &&
        $wr < $wrPass
    ) {
        return false;
    }

    if (
        $mcqPass > 0 &&
        $mcq < $mcqPass
    ) {
        return false;
    }

    if (
        $pracPass > 0 &&
        $prac < $pracPass
    ) {
        return false;
    }

    return true;
}

function meritResultLoadMark(
    PDO $pdoResult,
    int $studentId,
    int $subjectId,
    int $examId
) {
    if ($examId < 1) {
        return null;
    }

    $stmt = $pdoResult->prepare(
        "SELECT *
         FROM marks
         WHERE student_id = ?
           AND subject_id = ?
           AND exam_id = ?
         ORDER BY id DESC
         LIMIT 1"
    );

    $stmt->execute([
        $studentId,
        $subjectId,
        $examId,
    ]);

    $row = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    return $row ?: null;
}

function meritResultMarkHasActualValue(
    $row
): bool {
    if (!is_array($row)) {
        return false;
    }

    foreach (
        [
            'written_mark',
            'mcq_mark',
            'practical_mark',
            'total_mark',
        ]
        as $field
    ) {
        if (
            array_key_exists(
                $field,
                $row
            )
            &&
            (float) $row[$field] != 0.0
        ) {
            return true;
        }
    }

    return false;
}

function meritResultLoadSeniorMark(
    PDO $pdoResult,
    int $studentId,
    int $examId,
    array $subject,
    bool $isOptionalCandidate
) {
    $exact = meritResultLoadMark(
        $pdoResult,
        $studentId,
        (int) $subject['id'],
        $examId
    );

    if (
        !$isOptionalCandidate
        ||
        meritResultMarkHasActualValue(
            $exact
        )
    ) {
        return $exact;
    }

    $wantedKey =
        meritResultOptionalKey(
            $subject['subject_name']
            ?? ''
        );

    if ($wantedKey === '') {
        return $exact;
    }

    $stmt = $pdoResult->prepare(
        "SELECT
            m.*,
            s.subject_name AS source_subject_name
         FROM marks m
         INNER JOIN subjects s
            ON s.id = m.subject_id
         WHERE m.student_id = ?
           AND m.exam_id = ?
         ORDER BY m.id DESC"
    );

    $stmt->execute([
        $studentId,
        $examId,
    ]);

    foreach (
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        )
        as $candidate
    ) {
        if (
            meritResultOptionalKey(
                $candidate[
                    'source_subject_name'
                ]
                ?? ''
            ) !== $wantedKey
        ) {
            continue;
        }

        if (
            !meritResultMarkHasActualValue(
                $candidate
            )
        ) {
            continue;
        }

        return $candidate;
    }

    return $exact;
}

function meritResultComponentValue(
    $row,
    string $field
): float {
    if (
        !is_array($row)
        ||
        !isset($row[$field])
        ||
        $row[$field] === ''
    ) {
        return 0.0;
    }

    return (float) $row[$field];
}

/*
|--------------------------------------------------------------------------
| FINAL MERIT CALCULATION
|--------------------------------------------------------------------------
| Class 6-8 এবং Class 9-10 marksheet-এর একই নিয়ম follow করবে।
|--------------------------------------------------------------------------
*/
function processStudentResult(
    array $student,
    int $examId,
    $prevExamId,
    string $resultType,
    PDO $pdoResult
) {
    $studentId =
        (int) ($student['id'] ?? 0);

    $className =
        trim(
            (string) (
                $student['class']
                ?? ''
            )
        );

    $classNumber =
        meritClassNumber(
            $className
        );

    if (
        $studentId < 1
        ||
        !in_array(
            $classNumber,
            [6, 7, 8, 9, 10],
            true
        )
    ) {
        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Load current class subjects
    |--------------------------------------------------------------------------
    */
    $subjectStmt =
        $pdoResult->prepare(
            "SELECT *
             FROM subjects
             WHERE
                (
                    TRIM(CAST(class_name AS CHAR)) = ?
                    OR
                    CAST(class_name AS UNSIGNED) = ?
                )
             ORDER BY id ASC"
        );

    $subjectStmt->execute([
        (string) $classNumber,
        $classNumber,
    ]);

    $subjects =
        $subjectStmt->fetchAll(
            PDO::FETCH_ASSOC
        );

    if (!$subjects) {
        return null;
    }

    // ==============================================================
    // CLASS 6-8: exact junior marksheet rule
    // ==============================================================
    if (
        in_array(
            $classNumber,
            [6, 7, 8],
            true
        )
    ) {
        $processed = [];

        $totalMarks = 0.0;
        $totalGp = 0.0;
        $isFail = false;

        $failSubjects = [];

        foreach ($subjects as $subject) {
            $subjectId =
                (int) $subject['id'];

            if (
                in_array(
                    $subjectId,
                    $processed,
                    true
                )
            ) {
                continue;
            }

            $current =
                meritResultLoadMark(
                    $pdoResult,
                    $studentId,
                    $subjectId,
                    $examId
                );

            $previous = null;

            if (
                $resultType === 'grand_final'
                &&
                !empty($prevExamId)
            ) {
                $previous =
                    meritResultLoadMark(
                        $pdoResult,
                        $studentId,
                        $subjectId,
                        (int) $prevExamId
                    );
            }

            $currentWr =
                meritResultCalculationMark(
                    meritResultComponentValue(
                        $current,
                        'written_mark'
                    )
                );

            $currentMcq =
                meritResultCalculationMark(
                    meritResultComponentValue(
                        $current,
                        'mcq_mark'
                    )
                );

            $currentPrac =
                meritResultCalculationMark(
                    meritResultComponentValue(
                        $current,
                        'practical_mark'
                    )
                );

            if (
                $resultType === 'grand_final'
            ) {
                if (
                    $current &&
                    $previous
                ) {
                    $wr = (
                        $currentWr
                        +
                        meritResultCalculationMark(
                            meritResultComponentValue(
                                $previous,
                                'written_mark'
                            )
                        )
                    ) / 2;

                    $mcq = (
                        $currentMcq
                        +
                        meritResultCalculationMark(
                            meritResultComponentValue(
                                $previous,
                                'mcq_mark'
                            )
                        )
                    ) / 2;

                    $prac = (
                        $currentPrac
                        +
                        meritResultCalculationMark(
                            meritResultComponentValue(
                                $previous,
                                'practical_mark'
                            )
                        )
                    ) / 2;
                } else {
                    $wr = $currentWr;
                    $mcq = $currentMcq;
                    $prac = $currentPrac;
                }

                $subjectTotal =
                    round(
                        $wr + $mcq + $prac
                    );
            } else {
                $wr = $currentWr;
                $mcq = $currentMcq;
                $prac = $currentPrac;

                $subjectTotal =
                    $wr + $mcq + $prac;
            }

            /*
             * Bangla / English pair.
             */
            $pairInfo =
                meritResultPairInfo(
                    $subject[
                        'subject_name'
                    ]
                );

            $partner = null;
            $partnerSubject = null;

            if (
                $pairInfo
                &&
                (int) $pairInfo['part'] === 1
            ) {
                foreach (
                    $subjects
                    as $subject2
                ) {
                    if (
                        (int) $subject2['id']
                        === $subjectId
                    ) {
                        continue;
                    }

                    $pairInfo2 =
                        meritResultPairInfo(
                            $subject2[
                                'subject_name'
                            ]
                        );

                    if (
                        !$pairInfo2
                        ||
                        $pairInfo2['group']
                            !==
                            $pairInfo['group']
                        ||
                        (int) $pairInfo2['part']
                            !== 2
                    ) {
                        continue;
                    }

                    $partnerSubject =
                        $subject2;

                    $partnerCurrent =
                        meritResultLoadMark(
                            $pdoResult,
                            $studentId,
                            (int) $subject2['id'],
                            $examId
                        );

                    $partnerPrevious = null;

                    if (
                        $resultType
                            === 'grand_final'
                        &&
                        !empty($prevExamId)
                    ) {
                        $partnerPrevious =
                            meritResultLoadMark(
                                $pdoResult,
                                $studentId,
                                (int) $subject2['id'],
                                (int) $prevExamId
                            );
                    }

                    $partnerCurrentWr =
                        meritResultCalculationMark(
                            meritResultComponentValue(
                                $partnerCurrent,
                                'written_mark'
                            )
                        );

                    $partnerCurrentMcq =
                        meritResultCalculationMark(
                            meritResultComponentValue(
                                $partnerCurrent,
                                'mcq_mark'
                            )
                        );

                    $partnerCurrentPrac =
                        meritResultCalculationMark(
                            meritResultComponentValue(
                                $partnerCurrent,
                                'practical_mark'
                            )
                        );

                    if (
                        $resultType
                            === 'grand_final'
                    ) {
                        if (
                            $partnerCurrent
                            &&
                            $partnerPrevious
                        ) {
                            $partnerWr = (
                                $partnerCurrentWr
                                +
                                meritResultCalculationMark(
                                    meritResultComponentValue(
                                        $partnerPrevious,
                                        'written_mark'
                                    )
                                )
                            ) / 2;

                            $partnerMcq = (
                                $partnerCurrentMcq
                                +
                                meritResultCalculationMark(
                                    meritResultComponentValue(
                                        $partnerPrevious,
                                        'mcq_mark'
                                    )
                                )
                            ) / 2;

                            $partnerPrac = (
                                $partnerCurrentPrac
                                +
                                meritResultCalculationMark(
                                    meritResultComponentValue(
                                        $partnerPrevious,
                                        'practical_mark'
                                    )
                                )
                            ) / 2;
                        } else {
                            $partnerWr =
                                $partnerCurrentWr;

                            $partnerMcq =
                                $partnerCurrentMcq;

                            $partnerPrac =
                                $partnerCurrentPrac;
                        }

                        $partnerTotal =
                            round(
                                $partnerWr
                                +
                                $partnerMcq
                                +
                                $partnerPrac
                            );
                    } else {
                        $partnerWr =
                            $partnerCurrentWr;

                        $partnerMcq =
                            $partnerCurrentMcq;

                        $partnerPrac =
                            $partnerCurrentPrac;

                        $partnerTotal =
                            $partnerWr
                            +
                            $partnerMcq
                            +
                            $partnerPrac;
                    }

                    $partner = [
                        'current' =>
                            $partnerCurrent,
                        'previous' =>
                            $partnerPrevious,
                        'total' =>
                            $partnerTotal,
                    ];

                    $processed[] =
                        (int) $subject2['id'];

                    break;
                }
            }

            $processed[] = $subjectId;

            if (
                $partner &&
                $partnerSubject
            ) {
                $combinedTotal =
                    $subjectTotal
                    +
                    (float) $partner['total'];

                $combinedFull =
                    (float) $subject['full_mark']
                    +
                    (float) $partnerSubject['full_mark'];

                $hasAbsent =
                    meritResultHasAbsent(
                        $current
                    )
                    ||
                    meritResultHasAbsent(
                        $partner['current']
                    );

                if (
                    $resultType
                        === 'grand_final'
                ) {
                    $hasAbsent =
                        $hasAbsent
                        ||
                        meritResultHasAbsent(
                            $previous
                        )
                        ||
                        meritResultHasAbsent(
                            $partner['previous']
                        );
                }

                $gp = $hasAbsent
                    ? 0.00
                    : meritResultGradePoint(
                        $combinedTotal,
                        $combinedFull
                    );

                if (
                    $hasAbsent
                    ||
                    $gp == 0.00
                ) {
                    $isFail = true;

                    $failSubjects[] =
                    meritResultCombinedGroupLabel(
                        (string)$pairInfo['group']
                    );
                }

                $totalMarks +=
                    $combinedTotal;

                $totalGp +=
                    $gp;

                continue;
            }

            /*
             * Junior Extra Subject:
             * Physical Education / Agriculture
             * total, GPA, fail condition-এ যাবে না।
             */
            if (
                meritResultIsJuniorExtra(
                    $subject[
                        'subject_name'
                    ]
                )
            ) {
                continue;
            }

            $hasAbsent =
                meritResultHasAbsent(
                    $current
                );

            if (
                $resultType
                    === 'grand_final'
            ) {
                $hasAbsent =
                    $hasAbsent
                    ||
                    meritResultHasAbsent(
                        $previous
                    );
            }

            $gp = $hasAbsent
                ? 0.00
                : meritResultGradePoint(
                    $subjectTotal,
                    $subject['full_mark']
                );

            if (
                $hasAbsent
                ||
                $gp == 0.00
            ) {
                $isFail = true;

                $failSubjects[] =
                    (string) $subject[
                        'subject_name'
                    ];
            }

            $totalMarks +=
                $subjectTotal;

            $totalGp +=
                $gp;
        }

        // Marksheet exact fixed divisor.
        $gpa = $totalGp / 7;

        if ($gpa > 5.00) {
            $gpa = 5.00;
        }

        $grade =
            meritResultFinalGrade(
                $isFail,
                $gpa
            );

        $failSubjects =
            meritResultNormalizeCombinedFailList(
                array_values(
                    array_filter(
                        $failSubjects
                    )
                )
            );

        return [
            'total_mark' =>
                (int) round($totalMarks),
            'gpa' =>
                number_format(
                    $gpa,
                    2,
                    '.',
                    ''
                ),
            'grade' =>
                $grade,
            'final_lg' =>
                $grade,
            'is_fail' =>
                ($isFail || strtoupper((string)$grade) === 'F'),
            'fail_count' =>
                count($failSubjects),
            'fail_subjects' =>
                $failSubjects,
        ];
    }

    // ==============================================================
    // CLASS 9-10: exact senior marksheet rule
    // ==============================================================
    $studentGroup =
        meritResultSeniorGroupFromSection(
            $student['section']
            ?? ''
        );

    $subjects = array_values(
        array_filter(
            $subjects,
            static function (
                $subject
            ) use (
                $studentGroup
            ) {
                return
                    meritResultSeniorSubjectAllowed(
                        $subject[
                            'subject_name'
                        ],
                        $studentGroup
                    );
            }
        )
    );

    if (!$subjects) {
        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Resolve ONE effective optional subject.
    |--------------------------------------------------------------------------
    */
    $savedOptionalId =
        (int) (
            $student[
                'optional_subject_id'
            ]
            ?? 0
        );

    $effectiveOptionalId = 0;
    $savedOptionalName = '';

    if ($savedOptionalId > 0) {
        foreach (
            $subjects
            as $candidate
        ) {
            if (
                (int) $candidate['id']
                === $savedOptionalId
            ) {
                $effectiveOptionalId =
                    (int) $candidate['id'];

                $savedOptionalName =
                    (string) $candidate[
                        'subject_name'
                    ];

                break;
            }
        }

        if ($effectiveOptionalId === 0) {
            try {
                $stmt = $pdoResult->prepare(
                    "SELECT subject_name
                     FROM subjects
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->execute([
                    $savedOptionalId,
                ]);

                $savedOptionalName =
                    (string)
                    $stmt->fetchColumn();
            } catch (Throwable $e) {
                $savedOptionalName = '';
            }

            $wantedKey =
                meritResultOptionalKey(
                    $savedOptionalName
                );

            if ($wantedKey !== '') {
                foreach (
                    $subjects
                    as $candidate
                ) {
                    if (
                        meritResultOptionalKey(
                            $candidate[
                                'subject_name'
                            ]
                        ) === $wantedKey
                    ) {
                        $effectiveOptionalId =
                            (int) $candidate['id'];

                        break;
                    }
                }
            }
        }
    }

    $processed = [];

    $mainTotal = 0.0;
    $mainGp = 0.0;

    $optionalBonusMark = 0.0;
    $optionalBonusGp = 0.0;
    $optionalBonusApplied = false;

    $isFail = false;
    $failSubjects = [];

    foreach ($subjects as $subject) {
        $subjectId =
            (int) $subject['id'];

        if (
            in_array(
                $subjectId,
                $processed,
                true
            )
        ) {
            continue;
        }

        $isOptionalCandidate = (
            $effectiveOptionalId > 0
            &&
            $effectiveOptionalId
                === $subjectId
        );

        $mark =
            meritResultLoadSeniorMark(
                $pdoResult,
                $studentId,
                $examId,
                $subject,
                $isOptionalCandidate
            );

        $wr =
            meritResultComponentValue(
                $mark,
                'written_mark'
            );

        $mcq =
            meritResultComponentValue(
                $mark,
                'mcq_mark'
            );

        $prac =
            meritResultComponentValue(
                $mark,
                'practical_mark'
            );

        $total =
            meritResultCalculationMark(
                $wr
            )
            +
            meritResultCalculationMark(
                $mcq
            )
            +
            meritResultCalculationMark(
                $prac
            );

        $hasAbsent =
            meritResultHasAbsent(
                $mark
            );

        $pairInfo =
            meritResultPairInfo(
                $subject[
                    'subject_name'
                ]
            );

        $partner = null;
        $partnerSubject = null;

        if (
            $pairInfo
            &&
            (int) $pairInfo['part'] === 1
        ) {
            foreach (
                $subjects
                as $subject2
            ) {
                if (
                    (int) $subject2['id']
                    === $subjectId
                ) {
                    continue;
                }

                $pairInfo2 =
                    meritResultPairInfo(
                        $subject2[
                            'subject_name'
                        ]
                    );

                if (
                    !$pairInfo2
                    ||
                    $pairInfo2['group']
                        !==
                        $pairInfo['group']
                    ||
                    (int) $pairInfo2['part']
                        !== 2
                ) {
                    continue;
                }

                $partnerSubject =
                    $subject2;

                $partnerMark =
                    meritResultLoadMark(
                        $pdoResult,
                        $studentId,
                        (int) $subject2['id'],
                        $examId
                    );

                $partnerWr =
                    meritResultComponentValue(
                        $partnerMark,
                        'written_mark'
                    );

                $partnerMcq =
                    meritResultComponentValue(
                        $partnerMark,
                        'mcq_mark'
                    );

                $partnerPrac =
                    meritResultComponentValue(
                        $partnerMark,
                        'practical_mark'
                    );

                $partnerTotal =
                    meritResultCalculationMark(
                        $partnerWr
                    )
                    +
                    meritResultCalculationMark(
                        $partnerMcq
                    )
                    +
                    meritResultCalculationMark(
                        $partnerPrac
                    );

                $partner = [
                    'mark' =>
                        $partnerMark,
                    'wr' =>
                        $partnerWr,
                    'mcq' =>
                        $partnerMcq,
                    'prac' =>
                        $partnerPrac,
                    'total' =>
                        $partnerTotal,
                ];

                $processed[] =
                    (int) $subject2['id'];

                break;
            }
        }

        $processed[] =
            $subjectId;

        if (
            $partner &&
            $partnerSubject
        ) {
            $combinedTotal =
                $total
                +
                (float) $partner['total'];

            $combinedFull =
                (float) $subject['full_mark']
                +
                (float) $partnerSubject['full_mark'];

            $isSubjectFail =
                $hasAbsent
                ||
                meritResultHasAbsent(
                    $partner['mark']
                );

            $totalWr =
                meritResultCalculationMark(
                    $wr
                )
                +
                meritResultCalculationMark(
                    $partner['wr']
                );

            $totalMcq =
                meritResultCalculationMark(
                    $mcq
                )
                +
                meritResultCalculationMark(
                    $partner['mcq']
                );

            if (
                $pairInfo['group']
                === 'bangla'
            ) {
                if (
                    $totalMcq < 20
                    ||
                    $totalWr < 46
                ) {
                    $isSubjectFail = true;
                }
            } elseif (
                $pairInfo['group']
                === 'english'
            ) {
                if (
                    $combinedTotal < 66
                ) {
                    $isSubjectFail = true;
                }
            }

            $gp = $isSubjectFail
                ? 0.00
                : meritResultGradePoint(
                    $combinedTotal,
                    $combinedFull
                );

            if (
                $isSubjectFail
                ||
                $gp == 0.00
            ) {
                $isFail = true;

                $failSubjects[] =
                    meritResultCombinedGroupLabel(
                        (string)$pairInfo['group']
                    );
            }

            $mainTotal +=
                $combinedTotal;

            $mainGp +=
                $gp;

            continue;
        }

        $subjectName =
            (string) $subject[
                'subject_name'
            ];

        $isExtra =
            meritResultIsSeniorExtra(
                $subjectName
            );

        $isOptional = (
            !$isExtra
            &&
            $isOptionalCandidate
        );

        $isSubjectFail =
            $hasAbsent
            ||
            !meritResultCheckSubjectPass(
                meritResultCalculationMark(
                    $wr
                ),
                $subject[
                    'wr_pass'
                ]
                ?? 0,
                meritResultCalculationMark(
                    $mcq
                ),
                $subject[
                    'mcq_pass'
                ]
                ?? 0,
                meritResultCalculationMark(
                    $prac
                ),
                $subject[
                    'prac_pass'
                ]
                ?? 0,
                $subject[
                    'is_combined_pass'
                ]
                ?? 0
            );

        $gp = $isSubjectFail
            ? 0.00
            : meritResultGradePoint(
                $total,
                $subject[
                    'full_mark'
                ]
            );

        /*
         * Marksheet behaviour:
         * Optional subject-এ Absent থাকলে overall fail.
         * Component fail (কিন্তু absent নয়) হলে bonus 0,
         * কিন্তু optional fail main result fail করবে না।
         */
        if ($hasAbsent) {
            $isFail = true;

            if (!$isExtra) {
                $failSubjects[] =
                    $subjectName;
            }
        }

        if ($isExtra) {
            // Physical/Career:
            // final total/GPA/fail-এ গণনা হবে না।
            continue;
        }

        if ($isOptional) {
            if (!$optionalBonusApplied) {
                if (!$isSubjectFail) {
                    $optionalBonusMark =
                        max(
                            0,
                            $total - 40
                        );

                    $optionalBonusGp =
                        max(
                            0,
                            $gp - 2.00
                        );
                } else {
                    $optionalBonusMark =
                        0.00;

                    $optionalBonusGp =
                        0.00;
                }

                $optionalBonusApplied =
                    true;
            }

            continue;
        }

        if (
            $isSubjectFail
            ||
            $gp == 0.00
        ) {
            $isFail = true;

            $failSubjects[] =
                $subjectName;
        }

        $mainTotal +=
            $total;

        $mainGp +=
            $gp;
    }

    $finalTotal =
        $mainTotal
        +
        $optionalBonusMark;

    $totalGp =
        $mainGp
        +
        $optionalBonusGp;

    // Marksheet fixed divisor for Class 9-10.
    $gpa =
        $totalGp / 9;

    if ($gpa > 5.00) {
        $gpa = 5.00;
    }

    $grade =
        meritResultFinalGrade(
            $isFail,
            $gpa
        );

    $failSubjects =
            meritResultNormalizeCombinedFailList(
                array_values(
                    array_filter(
                        $failSubjects
                    )
                )
            );

    return [
        'total_mark' =>
            (int) round($finalTotal),
        'gpa' =>
            number_format(
                $gpa,
                2,
                '.',
                ''
            ),
        'grade' =>
            $grade,
        'final_lg' =>
            $grade,
        'is_fail' =>
            ($isFail || strtoupper((string)$grade) === 'F'),
        'fail_count' =>
            count($failSubjects),
        'fail_subjects' =>
            $failSubjects,
    ];
}

/*
|--------------------------------------------------------------------------
| FINAL MERIT STATUS / RANK HELPERS
|--------------------------------------------------------------------------
| Marksheet-এর final LG = F হলে Merit List-এ student অবশ্যই Fail।
| Official GPA merit rank displayed GPA (2 decimal) দিয়েই হবে।
| Same GPA = Same Rank; Total Mark official GPA rank-এ ব্যবহার হবে না।
|--------------------------------------------------------------------------
*/
function meritResultIsFailedResult(array $result): bool
{
    return (
        !empty($result['is_fail'])
        || strtoupper(trim((string)($result['final_lg'] ?? $result['grade'] ?? ''))) === 'F'
        || (int)($result['fail_count'] ?? 0) > 0
    );
}

function meritResultStableStudentCompare(array $a, array $b): int
{
    $sectionCompare = strcasecmp(
        trim((string)($a['section'] ?? '')),
        trim((string)($b['section'] ?? ''))
    );

    if ($sectionCompare !== 0) {
        return $sectionCompare;
    }

    $rollA = trim((string)($a['roll_number'] ?? ''));
    $rollB = trim((string)($b['roll_number'] ?? ''));
    $rollNumberCompare = ((int)$rollA) <=> ((int)$rollB);

    if ($rollNumberCompare !== 0) {
        return $rollNumberCompare;
    }

    $rollTextCompare = strnatcasecmp($rollA, $rollB);
    if ($rollTextCompare !== 0) {
        return $rollTextCompare;
    }

    return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
}

?>

<div class="container-fluid mt-4">
    <h3 class="text-center text-primary mb-4"><i class="fas fa-list-ol"></i> মেধা তালিকা ও ফলাফল বিশ্লেষণ</h3>

    <style>
        /* সাধারণ ট্যাবের স্টাইল (কালো লেখা) */
        .nav-tabs .nav-link {
            color: #333 !important; /* গাঢ় কালো */
            background-color: #f1f3f5; /* হালকা ধূসর ব্যাকগ্রাউন্ড */
            border: 1px solid #ddd;
            margin-right: 5px;
            font-weight: 600;
        }

        /* অ্যাক্টিভ ট্যাবের স্টাইল (নীল ব্যাকগ্রাউন্ড, সাদা লেখা) */
        .nav-tabs .nav-link.active {
            background-color: #0d6efd !important; /* নীল */
            color: white !important; /* সাদা */
            border-color: #0d6efd;
        }

        /* হোভার করলে */
        .nav-tabs .nav-link:hover {
            background-color: #e9ecef;
            color: #000 !important;
        }
        
        .tab-content { padding: 20px 0; }
    </style>

    <?php if ($is_admin): ?>
    <div class="card shadow mb-4 no-print">
        <div class="card-body">
            <form method="POST" class="row g-3 align-items-end">
                
                <div class="col-md-2">
                    <label class="fw-bold text-primary">ফলাফলের ধরন</label>
                    <select name="result_type" class="form-control" onchange="toggleHalfYearly(this.value)">
                        <option value="single">Single Exam</option>
                        <option value="grand_final">Grand Final</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold">বর্তমান পরীক্ষা</label>
                    <select name="exam_id" class="form-control" required>
                        <option value="">Select Exam</option>
                        <?php
                        $exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                        foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']} ({$ex['session_year']})</option>";
                        ?>
                    </select>
                </div>

                <div class="col-md-2" id="halfYearlyDiv" style="display:none;">
                    <label class="fw-bold text-danger">পূর্বের পরীক্ষা</label>
                    <select name="prev_exam_id" id="prev_exam_id" class="form-control">
                        <option value="">Select Half Yearly</option>
                        <?php foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']}</option>"; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold">ক্লাস</label>
                    <select name="class" class="form-control" required>
                        <option value="">Select Class</option>
                        <?php
                        $cls = $pdo_att->query("SELECT DISTINCT class FROM students")->fetchAll();
                        foreach($cls as $c) echo "<option value='{$c['class']}'>{$c['class']}</option>";
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="fw-bold">সেকশন</label>
                    <select name="section" class="form-control" required>
                        <option value="">Select Section</option>
                        <?php
                        $sec = $pdo_att->query("SELECT DISTINCT section FROM students")->fetchAll();
                        foreach($sec as $s) echo "<option value='{$s['section']}'>{$s['section']}</option>";
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" name="show_list" class="btn btn-primary w-100 fw-bold">
                        <i class="fas fa-search"></i> তালিকা দেখুন
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php elseif ($teacher_scope_error !== ''): ?>
        <div class="alert alert-danger text-center fw-bold">
            <?= meritE($teacher_scope_error) ?>
        </div>
    <?php elseif ($teacher_scope): ?>
        <div class="alert alert-info text-center fw-bold no-print">
            Class: <?= meritE($teacher_scope['class_name']) ?>

            <?php if ($teacher_scope['scope_type'] === 'group'): ?>
                | Group: <?= meritE($teacher_scope['group_name']) ?>
                | Sections:
                <?= meritE(implode(', ', $teacher_scope['sections'])) ?>

            <?php elseif ($teacher_scope['scope_type'] === 'class'): ?>
                | Lead Section:
                <?= meritE($teacher_scope['own_section']) ?>
                | Sections:
                <?= meritE(implode(', ', $teacher_scope['sections'])) ?>

            <?php else: ?>
                | Section: <?= meritE($teacher_scope['own_section']) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php
    if(isset($_POST['show_list'])) {
        $exam_id = (int) ($_POST['exam_id'] ?? 0);
        $prev_exam_id = !empty($_POST['prev_exam_id'])
            ? (int) $_POST['prev_exam_id']
            : null;

        $result_type = (
            ($_POST['result_type'] ?? 'single') === 'grand_final'
        ) ? 'grand_final' : 'single';

        $students = [];
        $processed_data = [];
        $scope_text = '';

        if ($exam_id < 1) {
            echo "<div class='alert alert-danger text-center'>
                    সঠিক পরীক্ষা নির্বাচন করুন।
                  </div>";
        } elseif (!$is_admin && !$teacher_scope) {
            echo "<div class='alert alert-danger text-center'>
                    Class Teacher permission পাওয়া যায়নি।
                  </div>";
        } else {
            if ($is_admin) {
                $class = trim((string) ($_POST['class'] ?? ''));
                $sections = [
                    trim((string) ($_POST['section'] ?? ''))
                ];
                $scope_text =
                    'Section: ' . ($sections[0] ?? '');
            } else {
                $class = $teacher_scope['class_name'];
                $sections = $teacher_scope['sections'];

                if ($teacher_scope['scope_type'] === 'group') {
                    $scope_text =
                        'Group: ' .
                        $teacher_scope['group_name'] .
                        ' | Sections: ' .
                        implode(', ', $sections);

                } elseif (
                    $teacher_scope['scope_type'] === 'class'
                ) {
                    $scope_text =
                        'Lead Section: ' .
                        $teacher_scope['own_section'] .
                        ' | Sections: ' .
                        implode(', ', $sections);

                } else {
                    $scope_text =
                        'Section: ' .
                        $teacher_scope['own_section'];
                }
            }

            $sections = array_values(array_unique(array_filter(
                array_map('trim', $sections),
                static fn($value) => $value !== ''
            )));

            if ($class !== '' && $sections) {
                $sectionPlaceholders = implode(
                    ',',
                    array_fill(0, count($sections), '?')
                );

                $studentSql = "
                    SELECT *
                    FROM students
                    WHERE
                        TRIM(
                            CAST(class AS CHAR)
                        ) = TRIM(?)
                        AND
                        TRIM(
                            CAST(section AS CHAR)
                        ) IN ($sectionPlaceholders)
                    ORDER BY
                        section ASC,
                        CAST(
                            roll_number AS UNSIGNED
                        ) ASC,
                        roll_number ASC
                ";

                $stmt = $pdo_att->prepare($studentSql);
                $stmt->execute(array_merge([$class], $sections));
                $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

        $processed_data = [];

        foreach($students as $stu) {
            $res = processStudentResult(
                $stu,
                $exam_id,
                $prev_exam_id,
                $result_type,
                $pdo_result
            );
            if($res) {
                $stu['result'] = $res;
                $processed_data[] = $stu;
            }
        }

        if(!empty($processed_data)) {
            /*
             * OFFICIAL GPA MERIT SORTING
             * 1. Pass আগে, Fail পরে।
             * 2. Displayed GPA (2 decimal) বেশি হলে ভালো Rank।
             * 3. Same GPA = Same Rank (Dense Ranking)।
             * 4. Total Mark GPA Rank-এর tie-breaker নয়।
             * 5. Fail student-এর Rank = Fail।
             */
            $gpa_merit = $processed_data;
            usort($gpa_merit, function($a, $b) {
                $aFail = meritResultIsFailedResult($a['result']);
                $bFail = meritResultIsFailedResult($b['result']);

                if ($aFail !== $bFail) {
                    return $aFail ? 1 : -1;
                }

                if (!$aFail) {
                    $gpaA = round((float)$a['result']['gpa'], 2);
                    $gpaB = round((float)$b['result']['gpa'], 2);

                    if ($gpaA !== $gpaB) {
                        return ($gpaA < $gpaB) ? 1 : -1;
                    }
                }

                // Equal GPA / Fail rows-এর display order stable রাখতে only section+roll+ID.
                return meritResultStableStudentCompare($a, $b);
            });

            $denseRank = 0;
            $previousDisplayedGpa = null;

            foreach ($gpa_merit as &$rankedStudent) {
                if (meritResultIsFailedResult($rankedStudent['result'])) {
                    $rankedStudent['result']['gpa_rank'] = 'Fail';
                    continue;
                }

                $displayedGpa = number_format(
                    (float)$rankedStudent['result']['gpa'],
                    2,
                    '.',
                    ''
                );

                if (
                    $previousDisplayedGpa === null
                    || $displayedGpa !== $previousDisplayedGpa
                ) {
                    $denseRank++;
                    $previousDisplayedGpa = $displayedGpa;
                }

                $rankedStudent['result']['gpa_rank'] = $denseRank;
            }
            unset($rankedStudent);

            /*
             * Number tab আলাদা analysis view। Official Position নয়।
             * Fail student-কে numeric rank দেওয়া হবে না।
             */
            $mark_merit = $processed_data;
            usort($mark_merit, function($a, $b) {
                $aFail = meritResultIsFailedResult($a['result']);
                $bFail = meritResultIsFailedResult($b['result']);

                if ($aFail !== $bFail) {
                    return $aFail ? 1 : -1;
                }

                if (!$aFail) {
                    $totalA = (int)$a['result']['total_mark'];
                    $totalB = (int)$b['result']['total_mark'];

                    if ($totalA !== $totalB) {
                        return $totalB <=> $totalA;
                    }
                }

                return meritResultStableStudentCompare($a, $b);
            });

            $numberRank = 0;
            foreach ($mark_merit as &$numberStudent) {
                if (meritResultIsFailedResult($numberStudent['result'])) {
                    $numberStudent['result']['number_rank'] = 'Fail';
                    continue;
                }

                $numberRank++;
                $numberStudent['result']['number_rank'] = $numberRank;
            }
            unset($numberStudent);

            // Pass / Fail / Subject-wise Fail Analysis — final marksheet LG based.
            $fail_analysis = [];
            for($i=1; $i<=8; $i++) $fail_analysis[$i] = [];
            $pass_list = [];
            $fail_list_all = [];

            foreach($processed_data as $stu) {
                $isFinalFail = meritResultIsFailedResult($stu['result']);
                $fc = (int)($stu['result']['fail_count'] ?? 0);

                if(!$isFinalFail) {
                    $pass_list[] = $stu;
                } else {
                    $fail_list_all[] = $stu;

                    // Final LG F হলে Fail list-এ থাকবে।
                    // Subject list থাকলে fail-count অনুযায়ী analysis-এ দেখাবে।
                    if($fc >= 1 && $fc <= 8) {
                        $fail_analysis[$fc][] = $stu;
                    }
                }
            }
            ?>

            <div class="alert alert-info text-center fw-bold">
                <?php echo ($result_type == 'grand_final') ? 'চূড়ান্ত ফলাফল (Grand Final)' : 'সাধারণ ফলাফল (Single Exam)'; ?>
                - Class: <?= meritE($class) ?>
                | <?= meritE($scope_text) ?>
            </div>

            <ul class="nav nav-tabs no-print" id="myTab" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#gpaMerit">
                    <i class="fas fa-trophy text-warning"></i> মেধা তালিকা (GPA)</button>
                </li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#markMerit">
                    <i class="fas fa-chart-bar text-info"></i> মেধা তালিকা (Number)</button>
                </li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#passFail">
                    <i class="fas fa-check-circle text-success"></i> পাস/ফেল তালিকা</button>
                </li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#failAnalysis">
                    <i class="fas fa-exclamation-triangle text-danger"></i> বিষয়ভিত্তিক ফেল</button>
                </li>
            </ul>

            <div class="tab-content mt-3" id="myTabContent">
                
                <div class="tab-pane fade show active" id="gpaMerit">
                    <div class="card shadow">
                        <div class="card-header bg-success text-white"><h5>মেধা তালিকা (GPA ভিত্তিক)</h5></div>
                        <div class="card-body">
                            <table class="table table-bordered table-striped text-center">
                                <thead class="table-dark"><tr><th>Rank</th><th>ID</th><th>Section</th><th>Roll</th><th>Name</th><th>GPA</th><th>Total Mark</th><th>Grade</th></tr></thead>
                                <tbody>
                                    <?php foreach($gpa_merit as $s): ?>
                                    <tr class="<?php echo meritResultIsFailedResult($s['result']) ? 'table-danger' : ''; ?>">
                                        <td class="fw-bold"><?php echo meritE($s['result']['gpa_rank'] ?? 'Fail'); ?></td>
                                        <td><?php echo $s['id']; ?></td>
                                        <td><?= meritE($s['section']) ?></td>
                                        <td><?php echo $s['roll_number']; ?></td>
                                        <td class="text-start"><?php echo $s['name']; ?></td>
                                        <td class="fw-bold"><?php echo $s['result']['gpa']; ?></td>
                                        <td><?php echo $s['result']['total_mark']; ?></td>
                                        <td><?php echo $s['result']['grade']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="markMerit">
                    <div class="card shadow">
                        <div class="card-header bg-info text-white"><h5>মেধা তালিকা (মোট নম্বর ভিত্তিক)</h5></div>
                        <div class="card-body">
                            <table class="table table-bordered table-striped text-center">
                                <thead class="table-dark"><tr><th>Rank</th><th>ID</th><th>Section</th><th>Roll</th><th>Name</th><th>Total Mark</th><th>GPA</th></tr></thead>
                                <tbody>
                                    <?php foreach($mark_merit as $s): ?>
                                    <tr class="<?php echo meritResultIsFailedResult($s['result']) ? 'table-danger' : ''; ?>">
                                        <td class="fw-bold"><?php echo meritE($s['result']['number_rank'] ?? 'Fail'); ?></td>
                                        <td><?php echo $s['id']; ?></td>
                                        <td><?= meritE($s['section']) ?></td>
                                        <td><?php echo $s['roll_number']; ?></td>
                                        <td class="text-start"><?php echo $s['name']; ?></td>
                                        <td class="fw-bold fs-5"><?php echo $s['result']['total_mark']; ?></td>
                                        <td><?php echo $s['result']['gpa']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="passFail">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card shadow mb-3">
                                <div class="card-header bg-success text-white">কৃতকার্য (<?php echo count($pass_list); ?>)</div>
                                <div class="card-body p-0">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead><tr><th>Section</th><th>Roll</th><th>Name</th><th>GPA</th></tr></thead>
                                        <tbody>
                                            <?php foreach($pass_list as $s): ?>
                                                <tr><td><?= meritE($s['section']) ?></td><td><?php echo $s['roll_number']; ?></td><td><?php echo $s['name']; ?></td><td><?php echo $s['result']['gpa']; ?></td></tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card shadow mb-3">
                                <div class="card-header bg-danger text-white">অকৃতকার্য (<?php echo count($fail_list_all); ?>)</div>
                                <div class="card-body p-0">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead><tr><th>Section</th><th>Roll</th><th>Name</th><th>Fail Sub</th></tr></thead>
                                        <tbody>
                                            <?php foreach($fail_list_all as $s): ?>
                                                <tr><td><?= meritE($s['section']) ?></td><td><?php echo $s['roll_number']; ?></td><td><?php echo $s['name']; ?></td><td><span class="badge bg-danger"><?php echo max(1, (int)($s['result']['fail_count'] ?? 0)); ?></span></td></tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="failAnalysis">
                    <div class="accordion" id="accordionFail">
                        <?php for($i=1; $i<=8; $i++): 
                            $count = count($fail_analysis[$i]);
                            if($count > 0): ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed fw-bold text-danger" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?php echo $i; ?>">
                                    <?php echo convertBangla($i); ?> বিষয়ে অকৃতকার্য শিক্ষার্থী (<?php echo $count; ?> জন)
                                </button>
                            </h2>
                            <div id="collapse<?php echo $i; ?>" class="accordion-collapse collapse" data-bs-parent="#accordionFail">
                                <div class="accordion-body">
                                    <table class="table table-bordered text-center">
                                        <thead class="table-light"><tr><th>ID</th><th>Section</th><th>Roll</th><th>Name</th><th>Failed Subjects</th></tr></thead>
                                        <tbody>
                                            <?php foreach($fail_analysis[$i] as $s): ?>
                                                <tr>
                                                    <td><?php echo $s['id']; ?></td>
                                                    <td><?= meritE($s['section']) ?></td>
                                                    <td><?php echo $s['roll_number']; ?></td>
                                                    <td class="text-start"><?php echo $s['name']; ?></td>
                                                    <td class="text-danger small text-start"><?php echo implode(', ', $s['result']['fail_subjects']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <?php endif; endfor; ?>
                    </div>
                </div>

            </div>
            
            <div class="text-center my-5 no-print">
                <button onclick="window.print()" class="btn btn-dark"><i class="fas fa-print"></i> Print All Lists</button>
            </div>

            <?php
        } else {
            echo "<div class='alert alert-warning text-center mt-4'>কোনো ফলাফল পাওয়া যায়নি!</div>";
        }
            }
    
    }

    function convertBangla($number){
        $eng = array('1','2','3','4','5','6','7','8');
        $ban = array('১','২','৩','৪','৫','৬','৭','৮');
        return str_replace($eng, $ban, $number);
    }
    ?>
</div>

<script>
    function toggleHalfYearly(val) {
        if(val === 'grand_final') {
            document.getElementById('halfYearlyDiv').style.display = 'block';
            document.getElementById('prev_exam_id').setAttribute('required', 'required');
        } else {
            document.getElementById('halfYearlyDiv').style.display = 'none';
            document.getElementById('prev_exam_id').removeAttribute('required');
        }
    }
</script>

<?php
if ($is_admin) {
    include __DIR__ . '/footer.php';
} else {
    include __DIR__ . '/footer_teacher.php';
}
?>