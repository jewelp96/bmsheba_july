<?php
// ফাইল: Result_system/view_marksheet_print_senior.php
session_start();
error_reporting(0);
include 'db_config.php';
require_once __DIR__ . '/marksheet_present_helper.php';

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

// --- ইনপুট রিসিভ (আপডেট করা হয়েছে) ---
// $_REQUEST ব্যবহার করা হয়েছে যাতে GET (লিংক) এবং POST (ফর্ম) দুটোই কাজ করে
// লিংকে সাধারণত 'class' থাকে, কিন্তু ফর্মে 'class_name' থাকতে পারে, তাই দুটোই চেক করা হচ্ছে
$class_name = trim($_REQUEST['class'] ?? $_REQUEST['class_name'] ?? '');
$section_name = trim($_REQUEST['section'] ?? $_REQUEST['section_name'] ?? '');
$exam_id = $_REQUEST['exam_id'] ?? '';
$prev_exam_id = $_REQUEST['prev_exam_id'] ?? '';
$roll_number = trim($_REQUEST['roll_number'] ?? ''); 
$result_type = $_REQUEST['result_type'] ?? 'single';

// ডিবাগিং: যদি ডাটা না আসে তবে এরর দেখাবে
if(empty($class_name) || empty($section_name) || empty($exam_id)) {
    die("<h3 style='color:red; text-align:center; margin-top:50px;'>
        Error: Missing required parameters!<br>
        Received: Class='$class_name', Section='$section_name', Exam ID='$exam_id'
        </h3>");
}

// --- হেল্পার ফাংশন ---
function getGrade($mark, $full) {
    if ($full <= 0) return 'F';
    $percent = ($mark / $full) * 100;
    if ($percent >= 80) return 'A+'; elseif ($percent >= 70) return 'A'; elseif ($percent >= 60) return 'A-';
    elseif ($percent >= 50) return 'B'; elseif ($percent >= 40) return 'C'; elseif ($percent >= 33) return 'D';
    else return 'F';
}

function getGP($mark, $full) {
    if ($full <= 0) return 0;
    $percent = ($mark / $full) * 100;
    if ($percent >= 80) return 5.00; elseif ($percent >= 70) return 4.00; elseif ($percent >= 60) return 3.50;
    elseif ($percent >= 50) return 3.00; elseif ($percent >= 40) return 2.00; elseif ($percent >= 33) return 1.00;
    else return 0.00;
}

function getMarkValue($row, $keys) {
    if (!$row) return 0;
    foreach ($keys as $key) { if (isset($row[$key]) && $row[$key] !== '') return (float)$row[$key]; }
    return 0;
}

function showMark($value) {
    if ((float)$value === -1.0) {
        return '<span style="color:red; font-weight:bold;">A</span>';
    }
    if ($value === '' || (float)$value === 0.0) return '-';
    return (string)round((float)$value);
}

function calculationMark($value) {
    return ((float)$value === -1.0) ? 0.0 : (float)$value;
}

function hasAbsentMark($row) {
    if (!is_array($row)) return false;

    foreach (['written_mark', 'mcq_mark', 'practical_mark'] as $key) {
        if (isset($row[$key]) && (float)$row[$key] === -1.0) {
            return true;
        }
    }

    return false;
}

function normalizeSubjectName($name) {
    $name = strtolower(trim((string)$name));
    $name = str_replace(['&', '_'], [' and ', ' '], $name);
    $name = preg_replace('/\s+/', ' ', $name);
    return $name;
}

function subjectContainsAny($name, array $keywords) {
    $name = normalizeSubjectName($name);
    foreach ($keywords as $keyword) {
        if (strpos($name, strtolower($keyword)) !== false) {
            return true;
        }
    }
    return false;
}


function detectSeniorGroupFromSection($sectionName) {
    $key = strtoupper(
        preg_replace(
            '/[^A-Z0-9]/i',
            '',
            trim((string)$sectionName)
        )
    );

    // Science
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
    // Current: Hum-A
    // Future-ready: Hum-B / Humanities-B / Arts-B
    if (
        in_array(
            $key,
            [
                'HUMA',
                'HUMB',
                'HUMANITIESA',
                'HUMANITIESB',
                'ARTSA',
                'ARTSB'
            ],
            true
        )
    ) {
        return 'Arts';
    }

    return '';
}

function detectSeniorStudentGroup($pdo_result, $db_res, $student, $exam_id) {
    /*
    |--------------------------------------------------------------------------
    | FINAL GROUP RULE
    |--------------------------------------------------------------------------
    | Class 9-10 group will be determined from SECTION first.
    |
    | SC-A1 / SC-A2       => Science
    | B.S-A / B.S-B/B.S-C => Commerce
    | Hum-A / Hum-B       => Arts/Humanities
    |
    | This prevents old/zero marks rows from another group causing
    | wrong subject display.
    |--------------------------------------------------------------------------
    */
    $sectionGroup = detectSeniorGroupFromSection(
        $student['section'] ?? ''
    );

    if ($sectionGroup !== '') {
        return $sectionGroup;
    }

    // Fallback only for any old/unknown section names.
    $subjectNames = [];

    try {
        $stmt = $pdo_result->prepare("
            SELECT s.subject_name
            FROM {$db_res}.marks m
            INNER JOIN {$db_res}.subjects s
                ON m.subject_id = s.id
            WHERE m.student_id = ?
              AND m.exam_id = ?
              AND (
                    m.written_mark <> 0
                 OR m.mcq_mark <> 0
                 OR m.practical_mark <> 0
                 OR m.total_mark <> 0
              )
        ");

        $stmt->execute([
            $student['id'],
            $exam_id
        ]);

        $subjectNames =
            $stmt->fetchAll(PDO::FETCH_COLUMN);

    } catch (Exception $e) {
        $subjectNames = [];
    }

    if (!empty($student['optional_subject_id'])) {
        try {
            $optStmt = $pdo_result->prepare(
                "SELECT subject_name
                 FROM {$db_res}.subjects
                 WHERE id = ?
                 LIMIT 1"
            );

            $optStmt->execute([
                (int)$student['optional_subject_id']
            ]);

            $optName = $optStmt->fetchColumn();

            if ($optName) {
                $subjectNames[] = $optName;
            }
        } catch (Exception $e) {
        }
    }

    $scienceIndicators = [
        'physics',
        'chemistry',
        'biology',
        'higher math'
    ];

    $commerceIndicators = [
        'accounting',
        'finance',
        'banking',
        'entrepreneurship'
    ];

    $artsIndicators = [
        'history',
        'civics',
        'geography'
    ];

    foreach ($subjectNames as $subjectName) {
        if (
            subjectContainsAny(
                $subjectName,
                $scienceIndicators
            )
        ) {
            return 'Science';
        }
    }

    foreach ($subjectNames as $subjectName) {
        if (
            subjectContainsAny(
                $subjectName,
                $commerceIndicators
            )
        ) {
            return 'Commerce';
        }
    }

    foreach ($subjectNames as $subjectName) {
        if (
            subjectContainsAny(
                $subjectName,
                $artsIndicators
            )
        ) {
            return 'Arts';
        }
    }

    return 'Common';
}

function shouldShowSeniorSubject($subjectName, $studentGroup) {
    $studentGroup = (string)$studentGroup;
    $normalized = normalizeSubjectName($subjectName);

    /*
    |--------------------------------------------------------------------------
    | COMMON SUBJECTS - ALL GROUPS
    |--------------------------------------------------------------------------
    */
    $isCommon = false;

    if (
        subjectContainsAny(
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
                'bangla 1st',
                'bangla 2nd',

                'english-i',
                'english-ii',
                'english-1',
                'english-2',
                'english 1',
                'english 2',
                'english-1st',
                'english-2nd',
                'english 1st',
                'english 2nd',

                'ict',
                'information and communication technology',

                'religion',
                'islam',
                'hindu',
                'buddhist',
                'christian',

                'physical education',
                'physical education and health',
                'physical education & health',

                'career education'
            ]
        )
    ) {
        $isCommon = true;
    }

    if (
        in_array(
            $normalized,
            [
                'math',
                'mathematic',
                'mathematics'
            ],
            true
        )
    ) {
        $isCommon = true;
    }

    if ($isCommon) {
        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | SCIENCE ONLY
    |--------------------------------------------------------------------------
    */
    if ($studentGroup === 'Science') {
        return subjectContainsAny(
            $normalized,
            [
                'bgs',
                'bangladesh and global studies',
                'bangladesh and global',
                'higher math',
                'higher mathematics',
                'biology',
                'chemistry',
                'physics'
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | COMMERCE / BUSINESS STUDIES ONLY
    |--------------------------------------------------------------------------
    | Agri remains in MAIN TABLE.
    |--------------------------------------------------------------------------
    */
    if ($studentGroup === 'Commerce') {
        return subjectContainsAny(
            $normalized,
            [
                'science',
                'general science',
                'accounting',
                'business entrepreneurship',
                'entrepreneurship',
                'finance and banking',
                'finance & banking',
                'finance',
                'banking',
                'agri studies',
                'agriculture',
                'agri'
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ARTS / HUMANITIES ONLY
    |--------------------------------------------------------------------------
    | Agri remains in MAIN TABLE.
    |--------------------------------------------------------------------------
    */
    if ($studentGroup === 'Arts') {
        return subjectContainsAny(
            $normalized,
            [
                'science',
                'general science',
                'civics',
                'geography',
                'history',
                'agri studies',
                'agriculture',
                'agri'
            ]
        );
    }

    // Unknown group: only common subjects.
    return false;
}


function seniorOptionalSubjectKey($subjectName) {
    $name = strtolower(
        trim((string)$subjectName)
    );

    $compact = preg_replace(
        '/[^a-z0-9]/',
        '',
        $name
    );

    if (
        strpos($compact, 'biology') !== false
    ) {
        return 'biology';
    }

    if (
        strpos($compact, 'highermath') !== false
        || strpos($compact, 'highermathematics') !== false
    ) {
        return 'highermath';
    }

    if (
        strpos($compact, 'agriculture') !== false
        || strpos($compact, 'agristudies') !== false
        || $compact === 'agri'
    ) {
        return 'agriculture';
    }

    return $compact;
}

function seniorMarkRowHasActualValue($markRow) {
    if(!is_array($markRow)) {
        return false;
    }

    foreach(
        [
            'written_mark',
            'mcq_mark',
            'practical_mark',
            'total_mark'
        ]
        as $field
    ) {
        if(!array_key_exists($field, $markRow)) {
            continue;
        }

        // 0 ছাড়া যেকোনো value actual input.
        // -1 = Absent, এটাও actual input.
        if((float)$markRow[$field] != 0.0) {
            return true;
        }
    }

    return false;
}

/*
|--------------------------------------------------------------------------
| 4TH / OPTIONAL SUBJECT MARK RESOLVER
|--------------------------------------------------------------------------
| Exact current subject_id-তে mark না থাকলে same Student + Same Exam-এর
| same optional subject-name/key-এর actual saved mark row ব্যবহার করবে।
|--------------------------------------------------------------------------
*/
function loadSeniorOptionalResolvedMark(
    PDO $pdoResult,
    string $dbRes,
    int $studentId,
    int $examId,
    array $currentSubject,
    bool $isOptionalCandidate
) {
    $currentSubjectId =
        (int)($currentSubject['id'] ?? 0);

    // Exact current subject row first.
    $stmt = $pdoResult->prepare(
        "SELECT *
         FROM {$dbRes}.marks
         WHERE student_id = ?
           AND subject_id = ?
           AND exam_id = ?
         LIMIT 1"
    );

    $stmt->execute([
        $studentId,
        $currentSubjectId,
        $examId
    ]);

    $exact = $stmt->fetch(PDO::FETCH_ASSOC);

    // Normal subject অথবা exact optional row-তে actual marks থাকলে
    // আগের behavior-ই থাকবে।
    if(
        !$isOptionalCandidate
        ||
        seniorMarkRowHasActualValue($exact)
    ) {
        return $exact ?: null;
    }

    $wantedKey =
        seniorOptionalSubjectKey(
            (string)(
                $currentSubject['subject_name']
                ?? ''
            )
        );

    if($wantedKey === '') {
        return $exact ?: null;
    }

    /*
     * Student + Exam-এর সব marks row দেখা হবে।
     * Subject name PHP normalizer দিয়ে match হবে।
     */
    $allStmt = $pdoResult->prepare(
        "SELECT
            m.*,
            s.subject_name AS source_subject_name
         FROM {$dbRes}.marks m
         INNER JOIN {$dbRes}.subjects s
            ON s.id = m.subject_id
         WHERE m.student_id = ?
           AND m.exam_id = ?
         ORDER BY m.id DESC"
    );

    $allStmt->execute([
        $studentId,
        $examId
    ]);

    foreach(
        $allStmt->fetchAll(PDO::FETCH_ASSOC)
        as $candidate
    ) {
        $candidateKey =
            seniorOptionalSubjectKey(
                (string)(
                    $candidate['source_subject_name']
                    ?? ''
                )
            );

        if($candidateKey !== $wantedKey) {
            continue;
        }

        if(!seniorMarkRowHasActualValue($candidate)) {
            continue;
        }

        return $candidate;
    }

    return $exact ?: null;
}



/*
|--------------------------------------------------------------------------
| OVERALL POSITION RESULT CALCULATOR
|--------------------------------------------------------------------------
| Only for Class 9-10 overall class-wise ranking.
|
| IMPORTANT:
| - Uses the SAME senior subject/group/optional/pass rules as marksheet.
| - Returns only is_fail + displayed GPA for ranking.
| - Does NOT change/display marksheet subject rows.
|--------------------------------------------------------------------------
*/
function calculateSeniorOverallRankResult(
    PDO $pdo_result,
    string $db_res,
    array $student,
    array $subjects,
    int $exam_id
): array {
    $stu_group = detectSeniorStudentGroup(
        $pdo_result,
        $db_res,
        $student,
        $exam_id
    );

    $student_optional_id =
        isset($student['optional_subject_id'])
            ? (int)$student['optional_subject_id']
            : 0;

    $effective_optional_subject_id = 0;
    $saved_optional_subject_name = '';

    if ($student_optional_id > 0) {
        foreach ($subjects as $candidateSubject) {
            if (
                (int)$candidateSubject['id']
                === $student_optional_id
            ) {
                $effective_optional_subject_id =
                    (int)$candidateSubject['id'];

                $saved_optional_subject_name =
                    (string)$candidateSubject['subject_name'];

                break;
            }
        }

        if ($effective_optional_subject_id === 0) {
            try {
                $optStmt = $pdo_result->prepare(
                    "SELECT subject_name
                     FROM {$db_res}.subjects
                     WHERE id = ?
                     LIMIT 1"
                );

                $optStmt->execute([
                    $student_optional_id
                ]);

                $saved_optional_subject_name =
                    (string)$optStmt->fetchColumn();

            } catch (Throwable $e) {
                $saved_optional_subject_name = '';
            }

            $wantedOptionalKey =
                seniorOptionalSubjectKey(
                    $saved_optional_subject_name
                );

            if ($wantedOptionalKey !== '') {
                foreach ($subjects as $candidateSubject) {
                    if (
                        !shouldShowSeniorSubject(
                            $candidateSubject['subject_name'],
                            $stu_group
                        )
                    ) {
                        continue;
                    }

                    if (
                        seniorOptionalSubjectKey(
                            $candidateSubject['subject_name']
                        ) === $wantedOptionalKey
                    ) {
                        $effective_optional_subject_id =
                            (int)$candidateSubject['id'];

                        break;
                    }
                }
            }
        }
    }

    $total_gpa_sum = 0.00;
    $optional_bonus_gp = 0.00;
    $optional_bonus_applied = false;
    $is_fail = false;
    $processed_ids = [];

    foreach ($subjects as $sub) {
        $subjectId = (int)$sub['id'];

        if (in_array($subjectId, $processed_ids, true)) {
            continue;
        }

        if (
            !shouldShowSeniorSubject(
                $sub['subject_name'],
                $stu_group
            )
        ) {
            continue;
        }

        $is_optional_candidate = (
            $effective_optional_subject_id > 0
            &&
            $effective_optional_subject_id === $subjectId
        );

        $m = loadSeniorOptionalResolvedMark(
            $pdo_result,
            $db_res,
            (int)$student['id'],
            $exam_id,
            $sub,
            $is_optional_candidate
        );

        $wr = getMarkValue($m, ['written_mark']);
        $mcq = getMarkValue($m, ['mcq_mark']);
        $prac = getMarkValue($m, ['practical_mark']);

        $has_absent = hasAbsentMark($m);

        $total =
            calculationMark($wr)
            + calculationMark($mcq)
            + calculationMark($prac);

        /*
         * Same Bangla / English paper merge logic.
         */
        $is_merged = false;
        $partner = null;

        $clean_for_match = strtolower(
            preg_replace(
                '/[^a-zA-Z]/',
                '',
                $sub['subject_name']
            )
        );

        if (
            substr($clean_for_match, -1) == 'i'
            && substr($clean_for_match, -2) != 'ii'
        ) {
            $target_clean =
                $clean_for_match . 'i';

            foreach ($subjects as $s2) {
                if (
                    !shouldShowSeniorSubject(
                        $s2['subject_name'],
                        $stu_group
                    )
                ) {
                    continue;
                }

                $clean_s2 = strtolower(
                    preg_replace(
                        '/[^a-zA-Z]/',
                        '',
                        $s2['subject_name']
                    )
                );

                if ($clean_s2 == $target_clean) {
                    $qPartner = $pdo_result->prepare(
                        "SELECT *
                         FROM {$db_res}.marks
                         WHERE student_id = ?
                           AND subject_id = ?
                           AND exam_id = ?"
                    );

                    $qPartner->execute([
                        $student['id'],
                        $s2['id'],
                        $exam_id
                    ]);

                    $mPartner =
                        $qPartner->fetch(PDO::FETCH_ASSOC);

                    $wr2 = getMarkValue(
                        $mPartner,
                        ['written_mark']
                    );

                    $mcq2 = getMarkValue(
                        $mPartner,
                        ['mcq_mark']
                    );

                    $prac2 = getMarkValue(
                        $mPartner,
                        ['practical_mark']
                    );

                    $total2 =
                        calculationMark($wr2)
                        + calculationMark($mcq2)
                        + calculationMark($prac2);

                    $partner = [
                        'id' => (int)$s2['id'],
                        'fm' => (float)$s2['full_mark'],
                        'wr' => $wr2,
                        'mcq' => $mcq2,
                        'prac' => $prac2,
                        'total' => $total2,
                        'has_absent' => hasAbsentMark(
                            $mPartner
                        ),
                    ];

                    $processed_ids[] =
                        (int)$s2['id'];

                    $is_merged = true;
                    break;
                }
            }
        }

        $processed_ids[] = $subjectId;

        $subject_name_normalized =
            normalizeSubjectName(
                $sub['subject_name']
            );

        $is_extra_subject = (
            strpos(
                $subject_name_normalized,
                'physical education'
            ) !== false
            ||
            strpos(
                $subject_name_normalized,
                'career education'
            ) !== false
        );

        $is_optional = (
            !$is_extra_subject
            &&
            $is_optional_candidate
        );

        if ($is_merged && $partner) {
            $comb_total =
                $total + $partner['total'];

            $comb_full =
                (float)$sub['full_mark']
                + (float)$partner['fm'];

            $total_wr_obt =
                calculationMark($wr)
                + calculationMark(
                    $partner['wr']
                );

            $total_mcq_obt =
                calculationMark($mcq)
                + calculationMark(
                    $partner['mcq']
                );

            $is_sub_fail =
                $has_absent
                || !empty(
                    $partner['has_absent']
                );

            if (
                stripos(
                    $sub['subject_name'],
                    'Bangla'
                ) !== false
            ) {
                if (
                    $total_mcq_obt < 20
                    || $total_wr_obt < 46
                ) {
                    $is_sub_fail = true;
                }
            } elseif (
                stripos(
                    $sub['subject_name'],
                    'English'
                ) !== false
            ) {
                if ($comb_total < 66) {
                    $is_sub_fail = true;
                }
            }

            $gp = $is_sub_fail
                ? 0.00
                : getGP(
                    $comb_total,
                    $comb_full
                );

            if ($is_sub_fail || $gp == 0) {
                $is_fail = true;
            }

            $total_gpa_sum += $gp;

            continue;
        }

        $is_sub_fail =
            $has_absent
            || !checkSubjectPass(
                calculationMark($wr),
                $sub['wr_pass'],
                calculationMark($mcq),
                $sub['mcq_pass'],
                calculationMark($prac),
                $sub['prac_pass'],
                $sub['is_combined_pass']
            );

        $gp = $is_sub_fail
            ? 0.00
            : getGP(
                $total,
                $sub['full_mark']
            );

        if ($is_extra_subject) {
            continue;
        }

        if ($is_optional) {
            if (!$optional_bonus_applied) {
                if (!$is_sub_fail) {
                    $optional_bonus_gp =
                        max(
                            0,
                            $gp - 2.00
                        );
                } else {
                    $optional_bonus_gp =
                        0.00;
                }

                $optional_bonus_applied =
                    true;
            }

            continue;
        }

        if ($is_sub_fail || $gp == 0) {
            $is_fail = true;
        }

        $total_gpa_sum += $gp;
    }

    $total_gp =
        $total_gpa_sum
        + $optional_bonus_gp;

    $calculated_gpa =
        $total_gp / 9;

    if ($calculated_gpa > 5.00) {
        $calculated_gpa = 5.00;
    }

    return [
        'is_fail' => $is_fail,
        'calculated_gpa' =>
            $calculated_gpa,
    ];
}

function getSeniorGroupDisplayName($studentGroup) {
    if ($studentGroup === 'Commerce') {
        return 'B.S';
    }

    if ($studentGroup === 'Arts') {
        return 'Humanities';
    }

    if ($studentGroup === 'Science') {
        return 'Science';
    }

    return $studentGroup;
}

function getResultComment($isFail, $gpa) {
    if ($isFail) {
        return 'Needs Improvement';
    }

    if ($gpa >= 5.00) return 'Outstanding';
    if ($gpa >= 4.00) return 'Excellent';
    if ($gpa >= 3.50) return 'Very Good';
    if ($gpa >= 3.00) return 'Good';
    if ($gpa >= 2.00) return 'Satisfactory';

    return 'Needs Improvement';
}

function ordinalPosition($number) {
    $number = (int)$number;

    if ($number <= 0) {
        return '-';
    }

    $lastTwo = $number % 100;

    if ($lastTwo >= 11 && $lastTwo <= 13) {
        return $number . 'th';
    }

    switch ($number % 10) {
        case 1: return $number . 'st';
        case 2: return $number . 'nd';
        case 3: return $number . 'rd';
        default: return $number . 'th';
    }
}

// 🟢 STRICT PASS CHECK FUNCTION
function checkSubjectPass($wr, $wr_pass, $mcq, $mcq_pass, $prac, $prac_pass, $is_combined) {
    if ($is_combined == 1) {
        $total_obt = $wr + $mcq + $prac;
        $total_pass = $wr_pass + $mcq_pass + $prac_pass;
        return ($total_obt >= $total_pass);
    } else {
        if ($wr_pass > 0 && $wr < $wr_pass) return false;
        if ($mcq_pass > 0 && $mcq < $mcq_pass) return false;
        if ($prac_pass > 0 && $prac < $prac_pass) return false;
        return true;
    }
}

function getAttendance($pdo, $db_att, $sid, $cls) {
    $y = date('Y');
    try {
        $t = $pdo->prepare("SELECT COUNT(DISTINCT attendance_date) FROM $db_att.attendance WHERE class=? AND YEAR(attendance_date)=?");
        $t->execute([$cls, $y]); 
        $p = $pdo->prepare("SELECT COUNT(*) FROM $db_att.attendance WHERE student_id=? AND (status='Present' OR status='Late') AND YEAR(attendance_date)=?");
        $p->execute([$sid, $y]);
        return ['total'=>$t->fetchColumn(), 'present'=>$p->fetchColumn()];
    } catch(Exception $e) {
        return ['total'=>0, 'present'=>0];
    }
}

// Position হিসাবের জন্য একই class/section-এর সব ছাত্র load হবে।
$sql = "SELECT *
        FROM $db_att.students
        WHERE TRIM(class) = ? AND TRIM(section) = ?
        ORDER BY CAST(roll_number AS UNSIGNED) ASC, roll_number ASC";

$stmt = $pdo_att->prepare($sql);
$stmt->execute([$class_name, $section_name]);
$all_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if(empty($all_students)) {
    die("<h2 style='text-align:center; color:red; margin-top:50px;'>No Student Found!<br><small>Class: $class_name, Section: $section_name</small></h2>");
}

// Single marksheet হলে শুধু selected roll render হবে,
// কিন্তু Position হিসাব সব ছাত্র ধরে হবে।
if($roll_number !== '') {
    $students = array_values(array_filter(
        $all_students,
        function($student) use ($roll_number) {
            return trim((string)$student['roll_number']) === trim((string)$roll_number);
        }
    ));
} else {
    $students = $all_students;
}

if(empty($students)) {
    die("<h2 style='text-align:center; color:red; margin-top:50px;'>Selected Roll Not Found!</h2>");
}

// সাবজেক্ট লোড
$stmt_sub = $pdo_result->prepare("SELECT * FROM $db_res.subjects WHERE class_name = ? ORDER BY id ASC");
$stmt_sub->execute([$class_name]);
$subjects = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);

// 🟢 CUSTOM SORTING LOGIC
usort($subjects, function($a, $b) {
    $name_a = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $a['subject_name']));
    $name_b = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $b['subject_name']));

    $name_a = str_replace(['banglai', 'banglaii', 'englishi', 'englishii'], ['bangla1', 'bangla2', 'english1', 'english2'], $name_a);
    $name_b = str_replace(['banglai', 'banglaii', 'englishi', 'englishii'], ['bangla1', 'bangla2', 'english1', 'english2'], $name_b);

    $priority = [
        'bangla1' => 1, 'bangla1st' => 1,
        'bangla2' => 2, 'bangla2nd' => 2,
        'english1' => 3, 'english1st' => 3,
        'english2' => 4, 'english2nd' => 4,
        'math' => 5, 'mathematics' => 5,
        'ict' => 6,
        'religion' => 7, 'islam' => 7, 'hindu' => 7,
        'bgs' => 8, 'bangladesh' => 8, 'science' => 8,

        // Commerce subject order
        'accounting' => 20,
        'businessentrepreneurship' => 21,
        'entrepreneurship' => 21,
        'financeandbanking' => 22,
        'financebanking' => 22,
        'finance' => 22,
        'banking' => 22,

        // Agri Studies Finance & Banking-এর পর
        'agristudies' => 23,
        'agriculture' => 23,
        'agri' => 23,

        'physical' => 90, 
        'career' => 91
    ];

    $pos_a = 50; 
    foreach($priority as $key => $val) { if(strpos($name_a, $key) !== false) { $pos_a = $val; break; } }
    
    $pos_b = 50;
    foreach($priority as $key => $val) { if(strpos($name_b, $key) !== false) { $pos_b = $val; break; } }

    if ($pos_a == $pos_b) return strcmp($name_a, $name_b);
    return ($pos_a < $pos_b) ? -1 : 1;
});
?>
<!DOCTYPE html>
<html>
<head>
    <title>Academic Transcript</title>
    <style>

        * { box-sizing: border-box; }
        body {
            background: #4f5458;
            font-family: "Times New Roman", Georgia, serif;
            margin: 0;
            padding: 12px;
            color: #111;
        }

        .page-container {
            width: 210mm;
            height: 296mm;
            margin: 0 auto 12px;
            padding: 4mm 5mm 4mm;
            background: #fff;
            border: 2px solid #000;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            page-break-after: always;
            position: relative;
            isolation: isolate;
        }

        /* Full-page light logo watermark */
        .page-container::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image: url('../assets/logo.png');
            background-repeat: no-repeat;
            background-position: center 53%;
            background-size: 140mm auto;
            opacity: 0.10;
            z-index: 0;
            pointer-events: none;
        }

        .page-container > * {
            position: relative;
            z-index: 1;
        }

        .content-area { flex: 1 1 auto; min-height: 0; }
        .bottom-area { margin-top: auto; padding-top: 5mm; }

        .top-header {
            display: grid;
            grid-template-columns: 18% 56% 26%;
            align-items: start;
            gap: 3mm;
            border-bottom: 1.5px solid #111;
            padding-top: 1.5mm;
            padding-bottom: 3.5mm;
        }

        .logo-box { text-align: center; padding-top: 1.5mm; padding-bottom: 1mm; }
        .logo-box img { width: 21mm; height: 21mm; object-fit: contain; }

        .school-box { text-align: center; padding-top: 0; }
        .school-name {
            font-size: 25px;
            font-weight: 900;
            letter-spacing: .45px;
            text-transform: uppercase;
            line-height: 1.08;
            white-space: nowrap;
        }
        .school-address {
            margin: 2px 0 2px;
            font-size: 12.5px;
            font-weight: 800;
        }
        .transcript-title {
            margin: 3px 0 2px;
            font-size: 16.5px;
            font-weight: 900;
            letter-spacing: .9px;
            text-decoration: underline;
        }
        .exam-badge {
            display: inline-block;
            margin-top: 2px;
            padding: 3px 14px;
            border: 1.5px solid #111;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 900;
            letter-spacing: .35px;
        }

        .grade-card { border: 1.2px solid #111; }
        .grade-title {
            background: #263746;
            color: #fff;
            text-align: center;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: .5px;
            padding: 3px 2px;
        }
        .grade-table { width: 100%; border-collapse: collapse; font-size: 8.7px; text-align: center; }
        .grade-table th, .grade-table td { border: .7px solid #333; padding: 1.5px 1px; font-weight: 700; }
        .grade-table th { background: #e9eef2; font-weight: 900; }

        .student-info {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4.5mm;
            font-size: 13.5px;
            font-weight: 700;
        }
        .student-info td {
            padding: 4px 4px;
            vertical-align: middle;
        }
        .student-info .label { width: 13%; font-weight: 900; }
        .student-info .value { width: 37%; font-weight: 800; }
        .student-info .right-label { width: 13%; text-align: right; font-weight: 900; }
        .student-info .right-value { width: 37%; text-align: center; font-weight: 800; }
        .roll-value { padding: 3px 8px !important; font-weight: 900; }

        .marks-zone.space-large { margin-top: 7mm; }
        .marks-zone.space-medium { margin-top: 6mm; }
        .marks-zone.space-small { margin-top: 5mm; }

        .marks-table {
            width: 100%;
            border-collapse: collapse;
            text-align: center;
            font-size: 10.7px;
        }
        .marks-table th {
            border: 1px solid #111;
            background: #263746;
            color: #fff;
            padding: 5px 2px;
            font-size: 12px;
            font-weight: 900;
        }
        .marks-table td {
            border: 1px solid #111;
            padding: 6px 4px;   /* row height বাড়বে */
            font-weight: 800;
            line-height: 1.25;
            font-size: 12px;    /* number/text বড় হবে */
}
        .marks-table tbody tr:nth-child(even) td { background: #f7f9fa; }
        .marks-table tfoot td {
            background: #e8edf1 !important;
            font-size: 14.5px;
            font-weight: 900;
            padding: 6px 3px;
        }
        .text-start { text-align: left !important; padding-left: 8px !important; }
        .merged-cell { vertical-align: middle !important; background: #fff !important; }
        .optional-note { font-size: 11.5px; font-weight: 800; color: #222; line-height: 1.2; }
        .absent-mark { color: #b00020; font-weight: 900; }
        .gpa-placeholder { color: #777; }

        .result-summary {
            display: grid;
            grid-template-columns: 28% 72%;
            margin-top: 4mm;
            border: 1.2px solid #111;
            font-size: 13px;
            font-weight: 800;
        }
        .result-summary-item {
            display: grid;
            grid-template-columns: 42% 58%;
            min-height: 10mm;
            align-items: stretch;
        }
        .result-summary-item + .result-summary-item {
            border-left: 1.2px solid #111;
        }
        .result-summary-label {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8edf1;
            border-right: 1.2px solid #111;
            font-weight: 900;
        }
        .result-summary-value {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3px 6px;
            font-weight: 900;
        }
        .result-summary-comment .result-summary-value {
            justify-content: flex-start;
            padding-left: 10px;
        }

        .overall-position-summary {
            display: grid;
            grid-template-columns: 28% 72%;
            border: 1.2px solid #111;
            border-top: 0;
            min-height: 10mm;
            font-size: 13px;
            font-weight: 800;
        }
        .overall-position-label {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8edf1;
            border-right: 1.2px solid #111;
            font-weight: 900;
        }
        .overall-position-value {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3px 6px;
            font-weight: 900;
        }


        .extra-subject-table {
            width: 62%;
            margin: 4mm auto 0;
            border-collapse: collapse;
            font-size: 12px;
            text-align: center;
            background: rgba(255,255,255,.88);
        }
        .extra-subject-table th,
        .extra-subject-table td {
            border: 1px solid #111;
            padding: 5.5px 7px;
            font-weight: 800;
        }
        .extra-subject-table th {
            background: #e8edf1;
            font-weight: 900;
            text-transform: uppercase;
        }
        .extra-subject-table td:first-child {
            text-align: left;
        }

        .signatures {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            padding: 0 7mm;
        }
        .signature-box {
            width: 27%;
            text-align: center;
            border-top: 1.2px solid #111;
            padding-top: 5px;
            font-size: 13.5px;
            font-weight: 900;
        }
        .footer {
            text-align: center;
            font-size: 9px;
            font-weight: 700;
            color: #555;
            margin-top: 4mm;
        }

        .no-print { text-align: center; margin-bottom: 12px; }
        .print-btn {
            background: #f3b700;
            border: none;
            padding: 10px 24px;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 900;
            cursor: pointer;
        }

        @media print {
            @page { size: A4 portrait; margin: 0; }
            body {
                background: #fff;
                margin: 0;
                padding: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }
            .page-container {
                width: 210mm;
                height: 296mm;
                margin: 0;
                border: 2px solid #000;
                page-break-after: always;
            }
        }
    </style>
</head>
<body>

<div class="no-print"><button class="print-btn" onclick="window.print()">🖨 Print All (Total: <?= count($students) ?>)</button></div>

<?php
$student_result_pages = [];

foreach($all_students as $student) {
    $att = getAttendance($pdo_att, $db_att, $student['id'], $student['class']);
    $att['present'] = (int)$att['present'] + getMarksheetExtraPresentDays(
        $pdo_result,
        (int)$exam_id,
        (string)$student['class'],
        (string)$student['section']
    );
    $q_ex = $pdo_result->prepare("SELECT exam_name, session_year FROM $db_res.exams WHERE id=?");
    $q_ex->execute([$exam_id]);
    $ex_info = $q_ex->fetch();
    $exam_title = ($result_type == 'grand_final') ? "GRAND FINAL RESULT - ".date('Y') : strtoupper($ex_info['exam_name'])." - ".$ex_info['session_year'];

    $class_num = preg_replace('/[^0-9]/', '', $student['class']);
    $is_senior = ($class_num == 9 || $class_num == 10); 

    // --- SMART GROUP DETECTION ---
    $stu_group = detectSeniorStudentGroup($pdo_result, $db_res, $student, $exam_id);

    // --- VARIABLES ---
    $rows = []; 
    $total_marks_obtained = 0; 
    $total_gpa_sum = 0;        
    $main_sub_count = 0;       
    $is_fail = false;          
    $optional_bonus_mark = 0;
    $optional_bonus_gp = 0;
    $has_optional_subject = false;
    $optional_bonus_applied = false;
    $processed_ids = [];

    /*
    |--------------------------------------------------------------------------
    | EFFECTIVE OPTIONAL SUBJECT
    |--------------------------------------------------------------------------
    | students.optional_subject_id is still the source of truth.
    |
    | But old/duplicate subject rows can cause:
    | student optional ID = Biology ID #A
    | current Class 10 subject row = Biology ID #B
    |
    | So:
    | 1. Exact optional ID is preferred if it exists in current subject list.
    | 2. Otherwise the saved optional subject NAME is matched to the
    |    current class subject by a normalized key.
    |
    | This keeps ONLY ONE subject optional.
    |--------------------------------------------------------------------------
    */
    $student_optional_id =
        isset($student['optional_subject_id'])
            ? (int)$student['optional_subject_id']
            : 0;

    $effective_optional_subject_id = 0;
    $saved_optional_subject_name = '';

    if($student_optional_id > 0) {
        // Exact ID first.
        foreach($subjects as $candidateSubject) {
            if(
                (int)$candidateSubject['id']
                === $student_optional_id
            ) {
                $effective_optional_subject_id =
                    (int)$candidateSubject['id'];

                $saved_optional_subject_name =
                    (string)$candidateSubject['subject_name'];

                break;
            }
        }

        // If exact ID isn't in this class subject list,
        // get the saved subject name from DB.
        if($effective_optional_subject_id === 0) {
            try {
                $optStmt = $pdo_result->prepare(
                    "SELECT subject_name
                     FROM $db_res.subjects
                     WHERE id = ?
                     LIMIT 1"
                );

                $optStmt->execute([
                    $student_optional_id
                ]);

                $saved_optional_subject_name =
                    (string)$optStmt->fetchColumn();
            } catch(Throwable $e) {
                $saved_optional_subject_name = '';
            }

            $wantedOptionalKey =
                seniorOptionalSubjectKey(
                    $saved_optional_subject_name
                );

            if($wantedOptionalKey !== '') {
                foreach($subjects as $candidateSubject) {
                    if(
                        !shouldShowSeniorSubject(
                            $candidateSubject['subject_name'],
                            $stu_group
                        )
                    ) {
                        continue;
                    }

                    if(
                        seniorOptionalSubjectKey(
                            $candidateSubject['subject_name']
                        ) === $wantedOptionalKey
                    ) {
                        $effective_optional_subject_id =
                            (int)$candidateSubject['id'];

                        break;
                    }
                }
            }
        }
    }

    foreach($subjects as $sub) {
        if(in_array($sub['id'], $processed_ids)) continue;

        // --- SUBJECT FILTERING ---
        if ($is_senior && !shouldShowSeniorSubject($sub['subject_name'], $stu_group)) {
            continue;
        }

        /*
        |--------------------------------------------------------------------------
        | OPTIONAL CANDIDATE BEFORE MARK LOAD
        |--------------------------------------------------------------------------
        */
        $is_optional_candidate = (
            $effective_optional_subject_id > 0
            &&
            $effective_optional_subject_id
                === (int)$sub['id']
        );

        // Fetch Marks.
        // Optional subject-এর duplicate/old subject_id থাকলেও actual marks load হবে।
        $m = loadSeniorOptionalResolvedMark(
            $pdo_result,
            $db_res,
            (int)$student['id'],
            (int)$exam_id,
            $sub,
            $is_optional_candidate
        );
        $m_prev = null;
        if($result_type == 'grand_final' && !$is_senior) {
            $q2 = $pdo_result->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
            $q2->execute([$student['id'], $sub['id'], $prev_exam_id]);
            $m_prev = $q2->fetch(PDO::FETCH_ASSOC);
        }

        $wr = getMarkValue($m, ['written_mark']); $mcq = getMarkValue($m, ['mcq_mark']); $prac = getMarkValue($m, ['practical_mark']);
        
        $has_absent = hasAbsentMark($m);

        if($is_senior) {
            $total = calculationMark($wr) + calculationMark($mcq) + calculationMark($prac);
        } else {
            $wr_p = getMarkValue($m_prev, ['written_mark']); $mcq_p = getMarkValue($m_prev, ['mcq_mark']);
            $avg_wr = $result_type == 'grand_final' ? round(($wr + $wr_p)/2) : $wr;
            $avg_mcq = $result_type == 'grand_final' ? round(($mcq + $mcq_p)/2) : $mcq;
            $total = $avg_wr + $avg_mcq + $prac;
        }

        // --- MERGE LOGIC ---
        $is_merged = false; $partner = null;
        $clean_for_match = strtolower(preg_replace('/[^a-zA-Z]/', '', $sub['subject_name'])); 
        
        if(substr($clean_for_match, -1) == 'i' && substr($clean_for_match, -2) != 'ii') {
            $target_clean = $clean_for_match . 'i'; // banglai -> banglaii
            
            foreach($subjects as $s2) {
                $clean_s2 = strtolower(preg_replace('/[^a-zA-Z]/', '', $s2['subject_name']));
                if($clean_s2 == $target_clean) {
                    $q1_p = $pdo_result->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
                    $q1_p->execute([$student['id'], $s2['id'], $exam_id]);
                    $m_p = $q1_p->fetch(PDO::FETCH_ASSOC);
                    
                    $wr2 = getMarkValue($m_p, ['written_mark']); $mcq2 = getMarkValue($m_p, ['mcq_mark']); $prac2 = getMarkValue($m_p, ['practical_mark']);
                    
                    if($is_senior) {
                        $total2 = calculationMark($wr2) + calculationMark($mcq2) + calculationMark($prac2);
                        $partner = [
                            'name'=>$s2['subject_name'], 'fm'=>$s2['full_mark'], 
                            'wr'=>$wr2, 'mcq'=>$mcq2, 'prac'=>$prac2, 'total'=>$total2,
                            'has_absent'=>hasAbsentMark($m_p)
                        ];
                    } else {
                        $total2 = $wr2 + $mcq2 + $prac2;
                        $partner = ['name'=>$s2['subject_name'], 'fm'=>$s2['full_mark'], 'total'=>$total2];
                    }
                    $processed_ids[] = $s2['id'];
                    $is_merged = true;
                    break;
                }
            }
        }
        $processed_ids[] = $sub['id'];

        // Optional Check
        /*
        |--------------------------------------------------------------------------
        | EXTRA SUBJECT BOX
        |--------------------------------------------------------------------------
        | নিচের Extra Subject box-এ শুধুমাত্র:
        | 1. Physical Education / Physical Education & Health
        | 2. Career Education
        |
        | Agriculture / Agri Studies optional হলেও MAIN table-এই থাকবে।
        |--------------------------------------------------------------------------
        */
        $subject_name_normalized =
            normalizeSubjectName(
                $sub['subject_name']
            );

        $is_extra_subject = (
            strpos(
                $subject_name_normalized,
                'physical education'
            ) !== false
            ||
            strpos(
                $subject_name_normalized,
                'career education'
            ) !== false
        );

        $is_optional = false;

        if(!$is_extra_subject) {
            /*
            |--------------------------------------------------------------------------
            | FINAL OPTIONAL SUBJECT RULE
            |--------------------------------------------------------------------------
            | Only the ONE resolved effective optional subject is optional.
            |
            | Science:
            | Biology selected     => Biology Optional, Higher Math Main
            | Higher Math selected => Higher Math Optional, Biology Main
            |
            | Commerce / Arts:
            | Selected Agri/Agriculture => Optional
            |
            | Physical/Career can never become Optional here.
            |--------------------------------------------------------------------------
            */
            if($is_optional_candidate) {
                $is_optional = true;
            }
        }

        if($is_optional) {
            $has_optional_subject = true;
        }

        // --- CALCULATION ---
        $is_sub_fail = false;

        if($is_merged && $partner) {
            $comb_total = $total + $partner['total'];
            $comb_full = $sub['full_mark'] + $partner['fm'];
            
            $total_wr_obt = calculationMark($wr) + calculationMark($partner['wr']);
            $total_mcq_obt = calculationMark($mcq) + calculationMark($partner['mcq']);

            // দুই paper-এর যেকোনো component-এ A থাকলে combined result অবশ্যই Fail।
            $is_sub_fail = $has_absent || !empty($partner['has_absent']);
            if ($is_sub_fail) {
                $is_fail = true;
            }

            // SPECIAL PASS LOGIC
            if(stripos($sub['subject_name'], 'Bangla') !== false) {
                if($total_mcq_obt < 20 || $total_wr_obt < 46) $is_sub_fail = true;
            }
            elseif(stripos($sub['subject_name'], 'English') !== false) {
                if($comb_total < 66) $is_sub_fail = true;
            }

            $lg = $is_sub_fail ? 'F' : getGrade($comb_total, $comb_full);
            $gp = $is_sub_fail ? 0.00 : getGP($comb_total, $comb_full);
            
            if($gp==0) $is_fail=true;
            $total_marks_obtained += $comb_total; 
            $total_gpa_sum += $gp; 
            $main_sub_count++;

            $row_data = [
                'name'=>$sub['subject_name'], 'fm'=>$sub['full_mark'], 'total'=>$total,
                'lg'=>$lg, 'gp'=>$gp, 'is_merged'=>true, 'partner'=>$partner, 'is_fail'=>$is_sub_fail
            ];
            if($is_senior) { $row_data['wr'] = $wr; $row_data['mcq'] = $mcq; $row_data['prac'] = $prac; } 
            $rows[] = $row_data;

        } else {
            $is_sub_fail = $has_absent || !checkSubjectPass(
                calculationMark($wr),
                $sub['wr_pass'],
                calculationMark($mcq),
                $sub['mcq_pass'],
                calculationMark($prac),
                $sub['prac_pass'],
                $sub['is_combined_pass']
            );

            // যেকোনো subject/component-এ A থাকলে overall result Fail।
            if ($has_absent) {
                $is_fail = true;
            }

            $lg = $is_sub_fail ? 'F' : getGrade($total, $sub['full_mark']);
            $gp = $is_sub_fail ? 0.00 : getGP($total, $sub['full_mark']);
            
            if($is_extra_subject) {
                // No Calc
            } elseif($is_optional) {
                // Optional subject-এর 40 নম্বর ও GP 2.00 বাদ দিয়ে শুধু bonus যোগ হবে।
                // Safety: একটি student-এর জন্য optional bonus একবারই apply হবে।
                if(!$optional_bonus_applied) {
                    if(!$is_sub_fail) {
                        $optional_bonus_gp = max(0, $gp - 2.00);
                        $optional_bonus_mark = max(0, $total - 40);
                    } else {
                        $optional_bonus_gp = 0.00;
                        $optional_bonus_mark = 0;
                    }

                    $optional_bonus_applied = true;
                }
            } else {
                if($gp==0) $is_fail=true;
                $total_marks_obtained += $total; 
                $total_gpa_sum += $gp; 
                $main_sub_count++;
            }

            $row_data = [
                'name'=>$sub['subject_name'], 'fm'=>$sub['full_mark'], 'total'=>$total,
                'lg'=>$lg, 'gp'=>$gp, 'is_merged'=>false, 'is_optional'=>$is_optional, 'is_extra'=>$is_extra_subject, 'is_fail'=>$is_sub_fail
            ];
            
            if($is_senior) { $row_data['wr'] = $wr; $row_data['mcq'] = $mcq; $row_data['prac'] = $prac; } 
            $rows[] = $row_data;
        }
    }
    
    // --- FINAL CALCULATION ---
    $grand_total_marks = $total_marks_obtained + $optional_bonus_mark;

    // Total GP-এর সঙ্গে optional GP bonus যোগ হবে।
    $total_gp = $total_gpa_sum + $optional_bonus_gp;

    // Class 9-10-এর জন্য user requirement অনুযায়ী fixed divisor 9।
    $gpa_divisor = 9;
    $calculated_gpa = $gpa_divisor > 0
        ? ($total_gp / $gpa_divisor)
        : 0.00;

    if($calculated_gpa > 5.00) {
        $calculated_gpa = 5.00;
    }

    // কোনো subject-এ Fail/Absent থাকলে final LG অবশ্যই F।
    if($is_fail) {
        $final_lg = 'F';
    } elseif($calculated_gpa >= 5.00) {
        $final_lg = 'A+';
    } elseif($calculated_gpa >= 4.00) {
        $final_lg = 'A';
    } elseif($calculated_gpa >= 3.50) {
        $final_lg = 'A-';
    } elseif($calculated_gpa >= 3.00) {
        $final_lg = 'B';
    } elseif($calculated_gpa >= 2.00) {
        $final_lg = 'C';
    } elseif($calculated_gpa >= 1.00) {
        $final_lg = 'D';
    } else {
        $final_lg = 'F';
    }

    $group_display = getSeniorGroupDisplayName($stu_group);
    $result_comment = getResultComment($is_fail, $calculated_gpa);

    $display_row_count = 0;
    foreach ($rows as $display_row) {
        $display_row_count += !empty($display_row['is_merged']) ? 2 : 1;
    }

    $marks_spacing_class = $display_row_count >= 13
        ? 'space-small'
        : ($display_row_count >= 10 ? 'space-medium' : 'space-large');

    $student_result_pages[] = [
        'student' => $student,
        'att' => $att,
        'exam_title' => $exam_title,
        'class_num' => $class_num,
        'is_senior' => $is_senior,
        'stu_group' => $stu_group,
        'group_display' => $group_display,
        'rows' => $rows,
        'total_marks_obtained' => $total_marks_obtained,
        'total_gpa_sum' => $total_gpa_sum,
        'main_sub_count' => $main_sub_count,
        'is_fail' => $is_fail,
        'optional_bonus_mark' => $optional_bonus_mark,
        'optional_bonus_gp' => $optional_bonus_gp,
        'has_optional_subject' => $has_optional_subject,
        'grand_total_marks' => $grand_total_marks,
        'total_gp' => $total_gp,
        'calculated_gpa' => $calculated_gpa,
        'final_lg' => $final_lg,
        'result_comment' => $result_comment,
        'marks_spacing_class' => $marks_spacing_class,
    ];
}

/*
|--------------------------------------------------------------------------
| FINAL POSITION RULE
|--------------------------------------------------------------------------
| 1. Pass student আগে থাকবে।
| 2. Position শুধুমাত্র displayed GPA (2 decimal) অনুযায়ী হবে।
| 3. Total Mark Position calculation-এ একদম ব্যবহার হবে না।
| 4. Same GPA হলে Same Position হবে।
|
| Example:
| 5.00 => 1st
| 5.00 => 1st
| 4.80 => 2nd
| 4.80 => 2nd
| 4.50 => 3rd
|--------------------------------------------------------------------------
*/
$ranked_pages = $student_result_pages;

usort($ranked_pages, function($a, $b) {
    // Pass আগে, Fail পরে।
    if((bool)$a['is_fail'] !== (bool)$b['is_fail']) {
        return $a['is_fail'] ? 1 : -1;
    }

    // User যে GPA দেখেন (2 decimal), Position-ও সেই GPA অনুযায়ী।
    $gpa_a = round((float)$a['calculated_gpa'], 2);
    $gpa_b = round((float)$b['calculated_gpa'], 2);

    if($gpa_a !== $gpa_b) {
        return ($gpa_a < $gpa_b) ? 1 : -1;
    }

    // Same GPA হলে Position একই।
    // শুধু list order stable রাখার জন্য Roll ব্যবহার হচ্ছে;
    // Position নির্ধারণে Roll বা Total Mark কোনো প্রভাব ফেলবে না।
    return (int)$a['student']['roll_number']
        <=> (int)$b['student']['roll_number'];
});

$position_by_student_id = [];

$current_position = 0;
$previous_fail_status = null;
$previous_gpa = null;

foreach($ranked_pages as $ranked_page) {
    $current_fail_status = (bool)$ranked_page['is_fail'];
    $current_gpa = round(
        (float)$ranked_page['calculated_gpa'],
        2
    );

    /*
     * Dense Ranking:
     * একই Pass/Fail group + একই GPA হলে একই Position।
     * GPA change হলে Position 1 করে বাড়বে।
     */
    if(
        $previous_fail_status === null
        ||
        $current_fail_status !== $previous_fail_status
        ||
        $current_gpa !== $previous_gpa
    ) {
        $current_position++;
    }

    $position_by_student_id[
        (int)$ranked_page['student']['id']
    ] = $current_position;

    $previous_fail_status = $current_fail_status;
    $previous_gpa = $current_gpa;
}


/*
|--------------------------------------------------------------------------
| OVERALL POSITION RULE - GROUP WISE
|--------------------------------------------------------------------------
| Science  : SC-A1 + SC-A2
| Commerce : B.S-A + B.S-B + B.S-C
| Arts     : Hum-A (+ Hum-B future)
|
| 1. একই Class-এর একই Group-এর সব Section একসাথে।
| 2. Science student Commerce/Arts-এর সাথে rank হবে না।
| 3. শুধু PASS student Overall Position পাবে।
| 4. Displayed GPA (2 decimal) বেশি হলে Position ভালো।
| 5. Total Mark একদম ব্যবহার হবে না।
| 6. Same displayed GPA = Same dense Position.
| 7. Fail student-এর Overall Position blank থাকবে।
|--------------------------------------------------------------------------
*/
$overall_position_by_student_id = [];

$overallClassStmt = $pdo_att->prepare(
    "SELECT *
     FROM $db_att.students
     WHERE TRIM(class) = ?
     ORDER BY section ASC,
              CAST(roll_number AS UNSIGNED) ASC,
              roll_number ASC"
);

$overallClassStmt->execute([
    $class_name
]);

$overall_class_students =
    $overallClassStmt->fetchAll(
        PDO::FETCH_ASSOC
    );

$overall_group_rows = [
    'Science' => [],
    'Commerce' => [],
    'Arts' => [],
];

foreach (
    $overall_class_students
    as $overall_student
) {
    /*
     * Section থেকে Group detect:
     * SC-A1 / SC-A2       => Science
     * B.S-A / B.S-B/B.S-C => Commerce
     * Hum-A / Hum-B        => Arts
     */
    $overall_group =
        detectSeniorGroupFromSection(
            (string)(
                $overall_student['section']
                ?? ''
            )
        );

    if (
        !isset(
            $overall_group_rows[
                $overall_group
            ]
        )
    ) {
        continue;
    }

    $overall_result =
        calculateSeniorOverallRankResult(
            $pdo_result,
            $db_res,
            $overall_student,
            $subjects,
            (int)$exam_id
        );

    if (
        !empty(
            $overall_result[
                'is_fail'
            ]
        )
    ) {
        continue;
    }

    $overall_group_rows[
        $overall_group
    ][] = [
        'student_id' =>
            (int)$overall_student['id'],

        'roll_number' =>
            (string)(
                $overall_student[
                    'roll_number'
                ]
                ?? ''
            ),

        'section' =>
            (string)(
                $overall_student[
                    'section'
                ]
                ?? ''
            ),

        'gpa' => round(
            (float)$overall_result[
                'calculated_gpa'
            ],
            2
        ),
    ];
}

/*
 * Science / Commerce / Arts প্রতিটি Group আলাদা rank হবে।
 */
foreach (
    $overall_group_rows
    as $overall_group_name
        => $overall_rank_rows
) {
    usort(
        $overall_rank_rows,
        function ($a, $b) {
            if (
                $a['gpa']
                !== $b['gpa']
            ) {
                return (
                    $a['gpa']
                    < $b['gpa']
                ) ? 1 : -1;
            }

            /*
             * Same GPA = Same Position.
             * Section/Roll শুধু stable order;
             * rank calculation-এ effect নেই।
             */
            $sectionCompare =
                strnatcasecmp(
                    $a['section'],
                    $b['section']
                );

            if (
                $sectionCompare
                !== 0
            ) {
                return $sectionCompare;
            }

            return
                (int)$a[
                    'roll_number'
                ]
                <=>
                (int)$b[
                    'roll_number'
                ];
        }
    );

    $overallDensePosition = 0;
    $overallPreviousGpa = null;

    foreach (
        $overall_rank_rows
        as $overallRow
    ) {
        if (
            $overallPreviousGpa
                === null
            ||
            $overallRow['gpa']
                !== $overallPreviousGpa
        ) {
            $overallDensePosition++;

            $overallPreviousGpa =
                $overallRow['gpa'];
        }

        $overall_position_by_student_id[
            (int)$overallRow[
                'student_id'
            ]
        ] = $overallDensePosition;
    }
}

// Single/selected roll অনুযায়ী শুধু প্রয়োজনীয় page render হবে।
$render_student_ids = array_map(
    'intval',
    array_column($students, 'id')
);

$student_result_pages = array_values(array_filter(
    $student_result_pages,
    function($page) use ($render_student_ids) {
        return in_array((int)$page['student']['id'], $render_student_ids, true);
    }
));

foreach($student_result_pages as $page_data):
    extract($page_data);

    $position_number = $position_by_student_id[(int)$student['id']] ?? 0;

    /*
    |--------------------------------------------------------------------------
    | FINAL POSITION DISPLAY RULE
    |--------------------------------------------------------------------------
    | Final L.G = F হলে Position দেখাবে না।
    | সেখানে সরাসরি "Fail" দেখাবে।
    | Pass student হলে আগের GPA-based position থাকবে।
    |--------------------------------------------------------------------------
    */
    if(
        !empty($is_fail)
        ||
        strtoupper((string)$final_lg) === 'F'
    ) {
        $position_text = 'Fail';
    } else {
        $position_text = ordinalPosition(
            $position_number
        );
    }


    /*
    |--------------------------------------------------------------------------
    | OVERALL POSITION DISPLAY
    |--------------------------------------------------------------------------
    | Fail student-এর ঘর সম্পূর্ণ ফাঁকা থাকবে।
    |--------------------------------------------------------------------------
    */
    if (
        !empty($is_fail)
        ||
        strtoupper(
            (string)$final_lg
        ) === 'F'
    ) {
        $overall_position_text = '';
    } else {
        $overall_position_number =
            $overall_position_by_student_id[
                (int)$student['id']
            ]
            ?? 0;

        $overall_position_text =
            $overall_position_number > 0
                ? ordinalPosition(
                    $overall_position_number
                )
                : '';
    }

    // Physical Education/Health and Career Education stay excluded from
    // final calculation, but are displayed in a separate table below.
    $main_rows = array_values(array_filter(
        $rows,
        function($row) {
            $name =
                normalizeSubjectName(
                    $row['name'] ?? ''
                );

            $isRealExtra = (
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

            return !$isRealExtra;
        }
    ));

    $extra_rows = array_values(array_filter(
        $rows,
        function($row) {
            if (empty($row['is_extra'])) {
                return false;
            }

            $name =
                normalizeSubjectName(
                    $row['name'] ?? ''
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
    ));

    /*
    |--------------------------------------------------------------------------
    | OPTIONAL NOTE DISPLAY
    |--------------------------------------------------------------------------
    | শুধু $has_optional_subject-এর উপর নির্ভর করবে না।
    | Student-এর optional_subject_id থাকলেও note দেখাবে।
    |--------------------------------------------------------------------------
    */
    $show_optional_note = (
        !empty($has_optional_subject)
        ||
        (int)($student['optional_subject_id'] ?? 0) > 0
        ||
        (float)$optional_bonus_mark > 0
        ||
        (float)$optional_bonus_gp > 0
    );
?>

<!-- Group Filter: <?= htmlspecialchars((string)$stu_group, ENT_QUOTES, 'UTF-8') ?> | Section: <?= htmlspecialchars((string)($student['section'] ?? ''), ENT_QUOTES, 'UTF-8') ?> -->
<div class="page-container">
    <div class="content-area">
        <div class="top-header">
            <div></div>
            <div class="school-box">
                <div class="school-name">BM UNION SCHOOL &amp; COLLEGE</div>
                <div class="school-address">Bandar, Narayanganj</div>
                <div class="logo-box">
                    <img src="../assets/logo.png" alt="School Logo">
                </div>
                <div class="transcript-title">ACADEMIC TRANSCRIPT</div>
                <div class="exam-badge"><?= $exam_title ?></div>
            </div>
            <div>
                    <div class="grade-card">
                        <div class="grade-title">GRADING SYSTEM</div>
                        <table class="grade-table">
                            <thead><tr><th>Marks</th><th>LG</th><th>GP</th></tr></thead>
                            <tbody>
                                <tr><td>80–100</td><td>A+</td><td>5.00</td></tr>
                                <tr><td>70–79</td><td>A</td><td>4.00</td></tr>
                                <tr><td>60–69</td><td>A-</td><td>3.50</td></tr>
                                <tr><td>50–59</td><td>B</td><td>3.00</td></tr>
                                <tr><td>40–49</td><td>C</td><td>2.00</td></tr>
                                <tr><td>33–39</td><td>D</td><td>1.00</td></tr>
                                <tr><td>00–32</td><td>F</td><td>0.00</td></tr>
                            </tbody>
                        </table>
                    </div>
            </div>
        </div>

        <table class="student-info">
            <tr>
                <td class="label">Name:</td>
                <td class="value"><?= $student['name'] ?></td>
                <td class="right-label">Roll No:</td>
                <td class="right-value roll-value"><?= $student['roll_number'] ?></td>
            </tr>
            <tr>
                <td class="label">Student ID:</td>
                <td class="value"><?= $student['id'] ?></td>
                <td class="right-label">Class:</td>
                <td class="right-value">
                    <?= $student['class'] ?>
                    (<?= $group_display ?>)
                    <?php if (!empty($student['section'])): ?>
                        - <?= htmlspecialchars((string)$student['section'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td class="label">Working Days:</td>
                <td class="value"><?= $att['total'] ?></td>
                <td class="right-label">Present:</td>
                <td class="right-value"><?= $att['present'] ?></td>
            </tr>
        </table>

        <div class="marks-zone <?= $marks_spacing_class ?>">
        <table class="marks-table">
            <?php if($is_senior): ?>
                <thead>
                    <tr>
                        <th class="head-dark" width="27%">Subject</th>
                        <th class="head-dark">Full Mark</th>
                        <th class="head-dark">CQ</th>
                        <th class="head-dark">MCQ</th>
                        <th class="head-dark">Pract</th>
                        <th class="head-dark">Total</th>
                        <th class="head-dark">L.G</th>
                        <th class="head-dark">G.P</th>
                        <th class="head-dark">GPA</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($main_rows as $r): ?>
                        <?php if($r['is_merged']): ?>
                            <tr>
                                <td class="text-start"><?= $r['name'] ?></td> <td><?= $r['fm'] ?></td> 
                                <td><?= showMark($r['wr']) ?></td> <td><?= showMark($r['mcq']) ?></td> <td><?= showMark($r['prac']) ?></td>
                                <td><b><?= $r['total'] ?></b></td>
                                
                                <td rowspan="2" class="merged-cell"><b><?= $r['lg'] ?></b></td>
                                <td rowspan="2" class="merged-cell"><b><?= number_format($r['gp'], 2) ?></b></td>
                                <td rowspan="2" class="merged-cell gpa-placeholder">-</td>
                            </tr>
                            
                            <tr>
                                <td class="text-start"><?= $r['partner']['name'] ?></td> <td><?= $r['partner']['fm'] ?></td> 
                                <td><?= showMark($r['partner']['wr']) ?></td> <td><?= showMark($r['partner']['mcq']) ?></td> <td><?= showMark($r['partner']['prac']) ?></td>
                                <td><b><?= $r['partner']['total'] ?></b></td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <td class="text-start">
                                    <?= $r['name'] ?> 
                                    <?php if($r['is_optional']) echo " <small><b>(Opt)</b></small>"; ?>
                                </td> 
                                <td><?= $r['fm'] ?></td> 
                                <td><?= showMark($r['wr']) ?></td> <td><?= showMark($r['mcq']) ?></td> <td><?= showMark($r['prac']) ?></td>
                                <td><b><?= $r['total'] ?></b></td>
                                <td><b><?= $r['lg'] ?></b></td>
                                <td><b><?= number_format($r['gp'], 2) ?></b></td>
                                <td class="gpa-placeholder">-</td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            <?php else: ?>
                <?php endif; ?>
            
            <tfoot>
                <tr style="background:#f9f9f9; font-weight:bold;">
                    <td colspan="<?= ($is_senior || $result_type!='grand_final') ? 5 : 8 ?>" style="text-align:right; padding-right:15px; vertical-align: middle; font-size:16px;">
                        TOTAL RESULT:
                        <?php if($show_optional_note): ?>
                            <br><span class="optional-note">
                                (Main: <?= $total_marks_obtained ?> + Opt Bonus: <?= $optional_bonus_mark ?>)
                            </span>
                        <?php endif; ?>
                    </td>
                    <td style="vertical-align: middle; font-size:16px;">
                        <?= $grand_total_marks ?>
                    </td>

                    <td style="vertical-align: middle; font-size:16px;">
                        <?= $final_lg ?>
                    </td>

                    <td style="vertical-align: middle; font-size:15px;">
                        <?= number_format($total_gp, 2) ?>
                        <?php if($optional_bonus_gp > 0): ?>
                            <br><span class="optional-note">
                                (+<?= number_format($optional_bonus_gp, 2) ?> Bonus)
                            </span>
                        <?php endif; ?>
                    </td>

                    <td style="vertical-align: middle; font-size:15px;">
                        <?= number_format($calculated_gpa, 2) ?>
                        <br><span class="optional-note">(TGP ÷ 9)</span>
                    </td>
                </tr>
            </tfoot>
        </table>

        <?php if(!empty($extra_rows)): ?>
            <table class="extra-subject-table">
                <thead>
                    <tr>
                        <th>Extra Subject</th>
                        <th width="28%">Marks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($extra_rows as $extra): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$extra['name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int)round((float)$extra['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="result-summary">
            <div class="result-summary-item">
                <div class="result-summary-label">Position</div>
                <div class="result-summary-value"><?= $position_text ?></div>
            </div>

            <div class="result-summary-item result-summary-comment">
                <div class="result-summary-label">Comment</div>
                <div class="result-summary-value"><?= $result_comment ?></div>
            </div>
        </div>

        <div class="overall-position-summary">
            <div class="overall-position-label">
                Overall Position
            </div>

            <div class="overall-position-value">
                <?= $overall_position_text ?>
            </div>
        </div>

        </div>
    </div>

    <div class="bottom-area">
        <div class="signatures">
            <div class="signature-box">Class Teacher</div>
            <div class="signature-box">Guardian</div>
            <div class="signature-box">Principal</div>
        </div>
        <div class="footer">Generated on: <?= date('d-M-Y h:i A') ?> | BMSHEBA IT SYSTEM | Developed By- Yusuf Abdullah Harun</div>
    </div>
</div>

<?php endforeach; ?>

<script>
    window.onload = function() { setTimeout(function(){ window.print(); }, 1000); }
</script>

</body>
</html>