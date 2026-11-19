<?php
// File: result_system/blind_result_guard.php
// Include AFTER db_config.php and AFTER class/exam/section variables are available.

require_once __DIR__ . '/blind_exam_helper.php';

function blindGuardResultForTeacher(
    PDO $pdoResult,
    int $examId,
    string $className,
    string $sectionName = ''
): void {
    $userType = strtolower(
        trim((string)(
            $_SESSION['user_type']
            ?? $_SESSION['role']
            ?? ''
        ))
    );

    $isAdmin = in_array(
        $userType,
        ['admin', 'administrator'],
        true
    );

    if ($isAdmin) {
        return;
    }

    if (
        blindExamEnabled(
            $pdoResult,
            $examId,
            $className,
            $sectionName
        )
    ) {
        http_response_code(403);

        die("
        <div style='
            max-width:720px;
            margin:80px auto;
            padding:35px;
            text-align:center;
            font-family:Arial,sans-serif;
            border:1px solid #ddd;
            border-radius:12px;
            background:#fff;
        '>
            <h2 style='color:#dc3545;'>
                🔒 Test Result Restricted
            </h2>

            <p style='font-size:17px;'>
                এই Blind Test পরীক্ষার result শুধুমাত্র Admin দেখতে এবং print করতে পারবেন।
            </p>

            <a
                href='teacher_dashboard.php'
                style='
                    display:inline-block;
                    margin-top:15px;
                    padding:10px 18px;
                    background:#222;
                    color:#fff;
                    text-decoration:none;
                    border-radius:6px;
                '
            >
                Dashboard
            </a>
        </div>
        ");
    }
}
