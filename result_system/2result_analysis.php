<?php
// ফাইল: Result_system/result_analysis.php
session_start();
include 'db_config.php';

// ১. সিকিউরিটি চেক
$allowed_roles = ['admin', 'teacher', 'class_teacher'];
$user_type = $_SESSION['user_type'] ?? ''; 
$user_id = $_SESSION['user_id'] ?? 0;
$username = $_SESSION['username'] ?? '';

if(!isset($_SESSION['user_id']) || !in_array($user_type, $allowed_roles)) {
    die("<div class='alert alert-danger text-center mt-5'>
            <h3>Access Denied!</h3>
            <p>User Type: $user_type</p>
         </div>");
}

// হেডার ইনক্লুড
if($user_type == 'admin') { 
    include 'header.php'; 
} else { 
    include 'header_teacher.php'; 
}

// --- টিচার রেস্ট্রিকশন লজিক ---
$assigned_class = '';
$assigned_section = '';
$is_teacher = ($user_type == 'teacher' || $user_type == 'class_teacher');

if($is_teacher) {
    // ১. প্রথমে ID দিয়ে 'class_teachers' টেবিলে খোঁজা
    $stmt_t = $pdo_result->prepare("SELECT * FROM class_teachers WHERE teacher_id = ?");
    $stmt_t->execute([$user_id]);
    $teacher_info = $stmt_t->fetch();

    // ২. যদি ID দিয়ে না পায়, তবে Username দিয়ে খোঁজা
    if(!$teacher_info && !empty($username)) {
        $stmt_t = $pdo_result->prepare("SELECT * FROM class_teachers WHERE teacher_id = ?");
        $stmt_t->execute([$username]);
        $teacher_info = $stmt_t->fetch();
    }

    // ৩. ব্যাকআপ টেবিল চেক
    if(!$teacher_info) {
        $stmt_backup = $pdo_result->prepare("SELECT * FROM class_teacher_assign WHERE teacher_id = ?");
        $stmt_backup->execute([$user_id]);
        $teacher_info = $stmt_backup->fetch();
    }

    if($teacher_info) {
        $assigned_class = $teacher_info['class'] ?? $teacher_info['class_name'] ?? '';
        $assigned_section = $teacher_info['section'] ?? $teacher_info['sec'] ?? $teacher_info['section_name'] ?? '';
    } 

    if(empty($assigned_class)) {
        echo "<div class='alert alert-warning text-center mt-3 no-print'>
                <h4>⚠️ ক্লাস পাওয়া যায়নি!</h4>
                <p>আপনার প্রোফাইলে কোনো ক্লাস অ্যাসাইন করা নেই। এডমিনের সাথে যোগাযোগ করুন।</p>
              </div>";
    }
}

// --- ইনপুট রিসিভ ---
$exam_id = isset($_GET['exam_id'])
    ? (int)$_GET['exam_id']
    : 0;

$prev_exam_id = isset($_GET['prev_exam_id'])
    ? (int)$_GET['prev_exam_id']
    : 0;

$result_mode = (
    isset($_GET['result_mode']) &&
    $_GET['result_mode'] === 'combined'
)
    ? 'combined'
    : 'single';

$selected_criteria = $_GET['criteria'] ?? [];

if (!is_array($selected_criteria)) {
    $selected_criteria = [];
}

$selected_criteria = array_values(
    array_unique(
        array_filter(
            array_map(
                'intval',
                $selected_criteria
            ),
            static function ($value) {
                return $value >= 0 && $value <= 15;
            }
        )
    )
);

// ক্লাস ও সেকশন সেট করা
if ($is_teacher) {
    $class_name = trim((string)$assigned_class);
    $section_name = trim((string)$assigned_section);
} else {
    $class_name = trim(
        (string)($_GET['class_name'] ?? '')
    );

    $section_name = trim(
        (string)($_GET['section_name'] ?? '')
    );
}

// cPanel/MySQL error mode
$pdo_result->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$pdo_att->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

// --- হেল্পার ফাংশন ---
function isSubjectPassed(
    $wr,
    $wr_pass,
    $mcq,
    $mcq_pass,
    $prac,
    $prac_pass
) {
    if ($wr < 0 || $mcq < 0 || $prac < 0) {
        return false;
    }

    $wr = (float)$wr;
    $mcq = (float)$mcq;
    $prac = (float)$prac;

    if ((float)$wr_pass > 0 && $wr < (float)$wr_pass) {
        return false;
    }

    if ((float)$mcq_pass > 0 && $mcq < (float)$mcq_pass) {
        return false;
    }

    if ((float)$prac_pass > 0 && $prac < (float)$prac_pass) {
        return false;
    }

    return true;
}

function getMarkVal($val) {
    return (
        $val == -1 ||
        $val === '' ||
        $val === null
    )
        ? 0
        : (float)$val;
}

function resultAnalysisEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function resultAnalysisColumns(
    PDO $pdo,
    string $table
): array {
    static $cache = [];

    $cacheKey =
        spl_object_hash($pdo) .
        ':' .
        $table;

    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $allowedTables = [
        'students',
        'subjects',
        'marks',
        'class_teachers',
        'class_teacher_assign',
    ];

    if (!in_array($table, $allowedTables, true)) {
        return [];
    }

    $columns = [];

    $stmt = $pdo->query(
        "SHOW COLUMNS FROM `{$table}`"
    );

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $columns[] = (string)$row['Field'];
    }

    $cache[$cacheKey] = $columns;

    return $columns;
}

function resultAnalysisFirstColumn(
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

function resultAnalysisPlaceholders(
    int $count
): string {
    return implode(
        ',',
        array_fill(0, $count, '?')
    );
}

function resultAnalysisSectionBase(
    string $sectionName
): string {
    $sectionName = trim($sectionName);

    $withoutGroup = preg_replace(
        '/\s*\([^)]*\)\s*$/u',
        '',
        $sectionName
    );

    return trim(
        $withoutGroup === null
            ? $sectionName
            : $withoutGroup
    );
}


function resultAnalysisNormalizeSubjectName(
    string $subjectName
): string {
    $subjectName = strtolower(
        trim($subjectName)
    );

    $subjectName = str_replace(
        ['&', '_'],
        [' and ', ' '],
        $subjectName
    );

    $subjectName = preg_replace(
        '/\s+/',
        ' ',
        $subjectName
    );

    return trim(
        $subjectName === null
            ? ''
            : $subjectName
    );
}

function resultAnalysisContainsAny(
    string $subjectName,
    array $keywords
): bool {
    $normalized =
        resultAnalysisNormalizeSubjectName(
            $subjectName
        );

    foreach ($keywords as $keyword) {
        if (
            strpos(
                $normalized,
                strtolower($keyword)
            ) !== false
        ) {
            return true;
        }
    }

    return false;
}

function resultAnalysisDetectGroupFromSection(
    string $sectionName
): string {
    $normalized = strtoupper(
        preg_replace(
            '/[^A-Z0-9]/i',
            '',
            $sectionName
        ) ?? ''
    );

    if (
        strpos($normalized, 'SC') === 0 ||
        strpos($normalized, 'SCIENCE') !== false
    ) {
        return 'Science';
    }

    if (
        strpos($normalized, 'BS') === 0 ||
        strpos($normalized, 'COMMERCE') !== false ||
        strpos($normalized, 'BUSINESS') !== false
    ) {
        return 'Commerce';
    }

    if (
        strpos($normalized, 'HUM') === 0 ||
        strpos($normalized, 'ARTS') !== false ||
        strpos($normalized, 'HUMANITIES') !== false
    ) {
        return 'Arts';
    }

    return '';
}

function resultAnalysisDetectStudentGroup(
    array $student,
    string $sectionName,
    array $subjects,
    array $marksIndex,
    int $examId
): string {
    $sectionGroup =
        resultAnalysisDetectGroupFromSection(
            $sectionName
        );

    if ($sectionGroup !== '') {
        return $sectionGroup;
    }

    $subjectNameById = [];

    foreach ($subjects as $subject) {
        $subjectNameById[
            (int)$subject['id']
        ] = (string)$subject['subject_name'];
    }

    $studentId = (int)$student['id'];
    $markedSubjectNames = [];

    foreach (
        $marksIndex[$studentId] ?? []
        as $subjectId => $examRows
    ) {
        if (
            isset($examRows[$examId]) &&
            isset($subjectNameById[$subjectId])
        ) {
            $markedSubjectNames[] =
                $subjectNameById[$subjectId];
        }
    }

    $optionalSubjectId = isset(
        $student['optional_subject_id']
    )
        ? (int)$student['optional_subject_id']
        : 0;

    if (
        $optionalSubjectId > 0 &&
        isset(
            $subjectNameById[$optionalSubjectId]
        )
    ) {
        $markedSubjectNames[] =
            $subjectNameById[
                $optionalSubjectId
            ];
    }

    foreach ($markedSubjectNames as $name) {
        if (
            resultAnalysisContainsAny(
                $name,
                [
                    'physics',
                    'chemistry',
                    'biology',
                    'higher math',
                ]
            )
        ) {
            return 'Science';
        }
    }

    foreach ($markedSubjectNames as $name) {
        if (
            resultAnalysisContainsAny(
                $name,
                [
                    'accounting',
                    'finance',
                    'banking',
                    'entrepreneurship',
                ]
            )
        ) {
            return 'Commerce';
        }
    }

    foreach ($markedSubjectNames as $name) {
        if (
            resultAnalysisContainsAny(
                $name,
                [
                    'history',
                    'civics',
                    'geography',
                ]
            )
        ) {
            return 'Arts';
        }
    }

    return 'Common';
}

function resultAnalysisShouldUseSubject(
    string $subjectName,
    string $studentGroup,
    int $classNumber
): bool {
    if (
        !in_array(
            $classNumber,
            [9, 10],
            true
        )
    ) {
        return true;
    }

    $normalized =
        resultAnalysisNormalizeSubjectName(
            $subjectName
        );

    $commonKeywords = [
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
        'career education',
    ];

    if (
        resultAnalysisContainsAny(
            $normalized,
            $commonKeywords
        )
    ) {
        return true;
    }

    if (
        in_array(
            $normalized,
            ['math', 'mathematics'],
            true
        )
    ) {
        return true;
    }

    $scienceOnly = [
        'bgs',
        'bangladesh and global',
        'bangladesh and global studies',
        'physics',
        'chemistry',
        'biology',
        'higher math',
    ];

    $commerceOnly = [
        'science',
        'general science',
        'accounting',
        'finance',
        'banking',
        'entrepreneurship',
        'agri',
        'agriculture',
    ];

    $artsOnly = [
        'science',
        'general science',
        'civics',
        'geography',
        'history',
        'agri',
        'agriculture',
    ];

    if ($studentGroup === 'Science') {
        return resultAnalysisContainsAny(
            $subjectName,
            $scienceOnly
        );
    }

    if ($studentGroup === 'Commerce') {
        return resultAnalysisContainsAny(
            $subjectName,
            $commerceOnly
        );
    }

    if ($studentGroup === 'Arts') {
        return resultAnalysisContainsAny(
            $subjectName,
            $artsOnly
        );
    }

    return false;
}

function resultAnalysisPaperInfo(
    string $subjectName
): array {
    $normalized =
        resultAnalysisNormalizeSubjectName(
            $subjectName
        );

    $language = '';

    if (
        strpos($normalized, 'bangla') !== false
    ) {
        $language = 'bangla';
    } elseif (
        strpos($normalized, 'english') !== false
    ) {
        $language = 'english';
    }

    if ($language === '') {
        return [
            'language' => '',
            'paper' => 0,
        ];
    }

    $afterLanguage = trim(
        preg_replace(
            '/^.*?' . $language . '/i',
            '',
            $normalized
        ) ?? ''
    );

    $compact = preg_replace(
        '/[^a-z0-9]/',
        '',
        $afterLanguage
    ) ?? '';

    $paper = 0;

    if (
        preg_match(
            '/^(ii|2|2nd|second)$/',
            $compact
        )
    ) {
        $paper = 2;
    } elseif (
        preg_match(
            '/^(i|1|1st|first)$/',
            $compact
        )
    ) {
        $paper = 1;
    }

    return [
        'language' => $language,
        'paper' => $paper,
    ];
}

function resultAnalysisHasAbsent(
    $markRow
): bool {
    if (!is_array($markRow)) {
        return false;
    }

    foreach (
        [
            'written_mark',
            'mcq_mark',
            'practical_mark',
        ]
        as $column
    ) {
        if (
            isset($markRow[$column]) &&
            (float)$markRow[$column] === -1.0
        ) {
            return true;
        }
    }

    return false;
}

function resultAnalysisMarkComponents(
    $currentMark,
    $previousMark,
    string $resultMode
): array {
    $currentMark = is_array($currentMark)
        ? $currentMark
        : [];

    $previousMark = is_array($previousMark)
        ? $previousMark
        : [];

    $currentAbsent =
        resultAnalysisHasAbsent(
            $currentMark
        );

    $previousAbsent =
        resultAnalysisHasAbsent(
            $previousMark
        );

    if ($resultMode === 'combined') {
        if ($currentMark && $previousMark) {
            return [
                'written' => (
                    getMarkVal(
                        $currentMark['written_mark']
                        ?? 0
                    ) +
                    getMarkVal(
                        $previousMark['written_mark']
                        ?? 0
                    )
                ) / 2,

                'mcq' => (
                    getMarkVal(
                        $currentMark['mcq_mark']
                        ?? 0
                    ) +
                    getMarkVal(
                        $previousMark['mcq_mark']
                        ?? 0
                    )
                ) / 2,

                'practical' => (
                    getMarkVal(
                        $currentMark['practical_mark']
                        ?? 0
                    ) +
                    getMarkVal(
                        $previousMark['practical_mark']
                        ?? 0
                    )
                ) / 2,

                'absent' =>
                    $currentAbsent ||
                    $previousAbsent,
            ];
        }

        if ($currentMark) {
            return [
                'written' => getMarkVal(
                    $currentMark['written_mark']
                    ?? 0
                ),
                'mcq' => getMarkVal(
                    $currentMark['mcq_mark']
                    ?? 0
                ),
                'practical' => getMarkVal(
                    $currentMark['practical_mark']
                    ?? 0
                ),
                'absent' => $currentAbsent,
            ];
        }
    }

    return [
        'written' => getMarkVal(
            $currentMark['written_mark']
            ?? 0
        ),
        'mcq' => getMarkVal(
            $currentMark['mcq_mark']
            ?? 0
        ),
        'practical' => getMarkVal(
            $currentMark['practical_mark']
            ?? 0
        ),
        'absent' => $currentAbsent,
    ];
}

function resultAnalysisSubjectPassed(
    array $components,
    array $subject
): bool {
    if (!empty($components['absent'])) {
        return false;
    }

    $written =
        round((float)$components['written']);

    $mcq =
        round((float)$components['mcq']);

    $practical =
        round((float)$components['practical']);

    $writtenPass =
        (float)($subject['wr_pass'] ?? 0);

    $mcqPass =
        (float)($subject['mcq_pass'] ?? 0);

    $practicalPass =
        (float)($subject['prac_pass'] ?? 0);

    $isCombinedPass =
        (int)($subject['is_combined_pass'] ?? 0);

    if ($isCombinedPass === 1) {
        return (
            $written +
            $mcq +
            $practical
        ) >= (
            $writtenPass +
            $mcqPass +
            $practicalPass
        );
    }

    if (
        $writtenPass > 0 &&
        $written < $writtenPass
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
        $practicalPass > 0 &&
        $practical < $practicalPass
    ) {
        return false;
    }

    return true;
}

function resultAnalysisIsExtraSubject(
    string $subjectName,
    int $classNumber
): bool {
    if (
        resultAnalysisContainsAny(
            $subjectName,
            [
                'physical education',
                'career education',
            ]
        )
    ) {
        return true;
    }

    if (
        in_array(
            $classNumber,
            [6, 7, 8],
            true
        ) &&
        resultAnalysisContainsAny(
            $subjectName,
            [
                'agri',
                'agriculture',
            ]
        )
    ) {
        return true;
    }

    return false;
}

function resultAnalysisIsOptionalSubject(
    array $student,
    array $subject,
    string $studentGroup,
    int $classNumber
): bool {
    if (
        !in_array(
            $classNumber,
            [9, 10],
            true
        )
    ) {
        return false;
    }

    $studentOptionalId = isset(
        $student['optional_subject_id']
    )
        ? (int)$student['optional_subject_id']
        : 0;

    if (
        $studentOptionalId > 0 &&
        $studentOptionalId ===
            (int)$subject['id']
    ) {
        return true;
    }

    $subjectName =
        (string)$subject['subject_name'];

    if (
        resultAnalysisContainsAny(
            $subjectName,
            [
                'optional',
                '(opt)',
            ]
        )
    ) {
        return true;
    }

    if (
        $studentGroup !== 'Science' &&
        resultAnalysisContainsAny(
            $subjectName,
            [
                'agri',
                'agriculture',
            ]
        )
    ) {
        return true;
    }

    if (
        $studentGroup === 'Science' &&
        resultAnalysisContainsAny(
            $subjectName,
            ['higher math']
        )
    ) {
        return true;
    }

    return false;
}

function resultAnalysisFailLabel(
    string $subjectName,
    bool $absent
): string {
    return $subjectName .
        ($absent ? '(A)' : '');
}

// --- প্রসেসিং ---
$analysis_data = [];

for ($i = 0; $i <= 15; $i++) {
    $analysis_data[$i] = [];
}

$exam_info_str = '';
$processing_error = '';
$processing_notice = '';

if ($exam_id && $class_name && $section_name) {
    try {
        /*
        |--------------------------------------------------------------------------
        | পরীক্ষার নাম
        |--------------------------------------------------------------------------
        */
        $stmt_ex = $pdo_result->prepare(
            "SELECT exam_name
             FROM exams
             WHERE id = ?
             LIMIT 1"
        );

        $stmt_ex->execute([$exam_id]);
        $ex1 = $stmt_ex->fetch(PDO::FETCH_ASSOC);

        if (!$ex1) {
            throw new RuntimeException(
                'Selected exam পাওয়া যায়নি।'
            );
        }

        $exam_info_str =
            (string)$ex1['exam_name'];

        if (
            $result_mode === 'combined' &&
            $prev_exam_id > 0
        ) {
            $stmt_ex->execute([$prev_exam_id]);
            $ex2 = $stmt_ex->fetch(PDO::FETCH_ASSOC);

            if (!$ex2) {
                throw new RuntimeException(
                    'Previous exam পাওয়া যায়নি।'
                );
            }

            $exam_info_str .=
                ' + ' .
                (string)$ex2['exam_name'] .
                ' (Avg)';
        }

        /*
        |--------------------------------------------------------------------------
        | Student table-এর class/section column automatic detect
        |--------------------------------------------------------------------------
        */
        $studentColumns = resultAnalysisColumns(
            $pdo_att,
            'students'
        );

        $studentClassColumn =
            resultAnalysisFirstColumn(
                $studentColumns,
                ['class', 'class_name']
            );

        $studentSectionColumn =
            resultAnalysisFirstColumn(
                $studentColumns,
                ['section', 'section_name', 'sec']
            );

        if (
            $studentClassColumn === '' ||
            $studentSectionColumn === ''
        ) {
            throw new RuntimeException(
                'students table-এ class/section column পাওয়া যায়নি।'
            );
        }

        $sectionBase =
            resultAnalysisSectionBase(
                $section_name
            );

        /*
         * TRIM + LOWER + section group suffix support:
         * B.S-A এবং B.S-A (Commerce)—দুটোই match করবে।
         */
        $studentSql =
            "SELECT *
             FROM students
             WHERE
                TRIM(
                    CAST(`{$studentClassColumn}` AS CHAR)
                ) = TRIM(?)
                AND
                (
                    LOWER(
                        TRIM(
                            CAST(
                                `{$studentSectionColumn}`
                                AS CHAR
                            )
                        )
                    ) = LOWER(TRIM(?))
                    OR
                    LOWER(
                        TRIM(
                            SUBSTRING_INDEX(
                                CAST(
                                    `{$studentSectionColumn}`
                                    AS CHAR
                                ),
                                '(',
                                1
                            )
                        )
                    ) = LOWER(TRIM(?))
                )
             ORDER BY
                CAST(roll_number AS UNSIGNED) ASC,
                roll_number ASC";

        $stmt_stu = $pdo_att->prepare(
            $studentSql
        );

        $stmt_stu->execute([
            $class_name,
            $section_name,
            $sectionBase,
        ]);

        $students =
            $stmt_stu->fetchAll(
                PDO::FETCH_ASSOC
            );

        /*
        |--------------------------------------------------------------------------
        | Subject table-এর class column automatic detect
        |--------------------------------------------------------------------------
        */
        $subjectColumns = resultAnalysisColumns(
            $pdo_result,
            'subjects'
        );

        $subjectClassColumn =
            resultAnalysisFirstColumn(
                $subjectColumns,
                ['class_name', 'class']
            );

        if ($subjectClassColumn === '') {
            throw new RuntimeException(
                'subjects table-এ class column পাওয়া যায়নি।'
            );
        }

        $stmt_sub = $pdo_result->prepare(
            "SELECT *
             FROM subjects
             WHERE
                TRIM(
                    CAST(
                        `{$subjectClassColumn}`
                        AS CHAR
                    )
                ) = TRIM(?)
             ORDER BY id ASC"
        );

        $stmt_sub->execute([$class_name]);

        $subjects =
            $stmt_sub->fetchAll(
                PDO::FETCH_ASSOC
            );

        if (!$students) {
            $processing_notice =
                'এই Class/Section-এ কোনো student পাওয়া যায়নি।';
        } elseif (!$subjects) {
            $processing_notice =
                'এই Class-এর কোনো subject পাওয়া যায়নি।';
        } else {
            /*
            |--------------------------------------------------------------------------
            | সব marks একবারে load
            |--------------------------------------------------------------------------
            | পুরোনো code প্রতিটি Student × Subject-এর জন্য query করত।
            | Shared cPanel-এ সেটি timeout/blank result তৈরি করতে পারে।
            */
            $studentIds = array_map(
                'intval',
                array_column($students, 'id')
            );

            $subjectIds = array_map(
                'intval',
                array_column($subjects, 'id')
            );

            $examIds = [$exam_id];

            if (
                $result_mode === 'combined' &&
                $prev_exam_id > 0
            ) {
                $examIds[] = $prev_exam_id;
            }

            $marksSql =
                "SELECT
                    student_id,
                    subject_id,
                    exam_id,
                    written_mark,
                    mcq_mark,
                    practical_mark
                 FROM marks
                 WHERE
                    student_id IN (" .
                    resultAnalysisPlaceholders(
                        count($studentIds)
                    ) .
                    ")
                    AND subject_id IN (" .
                    resultAnalysisPlaceholders(
                        count($subjectIds)
                    ) .
                    ")
                    AND exam_id IN (" .
                    resultAnalysisPlaceholders(
                        count($examIds)
                    ) .
                    ")";

            $marksParams = array_merge(
                $studentIds,
                $subjectIds,
                $examIds
            );

            $stmt_marks =
                $pdo_result->prepare(
                    $marksSql
                );

            $stmt_marks->execute(
                $marksParams
            );

            $marksIndex = [];

            foreach (
                $stmt_marks->fetchAll(
                    PDO::FETCH_ASSOC
                )
                as $markRow
            ) {
                $markStudentId =
                    (int)$markRow['student_id'];

                $markSubjectId =
                    (int)$markRow['subject_id'];

                $markExamId =
                    (int)$markRow['exam_id'];

                $marksIndex
                    [$markStudentId]
                    [$markSubjectId]
                    [$markExamId] = $markRow;
            }

            /*
            |--------------------------------------------------------------------------
            | Marksheet-এর একই Group / Combined / Optional নিয়মে Fail Count
            |--------------------------------------------------------------------------
            */
            $classNumber = preg_match(
                '/\d+/',
                (string)$class_name,
                $classMatch
            )
                ? (int)$classMatch[0]
                : 0;

            $subjectById = [];
            $paperSubjects = [];

            foreach ($subjects as $subject) {
                $subjectId =
                    (int)$subject['id'];

                $subjectById[$subjectId] =
                    $subject;

                $paperInfo =
                    resultAnalysisPaperInfo(
                        (string)$subject[
                            'subject_name'
                        ]
                    );

                if (
                    $paperInfo['language'] !== '' &&
                    $paperInfo['paper'] > 0
                ) {
                    $paperSubjects
                        [$paperInfo['language']]
                        [$paperInfo['paper']] =
                            $subject;
                }
            }

            foreach ($students as $stu) {
                $studentId =
                    (int)$stu['id'];

                $studentGroup =
                    resultAnalysisDetectStudentGroup(
                        $stu,
                        $section_name,
                        $subjects,
                        $marksIndex,
                        $exam_id
                    );

                $failCount = 0;
                $failedSubjects = [];
                $processedSubjectIds = [];

                /*
                 * Bangla-I + Bangla-II এবং
                 * English-I + English-II:
                 * marksheet-এর মতো একটিমাত্র subject/fail।
                 */
                foreach (
                    ['bangla', 'english']
                    as $language
                ) {
                    $paperOne =
                        $paperSubjects[$language][1]
                        ?? null;

                    $paperTwo =
                        $paperSubjects[$language][2]
                        ?? null;

                    if (
                        !$paperOne ||
                        !$paperTwo
                    ) {
                        continue;
                    }

                    if (
                        !resultAnalysisShouldUseSubject(
                            (string)$paperOne[
                                'subject_name'
                            ],
                            $studentGroup,
                            $classNumber
                        )
                    ) {
                        continue;
                    }

                    $paperOneId =
                        (int)$paperOne['id'];

                    $paperTwoId =
                        (int)$paperTwo['id'];

                    $paperOneCurrent =
                        $marksIndex
                            [$studentId]
                            [$paperOneId]
                            [$exam_id]
                        ?? null;

                    $paperTwoCurrent =
                        $marksIndex
                            [$studentId]
                            [$paperTwoId]
                            [$exam_id]
                        ?? null;

                    $paperOnePrevious = (
                        $result_mode === 'combined' &&
                        $prev_exam_id > 0
                    )
                        ? (
                            $marksIndex
                                [$studentId]
                                [$paperOneId]
                                [$prev_exam_id]
                            ?? null
                        )
                        : null;

                    $paperTwoPrevious = (
                        $result_mode === 'combined' &&
                        $prev_exam_id > 0
                    )
                        ? (
                            $marksIndex
                                [$studentId]
                                [$paperTwoId]
                                [$prev_exam_id]
                            ?? null
                        )
                        : null;

                    $paperOneMarks =
                        resultAnalysisMarkComponents(
                            $paperOneCurrent,
                            $paperOnePrevious,
                            $result_mode
                        );

                    $paperTwoMarks =
                        resultAnalysisMarkComponents(
                            $paperTwoCurrent,
                            $paperTwoPrevious,
                            $result_mode
                        );

                    $hasAbsent =
                        !empty(
                            $paperOneMarks['absent']
                        ) ||
                        !empty(
                            $paperTwoMarks['absent']
                        );

                    $combinedWritten =
                        (float)$paperOneMarks[
                            'written'
                        ] +
                        (float)$paperTwoMarks[
                            'written'
                        ];

                    $combinedMcq =
                        (float)$paperOneMarks[
                            'mcq'
                        ] +
                        (float)$paperTwoMarks[
                            'mcq'
                        ];

                    $combinedPractical =
                        (float)$paperOneMarks[
                            'practical'
                        ] +
                        (float)$paperTwoMarks[
                            'practical'
                        ];

                    $combinedTotal =
                        $combinedWritten +
                        $combinedMcq +
                        $combinedPractical;

                    $isFailed = $hasAbsent;

                    if (!$isFailed) {
                        if ($language === 'bangla') {
                            $isFailed = (
                                round(
                                    $combinedMcq
                                ) < 20 ||
                                round(
                                    $combinedWritten
                                ) < 46
                            );
                        } else {
                            $isFailed = (
                                round(
                                    $combinedTotal
                                ) < 66
                            );
                        }
                    }

                    if ($isFailed) {
                        $failCount++;

                        $failedSubjects[] =
                            resultAnalysisFailLabel(
                                ucfirst($language),
                                $hasAbsent
                            );
                    }

                    $processedSubjectIds[
                        $paperOneId
                    ] = true;

                    $processedSubjectIds[
                        $paperTwoId
                    ] = true;
                }

                foreach ($subjects as $subject) {
                    $subjectId =
                        (int)$subject['id'];

                    if (
                        isset(
                            $processedSubjectIds[
                                $subjectId
                            ]
                        )
                    ) {
                        continue;
                    }

                    $subjectName =
                        (string)$subject[
                            'subject_name'
                        ];

                    if (
                        !resultAnalysisShouldUseSubject(
                            $subjectName,
                            $studentGroup,
                            $classNumber
                        )
                    ) {
                        continue;
                    }

                    $currentMark =
                        $marksIndex
                            [$studentId]
                            [$subjectId]
                            [$exam_id]
                        ?? null;

                    $previousMark = (
                        $result_mode === 'combined' &&
                        $prev_exam_id > 0
                    )
                        ? (
                            $marksIndex
                                [$studentId]
                                [$subjectId]
                                [$prev_exam_id]
                            ?? null
                        )
                        : null;

                    $components =
                        resultAnalysisMarkComponents(
                            $currentMark,
                            $previousMark,
                            $result_mode
                        );

                    $hasAbsent =
                        !empty(
                            $components['absent']
                        );

                    $isFailed =
                        !resultAnalysisSubjectPassed(
                            $components,
                            $subject
                        );

                    $isExtra =
                        resultAnalysisIsExtraSubject(
                            $subjectName,
                            $classNumber
                        );

                    $isOptional =
                        resultAnalysisIsOptionalSubject(
                            $stu,
                            $subject,
                            $studentGroup,
                            $classNumber
                        );

                    /*
                     * Marksheet-এর নিয়ম:
                     * - Main subject fail হলে count হবে।
                     * - Optional/Extra কম নম্বরে fail হলে count হবে না।
                     * - কিন্তু যেকোনো subject-এ A থাকলে fail হবে।
                     */
                    $shouldCountFail = (
                        $hasAbsent ||
                        (
                            $isFailed &&
                            !$isExtra &&
                            !$isOptional
                        )
                    );

                    if ($shouldCountFail) {
                        $failCount++;

                        $failedSubjects[] =
                            resultAnalysisFailLabel(
                                $subjectName,
                                $hasAbsent
                            );
                    }
                }

                $studentInfo = [
                    'name' => (string)(
                        $stu['name'] ?? ''
                    ),
                    'roll' => (string)(
                        $stu['roll_number'] ?? ''
                    ),
                    'id' => $studentId,
                    'list' => implode(
                        ', ',
                        $failedSubjects
                    ),
                ];

                /*
                 * Correct calculation-এর পর main fail সর্বোচ্চ
                 * সাধারণত 9। Safety হিসেবে 10+ হলে 10 bucket।
                 */
                $bucket = min(
                    max($failCount, 0),
                    10
                );

                $analysis_data[$bucket][] =
                    $studentInfo;
            }
        }
    } catch (Throwable $e) {
        $processing_error =
            $e->getMessage();

        error_log(
            'Result Analysis Error: ' .
            $e->getMessage() .
            ' | File: ' .
            $e->getFile() .
            ' | Line: ' .
            $e->getLine()
        );
    }
}

?>

<style>
    .criteria-box { background: #f8f9fa; border: 1px solid #ddd; padding: 15px; border-radius: 5px; }
    .form-check-label { font-weight: bold; cursor: pointer; }
    @media print {
        .no-print { display: none !important; }
        .page-break { page-break-before: always; }
        .print-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .print-table th, .print-table td { border: 1px solid black; padding: 5px; text-align: center; }
        body { background: white; }
    }
    .fail-card { margin-bottom: 30px; border: 1px solid #ccc; }
    .fail-header { padding: 10px; font-weight: bold; color: white; text-align: center; }
    .bg-pass { background: #198754; } 
    .bg-fail { background: #dc3545; }
    .bg-warn { background: #ffc107; color: black; }
</style>

<div class="container mt-4 mb-5">
    
    <div class="card shadow-sm border-0 no-print mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="m-0"><i class="fas fa-filter"></i> ফেইল লিস্ট জেনারেটর (Fail List Filter)</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="">
                <div class="row g-3">
                    
                    <div class="col-md-3">
                        <label class="fw-bold text-danger">রেজাল্ট মোড</label>
                        <select name="result_mode" class="form-control border-danger" onchange="this.form.submit()">
                            <option value="single" <?= ($result_mode == 'single') ? 'selected' : '' ?>>Single Exam</option>
                            <option value="combined" <?= ($result_mode == 'combined') ? 'selected' : '' ?>>Combined (Grand Final)</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="fw-bold">পরীক্ষা (Latest)</label>
                        <select name="exam_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php
                            $exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                            foreach($exams as $ex) echo "<option value='{$ex['id']}' ".($exam_id==$ex['id']?'selected':'').">{$ex['exam_name']}</option>";
                            ?>
                        </select>
                    </div>

                    <?php if($result_mode == 'combined'): ?>
                    <div class="col-md-3">
                        <label class="fw-bold text-primary">পূর্ববর্তী পরীক্ষা (Previous)</label>
                        <select name="prev_exam_id" class="form-control" required>
                            <option value="">Select Previous Exam</option>
                            <?php foreach($exams as $ex) echo "<option value='{$ex['id']}' ".($prev_exam_id==$ex['id']?'selected':'').">{$ex['exam_name']}</option>"; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="col-md-2">
                        <label>ক্লাস</label>
                        <?php if($is_teacher): ?>
                            <input type="text" class="form-control bg-light" value="<?= $assigned_class ?>" readonly>
                            <input type="hidden" name="class_name" value="<?= $assigned_class ?>">
                        <?php else: ?>
                            <select name="class_name" id="class_select" class="form-control" required>
                                <option value="">Class</option>
                                <?php
                                $cl = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC")->fetchAll();
                                foreach($cl as $c) echo "<option value='{$c['class']}' ".($class_name==$c['class']?'selected':'').">{$c['class']}</option>";
                                ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-2">
                        <label>সেকশন</label>
                        <?php if($is_teacher): ?>
                            <input type="text" class="form-control bg-light" value="<?= $assigned_section ?>" readonly>
                            <input type="hidden" name="section_name" value="<?= $assigned_section ?>">
                        <?php else: ?>
                            <select name="section_name" id="section_select" class="form-control" required>
                                <option value="<?= resultAnalysisEscape($section_name) ?>"><?= $section_name ? $section_name : 'Sec' ?></option>
                            </select>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="row mt-3">
                    <div class="col-12">
                         <div class="criteria-box">
                            <label class="mb-2 text-danger fw-bold">কোন কোন লিস্ট দেখতে চান? (টিক দিন)</label> <br>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="criteria[]" value="0" id="c0" <?= (in_array('0', $selected_criteria))?'checked':'' ?>>
                                <label class="form-check-label text-success" for="c0">✅ All Pass</label>
                            </div>
                            <?php for($i=1; $i<=10; $i++): ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="criteria[]" value="<?= $i ?>" id="c<?= $i ?>" <?= (in_array($i, $selected_criteria))?'checked':'' ?>>
                                <label class="form-check-label" for="c<?= $i ?>"><?= ($i === 10) ? '10+ Fail' : $i . ' Fail' ?></label>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="col-12 mt-3 text-center">
                        <button type="submit" class="btn btn-primary fw-bold px-5">🔍 লিস্ট তৈরি করুন</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if($processing_error !== ''): ?>
        <div class="alert alert-danger text-center no-print">
            <strong>Result Analysis Error:</strong>
            <?= resultAnalysisEscape($processing_error) ?>
        </div>
    <?php elseif($processing_notice !== ''): ?>
        <div class="alert alert-warning text-center no-print">
            <?= resultAnalysisEscape($processing_notice) ?>
        </div>
    <?php endif; ?>

    <?php if(
        $exam_id &&
        !empty($selected_criteria) &&
        $processing_error === '' &&
        $processing_notice === ''
    ): ?>
        
        <div class="no-print text-center mb-4">
            <button onclick="window.print()" class="btn btn-warning fw-bold px-4 shadow">
                <i class="fas fa-print"></i> প্রিন্ট করুন
            </button>
        </div>

        <?php 
        $has_data = false;
        foreach($selected_criteria as $index => $fail_qty): 
            if(!isset($analysis_data[$fail_qty]) || count($analysis_data[$fail_qty]) == 0) continue;
            $has_data = true;
            $bg = ($fail_qty == 0) ? 'bg-pass' : (($fail_qty <= 2) ? 'bg-warn' : 'bg-fail');
            $title = ($fail_qty == 0) ? "🎉 সব বিষয়ে কৃতকার্য" : "⚠️ {$fail_qty} বিষয়ে অকৃতকার্য";
        ?>
            <div class="<?= ($index > 0) ? 'page-break' : '' ?>"></div>
            <div class="fail-card">
                <div class="fail-header <?= $bg ?>">
                    <h3 class="m-0"><?= $title ?></h3>
                    <small><?= resultAnalysisEscape($exam_info_str) ?> | Class: <?= resultAnalysisEscape($class_name) ?> (<?= resultAnalysisEscape($section_name) ?>) | Total: <?= count($analysis_data[$fail_qty]) ?></small>
                </div>
                <div class="p-3">
                    <table class="table table-bordered table-striped text-center print-table">
                        <thead><tr><th>Roll</th><th>Name</th><th>ID</th><th>Details</th></tr></thead>
                        <tbody>
                            <?php foreach($analysis_data[$fail_qty] as $s): ?>
                                <tr>
                                    <td><?= resultAnalysisEscape($s['roll']) ?></td>
                                    <td class="text-start ps-3 fw-bold"><?= resultAnalysisEscape($s['name']) ?></td>
                                    <td><?= (int)$s['id'] ?></td>
                                    <td class="<?= ($fail_qty==0)?'text-success fw-bold':'text-danger text-start ps-2' ?>">
                                        <?= ($fail_qty==0) ? 'Passed' : resultAnalysisEscape($s['list']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                     <div class="row mt-5 pt-4 d-none d-print-flex">
                        <div class="col-4 text-center"><span style="border-top:1px solid black;">Class Teacher</span></div>
                        <div class="col-4 text-center"><span style="border-top:1px solid black;">Exam Controller</span></div>
                        <div class="col-4 text-center"><span style="border-top:1px solid black;">Headmaster</span></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if(!$has_data): ?><div class="alert alert-info text-center">No Data Found.</div><?php endif; ?>
    <?php endif; ?>
</div>

<?php if(!$is_teacher): ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    $('#class_select').change(function() {
        var class_name = $(this).val();
        $.ajax({ url: "get_dropdown_data.php", method: "POST", data: {action: 'get_sections', class_name: class_name}, success: function(data) { $('#section_select').html(data); } });
    });
});
</script>
<?php endif; ?>

<?php if($user_type == 'admin') { include 'footer.php'; } else { include 'footer_teacher.php'; } ?>