<?php
// ফাইল: Result_system/result_analysis.php
session_start();
ini_set('memory_limit', '512M'); 

include 'header.php'; 
include 'db_config.php'; 

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

$message = "";

/*
|--------------------------------------------------------------------------
| MARKSHEET-SYNCED RESULT ENGINE
|--------------------------------------------------------------------------
| Class 6-8  : Bangla/English combined, Junior extra excluded, GPA / 7
| Class 9-10 : Section group, optional subject, Physical/Career excluded,
|              optional bonus, GPA / 9
|--------------------------------------------------------------------------
*/
function meritClassNumber(string $className): int
{
    return preg_match('/\d+/', $className, $m) ? (int)$m[0] : 0;
}

function meritNormalizeSection(string $section): string
{
    return strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', trim($section)));
}

function meritNormalizeSubject(string $name): string
{
    $name = strtolower(trim($name));
    $name = str_replace(['&', '_'], [' and ', ' '], $name);
    $name = preg_replace('/\s+/', ' ', $name);
    return trim((string)$name);
}

function meritCompactSubject(string $name): string
{
    return strtolower((string)preg_replace('/[^a-zA-Z0-9]/', '', $name));
}

function meritSubjectContainsAny(string $subjectName, array $keywords): bool
{
    $name = meritNormalizeSubject($subjectName);
    foreach ($keywords as $keyword) {
        if (strpos($name, strtolower($keyword)) !== false) {
            return true;
        }
    }
    return false;
}

function meritNormalizeGroup(string $group): string
{
    $group = strtolower(trim($group));

    if (in_array($group, ['science', 'sci'], true)) {
        return 'Science';
    }

    if (in_array($group, ['commerce', 'business studies', 'business', 'b.s', 'bs', 'com'], true)) {
        return 'Commerce';
    }

    if (in_array($group, ['arts', 'humanities', 'humanity', 'hum'], true)) {
        return 'Arts';
    }

    return 'Common';
}

function meritGroupFromSection(string $section): string
{
    $key = meritNormalizeSection($section);

    if (
        strpos($key, 'SC') === 0
        || strpos($key, 'SCIENCE') !== false
    ) {
        return 'Science';
    }

    if (
        strpos($key, 'BS') === 0
        || strpos($key, 'COMMERCE') !== false
        || strpos($key, 'BUSINESS') !== false
    ) {
        return 'Commerce';
    }

    if (
        strpos($key, 'HUM') === 0
        || strpos($key, 'ART') === 0
        || strpos($key, 'HUMAN') === 0
    ) {
        return 'Arts';
    }

    return 'Common';
}

function meritIsGroupLeadSection(string $group, string $section): bool
{
    $group = meritNormalizeGroup($group);
    $key = meritNormalizeSection($section);

    if ($group === 'Science') {
        return in_array($key, ['SCA1', 'SCIENCEA1'], true);
    }

    if ($group === 'Commerce') {
        return in_array($key, ['BSA', 'COMMERCEA', 'BUSINESSSTUDIESA'], true);
    }

    if ($group === 'Arts') {
        return in_array($key, ['A', 'HUMA', 'ARTSA', 'HUMANITIESA', 'HUMANITYA'], true);
    }

    return false;
}

function meritSameClass(string $left, string $right): bool
{
    if (strcasecmp(trim($left), trim($right)) === 0) {
        return true;
    }

    $a = meritClassNumber($left);
    $b = meritClassNumber($right);

    return $a > 0 && $a === $b;
}

function meritGradePoint(float $mark, float $fullMark): float
{
    if ($fullMark <= 0) {
        return 0.00;
    }

    $pct = ($mark / $fullMark) * 100;

    if ($pct >= 80) return 5.00;
    if ($pct >= 70) return 4.00;
    if ($pct >= 60) return 3.50;
    if ($pct >= 50) return 3.00;
    if ($pct >= 40) return 2.00;
    if ($pct >= 33) return 1.00;
    return 0.00;
}

function meritFinalGrade(bool $isFail, float $gpa): string
{
    if ($isFail) return 'F';
    if ($gpa >= 5.00) return 'A+';
    if ($gpa >= 4.00) return 'A';
    if ($gpa >= 3.50) return 'A-';
    if ($gpa >= 3.00) return 'B';
    if ($gpa >= 2.00) return 'C';
    if ($gpa >= 1.00) return 'D';
    return 'F';
}

function meritCalculationMark($value): float
{
    if ($value === null || $value === '') {
        return 0.00;
    }

    $value = (float)$value;
    return $value === -1.0 ? 0.00 : $value;
}

function meritHasAbsent(?array $row): bool
{
    if (!$row) {
        return false;
    }

    foreach (['written_mark', 'mcq_mark', 'practical_mark'] as $key) {
        if (array_key_exists($key, $row) && (float)$row[$key] === -1.0) {
            return true;
        }
    }

    return false;
}

function meritPairedSubjectInfo(string $subjectName): ?array
{
    $clean = meritCompactSubject($subjectName);

    $group = null;
    if (strpos($clean, 'bangla') !== false) {
        $group = 'bangla';
    } elseif (strpos($clean, 'english') !== false) {
        $group = 'english';
    }

    if ($group === null) {
        return null;
    }

    $partText = str_replace([$group, 'paper', 'subject'], '', $clean);

    if (preg_match('/(2nd|second|ii|2)$/', $partText)) {
        return ['group' => $group, 'part' => 2];
    }

    if (preg_match('/(1st|first|i|1)$/', $partText)) {
        return ['group' => $group, 'part' => 1];
    }

    return null;
}

function meritJuniorExtraSubject(string $subjectName): bool
{
    $name = meritNormalizeSubject($subjectName);

    return (
        strpos($name, 'physical education') !== false
        || strpos($name, 'agriculture') !== false
        || strpos($name, 'agri studies') !== false
        || $name === 'agri'
    );
}

function meritSeniorExtraSubject(string $subjectName): bool
{
    $name = meritNormalizeSubject($subjectName);

    return (
        strpos($name, 'physical education') !== false
        || strpos($name, 'career education') !== false
    );
}

function meritOptionalSubjectKey(string $subjectName): string
{
    $name = meritNormalizeSubject($subjectName);
    $compact = meritCompactSubject($subjectName);

    if (strpos($name, 'biology') !== false) {
        return 'biology';
    }

    if (
        strpos($name, 'higher math') !== false
        || strpos($name, 'higher mathematics') !== false
        || strpos($compact, 'highermath') !== false
    ) {
        return 'highermath';
    }

    if (
        strpos($name, 'agriculture') !== false
        || strpos($name, 'agri studies') !== false
        || $name === 'agri'
        || strpos($compact, 'agristudies') !== false
    ) {
        return 'agriculture';
    }

    return '';
}

function meritSeniorSubjectAllowed(string $subjectName, string $group): bool
{
    $group = meritNormalizeGroup($group);
    $name = meritNormalizeSubject($subjectName);
    $compact = meritCompactSubject($subjectName);

    /*
    |------------------------------------------------------------------
    | IMPORTANT: Group-specific subjects must be checked BEFORE common
    | subjects. Otherwise "HIGHER MATH" matches the word "math" and is
    | incorrectly treated as a common Mathematics subject for B.S/Hum.
    |------------------------------------------------------------------
    */

    // Science-only subjects: never include these for Commerce/Humanities.
    $isHigherMath = (
        strpos($name, 'higher math') !== false
        || strpos($name, 'higher mathematics') !== false
        || strpos($compact, 'highermath') !== false
    );

    $isBiology = strpos($name, 'biology') !== false;
    $isChemistry = strpos($name, 'chemistry') !== false;
    $isPhysics = strpos($name, 'physics') !== false;
    $isBgs = (
        $name === 'bgs'
        || strpos($name, 'bangladesh and global studies') !== false
        || strpos($name, 'bangladesh global studies') !== false
    );

    if ($isHigherMath || $isBiology || $isChemistry || $isPhysics || $isBgs) {
        return $group === 'Science';
    }

    // Agriculture belongs to Commerce/Humanities in the senior rules.
    $isAgriculture = (
        strpos($name, 'agriculture') !== false
        || strpos($name, 'agri studies') !== false
        || $name === 'agri'
        || strpos($compact, 'agristudies') !== false
    );

    if ($isAgriculture) {
        return in_array($group, ['Commerce', 'Arts'], true);
    }

    // True common subjects for all Class 9-10 groups.
    $common = [
        'bangla',
        'english',
        'mathematics',
        'ict',
        'religion',
        'islam',
        'hindu',
        'buddh',
        'christian',
        'physical education',
        'career education',
    ];

    if (meritSubjectContainsAny($name, $common)) {
        return true;
    }

    $commerceOnly = [
        'science',
        'general science',
        'accounting',
        'business entrepreneurship',
        'entrepreneurship',
        'finance and banking',
        'finance banking',
    ];

    $artsOnly = [
        'science',
        'general science',
        'civics',
        'geography',
        'history',
    ];

    if ($group === 'Commerce') {
        return meritSubjectContainsAny($name, $commerceOnly);
    }

    if ($group === 'Arts') {
        return meritSubjectContainsAny($name, $artsOnly);
    }

    // Science group-এর group-specific subjects উপরে return হয়েছে;
    // বাকি unknown subject merit calculation-এ ঢুকবে না।
    return false;
}

function meritCheckSubjectPass(
    float $wr,
    float $wrPass,
    float $mcq,
    float $mcqPass,
    float $prac,
    float $pracPass,
    int $isCombined
): bool {
    if ($isCombined === 1) {
        return ($wr + $mcq + $prac) >= ($wrPass + $mcqPass + $pracPass);
    }

    if ($wrPass > 0 && $wr < $wrPass) return false;
    if ($mcqPass > 0 && $mcq < $mcqPass) return false;
    if ($pracPass > 0 && $prac < $pracPass) return false;

    return true;
}

function meritLoadMark(
    PDO $pdoResult,
    int $studentId,
    int $subjectId,
    int $examId
): ?array {
    if ($studentId < 1 || $subjectId < 1 || $examId < 1) {
        return null;
    }

    $stmt = $pdoResult->prepare(
        "SELECT *
         FROM marks
         WHERE student_id = ? AND subject_id = ? AND exam_id = ?
         ORDER BY id DESC
         LIMIT 1"
    );
    $stmt->execute([$studentId, $subjectId, $examId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function meritMarkRowHasActualValue(?array $row): bool
{
    if (!$row) return false;

    foreach (['written_mark', 'mcq_mark', 'practical_mark', 'total_mark'] as $key) {
        if (array_key_exists($key, $row) && (float)$row[$key] !== 0.0) {
            return true;
        }
    }

    return false;
}

function meritLoadMarkByNormalizedSubject(
    PDO $pdoResult,
    int $studentId,
    int $examId,
    string $wantedSubjectName,
    ?array $exact = null
): ?array {
    $wantedKey = meritOptionalSubjectKey($wantedSubjectName);
    if ($wantedKey === '') {
        return $exact;
    }

    $stmt = $pdoResult->prepare(
        "SELECT m.*, s.subject_name
         FROM marks m
         JOIN subjects s ON s.id = m.subject_id
         WHERE m.student_id = ? AND m.exam_id = ?
         ORDER BY m.id DESC"
    );
    $stmt->execute([$studentId, $examId]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
        if (meritOptionalSubjectKey((string)$candidate['subject_name']) !== $wantedKey) {
            continue;
        }

        if (!meritMarkRowHasActualValue($candidate)) {
            continue;
        }

        return $candidate;
    }

    return $exact;
}

function meritResolveSeniorOptionalSubjectId(
    PDO $pdoResult,
    array $student,
    array $subjects
): int {
    $savedId = (int)($student['optional_subject_id'] ?? 0);
    if ($savedId < 1) {
        return 0;
    }

    // Direct current-class ID match.
    foreach ($subjects as $subject) {
        if ((int)$subject['id'] === $savedId) {
            return $savedId;
        }
    }

    // Saved old/live ID -> subject name -> normalized key -> current-class ID.
    $savedName = '';
    try {
        $stmt = $pdoResult->prepare("SELECT subject_name FROM subjects WHERE id = ? LIMIT 1");
        $stmt->execute([$savedId]);
        $savedName = trim((string)$stmt->fetchColumn());
    } catch (Throwable $e) {
        $savedName = '';
    }

    $savedKey = meritOptionalSubjectKey($savedName);
    if ($savedKey === '') {
        return 0;
    }

    foreach ($subjects as $subject) {
        if (meritOptionalSubjectKey((string)$subject['subject_name']) === $savedKey) {
            return (int)$subject['id'];
        }
    }

    return 0;
}

function meritLoadSubjectsForClass(PDO $pdoResult, string $className): array
{
    $classNo = meritClassNumber($className);

    $stmt = $pdoResult->prepare(
        "SELECT *
         FROM subjects
         WHERE
            TRIM(CAST(class_name AS CHAR)) = TRIM(?)
            OR CAST(class_name AS UNSIGNED) = ?
         ORDER BY id ASC"
    );
    $stmt->execute([$className, $classNo]);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Pair paper-1 before paper-2 for safe merge.
    usort($subjects, static function (array $a, array $b): int {
        $pa = meritPairedSubjectInfo((string)$a['subject_name']);
        $pb = meritPairedSubjectInfo((string)$b['subject_name']);

        $ka = 1000 + (int)$a['id'];
        $kb = 1000 + (int)$b['id'];

        if ($pa) {
            $ka = ($pa['group'] === 'bangla' ? 0 : 10) + (int)$pa['part'];
        }
        if ($pb) {
            $kb = ($pb['group'] === 'bangla' ? 0 : 10) + (int)$pb['part'];
        }

        return $ka <=> $kb;
    });

    return $subjects;
}

function meritJuniorFinalSubjectData(
    PDO $pdoResult,
    int $studentId,
    array $subject,
    int $examId,
    ?int $prevExamId,
    string $resultType
): array {
    $current = meritLoadMark($pdoResult, $studentId, (int)$subject['id'], $examId);
    $previous = null;

    if ($resultType === 'grand_final' && $prevExamId) {
        $previous = meritLoadMark($pdoResult, $studentId, (int)$subject['id'], $prevExamId);
    }

    $currentExists = (bool)$current;
    $previousExists = (bool)$previous;

    $currWr = meritCalculationMark($current['written_mark'] ?? 0);
    $currMcq = meritCalculationMark($current['mcq_mark'] ?? 0);
    $currPrac = meritCalculationMark($current['practical_mark'] ?? 0);

    if ($resultType === 'grand_final') {
        if ($currentExists && $previousExists) {
            $wr = (meritCalculationMark($current['written_mark'] ?? 0) + meritCalculationMark($previous['written_mark'] ?? 0)) / 2;
            $mcq = (meritCalculationMark($current['mcq_mark'] ?? 0) + meritCalculationMark($previous['mcq_mark'] ?? 0)) / 2;
            $prac = (meritCalculationMark($current['practical_mark'] ?? 0) + meritCalculationMark($previous['practical_mark'] ?? 0)) / 2;
        } else {
            // Current marksheet behaviour: previous-only row does not replace current row.
            $wr = $currWr;
            $mcq = $currMcq;
            $prac = $currPrac;
        }

        $total = round($wr + $mcq + $prac);
    } else {
        $wr = $currWr;
        $mcq = $currMcq;
        $prac = $currPrac;
        $total = $currentExists
            ? (float)($current['total_mark'] ?? ($wr + $mcq + $prac))
            : 0.00;
    }

    $hasAbsent = meritHasAbsent($current);
    if ($resultType === 'grand_final') {
        $hasAbsent = $hasAbsent || meritHasAbsent($previous);
    }

    return [
        'wr' => $wr,
        'mcq' => $mcq,
        'prac' => $prac,
        'total' => (float)$total,
        'has_absent' => $hasAbsent,
        'current_exists' => $currentExists,
        'previous_exists' => $previousExists,
    ];
}

function meritUniqueFailNames(array $names): array
{
    $unique = [];
    foreach ($names as $name) {
        $name = trim((string)$name);
        if ($name === '') continue;
        $key = strtolower($name);
        if (!isset($unique[$key])) {
            $unique[$key] = $name;
        }
    }
    return array_values($unique);
}

/*
|--------------------------------------------------------------------------
| MARKSHEET-SYNCED STUDENT RESULT
|--------------------------------------------------------------------------
*/
function processStudentResult(
    array $student,
    int $examId,
    ?int $prevExamId,
    string $resultType,
    PDO $pdoResult
): ?array {
    $className = trim((string)($student['class'] ?? ''));
    $classNo = meritClassNumber($className);

    if (!in_array($classNo, [6, 7, 8, 9, 10], true)) {
        return null;
    }

    $subjects = meritLoadSubjectsForClass($pdoResult, $className);
    if (!$subjects) {
        return null;
    }

    $studentId = (int)$student['id'];

    // ---------------------------------------------------------------
    // CLASS 6-8
    // ---------------------------------------------------------------
    if (in_array($classNo, [6, 7, 8], true)) {
        $processed = [];
        $totalMark = 0.00;
        $totalGp = 0.00;
        $isFail = false;
        $failSubjects = [];

        foreach ($subjects as $subject) {
            $subjectId = (int)$subject['id'];
            if (in_array($subjectId, $processed, true)) {
                continue;
            }

            $pair = meritPairedSubjectInfo((string)$subject['subject_name']);

            if ($pair && (int)$pair['part'] === 2) {
                // Part-2 is processed with part-1.
                continue;
            }

            $data = meritJuniorFinalSubjectData(
                $pdoResult,
                $studentId,
                $subject,
                $examId,
                $prevExamId,
                $resultType
            );

            $processed[] = $subjectId;

            if ($pair && (int)$pair['part'] === 1) {
                $partnerSubject = null;

                foreach ($subjects as $candidate) {
                    $candidatePair = meritPairedSubjectInfo((string)$candidate['subject_name']);
                    if (
                        $candidatePair
                        && $candidatePair['group'] === $pair['group']
                        && (int)$candidatePair['part'] === 2
                    ) {
                        $partnerSubject = $candidate;
                        break;
                    }
                }

                if ($partnerSubject) {
                    $partnerData = meritJuniorFinalSubjectData(
                        $pdoResult,
                        $studentId,
                        $partnerSubject,
                        $examId,
                        $prevExamId,
                        $resultType
                    );

                    $processed[] = (int)$partnerSubject['id'];

                    $combinedTotal = (float)$data['total'] + (float)$partnerData['total'];
                    $combinedFull = (float)$subject['full_mark'] + (float)$partnerSubject['full_mark'];
                    $combinedAbsent = !empty($data['has_absent']) || !empty($partnerData['has_absent']);

                    $gp = $combinedAbsent ? 0.00 : meritGradePoint($combinedTotal, $combinedFull);
                    $subFail = $combinedAbsent || $gp <= 0.00;

                    if ($subFail) {
                        $isFail = true;
                        $failSubjects[] = ucfirst((string)$pair['group']);
                    }

                    $totalMark += $combinedTotal;
                    $totalGp += $gp;
                    continue;
                }
            }

            // Junior extra subjects do not affect Total, GPA or Fail.
            if (meritJuniorExtraSubject((string)$subject['subject_name'])) {
                continue;
            }

            $gp = !empty($data['has_absent'])
                ? 0.00
                : meritGradePoint((float)$data['total'], (float)$subject['full_mark']);

            if (!empty($data['has_absent']) || $gp <= 0.00) {
                $isFail = true;
                $failSubjects[] = (string)$subject['subject_name'];
            }

            $totalMark += (float)$data['total'];
            $totalGp += $gp;
        }

        $gpa = $totalGp / 7;
        if ($gpa > 5.00) $gpa = 5.00;

        $grade = meritFinalGrade($isFail, $gpa);
        if ($grade === 'F') {
            $isFail = true;
        }

        $failSubjects = meritUniqueFailNames($failSubjects);

        return [
            'total_mark' => (float)round($totalMark, 2),
            'gpa' => (float)number_format($isFail ? 0.00 : $gpa, 2, '.', ''),
            'grade' => $isFail ? 'F' : $grade,
            'fail_count' => $isFail ? max(1, count($failSubjects)) : 0,
            'fail_subjects' => $failSubjects,
            'optional_bonus_mark' => 0.00,
            'optional_bonus_gp' => 0.00,
        ];
    }

    // ---------------------------------------------------------------
    // CLASS 9-10
    // ---------------------------------------------------------------
    $studentGroup = meritGroupFromSection((string)($student['section'] ?? ''));

    $groupSubjects = array_values(array_filter(
        $subjects,
        static fn(array $subject): bool => meritSeniorSubjectAllowed(
            (string)$subject['subject_name'],
            $studentGroup
        )
    ));

    $effectiveOptionalId = meritResolveSeniorOptionalSubjectId(
        $pdoResult,
        $student,
        $groupSubjects
    );

    $processed = [];
    $mainTotal = 0.00;
    $mainGp = 0.00;
    $optionalBonusMark = 0.00;
    $optionalBonusGp = 0.00;
    $optionalBonusApplied = false;
    $isFail = false;
    $failSubjects = [];

    foreach ($groupSubjects as $subject) {
        $subjectId = (int)$subject['id'];
        if (in_array($subjectId, $processed, true)) {
            continue;
        }

        $pair = meritPairedSubjectInfo((string)$subject['subject_name']);
        if ($pair && (int)$pair['part'] === 2) {
            continue;
        }

        $exactMark = meritLoadMark($pdoResult, $studentId, $subjectId, $examId);
        $mark = meritLoadMarkByNormalizedSubject(
            $pdoResult,
            $studentId,
            $examId,
            (string)$subject['subject_name'],
            $exactMark
        );

        $wr = meritCalculationMark($mark['written_mark'] ?? 0);
        $mcq = meritCalculationMark($mark['mcq_mark'] ?? 0);
        $prac = meritCalculationMark($mark['practical_mark'] ?? 0);
        $total = $wr + $mcq + $prac;
        $hasAbsent = meritHasAbsent($mark);

        $processed[] = $subjectId;

        if ($pair && (int)$pair['part'] === 1) {
            $partnerSubject = null;

            foreach ($groupSubjects as $candidate) {
                $candidatePair = meritPairedSubjectInfo((string)$candidate['subject_name']);
                if (
                    $candidatePair
                    && $candidatePair['group'] === $pair['group']
                    && (int)$candidatePair['part'] === 2
                ) {
                    $partnerSubject = $candidate;
                    break;
                }
            }

            if ($partnerSubject) {
                $partnerId = (int)$partnerSubject['id'];
                $partnerExact = meritLoadMark($pdoResult, $studentId, $partnerId, $examId);
                $partnerMark = meritLoadMarkByNormalizedSubject(
                    $pdoResult,
                    $studentId,
                    $examId,
                    (string)$partnerSubject['subject_name'],
                    $partnerExact
                );

                $wr2 = meritCalculationMark($partnerMark['written_mark'] ?? 0);
                $mcq2 = meritCalculationMark($partnerMark['mcq_mark'] ?? 0);
                $prac2 = meritCalculationMark($partnerMark['practical_mark'] ?? 0);
                $total2 = $wr2 + $mcq2 + $prac2;

                $processed[] = $partnerId;

                $combinedTotal = $total + $total2;
                $combinedFull = (float)$subject['full_mark'] + (float)$partnerSubject['full_mark'];
                $subFail = $hasAbsent || meritHasAbsent($partnerMark);

                if ($pair['group'] === 'bangla') {
                    if (($wr + $wr2) < 46 || ($mcq + $mcq2) < 20) {
                        $subFail = true;
                    }
                } elseif ($pair['group'] === 'english') {
                    if ($combinedTotal < 66) {
                        $subFail = true;
                    }
                }

                $gp = $subFail ? 0.00 : meritGradePoint($combinedTotal, $combinedFull);

                if ($subFail || $gp <= 0.00) {
                    $isFail = true;
                    $failSubjects[] = ucfirst((string)$pair['group']);
                }

                $mainTotal += $combinedTotal;
                $mainGp += $gp;
                continue;
            }
        }

        $subjectName = (string)$subject['subject_name'];
        $isExtra = meritSeniorExtraSubject($subjectName);
        $isOptional = !$isExtra && $effectiveOptionalId > 0 && $effectiveOptionalId === $subjectId;

        $subFail = $hasAbsent || !meritCheckSubjectPass(
            $wr,
            (float)($subject['wr_pass'] ?? 0),
            $mcq,
            (float)($subject['mcq_pass'] ?? 0),
            $prac,
            (float)($subject['prac_pass'] ?? 0),
            (int)($subject['is_combined_pass'] ?? 0)
        );

        $gp = $subFail ? 0.00 : meritGradePoint($total, (float)$subject['full_mark']);

        // Senior extra: Physical/Career excluded from Total, GPA and Fail.
        if ($isExtra) {
            continue;
        }

        // Optional subject never causes main-result Fail; only bonus is affected.
        if ($isOptional) {
            if (!$optionalBonusApplied) {
                if (!$subFail) {
                    $optionalBonusMark = max(0.00, $total - 40.00);
                    $optionalBonusGp = max(0.00, $gp - 2.00);
                }
                $optionalBonusApplied = true;
            }
            continue;
        }

        if ($subFail || $gp <= 0.00) {
            $isFail = true;
            $failSubjects[] = $subjectName;
        }

        $mainTotal += $total;
        $mainGp += $gp;
    }

    $finalTotal = $mainTotal + $optionalBonusMark;
    $totalGp = $mainGp + $optionalBonusGp;
    $gpa = $totalGp / 9;

    if ($gpa > 5.00) $gpa = 5.00;

    $grade = meritFinalGrade($isFail, $gpa);
    if ($grade === 'F') {
        $isFail = true;
    }

    $failSubjects = meritUniqueFailNames($failSubjects);

    return [
        'total_mark' => (float)round($finalTotal, 2),
        'gpa' => (float)number_format($isFail ? 0.00 : $gpa, 2, '.', ''),
        'grade' => $isFail ? 'F' : $grade,
        'fail_count' => $isFail ? max(1, count($failSubjects)) : 0,
        'fail_subjects' => $failSubjects,
        'optional_bonus_mark' => (float)round($optionalBonusMark, 2),
        'optional_bonus_gp' => (float)round($optionalBonusGp, 2),
        'group' => $studentGroup,
    ];
}

function analysisStableStudentCompare(array $a, array $b): int
{
    $sectionCompare = strnatcasecmp((string)($a['section'] ?? ''), (string)($b['section'] ?? ''));
    if ($sectionCompare !== 0) {
        return $sectionCompare;
    }

    $rollA = (int)($a['roll'] ?? $a['roll_number'] ?? 0);
    $rollB = (int)($b['roll'] ?? $b['roll_number'] ?? 0);
    if ($rollA !== $rollB) {
        return $rollA <=> $rollB;
    }

    return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
}


if (isset($_POST['migrate_students'])) {
    if (!empty($_POST['selected_students'])) {
        $next_class = $_POST['next_class']; 
        $next_section = $_POST['next_section'];
        
        if(empty($next_section)){
             $message = "<div class='alert alert-danger'>দয়া করে সেকশন সিলেক্ট করুন!</div>";
        } else {
            $count = 0;
            // রোল নম্বর আপাতত ০ রাখা হচ্ছে, পরে অ্যাডমিন ঠিক করবে
            $new_roll = 0; 
    
            foreach ($_POST['selected_students'] as $stu_id) {
                $update = $pdo_att->prepare("UPDATE $db_att.students SET class = ?, section = ?, roll_number = ? WHERE id = ?");
                $update->execute([$next_class, $next_section, $new_roll, $stu_id]);
                $count++;
            }
            $message = "<div class='alert alert-success shadow'>সফলভাবে $count জন ছাত্রকে ক্লাস $next_class, সেকশন $next_section এ মাইগ্রেট করা হয়েছে।</div>";
        }
    } else {
        $message = "<div class='alert alert-warning'>কাউকে সিলেক্ট করা হয়নি!</div>";
    }
}

$merit_list = [];
$fail_list = [];
$combined_print_list = [];

$merit_limit = !empty($_POST['merit_limit']) ? max(0, (int)$_POST['merit_limit']) : 60;
$sort_by = ($_POST['sort_by'] ?? 'gpa') === 'total_mark' ? 'total_mark' : 'gpa';
$exam1 = isset($_POST['exam1']) ? (int)$_POST['exam1'] : 0;
$exam2 = !empty($_POST['exam2']) ? (int)$_POST['exam2'] : null;
$class_name = trim((string)($_POST['class_name'] ?? ''));
$result_type = ($_POST['result_type'] ?? 'single') === 'grand_final' ? 'grand_final' : 'single';

$group_filter_raw = trim((string)($_POST['group_filter'] ?? ''));
$group_filter = '';

if ($group_filter_raw !== '') {
    $normalizedGroupFilter = meritNormalizeGroup($group_filter_raw);

    if (in_array($normalizedGroupFilter, ['Science', 'Commerce', 'Arts'], true)) {
        $group_filter = $normalizedGroupFilter;
    }
}

$exam_title = '';

if (isset($_POST['analyze_result'])) {
    $class_no = meritClassNumber($class_name);

    if (!in_array($class_no, [6, 7, 8, 9, 10], true)) {
        $message = "<div class='alert alert-danger'>শুধু Class 6, 7, 8, 9 ও 10-এর merit list তৈরি করা যাবে।</div>";
    } elseif ($exam1 < 1) {
        $message = "<div class='alert alert-danger'>সঠিক পরীক্ষা নির্বাচন করুন।</div>";
    } elseif (
        in_array($class_no, [9, 10], true)
        && !in_array($group_filter, ['Science', 'Commerce', 'Arts'], true)
    ) {
        $message = "<div class='alert alert-danger'>Class 9-10-এর জন্য Science / Commerce / Arts Group নির্বাচন করুন।</div>";
    } elseif ($result_type === 'grand_final' && in_array($class_no, [6, 7, 8], true) && empty($exam2)) {
        $message = "<div class='alert alert-danger'>Class 6-8 Grand Final-এর জন্য পূর্বের পরীক্ষা নির্বাচন করুন।</div>";
    } else {
        // Class 6-8: সব section একসাথে।
        // Class 9-10: selected Science / Commerce / Arts Group অনুযায়ী আলাদা list.
        $stmt_stu = $pdo_att->prepare(
            "SELECT *
             FROM $db_att.students
             WHERE TRIM(CAST(class AS CHAR)) = TRIM(?)
                OR CAST(class AS UNSIGNED) = ?
             ORDER BY section ASC,
                      CAST(roll_number AS UNSIGNED) ASC,
                      roll_number ASC"
        );
        $stmt_stu->execute([$class_name, $class_no]);
        $students = $stmt_stu->fetchAll(PDO::FETCH_ASSOC);

        if (
            in_array($class_no, [9, 10], true)
            && in_array($group_filter, ['Science', 'Commerce', 'Arts'], true)
        ) {
            $students = array_values(array_filter(
                $students,
                static function (array $student) use ($group_filter): bool {
                    return meritGroupFromSection(
                        (string)($student['section'] ?? '')
                    ) === $group_filter;
                }
            ));
        }

        // Exam title for print/header.
        try {
            $examStmt = $pdo_result->prepare("SELECT exam_name, session_year FROM $db_res.exams WHERE id = ? LIMIT 1");
            $examStmt->execute([$exam1]);
            $examInfo = $examStmt->fetch(PDO::FETCH_ASSOC);
            if ($examInfo) {
                $exam_title = (string)$examInfo['exam_name'];
                if (!empty($examInfo['session_year'])) {
                    $exam_title .= ' - ' . $examInfo['session_year'];
                }
            }
        } catch (Throwable $e) {
            $exam_title = '';
        }

        foreach ($students as $stu) {
            $result = processStudentResult(
                $stu,
                $exam1,
                $exam2,
                $result_type,
                $pdo_result
            );

            if (!$result) {
                continue;
            }

            $failCount = (int)($result['fail_count'] ?? 0);
            $failSubjects = $result['fail_subjects'] ?? [];

            $stu_data = [
                'id' => (int)$stu['id'],
                'name' => (string)$stu['name'],
                'roll' => (string)$stu['roll_number'],
                'section' => (string)$stu['section'],
                'gpa' => number_format((float)$result['gpa'], 2, '.', ''),
                'total_mark' => (float)$result['total_mark'],
                'grade' => (string)$result['grade'],
                'fail_sub_count' => $failCount,
                'fail_sub_list' => implode(', ', $failSubjects),
                'optional_bonus_mark' => (float)($result['optional_bonus_mark'] ?? 0),
                'optional_bonus_gp' => (float)($result['optional_bonus_gp'] ?? 0),
                'group' => (string)($result['group'] ?? ''),
            ];

            // Final marksheet PASS হলে তবেই Merit List eligible.
            if ($failCount === 0 && strtoupper($stu_data['grade']) !== 'F') {
                $merit_list[] = $stu_data;
            } else {
                $key = max(1, $failCount);
                $fail_list[$key][] = $stu_data;
            }
        }

        // Merit sort: GPA mode-এ Total Mark tie-break নয়।
        usort($merit_list, function (array $a, array $b) use ($sort_by): int {
            if ($sort_by === 'total_mark') {
                $markA = (float)$a['total_mark'];
                $markB = (float)$b['total_mark'];
                if (abs($markA - $markB) > 0.00001) {
                    return $markA < $markB ? 1 : -1;
                }
                return analysisStableStudentCompare($a, $b);
            }

            $gpaA = round((float)$a['gpa'], 2);
            $gpaB = round((float)$b['gpa'], 2);
            if (abs($gpaA - $gpaB) > 0.00001) {
                return $gpaA < $gpaB ? 1 : -1;
            }

            // Same GPA = same rank; শুধু display order stable করার জন্য section/roll.
            return analysisStableStudentCompare($a, $b);
        });

        /*
         * FAIL LIST SORT:
         * 1 subject fail / 2 subject fail / 3 subject fail ... group আগের মতো থাকবে।
         * প্রতিটি fail group-এর ভিতরে শুধু Final Total Mark বড় থেকে ছোট।
         * Same Total হলে display stable রাখার জন্য section/roll order।
         *
         * Pass Merit/GPA sorting-এর কোনো পরিবর্তন নেই।
         */
        foreach ($fail_list as $key => $rows) {
            usort($fail_list[$key], function (array $a, array $b): int {
                $markA = (float)($a['total_mark'] ?? 0);
                $markB = (float)($b['total_mark'] ?? 0);

                if (abs($markA - $markB) > 0.00001) {
                    return $markA < $markB ? 1 : -1;
                }

                return analysisStableStudentCompare($a, $b);
            });
        }

        ksort($fail_list, SORT_NUMERIC);

        // Dense merit rank: same displayed GPA / same Final Total = same rank.
        $denseRank = 0;
        $lastKey = null;
        foreach ($merit_list as $idx => &$row) {
            $rankKey = $sort_by === 'total_mark'
                ? number_format((float)$row['total_mark'], 2, '.', '')
                : number_format(round((float)$row['gpa'], 2), 2, '.', '');

            if ($lastKey === null || $rankKey !== $lastKey) {
                $denseRank++;
                $lastKey = $rankKey;
            }
            $row['merit_rank'] = $denseRank;
        }
        unset($row);

        if ($merit_limit > 0) {
            $merit_list = array_slice($merit_list, 0, $merit_limit);
        }

        // Official print = PASS merit list only. Fail student print merit-এ যাবে না।
        $combined_print_list = $merit_list;
    }
}

?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<div class="container-fluid mt-4 mb-5">
    <?= $message ?>
    
    <div class="card shadow border-0 mb-4 no-print">
        <div class="card-header bg-primary text-white">
            <h5 class="m-0"><i class="fas fa-filter"></i> অ্যাডভান্সড রেজাল্ট ফিল্টার ও প্রোমোশন</h5>
        </div>
        <div class="card-body bg-light">
            <form method="POST" class="row g-3">
                <div class="col-md-2">
                    <label class="fw-bold small">ক্লাস</label>
                    <select
                        name="class_name"
                        id="analysis_class_select"
                        class="form-control"
                        required
                        onchange="toggleGroupFilter(this.value)"
                    >
                        <option value="">বাছুন...</option>
                        <?php
                        $classes = $pdo_att->query("SELECT DISTINCT class FROM $db_att.students ORDER BY class ASC")->fetchAll();
                        foreach($classes as $c) {
                            $sel = ($class_name == $c['class']) ? 'selected' : '';
                            echo "<option value='{$c['class']}' $sel>{$c['class']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div
                    class="col-md-2"
                    id="group_filter_div"
                    style="display:<?= in_array(meritClassNumber($class_name), [9, 10], true) ? 'block' : 'none' ?>;"
                >
                    <label class="fw-bold small text-danger">
                        Group (Class 9-10)
                    </label>

                    <select
                        name="group_filter"
                        id="group_filter_select"
                        class="form-control"
                    >
                        <option value="">Group বাছুন...</option>
                        <option value="Science" <?= $group_filter === 'Science' ? 'selected' : '' ?>>
                            Science — SC-A1 + SC-A2
                        </option>
                        <option value="Commerce" <?= $group_filter === 'Commerce' ? 'selected' : '' ?>>
                            Commerce — B.S-A + B.S-B + B.S-C
                        </option>
                        <option value="Arts" <?= $group_filter === 'Arts' ? 'selected' : '' ?>>
                            Arts — Hum-A
                        </option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold small">ফলাফলের ধরন</label>
                    <select name="result_type" class="form-control" onchange="toggleExam(this.value)">
                        <option value="single" <?= ($result_type == 'single') ? 'selected' : '' ?>>Single Exam</option>
                        <option value="grand_final" <?= ($result_type == 'grand_final') ? 'selected' : '' ?>>Grand Final (Marksheet Rule)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small text-primary">বর্তমান পরীক্ষা (Annual)</label>
                    <select name="exam1" class="form-control" required>
                        <option value="">বাছুন...</option>
                        <?php
                        $exams = $pdo_result->query("SELECT * FROM $db_res.exams ORDER BY id DESC")->fetchAll();
                        foreach($exams as $ex) {
                            $sel = ($exam1 == $ex['id']) ? 'selected' : '';
                            echo "<option value='{$ex['id']}' $sel>{$ex['exam_name']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2" id="exam2_div" style="display:<?= ($result_type == 'grand_final') ? 'block' : 'none' ?>;">
                    <label class="fw-bold small text-danger">পূর্বের পরীক্ষা (Half Yearly)</label>
                    <select name="exam2" class="form-control">
                        <option value="">বাছুন...</option>
                        <?php foreach($exams as $ex) {
                            $sel = ($exam2 == $ex['id']) ? 'selected' : '';
                            echo "<option value='{$ex['id']}' $sel>{$ex['exam_name']}</option>";
                        } ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small text-success">মেধা তালিকা লিমিট</label>
                    <input type="number" name="merit_limit" class="form-control" value="<?= $merit_limit ?>">
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small text-success">সাজানোর ধরন</label>
                    <select name="sort_by" class="form-control">
                        <option value="gpa" <?= ($sort_by == 'gpa') ? 'selected' : '' ?>>GPA অনুযায়ী</option>
                        <option value="total_mark" <?= ($sort_by == 'total_mark') ? 'selected' : '' ?>>Total Number অনুযায়ী</option>
                    </select>
                </div>
                <div class="col-12 text-center mt-3">
                    <button type="submit" name="analyze_result" class="btn btn-success fw-bold px-5">
                        <i class="fas fa-search"></i> তালিকা তৈরি করুন
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if (isset($_POST['analyze_result'])): ?>
    
    <form method="POST" onsubmit="return confirm('সতর্কতা: আপনি কি নিশ্চিত যে সিলেক্ট করা ছাত্রদের নতুন ক্লাসে প্রমোট করতে চান? এটি ডাটাবেস আপডেট করবে।');">
        
        <div class="card shadow mb-4 border-start border-primary border-5 no-print">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="m-0 text-primary"><i class="fas fa-user-graduate"></i> অটো প্রোমোশন প্যানেল</h5>
                
                <div class="d-flex gap-2 align-items-end p-2 bg-light rounded border">
                    <div>
                        <label class="small fw-bold">পরবর্তী ক্লাস:</label>
                        <select name="next_class" id="next_class_select" class="form-select form-select-sm" required>
                            <option value="">ক্লাস বাছুন...</option>
                            <?php 
                            // এখানে সব ক্লাস দেখানো হচ্ছে (6 থেকে 10)
                            for($i=6; $i<=10; $i++) echo "<option value='$i'>Class $i</option>"; 
                            ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="small fw-bold">নতুন সেকশন:</label>
                        <select name="next_section" id="next_section_select" class="form-select form-select-sm" required style="width: 150px;">
                            <option value="">আগে ক্লাস বাছুন</option>
                        </select>
                    </div>

                    <button type="submit" name="migrate_students" class="btn btn-danger btn-sm fw-bold px-3">
                        <i class="fas fa-rocket"></i> Migrate Selected
                    </button>
                </div>
            </div>
        </div>

        <div class="text-end mb-3 no-print">
             <button type="button" onclick="printInNewWindow('printableArea')" class="btn btn-lg btn-dark fw-bold">
                <i class="fas fa-print me-2"></i> অফিসিয়াল প্রিন্ট (PDF View)
            </button>
        </div>

        <?php $global_rank = 1; ?>

        <div class="card shadow mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="m-0">
                    🏆 Class <?php echo htmlspecialchars($class_name); ?> —
                    <?php if (in_array(meritClassNumber($class_name), [9, 10], true)): ?>
                        <?php echo htmlspecialchars($group_filter); ?> Group
                    <?php else: ?>
                        All Sections
                    <?php endif; ?>
                    — Pass Only Merit (Top <?php echo $merit_limit; ?>)
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover text-center align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th width="5%"><input type="checkbox" onclick="toggleAll(this, 'merit-check')" checked> All</th>
                                <th>New Roll</th>
                                <th>Name</th>
                                <th>ID</th>
                                <th>Prev. Roll</th>
                                <th>Sec</th>
                                <th>GPA</th>
                                <th>Total Mark</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if(empty($merit_list)) {
                                echo "<tr><td colspan='8' class='text-danger p-3'>কোনো ছাত্র পাওয়া যায়নি!</td></tr>";
                            } else {
                                foreach ($merit_list as $m) {
                                    echo "<tr>
                                        <td><input type='checkbox' name='selected_students[]' value='{$m['id']}' class='merit-check' checked></td>
                                        <td><span class='badge bg-warning text-dark rounded-circle p-2 fs-6'>{$m['merit_rank']}</span></td>
                                        <td class='text-start ps-3 fw-bold'>{$m['name']}</td>
                                        <td>{$m['id']}</td>
                                        <td>{$m['roll']}</td>
                                        <td>{$m['section']}</td>
                                        <td class='fw-bold text-success'>{$m['gpa']}</td>
                                        <td class='fw-bold'>{$m['total_mark']}</td>
                                    </tr>";
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="alert alert-info no-print small fw-bold">
            Merit calculation marksheet-synced: Class 6-8 GPA ÷ 7; Class 9-10 GPA ÷ 9; Bangla/English combined; extra subject excluded; senior optional bonus applied. Merit table-এ শুধু Pass student থাকবে।
        </div>

        <h4 class="text-danger fw-bold mt-5 mb-3 border-bottom pb-2 no-print">
            <i class="fas fa-exclamation-triangle"></i>
            অকৃতকার্য তালিকা
            <?php if (in_array(meritClassNumber($class_name), [9, 10], true)): ?>
                — <?php echo htmlspecialchars($group_filter); ?> Group
            <?php endif; ?>
            (Fail List — Merit থেকে বাদ)
        </h4>
        
        <?php 
        for ($i = 1; $i <= 10; $i++): 
            if (isset($fail_list[$i]) && count($fail_list[$i]) > 0):
        ?>
        <div class="card shadow mb-4 border-start border-danger border-5">
            <div class="card-header bg-white">
                <h6 class="m-0 fw-bold text-danger">🔴 যারা <?php echo $i; ?> টি বিষয়ে ফেল করেছে (মোট: <?php echo count($fail_list[$i]); ?> জন)</h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 text-center">
                        <thead class="table-danger">
                            <tr>
                                <th width="5%"><input type="checkbox" onclick="toggleAll(this, 'fail-group-<?php echo $i; ?>')"> All</th>
                                <th>New Roll</th>
                                <th>ID</th>
                                <th class="text-start ps-3">Name</th>
                                <th>Roll</th>
                                <th>Section</th>
                                <th class="text-danger fw-bold">Failed Subjects</th>
                                <th>Total Mark</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fail_list[$i] as $f): ?>
                            <tr>
                                <td><input type='checkbox' name='selected_students[]' value='<?php echo $f['id']; ?>' class='fail-group-<?php echo $i; ?>'></td>
                                <td><span class='badge bg-secondary rounded-pill px-2 py-1'>Fail</span></td>
                                <td><?php echo $f['id']; ?></td>
                                <td class="text-start ps-3 fw-bold"><?php echo $f['name']; ?></td>
                                <td><?php echo $f['roll']; ?></td>
                                <td><?php echo $f['section']; ?></td>
                                <td class="text-danger small fw-bold text-uppercase"><?php echo $f['fail_sub_list']; ?></td>
                                <td class="fw-bold"><?php echo $f['total_mark']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; endfor; ?>

    </form>

    <div id="printableArea" style="display:none;">
        <div class="text-center mb-4">
            <h2 class="fw-bold text-uppercase" style="color: #dc3545;">
                BM Union School And College Merit List
                <?php if (in_array(meritClassNumber($class_name), [9, 10], true)): ?>
                    (<?php echo htmlspecialchars($group_filter); ?> Group)
                <?php else: ?>
                    (Class Wise - All Sections)
                <?php endif; ?>
            </h2>
            <h4 class="fw-bold">Bandar, Narayanganj</h4>
            <div class="mt-3 border-top border-bottom py-2">
                <span class="fw-bold me-3">Class: <?php echo $class_name; ?></span> |
                <?php if (in_array(meritClassNumber($class_name), [9, 10], true)): ?>
                    <span class="fw-bold mx-3">
                        Group: <?php echo htmlspecialchars($group_filter); ?>
                    </span> |
                <?php endif; ?>
                <span class="fw-bold mx-3">Pass Merit Students: <?php echo count($combined_print_list); ?></span> |
                <span class="fw-bold ms-3">Exam Year: 2026</span>
            </div>
        </div>

        <table class="table table-bordered text-center align-middle table-striped">
            <thead style="background-color: #dc3545 !important; color: white !important; -webkit-print-color-adjust: exact;">
                <tr>
                    <th>SL (New Roll)</th>
                    <th>ID</th>
                    <th class="text-start">Name</th>
                    <th>Prev. Roll</th>
                    <th>Section</th>
                    <th>GPA</th>
                    <th>Total Mark</th>
                    <th>Status / Failed Sub</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $print_sl = 1;
                foreach($combined_print_list as $row): 
                    $status = '<span class="badge bg-success">Passed</span>';
                ?>
                <tr>
                    <td class="fw-bold"><?php echo $row['merit_rank'] ?? $print_sl; $print_sl++; ?></td>
                    <td><?php echo $row['id']; ?></td>
                    <td class="text-start fw-bold"><?php echo $row['name']; ?></td>
                    <td><?php echo $row['roll']; ?></td>
                    <td><?php echo $row['section']; ?></td>
                    <td class="fw-bold"><?php echo $row['gpa']; ?></td>
                    <td class="fw-bold"><?php echo $row['total_mark']; ?></td>
                    <td><?php echo $status; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="row mt-5">
             <div class="col-4 text-center"><p style="border-top: 1px solid #000; width: 80%; margin: 0 auto;">Class Teacher Signature</p></div>
             <div class="col-4 text-center"><p style="border-top: 1px solid #000; width: 80%; margin: 0 auto;">Headmaster Signature</p></div>
             <div class="col-4 text-center">Does & Date: <?php echo date('d-M-Y'); ?></div>
        </div>
    </div>
    
    <?php endif; ?>
</div>

<script>
// New Window Print Function
function printInNewWindow(divId) {
    var divToPrint = document.getElementById(divId).innerHTML;
    var newWin = window.open('', 'Print-Window', 'height=800,width=1000');
    newWin.document.open();
    newWin.document.write('<html><head><title>Merit List Print</title>');
    newWin.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
    newWin.document.write('<style>body{ font-family: "Times New Roman", serif; } .table thead th { background-color: #dc3545 !important; color: white !important; -webkit-print-color-adjust: exact; } h2 { color: #dc3545 !important; -webkit-print-color-adjust: exact; }</style>');
    newWin.document.write('</head><body onload="setTimeout(function(){window.print();}, 500)">');
    newWin.document.write(divToPrint);
    newWin.document.write('</body></html>');
    newWin.document.close();
}

// Auto Section Load (AJAX)
$(document).ready(function() {
    $('#next_class_select').change(function() {
        var class_name = $(this).val();
        if(class_name != '') {
            $.ajax({
                url: "get_dropdown_data.php",
                method: "POST",
                data: {action: 'get_sections', class_name: class_name},
                success: function(data) {
                    $('#next_section_select').html(data);
                },
                error: function() {
                    alert('Section load failed');
                }
            });
        } else {
            $('#next_section_select').html('<option value="">আগে ক্লাস বাছুন</option>');
        }
    });
});

function toggleAll(source, className) {
    const checkboxes = document.querySelectorAll('.' + className);
    checkboxes.forEach(cb => cb.checked = source.checked);
}

function toggleExam(val) {
    document.getElementById('exam2_div').style.display =
        (val === 'grand_final') ? 'block' : 'none';
}

function toggleGroupFilter(classValue) {
    const groupDiv = document.getElementById('group_filter_div');
    const groupSelect = document.getElementById('group_filter_select');

    if (!groupDiv || !groupSelect) {
        return;
    }

    const match = String(classValue || '').match(/\d+/);
    const classNo = match ? parseInt(match[0], 10) : 0;
    const isSenior = classNo === 9 || classNo === 10;

    groupDiv.style.display = isSenior ? 'block' : 'none';
    groupSelect.required = isSenior;

    if (!isSenior) {
        groupSelect.value = '';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const classSelect = document.getElementById('analysis_class_select');

    if (classSelect) {
        toggleGroupFilter(classSelect.value);
    }
});
</script>

<style>
@media print {
    .no-print, header, footer, .sidebar { display: none !important; }
    .card { border: none !important; box-shadow: none !important; }
    #printableArea { display: block !important; } 
}
</style>

<?php include 'footer.php'; ?>