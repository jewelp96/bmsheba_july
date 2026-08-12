<?php
// File: result_system/result_overview.php
// Purpose: Class 6-10 result overview based on the SAME calculation rules
//          used by the marksheet-synced class merit list.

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

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$currentUsername = trim((string)($_SESSION['username'] ?? ''));
$currentUserType = strtolower(trim((string)(
    $_SESSION['user_type']
    ?? $_SESSION['role']
    ?? 'teacher'
)));

$isAdmin = in_array(
    $currentUserType,
    ['admin', 'administrator'],
    true
);

function overviewE($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function meritClassNumber(string $className): int
{
    return preg_match(
        '/\d+/',
        $className,
        $match
    ) ? (int)$match[0] : 0;
}

function overviewSectionKey($sectionName): string
{
    return strtoupper(
        (string)preg_replace(
            '/[^A-Z0-9]/i',
            '',
            trim((string)$sectionName)
        )
    );
}

function overviewSameClass(
    string $left,
    string $right
): bool {
    if (
        strcasecmp(
            trim($left),
            trim($right)
        ) === 0
    ) {
        return true;
    }

    $a = meritClassNumber($left);
    $b = meritClassNumber($right);

    return (
        $a > 0 &&
        $a === $b
    );
}

/*
|--------------------------------------------------------------------------
| CLASS TEACHER SCOPE
|--------------------------------------------------------------------------
| Admin = all Class 6-10.
| Class Teacher = only class/section rows assigned in class_teachers.
|--------------------------------------------------------------------------
*/
$teacherAssignments = [];

if (!$isAdmin) {
    try {
        $stmt = $pdo_result->prepare(
            "SELECT
                class_name,
                section_name,
                COALESCE(group_name, 'Common') AS group_name
             FROM class_teachers
             WHERE
                CAST(teacher_id AS CHAR) = ?
                OR CAST(teacher_id AS CHAR) = ?
             ORDER BY
                CAST(class_name AS UNSIGNED) ASC,
                section_name ASC"
        );

        $stmt->execute([
            (string)$currentUserId,
            $currentUsername,
        ]);

        $teacherAssignments =
            $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log(
            'Result overview teacher scope: '
            . $e->getMessage()
        );

        $teacherAssignments = [];
    }

    if (!$teacherAssignments) {
        http_response_code(403);

        include __DIR__ . '/header_teacher.php';
        ?>
        <div class="container mt-5">
            <div class="alert alert-danger text-center shadow">
                <h4 class="fw-bold">
                    Result Overview Access Denied
                </h4>
                <p class="mb-0">
                    এই page শুধু Admin এবং assigned Class Teacher ব্যবহার করতে পারবেন।
                </p>
            </div>
        </div>
        <?php
        include __DIR__ . '/footer_teacher.php';
        exit;
    }
}

if ($isAdmin) {
    include __DIR__ . '/header.php';
} else {
    include __DIR__ . '/header_teacher.php';
}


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
        'fail_count' =>
            count($failSubjects),
        'fail_subjects' =>
            $failSubjects,
    ];
}


/*
|--------------------------------------------------------------------------
| EXAM FILTER
|--------------------------------------------------------------------------
*/
$exams = [];

try {
    $exams = $pdo_result->query(
        "SELECT id, exam_name, session_year
         FROM exams
         ORDER BY session_year DESC, id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exams = [];
}

$examId = isset($_POST['exam_id'])
    ? (int)$_POST['exam_id']
    : (int)($exams[0]['id'] ?? 0);

$resultType = (
    ($_POST['result_type'] ?? 'single')
    === 'grand_final'
) ? 'grand_final' : 'single';

$prevExamId = !empty($_POST['prev_exam_id'])
    ? (int)$_POST['prev_exam_id']
    : null;

$selectedExam = null;

foreach ($exams as $examRow) {
    if ((int)$examRow['id'] === $examId) {
        $selectedExam = $examRow;
        break;
    }
}

/*
|--------------------------------------------------------------------------
| APPEARED STUDENT IDS
|--------------------------------------------------------------------------
| Any marks row in the selected result exam(s) = appeared.
| A subject component may still contain -1 (Absent); marksheet logic will
| decide Pass/Fail. This count only answers whether result data exists.
|--------------------------------------------------------------------------
*/
$appearedStudentIds = [];

if ($examId > 0) {
    try {
        if (
            $resultType === 'grand_final'
            &&
            !empty($prevExamId)
        ) {
            $stmt = $pdo_result->prepare(
                "SELECT DISTINCT student_id
                 FROM marks
                 WHERE exam_id IN (?, ?)"
            );

            $stmt->execute([
                $examId,
                (int)$prevExamId,
            ]);
        } else {
            $stmt = $pdo_result->prepare(
                "SELECT DISTINCT student_id
                 FROM marks
                 WHERE exam_id = ?"
            );

            $stmt->execute([
                $examId,
            ]);
        }

        foreach (
            $stmt->fetchAll(PDO::FETCH_COLUMN)
            as $studentId
        ) {
            $appearedStudentIds[
                (int)$studentId
            ] = true;
        }
    } catch (Throwable $e) {
        error_log(
            'Result overview appeared query: '
            . $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| LOAD STUDENTS - CLASS 6 TO 10
|--------------------------------------------------------------------------
*/
$allStudents = [];

try {
    $allStudents = $pdo_att->query(
        "SELECT
            id,
            name,
            class,
            section,
            roll_number,
            optional_subject_id
         FROM students
         WHERE
            class IS NOT NULL
            AND section IS NOT NULL
            AND TRIM(CAST(section AS CHAR)) <> ''
         ORDER BY
            section ASC,
            CAST(roll_number AS UNSIGNED) ASC,
            roll_number ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $allStudents = [];
}

$students = [];

foreach ($allStudents as $student) {
    $classNumber = meritClassNumber(
        (string)($student['class'] ?? '')
    );

    if (
        !in_array(
            $classNumber,
            [6, 7, 8, 9, 10],
            true
        )
    ) {
        continue;
    }

    if (!$isAdmin) {
        $allowed = false;

        foreach (
            $teacherAssignments
            as $assignment
        ) {
            if (
                !overviewSameClass(
                    (string)$student['class'],
                    (string)$assignment['class_name']
                )
            ) {
                continue;
            }

            if (
                overviewSectionKey(
                    $student['section']
                )
                !==
                overviewSectionKey(
                    $assignment['section_name']
                )
            ) {
                continue;
            }

            $allowed = true;
            break;
        }

        if (!$allowed) {
            continue;
        }
    }

    $students[] = $student;
}

/*
|--------------------------------------------------------------------------
| BUILD SECTION-WISE SUMMARY
|--------------------------------------------------------------------------
*/
$sectionSummary = [];

$overall = [
    'total' => 0,
    'appeared' => 0,
    'pass' => 0,
    'fail' => 0,
    'not_appeared' => 0,
];

foreach ($students as $student) {
    $classNumber = meritClassNumber(
        (string)$student['class']
    );

    $section = trim(
        (string)$student['section']
    );

    $sectionKey =
        $classNumber
        . '|'
        . overviewSectionKey($section);

    if (!isset($sectionSummary[$sectionKey])) {
        $group = 'Common';

        if (
            in_array(
                $classNumber,
                [9, 10],
                true
            )
        ) {
            $group =
                meritResultSeniorGroupFromSection(
                    $section
                );

            if ($group === 'Common') {
                try {
                    $groupStmt =
                        $pdo_result->prepare(
                            "SELECT group_name
                             FROM class_teachers
                             WHERE
                                (
                                    TRIM(CAST(class_name AS CHAR)) = ?
                                    OR CAST(class_name AS UNSIGNED) = ?
                                )
                               AND TRIM(section_name) = ?
                             ORDER BY id DESC
                             LIMIT 1"
                        );

                    $groupStmt->execute([
                        (string)$classNumber,
                        $classNumber,
                        $section,
                    ]);

                    $savedGroup =
                        trim(
                            (string)
                            $groupStmt->fetchColumn()
                        );

                    if ($savedGroup !== '') {
                        $group =
                            $savedGroup;
                    }
                } catch (Throwable $e) {
                }
            }
        }

        $sectionSummary[$sectionKey] = [
            'class_number' => $classNumber,
            'class_display' => (string)$student['class'],
            'section' => $section,
            'group' => $group,
            'total' => 0,
            'appeared' => 0,
            'pass' => 0,
            'fail' => 0,
            'not_appeared' => 0,
        ];
    }

    $sectionSummary[$sectionKey]['total']++;
    $overall['total']++;

    $studentId =
        (int)$student['id'];

    if (
        !isset(
            $appearedStudentIds[
                $studentId
            ]
        )
    ) {
        $sectionSummary[
            $sectionKey
        ]['not_appeared']++;

        $overall[
            'not_appeared'
        ]++;

        continue;
    }

    $sectionSummary[
        $sectionKey
    ]['appeared']++;

    $overall['appeared']++;

    $result =
        processStudentResult(
            $student,
            $examId,
            $prevExamId,
            $resultType,
            $pdo_result
        );

    if (
        $result
        &&
        (int)$result['fail_count'] === 0
        &&
        (string)$result['grade'] !== 'F'
    ) {
        $sectionSummary[
            $sectionKey
        ]['pass']++;

        $overall['pass']++;
    } else {
        $sectionSummary[
            $sectionKey
        ]['fail']++;

        $overall['fail']++;
    }
}

/*
|--------------------------------------------------------------------------
| SORT SECTION SUMMARY
|--------------------------------------------------------------------------
*/
$sectionSummary =
    array_values(
        $sectionSummary
    );

usort(
    $sectionSummary,
    static function (
        $a,
        $b
    ) {
        if (
            (int)$a['class_number']
            !==
            (int)$b['class_number']
        ) {
            return
                (int)$a['class_number']
                <=>
                (int)$b['class_number'];
        }

        return strnatcasecmp(
            (string)$a['section'],
            (string)$b['section']
        );
    }
);

/*
|--------------------------------------------------------------------------
| CLASS-WISE SUMMARY
|--------------------------------------------------------------------------
*/
$classSummary = [];

foreach ($sectionSummary as $row) {
    $classNumber =
        (int)$row['class_number'];

    if (!isset($classSummary[$classNumber])) {
        $classSummary[$classNumber] = [
            'class_number' => $classNumber,
            'sections' => 0,
            'total' => 0,
            'appeared' => 0,
            'pass' => 0,
            'fail' => 0,
            'not_appeared' => 0,
        ];
    }

    $classSummary[$classNumber]['sections']++;

    foreach (
        [
            'total',
            'appeared',
            'pass',
            'fail',
            'not_appeared',
        ]
        as $metric
    ) {
        $classSummary[
            $classNumber
        ][$metric] +=
            (int)$row[$metric];
    }
}

ksort($classSummary);

function overviewPercent(
    int $part,
    int $total
): string {
    if ($total <= 0) {
        return '0.00';
    }

    return number_format(
        ($part / $total) * 100,
        2
    );
}

$examTitle = $selectedExam
    ? trim(
        (string)$selectedExam['exam_name']
        . ' - '
        . (string)$selectedExam['session_year']
    )
    : 'No Exam Selected';

$scopeTitle = $isAdmin
    ? 'All Classes & Sections'
    : 'Assigned Class Teacher Scope';
?>

<style>
.result-overview-wrap {
    max-width: 1600px;
    margin: 0 auto;
}

.overview-title {
    font-weight: 900;
    letter-spacing: .2px;
}

.overview-card {
    border: 0;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,.08);
    height: 100%;
}

.overview-card .metric {
    font-size: 30px;
    font-weight: 900;
    line-height: 1;
}

.overview-card .label {
    font-size: 13px;
    font-weight: 800;
    text-transform: uppercase;
    margin-top: 8px;
}

.overview-table th {
    white-space: nowrap;
    vertical-align: middle;
    text-align: center;
    font-weight: 900;
}

.overview-table td {
    vertical-align: middle;
    text-align: center;
    font-weight: 700;
}

.overview-table .text-start {
    text-align: left !important;
}

.rate-badge {
    min-width: 76px;
    display: inline-block;
}

.summary-note {
    border-left: 5px solid #0d6efd;
}

@media print {
    .no-print,
    header,
    nav,
    footer {
        display: none !important;
    }

    body {
        background: #fff !important;
    }

    .result-overview-wrap {
        max-width: none;
    }

    .overview-card {
        box-shadow: none;
        border: 1px solid #aaa;
    }

    .overview-table th,
    .overview-table td {
        font-size: 10px;
        padding: 4px !important;
    }
}
</style>

<div class="container-fluid py-4 result-overview-wrap">

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="overview-title mb-1">
                <i class="fas fa-chart-pie text-primary"></i>
                Result Overview
            </h2>

            <div class="text-muted fw-bold">
                <?= overviewE($scopeTitle) ?>
                |
                Class 6-10
            </div>
        </div>

        <div class="no-print">
            <button
                type="button"
                class="btn btn-dark fw-bold"
                onclick="window.print()"
            >
                <i class="fas fa-print"></i>
                Print Overview
            </button>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4 no-print">
        <div class="card-body">
            <form method="POST" class="row g-3 align-items-end">

                <div class="col-md-4">
                    <label class="form-label fw-bold">
                        Result Type
                    </label>

                    <select
                        name="result_type"
                        id="overviewResultType"
                        class="form-select"
                        onchange="toggleOverviewPreviousExam()"
                    >
                        <option
                            value="single"
                            <?= $resultType === 'single'
                                ? 'selected'
                                : '' ?>
                        >
                            Single Exam
                        </option>

                        <option
                            value="grand_final"
                            <?= $resultType === 'grand_final'
                                ? 'selected'
                                : '' ?>
                        >
                            Grand Final
                        </option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-bold">
                        Current Exam
                    </label>

                    <select
                        name="exam_id"
                        class="form-select"
                        required
                    >
                        <?php foreach ($exams as $exam): ?>
                            <option
                                value="<?= (int)$exam['id'] ?>"
                                <?= (int)$exam['id'] === $examId
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= overviewE(
                                    $exam['exam_name']
                                    . ' - '
                                    . $exam['session_year']
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div
                    class="col-md-4"
                    id="overviewPreviousExamBox"
                    style="<?= $resultType === 'grand_final'
                        ? ''
                        : 'display:none;' ?>"
                >
                    <label class="form-label fw-bold">
                        Previous Exam
                    </label>

                    <select
                        name="prev_exam_id"
                        id="overviewPreviousExam"
                        class="form-select"
                    >
                        <option value="">
                            Select Previous Exam
                        </option>

                        <?php foreach ($exams as $exam): ?>
                            <option
                                value="<?= (int)$exam['id'] ?>"
                                <?= (int)$exam['id'] === (int)$prevExamId
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= overviewE(
                                    $exam['exam_name']
                                    . ' - '
                                    . $exam['session_year']
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12">
                    <button
                        type="submit"
                        class="btn btn-primary fw-bold px-5"
                    >
                        <i class="fas fa-search"></i>
                        Show Accurate Overview
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($examId < 1): ?>
        <div class="alert alert-warning text-center fw-bold">
            কোনো Exam পাওয়া যায়নি।
        </div>
    <?php else: ?>

        <div class="alert alert-info summary-note shadow-sm">
            <strong>Exam:</strong>
            <?= overviewE($examTitle) ?>

            |
            <strong>Rule:</strong>
            Pass/Fail, GPA, Optional Subject এবং Extra Subject
            calculation marksheet-synced result engine অনুযায়ী।
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card overview-card">
                    <div class="card-body text-center">
                        <div class="metric">
                            <?= (int)$overall['total'] ?>
                        </div>
                        <div class="label text-primary">
                            Total Student
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <div class="card overview-card">
                    <div class="card-body text-center">
                        <div class="metric">
                            <?= (int)$overall['appeared'] ?>
                        </div>
                        <div class="label text-info">
                            Appeared
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <div class="card overview-card">
                    <div class="card-body text-center">
                        <div class="metric">
                            <?= (int)$overall['pass'] ?>
                        </div>
                        <div class="label text-success">
                            Pass
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <div class="card overview-card">
                    <div class="card-body text-center">
                        <div class="metric">
                            <?= (int)$overall['fail'] ?>
                        </div>
                        <div class="label text-danger">
                            Fail
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <div class="card overview-card">
                    <div class="card-body text-center">
                        <div class="metric">
                            <?= (int)$overall['not_appeared'] ?>
                        </div>
                        <div class="label text-secondary">
                            Not Appeared
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <div class="card overview-card">
                    <div class="card-body text-center">
                        <div class="metric">
                            <?= overviewPercent(
                                (int)$overall['pass'],
                                (int)$overall['appeared']
                            ) ?>%
                        </div>
                        <div class="label text-success">
                            Pass Rate
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow border-0 mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0 fw-bold">
                    <i class="fas fa-school"></i>
                    Class Wise Summary
                </h5>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover mb-0 overview-table">
                    <thead class="table-light">
                        <tr>
                            <th>Class</th>
                            <th>Sections</th>
                            <th>Total Student</th>
                            <th>Appeared</th>
                            <th>Pass</th>
                            <th>Fail</th>
                            <th>Not Appeared</th>
                            <th>Pass %</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($classSummary as $row): ?>
                            <tr>
                                <td class="fw-bold">
                                    Class <?= (int)$row['class_number'] ?>
                                </td>

                                <td>
                                    <?= (int)$row['sections'] ?>
                                </td>

                                <td>
                                    <?= (int)$row['total'] ?>
                                </td>

                                <td class="text-info">
                                    <?= (int)$row['appeared'] ?>
                                </td>

                                <td class="text-success">
                                    <?= (int)$row['pass'] ?>
                                </td>

                                <td class="text-danger">
                                    <?= (int)$row['fail'] ?>
                                </td>

                                <td class="text-secondary">
                                    <?= (int)$row['not_appeared'] ?>
                                </td>

                                <td>
                                    <span class="badge bg-success rate-badge">
                                        <?= overviewPercent(
                                            (int)$row['pass'],
                                            (int)$row['appeared']
                                        ) ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                    <tfoot class="table-dark">
                        <tr>
                            <th>Grand Total</th>
                            <th><?= count($sectionSummary) ?></th>
                            <th><?= (int)$overall['total'] ?></th>
                            <th><?= (int)$overall['appeared'] ?></th>
                            <th><?= (int)$overall['pass'] ?></th>
                            <th><?= (int)$overall['fail'] ?></th>
                            <th><?= (int)$overall['not_appeared'] ?></th>
                            <th>
                                <?= overviewPercent(
                                    (int)$overall['pass'],
                                    (int)$overall['appeared']
                                ) ?>%
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0 fw-bold">
                    <i class="fas fa-list"></i>
                    Section Wise Accurate Result
                </h5>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover mb-0 overview-table">
                    <thead class="table-dark">
                        <tr>
                            <th>Class</th>
                            <th>Section</th>
                            <th>Group</th>
                            <th>Total Student</th>
                            <th>Appeared</th>
                            <th>Pass</th>
                            <th>Fail</th>
                            <th>Not Appeared</th>
                            <th>Pass %</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($sectionSummary as $row): ?>
                            <tr>
                                <td class="fw-bold">
                                    <?= (int)$row['class_number'] ?>
                                </td>

                                <td class="fw-bold">
                                    <?= overviewE($row['section']) ?>
                                </td>

                                <td>
                                    <?= overviewE($row['group']) ?>
                                </td>

                                <td>
                                    <?= (int)$row['total'] ?>
                                </td>

                                <td class="text-info">
                                    <?= (int)$row['appeared'] ?>
                                </td>

                                <td class="text-success fw-bold">
                                    <?= (int)$row['pass'] ?>
                                </td>

                                <td class="text-danger fw-bold">
                                    <?= (int)$row['fail'] ?>
                                </td>

                                <td class="text-secondary">
                                    <?= (int)$row['not_appeared'] ?>
                                </td>

                                <td>
                                    <?php
                                    $passRate =
                                        overviewPercent(
                                            (int)$row['pass'],
                                            (int)$row['appeared']
                                        );

                                    $rateClass =
                                        (float)$passRate >= 80
                                            ? 'bg-success'
                                            : (
                                                (float)$passRate >= 50
                                                    ? 'bg-warning text-dark'
                                                    : 'bg-danger'
                                            );
                                    ?>

                                    <span class="badge <?= $rateClass ?> rate-badge">
                                        <?= $passRate ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                    <tfoot class="table-dark">
                        <tr>
                            <th colspan="3">
                                Grand Total
                            </th>
                            <th><?= (int)$overall['total'] ?></th>
                            <th><?= (int)$overall['appeared'] ?></th>
                            <th><?= (int)$overall['pass'] ?></th>
                            <th><?= (int)$overall['fail'] ?></th>
                            <th><?= (int)$overall['not_appeared'] ?></th>
                            <th>
                                <?= overviewPercent(
                                    (int)$overall['pass'],
                                    (int)$overall['appeared']
                                ) ?>%
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    <?php endif; ?>
</div>

<script>
function toggleOverviewPreviousExam() {
    const type =
        document.getElementById(
            'overviewResultType'
        );

    const box =
        document.getElementById(
            'overviewPreviousExamBox'
        );

    const select =
        document.getElementById(
            'overviewPreviousExam'
        );

    if (!type || !box || !select) {
        return;
    }

    if (type.value === 'grand_final') {
        box.style.display = '';
        select.setAttribute(
            'required',
            'required'
        );
    } else {
        box.style.display = 'none';
        select.removeAttribute(
            'required'
        );
    }
}

toggleOverviewPreviousExam();
</script>

<?php
if ($isAdmin) {
    include __DIR__ . '/footer.php';
} else {
    include __DIR__ . '/footer_teacher.php';
}
?>