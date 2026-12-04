<?php
// ফাইল: Result_system/view_result.php
session_start();

// 🔒 লগইন চেক
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'header.php';
include 'db_config.php';

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

$exam_id = $class_name = $section_name = "";
$result_type = "single";
$students = [];
$subjects = [];
$marks_array = [];
$marks_by_exam = [];
$section_group = 'Common';

function normalizeTabulationGroup($group) {
    $group = strtolower(trim((string)$group));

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

function detectTabulationGroupFromSection($sectionName): string {
    $key = strtoupper(
        preg_replace(
            '/[^A-Z0-9]/i',
            '',
            trim((string)$sectionName)
        )
    );

    // Science: SC-A1, SC-A2, S.C-A1, S.C-A2
    if (
        in_array(
            $key,
            ['SCA1', 'SCA2'],
            true
        )
    ) {
        return 'Science';
    }

    // Business Studies / Commerce
    if (
        in_array(
            $key,
            ['BSA', 'BSB', 'BSC'],
            true
        )
    ) {
        return 'Commerce';
    }

    // Humanities / Arts
    if (
        strpos($key, 'HUM') === 0
        ||
        strpos($key, 'HUMANITIES') === 0
        ||
        strpos($key, 'ARTS') === 0
    ) {
        return 'Arts';
    }

    return '';
}

function normalizeTabulationSubjectName($name) {
    $name = strtolower(trim((string)$name));
    $name = str_replace(['&', '_'], [' and ', ' '], $name);
    $name = preg_replace('/\s+/', ' ', $name);
    return $name;
}

function tabulationSubjectContainsAny($subjectName, array $keywords) {
    $subjectName = normalizeTabulationSubjectName($subjectName);

    foreach ($keywords as $keyword) {
        if (strpos($subjectName, strtolower($keyword)) !== false) {
            return true;
        }
    }

    return false;
}

function isTabulationSubjectAllowedForGroup($subjectName, $group) {
    $group = normalizeTabulationGroup($group);
    $normalized = normalizeTabulationSubjectName($subjectName);

    // Class 9–10-এর সব group-এর common subject
    if (tabulationSubjectContainsAny($normalized, [
        'bangla-i', 'bangla-ii', 'bangla-1', 'bangla-2',
        'bangla 1', 'bangla 2', 'bangla-1st', 'bangla-2nd',
        'english-i', 'english-ii', 'english-1', 'english-2',
        'english 1', 'english 2', 'english-1st', 'english-2nd',
        'ict', 'information and communication technology',
        'religion', 'islam', 'hindu', 'buddhist', 'christian',
        'physical education', 'physical education and health',
        'career education'
    ])) {
        return true;
    }

    // শুধু Math/Mathematics exact name common
    if (in_array($normalized, ['math', 'mathematic', 'mathematics'], true)) {
        return true;
    }

    $scienceSubjects = [
        'bgs', 'bangladesh and global', 'bangladesh and global studies',
        'higher math', 'physics', 'chemistry', 'biology'
    ];

    $commerceSubjects = [
        'science', 'general science',
        'accounting', 'finance', 'banking', 'entrepreneurship',
        'agri', 'agriculture'
    ];

    $artsSubjects = [
        'science', 'general science',
        'history', 'civics', 'geography',
        'agri', 'agriculture'
    ];

    if ($group === 'Science') {
        return tabulationSubjectContainsAny($subjectName, $scienceSubjects);
    }

    if ($group === 'Commerce') {
        return tabulationSubjectContainsAny($subjectName, $commerceSubjects);
    }

    if ($group === 'Arts') {
        return tabulationSubjectContainsAny($subjectName, $artsSubjects);
    }

    return true;
}

function shouldShowTabulationPractical(array $subject, $className) {
    $classNumber = (int)preg_replace('/[^0-9]/', '', (string)$className);

    if (in_array($classNumber, [9, 10], true)) {
        return (int)($subject['prac_full'] ?? 0) > 0;
    }

    $isJunior = in_array($classNumber, [6, 7, 8], true);
    $isIct = stripos((string)$subject['subject_name'], 'ICT') !== false;

    return !$isJunior || $isIct;
}

function tabulationClassNumber($className): int {
    return (int)preg_replace('/[^0-9]/', '', (string)$className);
}

function tabulationSubjectKey($subjectName): string {
    $name = strtolower(trim((string)$subjectName));
    $name = str_replace(['&', '_'], [' and ', ' '], $name);
    return preg_replace('/\s+/', ' ', $name);
}

function tabulationOptionalSubjectKey($subjectName): string {
    $name = strtolower(trim((string)$subjectName));

    $compact = preg_replace(
        '/[^a-z0-9]/',
        '',
        $name
    );

    if (strpos($compact, 'biology') !== false) {
        return 'biology';
    }

    if (
        strpos($compact, 'highermath') !== false ||
        strpos($compact, 'highermathematics') !== false
    ) {
        return 'highermath';
    }

    if (
        strpos($compact, 'agriculture') !== false ||
        strpos($compact, 'agristudies') !== false ||
        $compact === 'agri'
    ) {
        return 'agriculture';
    }

    return '';
}

function tabulationMarkRowHasActualValue($row): bool {
    if (!is_array($row)) {
        return false;
    }

    foreach (
        ['written_mark', 'mcq_mark', 'practical_mark', 'total_mark']
        as $field
    ) {
        if (!array_key_exists($field, $row)) {
            continue;
        }

        if ((float)$row[$field] != 0.0) {
            return true;
        }
    }

    return false;
}

function isJuniorTabulationExtraSubject($subjectName): bool {
    $name = tabulationSubjectKey($subjectName);

    return (
        strpos($name, 'physical education') !== false ||
        strpos($name, 'agriculture') !== false ||
        strpos($name, 'agri studies') !== false ||
        $name === 'agri'
    );
}

function isSeniorTabulationExtraSubject($subjectName): bool {
    $name = tabulationSubjectKey($subjectName);

    return (
        strpos($name, 'physical education') !== false ||
        strpos($name, 'career education') !== false
    );
}

function isTabulationTotalOnlySubject(array $subject, $className): bool {
    $classNumber = tabulationClassNumber($className);
    $name = (string)($subject['subject_name'] ?? '');

    if (in_array($classNumber, [6, 7, 8], true)) {
        return isJuniorTabulationExtraSubject($name);
    }

    if (in_array($classNumber, [9, 10], true)) {
        return isSeniorTabulationExtraSubject($name);
    }

    return false;
}

function getTabulationPairedSubjectInfo($subjectName) {
    $clean = strtolower(
        preg_replace('/[^a-zA-Z0-9]/', '', (string)$subjectName)
    );

    $group = null;

    if (strpos($clean, 'bangla') !== false) {
        $group = 'bangla';
    } elseif (strpos($clean, 'english') !== false) {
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

function tabulationSafeMark($value): float {
    return ((float)$value === -1.0) ? 0.0 : (float)$value;
}

function tabulationRowHasAbsent($row): bool {
    if (!is_array($row)) {
        return false;
    }

    foreach (['written_mark', 'mcq_mark', 'practical_mark'] as $key) {
        if (
            isset($row[$key]) &&
            (float)$row[$key] === -1.0
        ) {
            return true;
        }
    }

    return false;
}

function tabulationGradePoint($mark, $fullMark): float {
    $mark = (float)$mark;
    $fullMark = (float)$fullMark;

    if ($fullMark <= 0) return 0.00;

    $percent = ($mark / $fullMark) * 100;

    if ($percent >= 80) return 5.00;
    if ($percent >= 70) return 4.00;
    if ($percent >= 60) return 3.50;
    if ($percent >= 50) return 3.00;
    if ($percent >= 40) return 2.00;
    if ($percent >= 33) return 1.00;

    return 0.00;
}

function tabulationCheckSubjectPass(
    $wr,
    $wrPass,
    $mcq,
    $mcqPass,
    $prac,
    $pracPass,
    $isCombined
): bool {
    $wr = (float)$wr;
    $mcq = (float)$mcq;
    $prac = (float)$prac;

    $wrPass = (float)$wrPass;
    $mcqPass = (float)$mcqPass;
    $pracPass = (float)$pracPass;

    if ((int)$isCombined === 1) {
        return (
            ($wr + $mcq + $prac) >=
            ($wrPass + $mcqPass + $pracPass)
        );
    }

    if ($wrPass > 0 && $wr < $wrPass) return false;
    if ($mcqPass > 0 && $mcq < $mcqPass) return false;
    if ($pracPass > 0 && $prac < $pracPass) return false;

    return true;
}

function getTabulationFinalSubjectMarks(
    array $marksByExam,
    int $studentId,
    int $subjectId,
    int $examId,
    $prevExamId,
    string $resultType
): array {
    $current =
        $marksByExam[$examId][$studentId][$subjectId]
        ?? null;

    $previous = null;

    if (
        $resultType === 'grand_final' &&
        !empty($prevExamId)
    ) {
        $previous =
            $marksByExam[(int)$prevExamId][$studentId][$subjectId]
            ?? null;
    }

    $hasAbsent =
        tabulationRowHasAbsent($current) ||
        tabulationRowHasAbsent($previous);

    $currentWr = tabulationSafeMark(
        $current['written_mark'] ?? 0
    );

    $currentMcq = tabulationSafeMark(
        $current['mcq_mark'] ?? 0
    );

    $currentPrac = tabulationSafeMark(
        $current['practical_mark'] ?? 0
    );

    if ($resultType === 'grand_final') {
        if ($current && $previous) {
            $wr = (
                $currentWr +
                tabulationSafeMark(
                    $previous['written_mark'] ?? 0
                )
            ) / 2;

            $mcq = (
                $currentMcq +
                tabulationSafeMark(
                    $previous['mcq_mark'] ?? 0
                )
            ) / 2;

            $prac = (
                $currentPrac +
                tabulationSafeMark(
                    $previous['practical_mark'] ?? 0
                )
            ) / 2;
        } else {
            $wr = $currentWr;
            $mcq = $currentMcq;
            $prac = $currentPrac;
        }

        $total = round($wr + $mcq + $prac);
    } else {
        $wr = $currentWr;
        $mcq = $currentMcq;
        $prac = $currentPrac;
        $total = $wr + $mcq + $prac;
    }

    return [
        'wr' => $wr,
        'mcq' => $mcq,
        'prac' => $prac,
        'total' => $total,
        'has_absent' => $hasAbsent,
        'exists' => (bool)$current,
    ];
}

/*
|--------------------------------------------------------------------------
| OPTIONAL / 4TH SUBJECT MARK RESOLVER FOR TABULATION
|--------------------------------------------------------------------------
*/
function getTabulationFinalSubjectMarksResolved(
    array $marksByExam,
    int $studentId,
    array $subject,
    int $examId,
    $prevExamId,
    string $resultType,
    bool $isOptionalCandidate
): array {
    $subjectId = (int)($subject['id'] ?? 0);

    $exact = getTabulationFinalSubjectMarks(
        $marksByExam,
        $studentId,
        $subjectId,
        $examId,
        $prevExamId,
        $resultType
    );

    if (!$isOptionalCandidate) {
        return $exact;
    }

    $exactCurrent =
        $marksByExam[$examId][$studentId][$subjectId]
        ?? null;

    if (tabulationMarkRowHasActualValue($exactCurrent)) {
        return $exact;
    }

    $wantedKey = tabulationOptionalSubjectKey(
        (string)($subject['subject_name'] ?? '')
    );

    if ($wantedKey === '') {
        return $exact;
    }

    $studentExamRows =
        $marksByExam[$examId][$studentId]
        ?? [];

    foreach ($studentExamRows as $candidateSubjectId => $candidateRow) {
        if (!tabulationMarkRowHasActualValue($candidateRow)) {
            continue;
        }

        $candidateKey = tabulationOptionalSubjectKey(
            (string)($candidateRow['source_subject_name'] ?? '')
        );

        if ($candidateKey !== $wantedKey) {
            continue;
        }

        return getTabulationFinalSubjectMarks(
            $marksByExam,
            $studentId,
            (int)$candidateSubjectId,
            $examId,
            $prevExamId,
            $resultType
        );
    }

    return $exact;
}

function calculateTabulationStudentResult(
    array $subjects,
    array $marksByExam,
    array $student,
    int $examId,
    $prevExamId,
    string $resultType,
    string $className,
    string $sectionGroup = 'Common'
): array {
    $classNumber = tabulationClassNumber($className);
    $studentId = (int)$student['id'];

    $optionalSubjectId = (int)(
        $student['optional_subject_id']
        ?? 0
    );

    $resolvedOptionalSubjectId = (int)(
        $student['resolved_optional_subject_id']
        ?? 0
    );

    $optionalSubjectName = trim(
        (string)(
            $student['optional_subject_name']
            ?? ''
        )
    );

    if (
        $optionalSubjectName === '' &&
        $optionalSubjectId > 0
    ) {
        foreach ($subjects as $optionalSubjectCandidate) {
            if (
                (int)($optionalSubjectCandidate['id'] ?? 0)
                === $optionalSubjectId
            ) {
                $optionalSubjectName = (string)(
                    $optionalSubjectCandidate['subject_name']
                    ?? ''
                );
                break;
            }
        }
    }

    $optionalSubjectKey =
        tabulationOptionalSubjectKey(
            $optionalSubjectName
        );

    $normalizedSectionGroup =
        normalizeTabulationGroup(
            $sectionGroup
        );

    if (
        $optionalSubjectKey === ''
        &&
        in_array(
            $normalizedSectionGroup,
            ['Commerce', 'Arts'],
            true
        )
    ) {
        $optionalSubjectKey = 'agriculture';
    }

    $processed = [];
    $totalMarks = 0.0;
    $gpaSum = 0.0;
    $isFail = false;

    // ============================================================
    // NEW: Fail subject visual underline-এর জন্য
    // ============================================================
    $failedSubjectIds = [];

    $optionalBonusMark = 0.0;
    $optionalBonusGp = 0.0;
    $optionalBonusApplied = false;

    foreach ($subjects as $subject) {
        $subjectId = (int)$subject['id'];

        if (in_array($subjectId, $processed, true)) {
            continue;
        }

        $subjectOptionalKey =
            tabulationOptionalSubjectKey(
                (string)($subject['subject_name'] ?? '')
            );

        $isOptionalCandidate = (
            in_array($classNumber, [9, 10], true)
            &&
            (
                (
                    $resolvedOptionalSubjectId > 0
                    &&
                    $resolvedOptionalSubjectId === $subjectId
                )
                ||
                (
                    $resolvedOptionalSubjectId === 0
                    &&
                    $optionalSubjectId > 0
                    &&
                    $optionalSubjectId === $subjectId
                )
                ||
                (
                    $resolvedOptionalSubjectId === 0
                    &&
                    $optionalSubjectKey !== ''
                    &&
                    $subjectOptionalKey === $optionalSubjectKey
                )
            )
            &&
            !isSeniorTabulationExtraSubject(
                (string)($subject['subject_name'] ?? '')
            )
        );

        $data = getTabulationFinalSubjectMarksResolved(
            $marksByExam,
            $studentId,
            $subject,
            $examId,
            $prevExamId,
            $resultType,
            $isOptionalCandidate
        );

        $pairInfo = getTabulationPairedSubjectInfo(
            $subject['subject_name']
        );

        $partner = null;
        $partnerSubject = null;

        if ($pairInfo && (int)$pairInfo['part'] === 1) {
            foreach ($subjects as $subject2) {
                if ((int)$subject2['id'] === $subjectId) {
                    continue;
                }

                $pairInfo2 = getTabulationPairedSubjectInfo(
                    $subject2['subject_name']
                );

                if (
                    $pairInfo2 &&
                    $pairInfo2['group'] === $pairInfo['group'] &&
                    (int)$pairInfo2['part'] === 2
                ) {
                    $partnerSubject = $subject2;

                    $partner = getTabulationFinalSubjectMarks(
                        $marksByExam,
                        $studentId,
                        (int)$subject2['id'],
                        $examId,
                        $prevExamId,
                        $resultType
                    );

                    $processed[] = (int)$subject2['id'];
                    break;
                }
            }
        }

        $processed[] = $subjectId;

        // Bangla/English দুই paper = GPA-তে এক subject.
        if ($partner && $partnerSubject) {
            $combinedTotal =
                (float)$data['total'] +
                (float)$partner['total'];

            $combinedFull =
                (float)$subject['full_mark'] +
                (float)$partnerSubject['full_mark'];

            $subFail =
                !empty($data['has_absent']) ||
                !empty($partner['has_absent']);

            if (in_array($classNumber, [9, 10], true)) {
                $totalWr =
                    (float)$data['wr'] +
                    (float)$partner['wr'];

                $totalMcq =
                    (float)$data['mcq'] +
                    (float)$partner['mcq'];

                if (
                    stripos(
                        (string)$subject['subject_name'],
                        'Bangla'
                    ) !== false
                ) {
                    if ($totalMcq < 20 || $totalWr < 46) {
                        $subFail = true;
                    }
                } elseif (
                    stripos(
                        (string)$subject['subject_name'],
                        'English'
                    ) !== false
                ) {
                    if ($combinedTotal < 66) {
                        $subFail = true;
                    }
                }
            }

            $gp = $subFail
                ? 0.00
                : tabulationGradePoint(
                    $combinedTotal,
                    $combinedFull
                );

            if ($subFail || $gp == 0.00) {
                $isFail = true;

                // NEW: combined fail হলে দুই paper-এই underline
                $failedSubjectIds[$subjectId] = true;
                $failedSubjectIds[(int)$partnerSubject['id']] = true;
            }

            $totalMarks += $combinedTotal;
            $gpaSum += $gp;

            continue;
        }

        // Class 6-8
        if (in_array($classNumber, [6, 7, 8], true)) {
            if (
                isJuniorTabulationExtraSubject(
                    $subject['subject_name']
                )
            ) {
                continue;
            }

            $gp = !empty($data['has_absent'])
                ? 0.00
                : tabulationGradePoint(
                    $data['total'],
                    $subject['full_mark']
                );

            if (
                !empty($data['has_absent']) ||
                $gp == 0.00
            ) {
                $isFail = true;

                // NEW
                $failedSubjectIds[$subjectId] = true;
            }

            $totalMarks += (float)$data['total'];
            $gpaSum += $gp;

            continue;
        }

        // Class 9-10
        if (in_array($classNumber, [9, 10], true)) {
            $isExtra =
                isSeniorTabulationExtraSubject(
                    $subject['subject_name']
                );

            $isOptional = (
                !$isExtra &&
                $isOptionalCandidate
            );

            $subFail =
                !empty($data['has_absent']) ||
                !tabulationCheckSubjectPass(
                    $data['wr'],
                    $subject['wr_pass'] ?? 0,
                    $data['mcq'],
                    $subject['mcq_pass'] ?? 0,
                    $data['prac'],
                    $subject['prac_pass'] ?? 0,
                    $subject['is_combined_pass'] ?? 0
                );

            if (!empty($data['has_absent'])) {
                $isFail = true;
            }

            $gp = $subFail
                ? 0.00
                : tabulationGradePoint(
                    $data['total'],
                    $subject['full_mark']
                );

            // NEW:
            // Required component fail / subject GP 0 হলে underline.
            // Optional subject fail হলেও visual indication থাকবে।
            if ($subFail || $gp == 0.00) {
                $failedSubjectIds[$subjectId] = true;
            }

            if ($isExtra) {
                continue;
            }

            if ($isOptional) {
                if (!$optionalBonusApplied) {
                    if (!$subFail) {
                        $optionalBonusMark = max(
                            0,
                            (float)$data['total'] - 40
                        );

                        $optionalBonusGp = max(
                            0,
                            $gp - 2.00
                        );
                    } else {
                        $optionalBonusMark = 0.00;
                        $optionalBonusGp = 0.00;
                    }

                    $optionalBonusApplied = true;
                }

                continue;
            }

            if ($gp == 0.00) {
                $isFail = true;
            }

            $totalMarks += (float)$data['total'];
            $gpaSum += $gp;
        }
    }

    if (in_array($classNumber, [9, 10], true)) {
        $totalMarks += $optionalBonusMark;
        $gpaSum += $optionalBonusGp;
        $gpa = $gpaSum / 9;
    } else {
        $gpa = $gpaSum / 7;
    }

    if ($gpa > 5.00) {
        $gpa = 5.00;
    }

    return [
        'total' => $totalMarks,
        'gpa' => $gpa,
        'is_fail' => $isFail,
        'optional_bonus_mark' => $optionalBonusMark,
        'optional_bonus_gp' => $optionalBonusGp,

        // NEW: display-only fail subject list
        'failed_subject_ids' => $failedSubjectIds,
    ];
}

if(isset($_POST['search'])) {

    $req_class = $_POST['class_name'];
    $req_section = $_POST['section_name'];

    // 🛡️ সিকিউরিটি চেক
    if(isset($_SESSION['user_type']) && $_SESSION['user_type'] != 'admin') {
        $teacher_id = $_SESSION['user_id'];
        $teacher_name = $_SESSION['username'];

        $chk_sql = "SELECT * FROM class_teachers WHERE (teacher_id = ? OR teacher_id = ?) AND class_name = ? AND section_name = ?";
        $chk_stmt = $pdo_result->prepare($chk_sql);
        $chk_stmt->execute([$teacher_id, $teacher_name, $req_class, $req_section]);

        if($chk_stmt->rowCount() == 0) {
            echo "<div class='container mt-5'><div class='alert alert-danger text-center'>
                <h3><i class='fas fa-lock'></i> অ্যাক্সেস ডিনাইড!</h3>
                <p>দুঃখিত! আপনি <b>ক্লাস $req_class (সেকশন: $req_section)</b> এর শ্রেণি শিক্ষক নন।</p>
                <a href='index.php' class='btn btn-dark'>ড্যাশবোর্ডে ফিরে যান</a>
            </div></div>";
            exit;
        }
    }

    $exam_id = $_POST['exam_id'];
    $prev_exam_id = $_POST['prev_exam_id'] ?? null;
    $result_type = $_POST['result_type'];
    $class_name = $req_class;
    $section_name = $req_section;

    $class_number = (int)preg_replace('/[^0-9]/', '', (string)$class_name);

    if (in_array($class_number, [9, 10], true)) {
        $section_group =
            detectTabulationGroupFromSection(
                $section_name
            );

        if ($section_group === '') {
            try {
                $group_stmt = $pdo_result->prepare(
                    "SELECT group_name
                     FROM class_teachers
                     WHERE
                        (
                            TRIM(class_name) = ?
                            OR TRIM(class_name) = ?
                            OR CAST(class_name AS UNSIGNED) = ?
                        )
                       AND TRIM(section_name) = ?
                       AND group_name IN ('Science', 'Commerce', 'Arts')
                     ORDER BY id DESC
                     LIMIT 1"
                );

                $group_stmt->execute([
                    (string)$class_number,
                    'Class ' . $class_number,
                    $class_number,
                    $section_name
                ]);

                $section_group =
                    normalizeTabulationGroup(
                        $group_stmt->fetchColumn()
                    );
            } catch (Exception $e) {
                $section_group = 'Common';
            }
        }
    }

    // ১. সাবজেক্ট আনা
    $sub_sql = "SELECT * FROM $db_res.subjects WHERE class_name = :cls ORDER BY id ASC";
    $stmt = $pdo_result->prepare($sub_sql);
    $stmt->execute([':cls' => $class_name]);
    $subjects = $stmt->fetchAll();

    if (in_array($class_number, [9, 10], true)) {
        $subjects = array_values(array_filter(
            $subjects,
            function ($subject) use ($section_group) {
                return isTabulationSubjectAllowedForGroup(
                    $subject['subject_name'],
                    $section_group
                );
            }
        ));
    }

    // Bangla-II order fix
    $bangla_first_index = null;
    $bangla_second_index = null;

    foreach ($subjects as $index => $subject) {
        $normalized_name = strtolower(
            preg_replace('/[^a-z0-9]/i', '', $subject['subject_name'])
        );

        if (in_array($normalized_name, [
            'banglai',
            'bangla1',
            'bangla1st',
            'banglafirst',
            'banglafirstpaper'
        ], true)) {
            $bangla_first_index = $index;
        }

        if (in_array($normalized_name, [
            'banglaii',
            'bangla2',
            'bangla2nd',
            'banglasecond',
            'banglasecondpaper'
        ], true)) {
            $bangla_second_index = $index;
        }
    }

    if (
        $bangla_first_index !== null &&
        $bangla_second_index !== null &&
        $bangla_second_index !== ($bangla_first_index + 1)
    ) {
        $bangla_second_subject = $subjects[$bangla_second_index];

        array_splice($subjects, $bangla_second_index, 1);

        if ($bangla_second_index < $bangla_first_index) {
            $bangla_first_index--;
        }

        array_splice(
            $subjects,
            $bangla_first_index + 1,
            0,
            [$bangla_second_subject]
        );
    }

    // Commerce subject order fix
    $business_entrepreneurship_index = null;
    $agri_subject_index = null;

    foreach ($subjects as $index => $subject) {
        $normalized_name = strtolower(
            preg_replace('/[^a-z0-9]/i', '', $subject['subject_name'])
        );

        if (
            strpos($normalized_name, 'businessentrepreneurship') !== false ||
            $normalized_name === 'entrepreneurship'
        ) {
            $business_entrepreneurship_index = $index;
        }

        if (
            strpos($normalized_name, 'agristudies') !== false ||
            strpos($normalized_name, 'agriculture') !== false ||
            $normalized_name === 'agri'
        ) {
            $agri_subject_index = $index;
        }
    }

    if (
        $business_entrepreneurship_index !== null &&
        $agri_subject_index !== null &&
        $agri_subject_index !== ($business_entrepreneurship_index + 1)
    ) {
        $agri_subject = $subjects[$agri_subject_index];

        array_splice($subjects, $agri_subject_index, 1);

        if ($agri_subject_index < $business_entrepreneurship_index) {
            $business_entrepreneurship_index--;
        }

        array_splice(
            $subjects,
            $business_entrepreneurship_index + 1,
            0,
            [$agri_subject]
        );
    }

    // ২. স্টুডেন্ট আনা
    $stu_sql = "SELECT
                    id,
                    name,
                    section,
                    roll_number,
                    optional_subject_id
                FROM $db_att.students
                WHERE
                    (
                        TRIM(class) = :cls1
                        OR TRIM(class) = :cls2
                        OR CAST(class AS UNSIGNED) = :clsnum
                    )
                  AND TRIM(section) = :sec
                ORDER BY
                    CAST(roll_number AS UNSIGNED) ASC,
                    roll_number ASC";

    $stmt = $pdo_att->prepare($stu_sql);

    $stmt->execute([
        ':cls1' => (string)$class_number,
        ':cls2' => 'Class ' . $class_number,
        ':clsnum' => $class_number,
        ':sec' => $section_name
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $optionalIds = [];

    foreach ($students as $studentRow) {
        $oid = (int)($studentRow['optional_subject_id'] ?? 0);

        if ($oid > 0) {
            $optionalIds[$oid] = $oid;
        }
    }

    $optionalSubjectNameById = [];

    if (!empty($optionalIds)) {
        $idList = array_values($optionalIds);

        $placeholders = implode(
            ',',
            array_fill(0, count($idList), '?')
        );

        try {
            $optNameStmt = $pdo_result->prepare(
                "SELECT id, subject_name
                 FROM $db_res.subjects
                 WHERE id IN ($placeholders)"
            );

            $optNameStmt->execute($idList);

            foreach (
                $optNameStmt->fetchAll(PDO::FETCH_ASSOC)
                as $optionalSubjectRow
            ) {
                $optionalSubjectNameById[
                    (int)$optionalSubjectRow['id']
                ] = trim(
                    (string)$optionalSubjectRow['subject_name']
                );
            }
        } catch (Throwable $e) {
            error_log(
                'Tabulation optional subject name resolver: '
                . $e->getMessage()
            );
        }
    }

    $currentOptionalSubjectIdByKey = [];

    foreach ($subjects as $currentSubjectRow) {
        $currentKey =
            tabulationOptionalSubjectKey(
                (string)(
                    $currentSubjectRow['subject_name']
                    ?? ''
                )
            );

        if (
            $currentKey !== ''
            &&
            !isset(
                $currentOptionalSubjectIdByKey[$currentKey]
            )
        ) {
            $currentOptionalSubjectIdByKey[
                $currentKey
            ] = (int)$currentSubjectRow['id'];
        }
    }

    foreach ($students as &$studentRow) {
        $oid = (int)(
            $studentRow['optional_subject_id']
            ?? 0
        );

        $savedOptionalName =
            $optionalSubjectNameById[$oid]
            ?? '';

        $savedOptionalKey =
            tabulationOptionalSubjectKey(
                $savedOptionalName
            );

        $resolvedOptionalId = 0;

        foreach ($subjects as $currentSubjectRow) {
            if (
                $oid > 0
                &&
                (int)$currentSubjectRow['id'] === $oid
            ) {
                $resolvedOptionalId = $oid;

                if ($savedOptionalName === '') {
                    $savedOptionalName =
                        (string)(
                            $currentSubjectRow['subject_name']
                            ?? ''
                        );

                    $savedOptionalKey =
                        tabulationOptionalSubjectKey(
                            $savedOptionalName
                        );
                }

                break;
            }
        }

        if (
            $resolvedOptionalId === 0
            &&
            $savedOptionalKey !== ''
            &&
            isset(
                $currentOptionalSubjectIdByKey[
                    $savedOptionalKey
                ]
            )
        ) {
            $resolvedOptionalId =
                (int)$currentOptionalSubjectIdByKey[
                    $savedOptionalKey
                ];
        }

        $studentSectionGroup =
            detectTabulationGroupFromSection(
                (string)(
                    $studentRow['section']
                    ?? $section_name
                )
            );

        if ($studentSectionGroup === '') {
            $studentSectionGroup = $section_group;
        }

        if (
            $resolvedOptionalId === 0
            &&
            in_array(
                normalizeTabulationGroup(
                    $studentSectionGroup
                ),
                ['Commerce', 'Arts'],
                true
            )
            &&
            isset(
                $currentOptionalSubjectIdByKey[
                    'agriculture'
                ]
            )
        ) {
            $savedOptionalKey = 'agriculture';

            $resolvedOptionalId =
                (int)$currentOptionalSubjectIdByKey[
                    'agriculture'
                ];
        }

        $studentRow['optional_subject_name'] =
            $savedOptionalName;

        $studentRow['resolved_optional_subject_id'] =
            $resolvedOptionalId;
    }

    unset($studentRow);

    // ৩. মার্ক আনা
    if($result_type == 'grand_final' && !empty($prev_exam_id)) {
        $mark_sql = "SELECT
                        m.*,
                        s.subject_name AS source_subject_name
                     FROM $db_res.marks m
                     LEFT JOIN $db_res.subjects s
                        ON s.id = m.subject_id
                     WHERE m.exam_id IN (:eid1, :eid2)
                       AND m.class_name = :cls";
        $stmt = $pdo_result->prepare($mark_sql);
        $stmt->execute([
            ':eid1' => $exam_id,
            ':eid2' => $prev_exam_id,
            ':cls' => $class_name
        ]);
    } else {
        $mark_sql = "SELECT
                        m.*,
                        s.subject_name AS source_subject_name
                     FROM $db_res.marks m
                     LEFT JOIN $db_res.subjects s
                        ON s.id = m.subject_id
                     WHERE m.exam_id = :eid
                       AND m.class_name = :cls";
        $stmt = $pdo_result->prepare($mark_sql);
        $stmt->execute([
            ':eid' => $exam_id,
            ':cls' => $class_name
        ]);
    }

    $all_marks = $stmt->fetchAll();

    $marks_by_exam = [];

    foreach($all_marks as $m) {
        $sid = (int)$m['student_id'];
        $subid = (int)$m['subject_id'];
        $markExamId = (int)$m['exam_id'];

        $marks_by_exam[$markExamId][$sid][$subid] = $m;

        if(!isset($marks_array[$sid][$subid])) {
            $marks_array[$sid][$subid] = [
                'cq' => 0,
                'mcq' => 0,
                'prac' => 0,
                'total' => 0
            ];
        }

        $marks_array[$sid][$subid]['cq'] += ($m['written_mark'] ?? 0);
        $marks_array[$sid][$subid]['mcq'] += ($m['mcq_mark'] ?? 0);
        $marks_array[$sid][$subid]['prac'] += ($m['practical_mark'] ?? 0);
        $marks_array[$sid][$subid]['total'] += ($m['total_mark'] ?? 0);
    }
}

function getGradeFromScore($obtained, $full_mark, $pdo) {
    if($full_mark <= 0) return ['grade' => 'N/A', 'point' => 0.00];

    $pct = round(($obtained / $full_mark) * 100);

    $stmt = $pdo->prepare(
        "SELECT * FROM grading_system
         WHERE :p BETWEEN min_mark AND max_mark
         LIMIT 1"
    );

    $stmt->execute([':p' => $pct]);
    $res = $stmt->fetch();

    if($res) {
        return [
            'grade' => $res['letter_grade'],
            'point' => $res['grade_point']
        ];
    }

    return ['grade' => 'F', 'point' => 0.00];
}
// Single Exam display only (Class 6–10). Grand Final uses the original table.
$compact_single_tabulation = ($result_type === 'single') &&
    in_array(tabulationClassNumber($class_name), [6, 7, 8, 9, 10], true);

$single_display_columns = [];
$single_pair_ids = [];

if ($compact_single_tabulation) {
    foreach ($subjects as $sub) {
        $pair = getTabulationPairedSubjectInfo($sub['subject_name']);
        if ($pair) {
            $single_pair_ids[$pair['group']][$pair['part']] = (int)$sub['id'];
        }
    }

    foreach ($subjects as $sub) {
        $id = (int)$sub['id'];
        $pair = getTabulationPairedSubjectInfo($sub['subject_name']);
        $name = tabulationSubjectKey($sub['subject_name']);
        $is_ict = strpos($name, 'ict') !== false ||
            strpos($name, 'information and communication technology') !== false;

        if ($pair) {
            $group = $pair['group'];
            $columns = $group === 'bangla' ? ['cq', 'mcq'] : ['cq'];
            $has_both = isset($single_pair_ids[$group][1], $single_pair_ids[$group][2]);

            // Combined display totals appear once, after the second paper.
            if (!$has_both || (int)$pair['part'] === 2) {
                if ($group === 'bangla') {
                    $columns[] = 'pair_cq';
                    $columns[] = 'pair_mcq';
                    $columns[] = 'pair_total';
                } else {
                    $columns[] = 'pair_cq';
                }
            }
        } elseif ($is_ict) {
            $columns = ['cq', 'mcq', 'prac', 'ict_total'];
        } elseif (isTabulationTotalOnlySubject($sub, $class_name)) {
            $columns = ['total'];
        } else {
            $columns = ['cq', 'mcq'];
            if (shouldShowTabulationPractical($sub, $class_name)) {
                $columns[] = 'prac';
            }
            $columns[] = 'total';
        }

        $single_display_columns[$id] = $columns;
    }
}

?>

<!DOCTYPE html>
<html>
<head>
    <title>Tabulation Sheet</title>

    <style>
        body {
            background: white;
            font-family: 'Times New Roman', sans-serif;
            padding: 20px;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .table-bordered th,
        .table-bordered td {
            border: 1px solid #000 !important;
            vertical-align: middle;
            text-align: center;
            padding: 3px;
            font-size: 11px;
        }

        .head-dark {
            background-color: #f2f2f2;
            font-weight: bold;
        }

        /* =========================================================
           NEW: Fail subject number visual indication
           ========================================================= */
        .tabulation-fail-mark {
            color: #dc0000 !important;
            font-weight: 900 !important;
            text-decoration-line: underline !important;
            text-decoration-color: #dc0000 !important;
            text-decoration-thickness: 2px !important;
            text-underline-offset: 2px !important;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            @page {
                size: legal landscape;
                margin: 5mm;
            }

            body {
                padding: 0;
                font-size: 10px;
            }

            .table-bordered th,
            .table-bordered td {
                font-size: 9px !important;
                padding: 2px !important;
            }

            .card {
                border: none !important;
                box-shadow: none !important;
            }

            /* Print-এও fail underline থাকবে */
            .tabulation-fail-mark {
                color: #dc0000 !important;
                font-weight: 900 !important;
                text-decoration: underline !important;
                text-decoration-thickness: 2px !important;
            }
        }
    </style>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
</head>

<body>

<div class="container-fluid">
    <?php if(!empty($students)): ?>

    <div class="text-end mb-2 no-print">
        <button
            onclick="window.print()"
            class="btn btn-success fw-bold"
        >
            <i class="fas fa-print"></i>
            প্রিন্ট করুন
        </button>
    </div>

    <div class="text-center mb-3">
        <h3 class="m-0 fw-bold text-uppercase">
            BM UNION SCHOOL & COLLEGE
        </h3>

        <p class="m-0 fw-bold small">
            Bandar, Narayanganj
        </p>

        <h6 class="mt-1 text-decoration-underline fw-bold">
            TABULATION SHEET
            (<?php echo ucfirst(str_replace('_', ' ', $result_type)); ?>)
        </h6>

        <p class="m-0 small">
            <strong>Class:</strong>
            <?php echo $class_name; ?>

            |

            <strong>Section:</strong>
            <?php echo $section_name; ?>
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-sm mb-0">
            <thead class="head-dark">
                <tr>
                    <th rowspan="2" style="width: 120px;">
                        Student Info
                    </th>

                    <?php foreach($subjects as $sub):
                        $display_full =
                            ($result_type == 'grand_final')
                                ? $sub['full_mark'] * 2
                                : $sub['full_mark'];

                        $total_only =
                            isTabulationTotalOnlySubject(
                                $sub,
                                $class_name
                            );

                        $show_practical =
                            shouldShowTabulationPractical(
                                $sub,
                                $class_name
                            );

                        $colspan = $total_only
                            ? 1
                            : ($show_practical ? 5 : 4);

                        if ($compact_single_tabulation) {
                            $colspan = count($single_display_columns[(int)$sub['id']]);
                        }
                    ?>
                        <th
                            colspan="<?php echo $colspan; ?>"
                            class="text-uppercase"
                            style="border-bottom: 2px solid #000;"
                        >
                            <?php echo substr($sub['subject_name'], 0, 10); ?>

                            <br>

                            <span
                                class="fw-normal"
                                style="font-size: 9px;"
                            >
                                (FM: <?php echo $display_full; ?>)
                            </span>
                        </th>
                    <?php endforeach; ?>

                    <th
                        rowspan="2"
                        style="background-color: #eee;"
                    >
                        Total
                    </th>

                    <th rowspan="2">
                        GPA
                    </th>
                </tr>

                <tr>
                    <?php foreach($subjects as $sub):
                        $total_only =
                            isTabulationTotalOnlySubject(
                                $sub,
                                $class_name
                            );

                        $show_practical =
                            shouldShowTabulationPractical(
                                $sub,
                                $class_name
                            );
                    ?>
                        <?php if ($compact_single_tabulation): ?>
                            <?php foreach ($single_display_columns[(int)$sub['id']] as $column): ?>
                                <?php if ($column === 'pair_cq'): ?>
                                    <th style="background-color: #ddd;">
                                        <?php echo getTabulationPairedSubjectInfo($sub['subject_name'])['group'] === 'bangla' ? 'T(CQ)' : 'T'; ?>
                                    </th>
                                <?php elseif ($column === 'pair_mcq'): ?>
                                    <th style="background-color: #ddd;">T(MCQ)</th>
                                <?php elseif (in_array($column, ['total', 'pair_total', 'ict_total'], true)): ?>
                                    <th style="background-color: #ddd;">T</th>
                                <?php elseif ($column === 'prac'): ?>
                                    <th>P</th>
                                <?php elseif ($column === 'mcq'): ?>
                                    <th>MCQ</th>
                                <?php else: ?>
                                    <th>CQ</th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php elseif($total_only): ?>
                            <th style="background-color: #ddd;">
                                T
                            </th>
                        <?php else: ?>
                            <th>CQ</th>
                            <th>MCQ</th>

                            <?php if($show_practical): ?>
                                <th>P</th>
                            <?php endif; ?>

                            <th style="background-color: #ddd;">
                                T
                            </th>

                            <th style="background-color: #d1ecf1;">
                                Av
                            </th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php foreach($students as $stu): ?>
                <?php
                    $sid = (int)$stu['id'];

                    $student_result =
                        calculateTabulationStudentResult(
                            $subjects,
                            $marks_by_exam,
                            $stu,
                            (int)$exam_id,
                            $prev_exam_id,
                            (string)$result_type,
                            (string)$class_name,
                            (string)$section_group
                        );

                    $display_total =
                        (float)$student_result['total'];

                    $final_gpa =
                        (float)$student_result['gpa'];

                    // NEW
                    $failed_subject_ids =
                        $student_result['failed_subject_ids']
                        ?? [];

                    $divisor =
                        ($result_type == 'grand_final')
                            ? 2
                            : 1;
                ?>

                <tr>
                    <td class="text-start ps-1">
                        <div class="fw-bold">
                            <?php echo $stu['name']; ?>
                        </div>

                        <div
                            class="text-muted"
                            style="font-size: 10px;"
                        >
                            Rl:
                            <?php echo $stu['roll_number']; ?>
                        </div>

                        <!-- Optional Debug:
                             saved_id=<?= (int)($stu['optional_subject_id'] ?? 0) ?>
                             resolved_id=<?= (int)($stu['resolved_optional_subject_id'] ?? 0) ?>
                             saved_name=<?= htmlspecialchars((string)($stu['optional_subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        -->
                    </td>

                    <?php foreach($subjects as $sub): ?>
                        <?php
                            $sub_id = (int)$sub['id'];

                            // NEW: এই subject fail কি না
                            $is_subject_fail =
                                !empty(
                                    $failed_subject_ids[$sub_id]
                                );

                            $fail_mark_class =
                                $is_subject_fail
                                    ? 'tabulation-fail-mark'
                                    : '';

                            $total_only =
                                isTabulationTotalOnlySubject(
                                    $sub,
                                    $class_name
                                );

                            $show_practical =
                                shouldShowTabulationPractical(
                                    $sub,
                                    $class_name
                                );

                            if ($compact_single_tabulation) {
                                $columns = $single_display_columns[$sub_id];
                                $current_mark = $marks_array[$sid][$sub_id] ?? null;
                                $pair_info = getTabulationPairedSubjectInfo($sub['subject_name']);
                                $is_ict_display = in_array('ict_total', $columns, true);

                                foreach ($columns as $column) {
                                    if (in_array($column, ['pair_cq', 'pair_mcq', 'pair_total'], true)) {
                                        $components = $column === 'pair_total'
                                            ? ['cq', 'mcq']
                                            : [$column === 'pair_cq' ? 'cq' : 'mcq'];
                                        $pair_sum = 0.0;
                                        $pair_has_marks = false;
                                        $pair_failed = false;

                                        foreach ($single_pair_ids[$pair_info['group']] ?? [] as $pair_id) {
                                            $pair_mark = $marks_array[$sid][$pair_id] ?? null;
                                            if ($pair_mark !== null) {
                                                $pair_has_marks = true;
                                                foreach ($components as $component) {
                                                    $pair_sum += tabulationSafeMark($pair_mark[$component] ?? 0);
                                                }
                                            }
                                            if (!empty($failed_subject_ids[$pair_id])) {
                                                $pair_failed = true;
                                            }
                                        }

                                        $pair_class = $pair_failed ? 'tabulation-fail-mark' : '';
                                        if ($pair_has_marks) {
                                            echo "<td class='{$pair_class}' style='background:#f9f9f9; font-weight:bold;'>"
                                                . $pair_sum . "</td>";
                                        } else {
                                            echo "<td>-</td>";
                                        }
                                    } elseif ($current_mark === null) {
                                        echo "<td>-</td>";
                                    } elseif ($column === 'ict_total') {
                                        $value = tabulationSafeMark($current_mark['cq'] ?? 0)
                                            + tabulationSafeMark($current_mark['mcq'] ?? 0)
                                            + tabulationSafeMark($current_mark['prac'] ?? 0);
                                        echo "<td class='{$fail_mark_class}' style='background:#f9f9f9; font-weight:bold;'>"
                                            . $value . "</td>";
                                    } elseif ($column === 'total') {
                                        $value = $total_only
                                            ? number_format($current_mark['total'], 0)
                                            : $current_mark['total'];
                                        echo "<td class='{$fail_mark_class}' style='background:#f9f9f9; font-weight:bold;'>"
                                            . $value . "</td>";
                                    } else {
                                        $value = $current_mark[$column] ?? 0;
                                        // Keep the existing ICT component fail indication.
                                        $component_class = $is_ict_display && $value > 0 ? $fail_mark_class : '';
                                        echo "<td class='{$component_class}'>" . ($value > 0 ? $value : '-') . "</td>";
                                    }
                                }

                                continue;
                            }

                            if(isset($marks_array[$sid][$sub_id])) {
                                $m = $marks_array[$sid][$sub_id];

                                $cq = $m['cq'];
                                $mcq = $m['mcq'];
                                $prac = $m['prac'];
                                $obtained = $m['total'];

                                $sub_avg =
                                    $obtained / $divisor;

                                if($total_only) {
                                    echo
                                        "<td class='{$fail_mark_class}'
                                             style='background:#f9f9f9; font-weight:bold;'>"
                                        . number_format($sub_avg, 0)
                                        . "</td>";
                                } else {
                                    echo "<td>"
                                        . ($cq > 0 ? $cq : '-')
                                        . "</td>";

                                    echo "<td>"
                                        . ($mcq > 0 ? $mcq : '-')
                                        . "</td>";

                                    if($show_practical) {
                                        echo "<td>"
                                            . ($prac > 0 ? $prac : '-')
                                            . "</td>";
                                    }

                                    // NEW: Fail হলে Total underline
                                    echo
                                        "<td class='{$fail_mark_class}'
                                             style='background:#f9f9f9; font-weight:bold;'>"
                                        . $obtained
                                        . "</td>";

                                    // NEW: Fail হলে Average underline
                                    echo
                                        "<td class='{$fail_mark_class}'
                                             style='background:#e3f2fd;'>"
                                        . number_format($sub_avg, 0)
                                        . "</td>";
                                }
                            } else {
                                if($total_only) {
                                    echo "<td>-</td>";
                                } else {
                                    echo "<td>-</td><td>-</td>";

                                    if($show_practical) {
                                        echo "<td>-</td>";
                                    }

                                    echo "<td>-</td><td>-</td>";
                                }
                            }
                        ?>
                    <?php endforeach; ?>

                    <td
                        class="fw-bold"
                        style="background: #eee;"
                    >
                        <?php
                        echo number_format(
                            $display_total,
                            0
                        );
                        ?>
                    </td>

                    <td class="fw-bold">
                        <?php
                        echo number_format(
                            $final_gpa,
                            2
                        );
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="mt-4 no-print text-center text-muted small">
        <p>
            কম্পিউটার জেনারেটেড রিপোর্ট |
            স্বাক্ষর অপ্রয়োজনীয়
        </p>
    </div>

    <?php else: ?>
        <div class="alert alert-warning text-center mt-5">
            <h4>কোনো ফলাফল পাওয়া যায়নি!</h4>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
