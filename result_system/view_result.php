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

    // শুধু Math/Mathematics exact name common। Higher Math এখানে common নয়।
    if (in_array($normalized, ['math', 'mathematic', 'mathematics'], true)) {
        return true;
    }

    // BGS শুধু Science group-এর জন্য।
    $scienceSubjects = [
        'bgs', 'bangladesh and global', 'bangladesh and global studies',
        'higher math', 'physics', 'chemistry', 'biology'
    ];

    // Commerce group-এ BGS থাকবে না।
    $commerceSubjects = [
        'science', 'general science',
        'accounting', 'finance', 'banking', 'entrepreneurship',
        'agri', 'agriculture'
    ];

    // Arts group-এও BGS থাকবে না।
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

    // Group assignment না থাকলে পুরোনো behaviour বজায় রাখতে সব subject দেখাবে।
    return true;
}

function shouldShowTabulationPractical(array $subject, $className) {
    $classNumber = (int)preg_replace('/[^0-9]/', '', (string)$className);

    // Class 9–10: database-এ practical full mark থাকলেই P column দেখাবে।
    if (in_array($classNumber, [9, 10], true)) {
        return (int)($subject['prac_full'] ?? 0) > 0;
    }

    // Class 6–8-এর আগের rule অপরিবর্তিত।
    $isJunior = in_array($classNumber, [6, 7, 8], true);
    $isIct = stripos((string)$subject['subject_name'], 'ICT') !== false;

    return !$isJunior || $isIct;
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

    // Class 9–10-এর section/group শনাক্ত করা
    $class_number = (int)preg_replace('/[^0-9]/', '', (string)$class_name);

    if (in_array($class_number, [9, 10], true)) {
        try {
            $group_stmt = $pdo_result->prepare("\n                SELECT group_name\n                FROM class_teachers\n                WHERE class_name = ?\n                  AND section_name = ?\n                  AND group_name IN ('Science', 'Commerce', 'Arts')\n                ORDER BY id DESC\n                LIMIT 1\n            ");
            $group_stmt->execute([$class_name, $section_name]);
            $section_group = normalizeTabulationGroup($group_stmt->fetchColumn());
        } catch (Exception $e) {
            $section_group = 'Common';
        }
    }

    // ১. সাবজেক্ট আনা
    $sub_sql = "SELECT * FROM $db_res.subjects WHERE class_name = :cls ORDER BY id ASC";
    $stmt = $pdo_result->prepare($sub_sql);
    $stmt->execute([':cls' => $class_name]);
    $subjects = $stmt->fetchAll();

    // Class 9–10: assigned group অনুযায়ী subject filter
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

    /*
     * Subject order fix:
     * Bangla-II যেকোনো ID-তে থাকলেও Bangla-I-এর ঠিক পরের column-এ দেখাবে।
     * অন্য সব subject-এর আগের order অপরিবর্তিত থাকবে।
     */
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

        // Bangla-II আগে থাকলে Bangla-I-এর index এক ধাপ কমে যাবে।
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

    /*
     * Commerce subject order fix:
     * Agri Studies/Agriculture, Business Entrepreneurship-এর ঠিক পরে থাকবে।
     * অন্য subject-এর আগের order অপরিবর্তিত থাকবে।
     */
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
    $stu_sql = "SELECT id, name, section, roll_number FROM $db_att.students 
                WHERE class = :cls AND section = :sec ORDER BY roll_number ASC";
    $stmt = $pdo_result->prepare($stu_sql);
    $stmt->execute([':cls' => $class_name, ':sec' => $section_name]);
    $students = $stmt->fetchAll();

    // ৩. মার্ক আনা
    if($result_type == 'grand_final' && !empty($prev_exam_id)) {
        $mark_sql = "SELECT * FROM $db_res.marks WHERE exam_id IN (:eid1, :eid2) AND class_name = :cls";
        $stmt = $pdo_result->prepare($mark_sql);
        $stmt->execute([':eid1' => $exam_id, ':eid2' => $prev_exam_id, ':cls' => $class_name]);
    } else {
        $mark_sql = "SELECT * FROM $db_res.marks WHERE exam_id = :eid AND class_name = :cls";
        $stmt = $pdo_result->prepare($mark_sql);
        $stmt->execute([':eid' => $exam_id, ':cls' => $class_name]);
    }
    
    $all_marks = $stmt->fetchAll();

    foreach($all_marks as $m) {
        $sid = $m['student_id'];
        $subid = $m['subject_id'];

        if(!isset($marks_array[$sid][$subid])) {
            $marks_array[$sid][$subid] = ['cq' => 0, 'mcq' => 0, 'prac' => 0, 'total' => 0];
        }
        
        $marks_array[$sid][$subid]['cq'] += ($m['written_mark'] ?? 0);
        $marks_array[$sid][$subid]['mcq'] += ($m['mcq_mark'] ?? 0);
        $marks_array[$sid][$subid]['prac'] += ($m['practical_mark'] ?? 0);
        $marks_array[$sid][$subid]['total'] += $m['total_mark'];
    }
}

function getGradeFromScore($obtained, $full_mark, $pdo) {
    if($full_mark <= 0) return ['grade' => 'N/A', 'point' => 0.00];
    $pct = round(($obtained / $full_mark) * 100);
    $stmt = $pdo->prepare("SELECT * FROM grading_system WHERE :p BETWEEN min_mark AND max_mark LIMIT 1");
    $stmt->execute([':p' => $pct]);
    $res = $stmt->fetch();
    if($res) return ['grade' => $res['letter_grade'], 'point' => $res['grade_point']];
    return ['grade' => 'F', 'point' => 0.00];
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Tabulation Sheet</title>
    <style>
        body { background: white; font-family: 'Times New Roman', sans-serif; padding: 20px; }
        .table-responsive { overflow-x: auto; }
        .table-bordered th, .table-bordered td { border: 1px solid #000 !important; vertical-align: middle; text-align: center; padding: 3px; font-size: 11px; }
        .head-dark { background-color: #f2f2f2; font-weight: bold; }
        
        @media print {
            .no-print { display: none !important; }
            @page { size: legal landscape; margin: 5mm; }
            body { padding: 0; font-size: 10px; }
            .table-bordered th, .table-bordered td { font-size: 9px !important; padding: 2px !important; }
            .card { border: none !important; box-shadow: none !important; }
        }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container-fluid">
    <?php if(!empty($students)): ?>
    
    <div class="text-end mb-2 no-print">
        <button onclick="window.print()" class="btn btn-success fw-bold"><i class="fas fa-print"></i> প্রিন্ট করুন</button>
    </div>

    <div class="text-center mb-3">
        <h3 class="m-0 fw-bold text-uppercase">BM UNION SCHOOL & COLLEGE</h3>
        <p class="m-0 fw-bold small">Bandar, Narayanganj</p>
        <h6 class="mt-1 text-decoration-underline fw-bold">TABULATION SHEET (<?php echo ucfirst(str_replace('_', ' ', $result_type)); ?>)</h6>
        <p class="m-0 small"><strong>Class:</strong> <?php echo $class_name; ?> | <strong>Section:</strong> <?php echo $section_name; ?></p>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-sm mb-0">
            <thead class="head-dark">
                <tr>
                    <th rowspan="2" style="width: 120px;">Student Info</th>
                    <?php foreach($subjects as $sub): 
                        $display_full = ($result_type == 'grand_final') ? $sub['full_mark'] * 2 : $sub['full_mark'];
                        
                        $show_practical = shouldShowTabulationPractical($sub, $class_name);
                        $colspan = $show_practical ? 5 : 4;
                    ?>
                        <th colspan="<?php echo $colspan; ?>" class="text-uppercase" style="border-bottom: 2px solid #000;">
                            <?php echo substr($sub['subject_name'], 0, 10); ?> 
                            <br> <span class="fw-normal" style="font-size: 9px;">(FM: <?php echo $display_full; ?>)</span>
                        </th>
                    <?php endforeach; ?>
                    
                    <th rowspan="2" style="background-color: #eee;">Total</th>
                    <th rowspan="2">GPA</th>
                    <th rowspan="2">Gd</th>
                </tr>
                <tr>
                    <?php foreach($subjects as $sub): 
                        $show_practical = shouldShowTabulationPractical($sub, $class_name);
                    ?>
                        <th>CQ</th>
                        <th>MCQ</th>
                        <?php if($show_practical): ?>
                            <th>P</th>
                        <?php endif; ?>
                        <th style="background-color: #ddd;">T</th>
                        <th style="background-color: #d1ecf1;">Av</th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php foreach($students as $stu): ?>
                <?php 
                    $sid = $stu['id'];
                    $grand_total_marks = 0; 
                    $total_gp = 0; 
                    $subject_count = 0; 
                    $is_overall_fail = false;
                    $divisor = ($result_type == 'grand_final') ? 2 : 1;
                ?>
                <tr>
                    <td class="text-start ps-1">
                        <div class="fw-bold"><?php echo $stu['name']; ?></div>
                        <div class="text-muted" style="font-size: 10px;">Rl: <?php echo $stu['roll_number']; ?></div>
                    </td>

                    <?php foreach($subjects as $sub): ?>
                        <?php 
                            $sub_id = $sub['id'];
                            $show_practical = shouldShowTabulationPractical($sub, $class_name);

                            if(isset($marks_array[$sid][$sub_id])) {
                                $m = $marks_array[$sid][$sub_id];
                                $cq = $m['cq']; $mcq = $m['mcq']; $prac = $m['prac'];
                                $obtained = $m['total']; 
                                $sub_avg = $obtained / $divisor;
                                $full_mark = ($result_type == 'grand_final') ? ($sub['full_mark'] * 2) : $sub['full_mark'];
                                
                                $grade_info = getGradeFromScore($obtained, $full_mark, $pdo_result);
                                $lg = $grade_info['grade']; $gp = $grade_info['point'];
                                $fail_style = ($lg == 'F') ? 'color: red; font-weight: bold;' : '';

                                echo "<td>". ($cq > 0 ? $cq : '-') ."</td>";
                                echo "<td>". ($mcq > 0 ? $mcq : '-') ."</td>";
                                if($show_practical) echo "<td>". ($prac > 0 ? $prac : '-') ."</td>";
                                
                                echo "<td style='background: #f9f9f9; font-weight: bold; $fail_style'>$obtained</td>";
                                echo "<td style='background: #e3f2fd;'>" . number_format($sub_avg, 0) . "</td>";

                                $grand_total_marks += $obtained; 
                                $total_gp += $gp; 
                                $subject_count++;
                                if($lg == 'F') $is_overall_fail = true;
                            } else {
                                echo "<td>-</td><td>-</td>";
                                if($show_practical) echo "<td>-</td>";
                                echo "<td>-</td><td>-</td>";
                            }
                        ?>
                    <?php endforeach; ?>

                    <?php 
                        $final_gpa = ($subject_count > 0) ? $total_gp / $subject_count : 0;
                        $final_grade = '';
                        if($is_overall_fail) { $final_gpa = 0.00; $final_grade = 'F'; } 
                        else {
                            if($final_gpa >= 5) $final_grade = 'A+'; elseif($final_gpa >= 4) $final_grade = 'A';
                            elseif($final_gpa >= 3.5) $final_grade = 'A-'; elseif($final_gpa >= 3) $final_grade = 'B';
                            elseif($final_gpa >= 2) $final_grade = 'C'; elseif($final_gpa >= 1) $final_grade = 'D'; else $final_grade = 'F';
                        }
                        
                        // 🟢 পরিবর্তন: টোটাল মার্ককে Divisor দিয়ে ভাগ করে দেখানো হচ্ছে
                        $display_total = $grand_total_marks / $divisor;
                    ?>
                    <td class="fw-bold" style="background: #eee;"><?php echo number_format($display_total, 0); ?></td>
                    <td class="fw-bold"><?php echo number_format($final_gpa, 2); ?></td>
                    <td class="fw-bold" style="<?php echo ($final_grade == 'F') ? 'color:red;' : 'color:green;'; ?>">
                        <?php echo $final_grade; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <div class="mt-4 no-print text-center text-muted small">
        <p>কম্পিউটার জেনারেটেড রিপোর্ট | স্বাক্ষর অপ্রয়োজনীয়</p>
    </div>

    <?php else: ?>
        <div class="alert alert-warning text-center mt-5">
            <h4>কোনো ফলাফল পাওয়া যায়নি!</h4>
        </div>
    <?php endif; ?>
</div>

</body>
</html>