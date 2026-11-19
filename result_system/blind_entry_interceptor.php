<?php
// File: result_system/blind_entry_interceptor.php
//
// Put this file in result_system/.
// Then require it immediately after db_config.php in:
// 1) mark_entry.php
// 2) mark_entry_subject.php
//
// It prevents a Blind Exam from loading through the old Name/Roll mark-entry UI.

require_once __DIR__ . '/blind_exam_helper.php';

$blindRouteExamId = (int)(
    $_REQUEST['exam_id']
    ?? 0
);

$blindRouteClassName = trim(
    (string)(
        $_REQUEST['class_name']
        ?? $_REQUEST['class']
        ?? ''
    )
);

$blindRouteSectionName = trim(
    (string)(
        $_REQUEST['section_name']
        ?? $_REQUEST['section']
        ?? ''
    )
);

$blindRouteSubjectId = (int)(
    $_REQUEST['subject_id']
    ?? 0
);

if (
    $blindRouteExamId > 0
    &&
    $blindRouteClassName !== ''
    &&
    $blindRouteSectionName !== ''
    &&
    blindExamEnabled(
        $pdo_result,
        $blindRouteExamId,
        $blindRouteClassName,
        $blindRouteSectionName
    )
) {
    $target =
        'blind_mark_entry.php'
        . '?exam_id=' . urlencode((string)$blindRouteExamId)
        . '&class_name=' . urlencode($blindRouteClassName)
        . '&section_name=' . urlencode($blindRouteSectionName);

    if ($blindRouteSubjectId > 0) {
        $target .=
            '&subject_id='
            . urlencode((string)$blindRouteSubjectId);
    }

    /*
     * If old page tried to SAVE, do not save anything there.
     * Move user to the Blind Mark Entry page instead.
     */
    if (!headers_sent()) {
        header(
            'Location: ' . $target
        );
        exit;
    }

    $safeTarget = htmlspecialchars(
        $target,
        ENT_QUOTES,
        'UTF-8'
    );

    echo "
    <div style='
        max-width:720px;
        margin:50px auto;
        padding:30px;
        background:#fff;
        border:1px solid #ddd;
        border-radius:10px;
        text-align:center;
        font-family:Arial,sans-serif;
    '>
        <h2 style='color:#0d6efd;'>
            Blind Test Mode
        </h2>

        <p>
            এই পরীক্ষায় Student Name/Roll দিয়ে mark entry বন্ধ।
            Code Number page ব্যবহার করুন।
        </p>

        <a
            href='{$safeTarget}'
            style='
                display:inline-block;
                padding:11px 20px;
                background:#0d6efd;
                color:#fff;
                text-decoration:none;
                border-radius:6px;
                font-weight:bold;
            '
        >
            Open Blind Mark Entry
        </a>
    </div>

    <script>
        setTimeout(function () {
            window.location.href =
                " . json_encode($target) . ";
        }, 800);
    </script>
    ";

    exit;
}
