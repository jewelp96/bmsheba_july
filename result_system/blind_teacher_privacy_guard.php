<?php
// File: result_system/blind_teacher_privacy_guard.php
//
// FINAL HARD LOCK
//
// RULE:
// Admin = সবসময় access
// Class 6-9 = কোনো পরিবর্তন নেই
// Class 10 normal exam = কোনো পরিবর্তন নেই
//
// Class 10 Blind-enabled exam:
// teacher_result_locked = 1
//     Teacher Marksheets / Result / Tabulation / Merit / Overview BLOCK
//
// teacher_result_locked = 0
//     Teacher result দেখতে পারবে
//
// Blind-enabled exam হলে পুরোনো Name/Roll mark entry ব্যবহার করতে পারবে না।

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !isset($pdo_result)
    || !($pdo_result instanceof PDO)
) {
    return;
}


/*
|--------------------------------------------------------------------------
| USER TYPE
|--------------------------------------------------------------------------
*/

function blindHardCurrentUserType(): string
{
    return strtolower(
        trim(
            (string)(
                $_SESSION['user_type']
                ?? $_SESSION['role']
                ?? ''
            )
        )
    );
}


function blindHardIsAdmin(): bool
{
    return in_array(
        blindHardCurrentUserType(),
        [
            'admin',
            'administrator',
            'superadmin',
            'super_admin'
        ],
        true
    );
}


/*
|--------------------------------------------------------------------------
| REQUEST VALUE
|--------------------------------------------------------------------------
*/

function blindHardRequestValue(
    array $keys,
    $default = ''
) {
    foreach ($keys as $key) {

        if (
            isset($_POST[$key])
            && $_POST[$key] !== ''
        ) {
            return $_POST[$key];
        }

        if (
            isset($_GET[$key])
            && $_GET[$key] !== ''
        ) {
            return $_GET[$key];
        }

        if (
            isset($_REQUEST[$key])
            && $_REQUEST[$key] !== ''
        ) {
            return $_REQUEST[$key];
        }
    }

    return $default;
}


function blindHardExamId(): int
{
    return (int)blindHardRequestValue(
        [
            'exam_id',
            'examId',
            'exam',
            'selected_exam_id',
            'selected_exam',
            'eid'
        ],
        0
    );
}


function blindHardSection(): string
{
    return trim(
        (string)blindHardRequestValue(
            [
                'section_name',
                'section',
                'selected_section',
                'sectionName',
                'sec'
            ],
            ''
        )
    );
}


function blindHardSubjectId(): int
{
    return (int)blindHardRequestValue(
        [
            'subject_id',
            'subject',
            'selected_subject',
            'subjectId',
            'sub_id'
        ],
        0
    );
}


function blindHardCurrentScript(): string
{
    return strtolower(
        basename(
            (string)(
                $_SERVER['SCRIPT_NAME']
                ?? $_SERVER['PHP_SELF']
                ?? ''
            )
        )
    );
}


/*
|--------------------------------------------------------------------------
| LOAD BLIND SETTINGS
|--------------------------------------------------------------------------
*/

function blindHardLoadPolicy(
    PDO $pdoResult,
    int $examId
): ?array {

    if ($examId <= 0) {
        return null;
    }

    try {

        $stmt = $pdoResult->prepare(
            "SELECT
                id,
                exam_id,
                class_name,
                enabled,
                marks_locked,
                teacher_result_locked
             FROM exam_blind_settings
             WHERE exam_id = ?
               AND enabled = 1
               AND CAST(class_name AS UNSIGNED) = 10
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute([
            $examId
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;

    } catch (Throwable $e) {

        error_log(
            'Blind Hard Lock Error: '
            . $e->getMessage()
        );

        return null;
    }
}


/*
|--------------------------------------------------------------------------
| BLOCK RESULT
|--------------------------------------------------------------------------
*/

function blindHardBlockResult(): void
{
    http_response_code(403);

    echo '
    <!DOCTYPE html>
    <html lang="bn">
    <head>
        <meta charset="UTF-8">

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1"
        >

        <title>Result Locked</title>

        <style>
            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                padding: 30px 15px;
                background: #f3f5f9;
                font-family:
                    Arial,
                    "Noto Sans Bengali",
                    sans-serif;
                color: #222;
            }

            .lock-box {
                max-width: 780px;
                margin: 70px auto;
                padding: 40px 30px;
                background: #fff;
                border-radius: 14px;
                border-left: 7px solid #dc3545;
                box-shadow:
                    0 8px 28px
                    rgba(0,0,0,.10);
                text-align: center;
            }

            .lock-icon {
                font-size: 50px;
                margin-bottom: 15px;
            }

            h2 {
                margin: 0 0 20px;
                color: #dc3545;
            }

            p {
                line-height: 1.8;
                font-size: 17px;
            }

            .btn {
                display: inline-block;
                margin-top: 12px;
                padding: 12px 22px;
                background: #343a40;
                color: #fff;
                text-decoration: none;
                border-radius: 6px;
                font-weight: bold;
            }
        </style>
    </head>

    <body>

        <div class="lock-box">

            <div class="lock-icon">
                🔒
            </div>

            <h2>
                Class 10 Test Result Locked
            </h2>

            <p>
                এই Test পরীক্ষার Result বর্তমানে
                Teacher-এর জন্য Admin দ্বারা Lock করা হয়েছে।
            </p>

            <p>
                Marksheet, Tabulation Sheet,
                Merit List, Result Overview,
                Student Name/Roll সহ Result
                বর্তমানে দেখা যাবে না।
            </p>

            <p>
                Admin
                <strong>Allow Teacher Result</strong>
                দিলে আবার Result দেখা যাবে।
            </p>

            <a
                class="btn"
                href="teacher_dashboard.php"
            >
                Teacher Dashboard
            </a>

        </div>

    </body>
    </html>';

    exit;
}


/*
|--------------------------------------------------------------------------
| REDIRECT OLD MARK ENTRY
|--------------------------------------------------------------------------
*/

function blindHardRedirectToCodeEntry(
    int $examId,
    string $section,
    int $subjectId
): void {

    $url =
        'blind_mark_entry.php'
        . '?exam_id='
        . urlencode((string)$examId)
        . '&class_name=10';

    if ($section !== '') {

        $url .=
            '&section_name='
            . urlencode($section);
    }

    if ($subjectId > 0) {

        $url .=
            '&subject_id='
            . urlencode((string)$subjectId);
    }

    if (!headers_sent()) {

        header(
            'Location: ' . $url
        );

        exit;
    }

    $safeUrl = htmlspecialchars(
        $url,
        ENT_QUOTES,
        'UTF-8'
    );

    echo '
    <script>
        window.location.href = '
        . json_encode($url)
        . ';
    </script>

    <div style="
        max-width:700px;
        margin:60px auto;
        text-align:center;
        font-family:Arial;
    ">

        <h2>
            Blind Test Mark Entry
        </h2>

        <p>
            এই Test-এর জন্য Name/Roll দিয়ে
            Mark Entry বন্ধ।
        </p>

        <a href="' . $safeUrl . '">
            Open Blind Mark Entry
        </a>

    </div>';

    exit;
}


/*
|--------------------------------------------------------------------------
| START CHECK
|--------------------------------------------------------------------------
*/

// Admin কখনো block হবে না।
if (blindHardIsAdmin()) {
    return;
}


$examId =
    blindHardExamId();


// Exam এখনো select না করলে page স্বাভাবিকভাবে খুলবে।
if ($examId <= 0) {
    return;
}


$policy =
    blindHardLoadPolicy(
        $pdo_result,
        $examId
    );


// Blind Class 10 exam না হলে কোনো পরিবর্তন নেই।
if (!$policy) {
    return;
}


$script =
    blindHardCurrentScript();

$section =
    blindHardSection();

$subjectId =
    blindHardSubjectId();


/*
|--------------------------------------------------------------------------
| OLD NAME / ROLL MARK ENTRY
|--------------------------------------------------------------------------
*/

$oldMarkEntryPages = [

    'mark_entry_class_teacher.php',

    'mark_entry_subject.php',

    'mark_entry.php'
];


if (
    in_array(
        $script,
        $oldMarkEntryPages,
        true
    )
) {

    blindHardRedirectToCodeEntry(
        $examId,
        $section,
        $subjectId
    );
}


/*
|--------------------------------------------------------------------------
| TEACHER RESULT LOCK
|--------------------------------------------------------------------------
*/

$teacherResultLocked =
    (int)(
        $policy['teacher_result_locked']
        ?? 1
    );


if ($teacherResultLocked !== 1) {

    // Admin Allow Teacher Result দিয়েছে।
    return;
}


/*
|--------------------------------------------------------------------------
| RESULT PAGES
|--------------------------------------------------------------------------
*/

$blockedPages = [

    'print_marksheet_ct.php',

    'print_marksheet.php',

    'view_marksheet_print.php',

    'view_marksheet_print_senior.php',

    'view_marksheet_print_junior.php',

    'view_result.php',

    'class_merit_list.php',

    'result_overview.php',

    'result_analysis.php',

    'print_tabulation.php',

    'print_tabulation_admin.php',

    'tabulation.php',

    'tabulation_sheet.php',

    'result_sheet.php',

    'print_result.php',

    'student_result.php',

    'result_report.php'
];


if (
    in_array(
        $script,
        $blockedPages,
        true
    )
) {

    blindHardBlockResult();
}


/*
|--------------------------------------------------------------------------
| EXTRA SAFETY
|--------------------------------------------------------------------------
*/

$blockedKeywords = [

    'marksheet',

    'tabulation',

    'merit',

    'result_overview',

    'result_analysis',

    'result_sheet',

    'student_result'
];


foreach ($blockedKeywords as $keyword) {

    if (
        strpos(
            $script,
            $keyword
        ) !== false
    ) {

        blindHardBlockResult();
    }
}