<?php

// ফাইল: Result_system/view_marksheet_print_junior.php

session_start();

error_reporting(0);

include 'db_config.php';
require_once __DIR__ . '/marksheet_present_helper.php';



$host_name = $_SERVER['HTTP_HOST'];

$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');

$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';

$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';





/**

 * শুধু POST/GET থেকে input নেবে।

 * Cookie বা পুরোনো $_REQUEST value দিয়ে student filter হবে না।

 */

function marksheetRequestValue(array $keys, string $default = ''): string

{

    foreach ($keys as $key) {

        if (array_key_exists($key, $_POST)) {

            return trim((string)$_POST[$key]);

        }

    }



    foreach ($keys as $key) {

        if (array_key_exists($key, $_GET)) {

            return trim((string)$_GET[$key]);

        }

    }



    return $default;

}



function marksheetNormalizeRoll(string $roll): string

{

    $roll = trim($roll);

    $lower = strtolower($roll);



    if (

        $roll === '' ||

        $roll === '0' ||

        $lower === 'all' ||

        $lower === 'all students'

    ) {

        return '';

    }



    return $roll;

}



// --- ইনপুট রিসিভ ---

$class_name = marksheetRequestValue(

    ['class', 'class_name']

);



$section_name = marksheetRequestValue(

    ['section', 'section_name']

);



$exam_id = marksheetRequestValue(

    ['exam_id']

);



$prev_exam_id = marksheetRequestValue(

    ['prev_exam_id']

);



$roll_number = marksheetNormalizeRoll(

    marksheetRequestValue(['roll_number'])

);



$result_type = marksheetRequestValue(

    ['result_type'],

    'single'

);



if(empty($class_name) || empty($section_name) || empty($exam_id)) {

    die("<h3 style='color:red; text-align:center; margin-top:50px;'>Error: Missing required parameters!</h3>");

}



// --- হেল্পার ফাংশন ---

function showMark($val) {

    if($val == -1 || $val == '-1') return '<span style="color:red; font-weight:bold;">A</span>';

    if($val === 0 || $val === '0' || $val === '') return '-';

    return round($val);

}



function getVal($val) {

    return ($val == -1 || $val == '') ? 0 : $val;

}



// কোনো component-এ -1 থাকলে সেটি Absent (A)।

function hasAbsentMark($markRow) {

    if (!is_array($markRow) || empty($markRow['exists'])) return false;



    foreach (['wr', 'mcq', 'prac'] as $key) {

        if (isset($markRow[$key]) && (float)$markRow[$key] === -1.0) {

            return true;

        }

    }



    return false;

}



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



function normalizeJuniorSubjectName($subjectName) {

    $subjectName = strtolower(trim((string)$subjectName));

    $subjectName = str_replace(['&', '_'], [' and ', ' '], $subjectName);

    return preg_replace('/\s+/', ' ', $subjectName);

}



function isJuniorExtraSubject($subjectName) {

    $subjectName = normalizeJuniorSubjectName($subjectName);



    return (

        strpos($subjectName, 'physical education') !== false ||

        strpos($subjectName, 'agriculture') !== false ||

        strpos($subjectName, 'agri studies') !== false ||

        $subjectName === 'agri'

    );

}



function getJuniorResultComment($isFail, $gpa) {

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



function juniorOrdinalPosition($number) {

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



function juniorClassNumber($className) {

    return preg_match('/\d+/', (string)$className, $m)

        ? (int)$m[0]

        : 0;

}



/**

 * Overall Position-এর জন্য Class 7/8-এর valid section:

 * A, B, C, D, E, F

 *

 * Section name-এর dot/hyphen/space থাকলেও normalized key ব্যবহার হবে।

 */

function juniorOverallSectionAllowed($sectionName) {

    $key = strtoupper(

        preg_replace(

            '/[^A-Z0-9]/i',

            '',

            trim((string)$sectionName)

        )

    );



    return in_array(

        $key,

        ['A', 'B', 'C', 'D', 'E', 'F'],

        true

    );

}



/**

 * Overall Position section scope:

 *

 * Class 6:

 *   সব section (Jui, Beli, Shapla, Joba, Shimul, Polash ইত্যাদি)

 *

 * Class 7-8:

 *   শুধু A, B, C, D, E, F

 */

function juniorOverallScopeAllowed($classNo, $sectionName) {

    $classNo = (int)$classNo;



    if ($classNo === 6) {

        return true;

    }



    if (in_array($classNo, [7, 8], true)) {

        return juniorOverallSectionAllowed(

            $sectionName

        );

    }



    return false;

}



/**

 * Bangla/English 1st-2nd paper-এর নাম বিভিন্নভাবে লেখা হলেও

 * একই group ও paper number শনাক্ত করে।

 * Supported examples:

 * Bangla-1st, Bangla-I, Bangla-1, Bangla First

 * Bangla-2nd, Bangla-II, Bangla-2, Bangla Second

 * English-এর ক্ষেত্রেও একই নিয়ম।

 */

function getPairedSubjectInfo($subjectName) {

    $clean = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string)$subjectName));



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



    // 2nd/II আগে check করা জরুরি, কারণ "ii"-এর ভিতরে "i" আছে।

    if (preg_match('/(2nd|second|ii|2)$/', $partText)) {

        return ['group' => $group, 'part' => 2];

    }



    if (preg_match('/(1st|first|i|1)$/', $partText)) {

        return ['group' => $group, 'part' => 1];

    }



    return null;

}



function getAttendance($pdo, $db_att, $sid, $cls) {

    $y = date('Y');

    try {

        $t = $pdo->prepare("SELECT COUNT(DISTINCT attendance_date) FROM $db_att.attendance WHERE class=? AND YEAR(attendance_date)=?");

        $t->execute([$cls, $y]);

        $p = $pdo->prepare("SELECT COUNT(*) FROM $db_att.attendance WHERE student_id=? AND (status='Present' OR status='Late') AND YEAR(attendance_date)=?");

        $p->execute([$sid, $y]);

        return ['total'=>$t->fetchColumn(), 'present'=>$p->fetchColumn()];

    } catch(Exception $e) { return ['total'=>0, 'present'=>0]; }

}



// --- ডাটা ফেচিং ---

// Position হিসাবের জন্য একই Class/Section-এর সব ছাত্র load হবে।

$sql = "SELECT *

        FROM $db_att.students

        WHERE TRIM(class) = ? AND TRIM(section) = ?

        ORDER BY CAST(roll_number AS UNSIGNED) ASC, roll_number ASC";



$stmt = $pdo_att->prepare($sql);

$stmt->execute([$class_name, $section_name]);

$all_students = $stmt->fetchAll(PDO::FETCH_ASSOC);



if(empty($all_students)) {

    die("<h2 style='text-align:center; color:red;'>No Student Found!</h2>");

}



// Single marksheet হলে শুধু selected roll render হবে,

// কিন্তু Position সব ছাত্রের result ধরে হিসাব হবে।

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

    die("<h2 style='text-align:center; color:red;'>Selected Roll Not Found!</h2>");

}



/*

|--------------------------------------------------------------------------

| OVERALL POSITION STUDENT SCOPE

|--------------------------------------------------------------------------

| Existing Position = current Section only (unchanged)

|

| Class 6 Overall = Class 6-এর সব Section

|                   (Jui/Beli/Shapla/Joba/Shimul/Polash ইত্যাদি)

|

| Class 7 Overall = A + B + C + D + E + F

| Class 8 Overall = A + B + C + D + E + F

|--------------------------------------------------------------------------

*/

$junior_class_no = juniorClassNumber($class_name);

$ranking_students = $all_students;



if (in_array($junior_class_no, [6, 7, 8], true)) {

    $stmt_class_students = $pdo_att->prepare(

        "SELECT *

         FROM $db_att.students

         WHERE TRIM(class) = ?

         ORDER BY

            section ASC,

            CAST(roll_number AS UNSIGNED) ASC,

            roll_number ASC"

    );



    $stmt_class_students->execute([

        $class_name

    ]);



    $class_students =

        $stmt_class_students->fetchAll(PDO::FETCH_ASSOC);



    $ranking_students = array_values(array_filter(

        $class_students,

        function($student) use ($junior_class_no) {

            return juniorOverallScopeAllowed(

                $junior_class_no,

                $student['section'] ?? ''

            );

        }

    ));



    // Safety fallback: overall scope-এ student না পাওয়া গেলে

    // current section marksheet বন্ধ হবে না।

    if (empty($ranking_students)) {

        $ranking_students = $all_students;

    }

}



$stmt_sub = $pdo_result->prepare("SELECT * FROM $db_res.subjects WHERE class_name = ? ORDER BY id ASC");

$stmt_sub->execute([$class_name]);

$subjects = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);



// সর্টিং: Bangla 1st/2nd ও English 1st/2nd সব naming format অনুযায়ী পাশাপাশি থাকবে

usort($subjects, function($a, $b) {

    $pairA = getPairedSubjectInfo($a['subject_name']);

    $pairB = getPairedSubjectInfo($b['subject_name']);



    $priorityA = 50;

    $priorityB = 50;



    if ($pairA) {

        $priorityA = ($pairA['group'] === 'bangla' ? 0 : 2) + $pairA['part'];

    }

    if ($pairB) {

        $priorityB = ($pairB['group'] === 'bangla' ? 0 : 2) + $pairB['part'];

    }



    $otherPriority = [

        'math' => 5,

        'ict' => 6,

        'religion' => 7,

        'islam' => 7,

        'science' => 8,

        'bgs' => 9,

        'socialscience' => 9,

        'sscience' => 9

    ];



    $nameA = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $a['subject_name']));

    $nameB = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $b['subject_name']));



    if (!$pairA) {

        foreach ($otherPriority as $key => $value) {

            if (strpos($nameA, $key) !== false) {

                $priorityA = $value;

                break;

            }

        }

    }



    if (!$pairB) {

        foreach ($otherPriority as $key => $value) {

            if (strpos($nameB, $key) !== false) {

                $priorityB = $value;

                break;

            }

        }

    }



    return ($priorityA === $priorityB)

        ? strcmp($nameA, $nameB)

        : ($priorityA < $priorityB ? -1 : 1);

});



// মার্ক আনার ফাংশন

function buildJuniorRawMarks($m) {

    if(!$m) {

        return [

            'wr'=>0,

            'mcq'=>0,

            'prac'=>0,

            'total'=>0,

            'exists'=>false

        ];

    }



    $wr = isset($m['written_mark'])

        ? $m['written_mark']

        : 0;



    $mcq = isset($m['mcq_mark'])

        ? $m['mcq_mark']

        : 0;



    $prac = isset($m['practical_mark'])

        ? $m['practical_mark']

        : 0;



    $wr_v = ($wr == -1) ? 0 : $wr;

    $mcq_v = ($mcq == -1) ? 0 : $mcq;

    $prac_v = ($prac == -1) ? 0 : $prac;



    return [

        'wr'=>$wr,

        'mcq'=>$mcq,

        'prac'=>$prac,

        'total'=>($wr_v + $mcq_v + $prac_v),

        'exists'=>true

    ];

}



function getRawMarks($pdo, $db, $sid, $sub_id, $eid) {

    if(empty($eid)) {

        return [

            'wr'=>0,

            'mcq'=>0,

            'prac'=>0,

            'total'=>0,

            'exists'=>false

        ];

    }



    $q = $pdo->prepare(

        "SELECT *

         FROM $db.marks

         WHERE student_id=?

           AND subject_id=?

           AND exam_id=?

         LIMIT 1"

    );



    $q->execute([

        $sid,

        $sub_id,

        $eid

    ]);



    return buildJuniorRawMarks(

        $q->fetch(PDO::FETCH_ASSOC)

    );

}



function juniorRawMarksHasActualValue(array $markRow) {

    if(empty($markRow['exists'])) {

        return false;

    }



    return (

        (float)($markRow['wr'] ?? 0) != 0 ||

        (float)($markRow['mcq'] ?? 0) != 0 ||

        (float)($markRow['prac'] ?? 0) != 0

    );

}



function isJuniorPhysicalAgricultureCombinedName($subjectName) {

    $name = strtolower(

        trim((string)$subjectName)

    );



    $hasPhysical =

        strpos($name, 'physical') !== false;



    $hasAgriculture =

        strpos($name, 'agriculture') !== false ||

        strpos($name, 'agri') !== false;



    return $hasPhysical && $hasAgriculture;

}



function getJuniorMarksForSubject(

    $pdo,

    $db,

    $sid,

    array $subject,

    $eid

) {

    $subjectId =

        (int)($subject['id'] ?? 0);



    $exact = getRawMarks(

        $pdo,

        $db,

        $sid,

        $subjectId,

        $eid

    );



    // Normal subject অথবা exact row-তে actual mark থাকলে আগের result-ই।

    if(

        !isJuniorPhysicalAgricultureCombinedName(

            $subject['subject_name'] ?? ''

        ) ||

        juniorRawMarksHasActualValue($exact)

    ) {

        return $exact;

    }



    if(empty($eid)) {

        return $exact;

    }



    try {

        $className =

            trim((string)(

                $subject['class_name']

                ?? ''

            ));



        $sql =

            "SELECT m.*

             FROM $db.marks m

             INNER JOIN $db.subjects s

                ON s.id = m.subject_id

             WHERE m.student_id = ?

               AND m.exam_id = ?

               AND (

                    TRIM(CAST(s.class_name AS CHAR)) = TRIM(?)

                    OR CAST(s.class_name AS UNSIGNED)

                       = CAST(? AS UNSIGNED)

               )

               AND m.subject_id <> ?

               AND (

                    LOWER(s.subject_name)

                        LIKE '%physical%'

                    OR LOWER(s.subject_name)

                        LIKE '%agriculture%'

                    OR LOWER(s.subject_name)

                        LIKE '%agri%'

               )

               AND (

                    m.written_mark <> 0

                    OR m.mcq_mark <> 0

                    OR m.practical_mark <> 0

                    OR m.total_mark <> 0

               )

             ORDER BY

                CASE

                    WHEN LOWER(s.subject_name)

                         LIKE '%physical%'

                    THEN 0

                    ELSE 1

                END,

                m.id DESC

             LIMIT 1";



        $stmt = $pdo->prepare($sql);



        $stmt->execute([

            $sid,

            $eid,

            $className,

            $className,

            $subjectId

        ]);



        $alternative =

            $stmt->fetch(PDO::FETCH_ASSOC);



        if($alternative) {

            return buildJuniorRawMarks(

                $alternative

            );

        }

    } catch(Throwable $e) {

        error_log(

            'Junior marksheet Physical/Agriculture resolver: '

            . $e->getMessage()

        );

    }



    return $exact;

}



?>



<!DOCTYPE html>

<html>

<head>

    <title>Result Sheet</title>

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

            border: 4px double #111;

            box-shadow: inset 0 0 0 1px #777;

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

            grid-template-columns: 10% 64% 26%;

            align-items: start;

            gap: 2mm;

            border-bottom: 1.5px solid #111;

            padding-top: 1.5mm;

            padding-bottom: 3.5mm;

        }



        .logo-box { text-align: center; padding-top: 1.5mm; padding-bottom: 1mm; }

        .logo-box img { width: 21mm; height: 21mm; object-fit: contain; }



        .school-box { text-align: center; padding-top: 0; }

        .school-name {

            font-size: 26px;

            font-weight: 900;

            letter-spacing: .25px;

            text-transform: uppercase;

            line-height: 1.06;

            white-space: nowrap;

        }

        .school-address {

            margin: 2px 0 2px;

            font-size: 13.2px;

            font-weight: 800;

        }

        .transcript-title {

            margin: 3px 0 2px;

            font-size: 18px;

            font-weight: 900;

            letter-spacing: 1px;

            text-decoration: underline;

        }

        .exam-badge {

            display: inline-block;

            margin-top: 2px;

            padding: 3px 14px;

            border: 1.6px solid #111;

            border-radius: 4px;

            font-size: 14px;

            font-weight: 900;

            letter-spacing: .4px;

        }



        .grade-card {

            border: 1.2px solid #111;

            margin-top: 7mm;

        }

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

            padding: 4.5px 3px;

            font-weight: 700;

            line-height: 1.16;

        }

        .marks-table tbody tr:nth-child(even) td { background: #f7f9fa; }

        .marks-table tbody { display: table-row-group; }

        .marks-table thead { display: table-header-group; }

        .marks-table tfoot { display: table-footer-group; }

        .marks-table tfoot td {

            background: #e8edf1 !important;

            font-size: 14.5px;

            font-weight: 900;

            padding: 6px 3px;

        }

        .text-start { text-align: left !important; padding-left: 8px !important; }

        .merged-cell { vertical-align: middle !important; background: #fff !important; }

        .optional-note { font-size: 10.5px; font-weight: 700; color: #333; line-height: 1.15; }

        .absent-mark { color: #b00020; font-weight: 900; }

        .gpa-placeholder { color: #777; }

        .extra-subject-note {

            display: block;

            font-size: 8.5px;

            font-weight: 700;

            color: #555;

            margin-top: 1px;

        }



        .result-summary {

            display: grid;

            grid-template-columns: 28% 72%;

            margin-top: 3mm;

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

                border: 4px double #111;

                box-shadow: inset 0 0 0 1px #777;

                page-break-after: always;

            }

        }

    </style>

</head>

<body>



<div class="no-print"><button class="print-btn" onclick="window.print()">🖨 Print All (Total: <?= count($students) ?>)</button></div>



<?php

$student_result_pages = [];



foreach($ranking_students as $student) {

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

    $exam_title = ($result_type == 'grand_final') ? "GRAND FINAL RESULT - ".$ex_info['session_year'] : strtoupper($ex_info['exam_name'])." - ".$ex_info['session_year'];



    $rows = []; $total_obt = 0; $gpa_sum = 0; $sub_count = 0; $is_fail = false; $processed = [];



    foreach($subjects as $sub) {

        if(in_array($sub['id'], $processed)) continue;



        $m_curr = getJuniorMarksForSubject($pdo_result, $db_res, $student['id'], $sub, $exam_id);

        $m_prev = getJuniorMarksForSubject($pdo_result, $db_res, $student['id'], $sub, $prev_exam_id);



        $avg_wr = getVal($m_curr['wr']);

        $avg_mcq = getVal($m_curr['mcq']);



        if($result_type == 'grand_final') {

            $avg_wr = ($m_curr['exists'] && $m_prev['exists']) ? (getVal($m_curr['wr']) + getVal($m_prev['wr'])) / 2 : getVal($m_curr['wr']);

            $avg_mcq = ($m_curr['exists'] && $m_prev['exists']) ? (getVal($m_curr['mcq']) + getVal($m_prev['mcq'])) / 2 : getVal($m_curr['mcq']);

            $avg_prac = ($m_curr['exists'] && $m_prev['exists']) ? (getVal($m_curr['prac']) + getVal($m_prev['prac'])) / 2 : getVal($m_curr['prac']);

            $final_total = round($avg_wr + $avg_mcq + $avg_prac);

        } else {

            $final_total = $m_curr['total'];

        }



        $is_merged = false;

        $partner = null;

        $pairInfo = getPairedSubjectInfo($sub['subject_name']);



        // শুধু 1st/I/1 paper থেকে matching 2nd/II/2 paper খুঁজবে।

        if ($pairInfo && $pairInfo['part'] === 1) {

            foreach ($subjects as $s2) {

                if ((int)$s2['id'] === (int)$sub['id']) {

                    continue;

                }



                $pairInfo2 = getPairedSubjectInfo($s2['subject_name']);



                if (

                    $pairInfo2 &&

                    $pairInfo2['group'] === $pairInfo['group'] &&

                    $pairInfo2['part'] === 2

                ) {

                    $m2_curr = getJuniorMarksForSubject($pdo_result, $db_res, $student['id'], $s2, $exam_id);

                    $m2_prev = getJuniorMarksForSubject($pdo_result, $db_res, $student['id'], $s2, $prev_exam_id);



                    $avg_wr2 = getVal($m2_curr['wr']);

                    $avg_mcq2 = getVal($m2_curr['mcq']);



                    if ($result_type == 'grand_final') {

                        $avg_wr2 = ($m2_curr['exists'] && $m2_prev['exists'])

                            ? (getVal($m2_curr['wr']) + getVal($m2_prev['wr'])) / 2

                            : getVal($m2_curr['wr']);



                        $avg_mcq2 = ($m2_curr['exists'] && $m2_prev['exists'])

                            ? (getVal($m2_curr['mcq']) + getVal($m2_prev['mcq'])) / 2

                            : getVal($m2_curr['mcq']);



                        $avg_prac2 = ($m2_curr['exists'] && $m2_prev['exists'])

                            ? (getVal($m2_curr['prac']) + getVal($m2_prev['prac'])) / 2

                            : getVal($m2_curr['prac']);



                        $final_total2 = round($avg_wr2 + $avg_mcq2 + $avg_prac2);

                    } else {

                        $final_total2 = $m2_curr['total'];

                    }



                    $partner = [

                        'name' => $s2['subject_name'],

                        'fm' => $s2['full_mark'],

                        'curr' => $m2_curr,

                        'prev' => $m2_prev,

                        'total' => $final_total2,

                        'avg_wr' => round($avg_wr2),

                        'avg_mcq' => round($avg_mcq2)

                    ];



                    $processed[] = $s2['id'];

                    $is_merged = true;

                    break;

                }

            }

        }

        $processed[] = $sub['id'];



        if($is_merged && $partner) {

            $comb_total = $final_total + $partner['total'];

            $comb_full = $sub['full_mark'] + $partner['fm'];



            // দুই paper-এর যেকোনো component-এ A থাকলে combined result অবশ্যই Fail।

            $has_absent = hasAbsentMark($m_curr) || hasAbsentMark($partner['curr']);

            if ($result_type == 'grand_final') {

                $has_absent = $has_absent || hasAbsentMark($m_prev) || hasAbsentMark($partner['prev']);

            }



            $gp = $has_absent ? 0.00 : getGP($comb_total, $comb_full);

            $lg = $has_absent ? 'F' : getGrade($comb_total, $comb_full);



            if($has_absent || $gp == 0) $is_fail = true;

            $total_obt += $comb_total; $gpa_sum += $gp; $sub_count++;



            $rows[] = [

                'name'=>$sub['subject_name'], 'fm'=>$sub['full_mark'],

                'curr'=>$m_curr, 'prev'=>$m_prev, 'total'=>$final_total,

                'avg_wr'=>round($avg_wr), 'avg_mcq'=>round($avg_mcq),

                'partner'=>$partner, 'is_merged'=>true, 'gp'=>$gp, 'lg'=>$lg, 'is_extra'=>false

            ];

        } else {

            $has_absent = hasAbsentMark($m_curr);

            if ($result_type == 'grand_final') {

                $has_absent = $has_absent || hasAbsentMark($m_prev);

            }



            $gp = $has_absent ? 0.00 : getGP($final_total, $sub['full_mark']);

            $lg = ($has_absent || $gp == 0) ? 'F' : getGrade($final_total, $sub['full_mark']);



            // Physical Education ও Agriculture marksheet-এ দেখা যাবে,

            // কিন্তু Overall Total, Total GP, GPA ও Fail condition-এ গণনা হবে না।

            $is_extra_subject = isJuniorExtraSubject($sub['subject_name']);



            if(!$is_extra_subject) {

                if($has_absent || $gp == 0) {

                    $is_fail = true;

                }



                $total_obt += $final_total;

                $gpa_sum += $gp;

                $sub_count++;

            }



            $rows[] = [

                'name'=>$sub['subject_name'], 'fm'=>$sub['full_mark'],

                'curr'=>$m_curr, 'prev'=>$m_prev, 'total'=>$final_total,

                'avg_wr'=>round($avg_wr), 'avg_mcq'=>round($avg_mcq),

                'is_merged'=>false, 'gp'=>$gp, 'lg'=>$lg,

                'is_extra'=>$is_extra_subject

            ];

        }

    }



    // Class 6-8 rule: GPA = Total GP ÷ 7

    $total_gp = $gpa_sum;

    $gpa_divisor = 7;

    $calculated_gpa = $gpa_divisor > 0

        ? ($total_gp / $gpa_divisor)

        : 0.00;



    if($calculated_gpa > 5.00) {

        $calculated_gpa = 5.00;

    }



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



    $result_comment = getJuniorResultComment($is_fail, $calculated_gpa);



    $display_row_count = 0;

    foreach ($rows as $display_row) {

        $display_row_count += !empty($display_row['is_merged']) ? 2 : 1;

    }



    $marks_spacing_class = $display_row_count >= 10

        ? 'space-small'

        : ($display_row_count >= 8 ? 'space-medium' : 'space-large');



    $student_result_pages[] = [

        'student' => $student,

        'att' => $att,

        'exam_title' => $exam_title,

        'rows' => $rows,

        'total_obt' => $total_obt,

        'total_gp' => $total_gp,

        'calculated_gpa' => $calculated_gpa,

        'final_lg' => $final_lg,

        'is_fail' => $is_fail,

        'result_comment' => $result_comment,

        'marks_spacing_class' => $marks_spacing_class,

    ];

}



/*

|--------------------------------------------------------------------------

| EXISTING SECTION POSITION

|--------------------------------------------------------------------------

| আগের Position logic অপরিবর্তিত:

| Current Class + Current Section-এর student-দের মধ্যেই হিসাব হবে।

|--------------------------------------------------------------------------

*/

$ranked_pages = array_values(array_filter(

    $student_result_pages,

    function($page) use ($section_name) {

        return trim((string)(

            $page['student']['section'] ?? ''

        )) === trim((string)$section_name);

    }

));



// Position: Pass আগে, এরপর Total Marks, GPA এবং Roll।

usort($ranked_pages, function($a, $b) {

    if((bool)$a['is_fail'] !== (bool)$b['is_fail']) {

        return $a['is_fail'] ? 1 : -1;

    }



    if((float)$a['total_obt'] !== (float)$b['total_obt']) {

        return ((float)$a['total_obt'] < (float)$b['total_obt']) ? 1 : -1;

    }



    if((float)$a['calculated_gpa'] !== (float)$b['calculated_gpa']) {

        return ((float)$a['calculated_gpa'] < (float)$b['calculated_gpa']) ? 1 : -1;

    }



    return (int)$a['student']['roll_number'] <=> (int)$b['student']['roll_number'];

});



$position_by_student_id = [];

foreach($ranked_pages as $rank_index => $ranked_page) {

    $position_by_student_id[(int)$ranked_page['student']['id']] = $rank_index + 1;

}



/*

|--------------------------------------------------------------------------

| OVERALL POSITION - CLASS 6/7/8

|--------------------------------------------------------------------------

| Class 6: সব Section

| Class 7: A + B + C + D + E + F

| Class 8: A + B + C + D + E + F

|

| Rule:

| - শুধু PASS student

| - Displayed GPA (2 decimal) বেশি = ভালো Position

| - Same displayed GPA = Same Position

| - Dense ranking

| - Total Mark একদম বিবেচনা হবে না

| - Fail student-এর Overall Position blank

|--------------------------------------------------------------------------

*/

$overall_position_by_student_id = [];



if (in_array($junior_class_no, [6, 7, 8], true)) {

    $overall_ranked_pages = array_values(array_filter(

        $student_result_pages,

        function($page) use ($junior_class_no) {

            $studentSection =

                $page['student']['section']

                ?? '';



            return (

                juniorOverallScopeAllowed(

                    $junior_class_no,

                    $studentSection

                )

                && empty($page['is_fail'])

                && strtoupper(

                    (string)($page['final_lg'] ?? '')

                ) !== 'F'

            );

        }

    ));



    usort($overall_ranked_pages, function($a, $b) {

        $gpaA = round(

            (float)$a['calculated_gpa'],

            2

        );



        $gpaB = round(

            (float)$b['calculated_gpa'],

            2

        );



        if ($gpaA !== $gpaB) {

            return $gpaA < $gpaB ? 1 : -1;

        }



        /*

         * Same GPA = Same Position.

         * Section/Roll শুধু stable display order;

         * rank determination-এ কোনো effect নেই।

         */

        $sectionCompare = strnatcasecmp(

            (string)(

                $a['student']['section']

                ?? ''

            ),

            (string)(

                $b['student']['section']

                ?? ''

            )

        );



        if ($sectionCompare !== 0) {

            return $sectionCompare;

        }



        return

            (int)($a['student']['roll_number'] ?? 0)

            <=>

            (int)($b['student']['roll_number'] ?? 0);

    });



    $dense_position = 0;

    $previous_gpa_key = null;



    foreach($overall_ranked_pages as $overall_page) {

        $gpa_key = number_format(

            round(

                (float)$overall_page['calculated_gpa'],

                2

            ),

            2,

            '.',

            ''

        );



        if (

            $previous_gpa_key === null

            || $gpa_key !== $previous_gpa_key

        ) {

            $dense_position++;

            $previous_gpa_key = $gpa_key;

        }



        $overall_position_by_student_id[

            (int)$overall_page['student']['id']

        ] = $dense_position;

    }

}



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

    $position_text = juniorOrdinalPosition($position_number);



    /*

     * Fail student-এর Overall Position blank থাকবে।

     * Class 6 = সব section.

     * Class 7/8 = A-F section.

     */

    $overall_position_text = '';



    if (

        in_array($junior_class_no, [6, 7, 8], true)

        && juniorOverallScopeAllowed(

            $junior_class_no,

            $student['section'] ?? ''

        )

        && empty($is_fail)

        && strtoupper((string)$final_lg) !== 'F'

    ) {

        $overall_position_number =

            $overall_position_by_student_id[

                (int)$student['id']

            ]

            ?? 0;



        if ($overall_position_number > 0) {

            $overall_position_text =

                juniorOrdinalPosition(

                    $overall_position_number

                );

        }

    }



    // Extra subjects will be displayed in a separate table below the result.

    $main_rows = array_values(array_filter(

        $rows,

        function($row) {

            return empty($row['is_extra']);

        }

    ));



    $extra_rows = array_values(array_filter(

        $rows,

        function($row) {

            return !empty($row['is_extra']);

        }

    ));

?>



<div class="page-container">

    <div class="content-area">

        <div class="top-header">

            <div></div>

            <div class="school-box">

                <div class="school-name">BM UNION SCHOOL & COLLEGE</div>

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

                <td class="right-value"><?= $student['class'] ?> (<?= $student['section'] ?>)</td>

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

            <thead>

                <?php if($result_type == 'grand_final'): ?>

                <tr class="gf-header">

                    <th rowspan="2" width="20%">Subject</th> <th rowspan="2" width="5%">FM</th>

                    <th colspan="2">Half Yearly</th> <th colspan="2">Annual</th> <th colspan="2">Average</th>

                    <th rowspan="2" width="6%">Total</th> <th rowspan="2" width="5%">LG</th> <th rowspan="2" width="5%">GP</th> <th rowspan="2" width="5%">GPA</th>

                </tr>

                <tr class="gf-header">

                    <th>WR</th><th>MCQ</th> <th>WR</th><th>MCQ</th> <th>WR</th><th>MCQ</th>

                </tr>

                <?php else: ?>

                <tr>

                    <th width="27%">Subject</th> <th>FM</th> <th>CQ</th> <th>MCQ</th> <th>Prac</th> <th>Total</th> <th>LG</th> <th>GP</th> <th>GPA</th>

                </tr>

                <?php endif; ?>

            </thead>

            <tbody>

                <?php foreach($main_rows as $r): ?>

                    <?php if($result_type == 'grand_final'): ?>

                        <tr>

                            <td class="text-start">

                                <?= $r['name'] ?>

                                <?php if(!empty($r['is_extra'])): ?>

                                    <span class="extra-subject-note">(Not counted in final result)</span>

                                <?php endif; ?>

                            </td>

                            <td><?= $r['fm'] ?></td>

                            <td><?= showMark($r['prev']['wr']) ?></td> <td><?= showMark($r['prev']['mcq']) ?></td>

                            <td><?= showMark($r['curr']['wr']) ?></td> <td><?= showMark($r['curr']['mcq']) ?></td>

                            <td><b><?= $r['avg_wr'] ?></b></td> <td><b><?= $r['avg_mcq'] ?></b></td>

                            <td><b><?= $r['total'] ?></b></td>

                            <?php if($r['is_merged']): ?>

                                <td rowspan="2" class="merged-cell"><b><?= $r['lg'] ?></b></td>

                                <td rowspan="2" class="merged-cell"><b><?= number_format($r['gp'], 2) ?></b></td>

                                <td rowspan="2" class="merged-cell gpa-placeholder">-</td>

                            <?php else: ?>

                                <td><b><?= $r['lg'] ?></b></td>

                                <td><b><?= number_format($r['gp'], 2) ?></b></td>

                                <td class="gpa-placeholder">-</td>

                            <?php endif; ?>

                        </tr>

                        <?php if($r['is_merged']): ?>

                        <tr>

                            <td class="text-start"><?= $r['partner']['name'] ?></td> <td><?= $r['partner']['fm'] ?></td>

                            <td><?= showMark($r['partner']['prev']['wr']) ?></td> <td><?= showMark($r['partner']['prev']['mcq']) ?></td>

                            <td><?= showMark($r['partner']['curr']['wr']) ?></td> <td><?= showMark($r['partner']['curr']['mcq']) ?></td>

                            <td><b><?= $r['partner']['avg_wr'] ?></b></td> <td><b><?= $r['partner']['avg_mcq'] ?></b></td>

                            <td><b><?= $r['partner']['total'] ?></b></td>

                        </tr>

                        <?php endif; ?>

                    <?php else: ?>

                        <tr>

                            <td class="text-start">

                                <?= $r['name'] ?>

                                <?php if(!empty($r['is_extra'])): ?>

                                    <span class="extra-subject-note">(Not counted in final result)</span>

                                <?php endif; ?>

                            </td>

                            <td><?= $r['fm'] ?></td>

                            <td><?= showMark($r['curr']['wr']) ?></td> <td><?= showMark($r['curr']['mcq']) ?></td> <td><?= showMark($r['curr']['prac']) ?></td>

                            <td><b><?= $r['total'] ?></b></td>

                            <?php if($r['is_merged']): ?>

                                <td rowspan="2" class="merged-cell"><b><?= $r['lg'] ?></b></td>

                                <td rowspan="2" class="merged-cell"><b><?= number_format($r['gp'], 2) ?></b></td>

                                <td rowspan="2" class="merged-cell gpa-placeholder">-</td>

                            <?php else: ?>

                                <td><b><?= $r['lg'] ?></b></td>

                                <td><b><?= number_format($r['gp'], 2) ?></b></td>

                                <td class="gpa-placeholder">-</td>

                            <?php endif; ?>

                        </tr>

                        <?php if($r['is_merged']): ?>

                        <tr>

                            <td class="text-start"><?= $r['partner']['name'] ?></td> <td><?= $r['partner']['fm'] ?></td>

                            <td><?= showMark($r['partner']['curr']['wr']) ?></td> <td><?= showMark($r['partner']['curr']['mcq']) ?></td> <td><?= showMark($r['partner']['curr']['prac']) ?></td>

                            <td><b><?= $r['partner']['total'] ?></b></td>

                        </tr>

                        <?php endif; ?>

                    <?php endif; ?>

                <?php endforeach; ?>

            </tbody>

            <tfoot>

                <tr style="background:#f0f0f0;">

                    <td colspan="<?= ($result_type=='grand_final') ? 8 : 5 ?>" align="right" style="padding-right:10px;">

                        <b>TOTAL RESULT:</b>

                        <br><span class="optional-note">Physical Education & Agriculture excluded</span>

                    </td>

                    <td align="center"><b><?= $total_obt ?></b></td>

                    <td align="center"><b><?= $final_lg ?></b></td>

                    <td align="center"><b><?= number_format($total_gp, 2) ?></b></td>

                    <td align="center">

                        <b><?= number_format($calculated_gpa, 2) ?></b>

                        <br><span class="optional-note">(TGP ÷ 7)</span>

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

            <div class="signature-box">principal</div>

        </div>

        <div class="footer">Generated on: <?= date('d-M-Y h:i A') ?> | BM Union School IT System</div>

    </div>

</div>

<?php endforeach; ?>

<script>window.onload=function(){setTimeout(function(){window.print()},1000);}</script>

</body>

</html>
