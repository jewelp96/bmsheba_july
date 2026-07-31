<?php
// ফাইল: Result_system/view_marksheet_print.php
session_start();
error_reporting(0);
include 'db_config.php';

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

// ইনপুট রিসিভ
$class_name = trim($_POST['class_name'] ?? '');
$section_name = trim($_POST['section_name'] ?? '');
$exam_id = $_POST['exam_id'] ?? '';
$prev_exam_id = $_POST['prev_exam_id'] ?? '';
$roll_number = trim($_POST['roll_number'] ?? ''); 
$result_type = $_POST['result_type'] ?? 'single';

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
    $t = $pdo->prepare("SELECT COUNT(DISTINCT attendance_date) FROM $db_att.attendance WHERE class=? AND YEAR(attendance_date)=?");
    $t->execute([$cls, $y]); 
    $p = $pdo->prepare("SELECT COUNT(*) FROM $db_att.attendance WHERE student_id=? AND (status='Present' OR status='Late') AND YEAR(attendance_date)=?");
    $p->execute([$sid, $y]);
    return ['total'=>$t->fetchColumn(), 'present'=>$p->fetchColumn()];
}

// ছাত্র খোঁজা
$sql = "SELECT * FROM $db_att.students WHERE TRIM(class) = ? AND TRIM(section) = ?";
$params = [$class_name, $section_name];
if(!empty($roll_number)) { $sql .= " AND roll_number = ?"; $params[] = $roll_number; }
$sql .= " ORDER BY roll_number ASC";

$stmt = $pdo_att->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if(empty($students)) { die("<h2 style='text-align:center; color:red; margin-top:50px;'>No Student Found!</h2>"); }

// সাবজেক্ট লোড
$stmt_sub = $pdo_result->prepare("SELECT * FROM $db_res.subjects WHERE class_name = ? ORDER BY id ASC");
$stmt_sub->execute([$class_name]);
$subjects = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);

// 🟢 CUSTOM SORTING LOGIC (আপনার চাহিদা অনুযায়ী সিরিয়াল)
usort($subjects, function($a, $b) {
    // ক্লিন নাম তৈরি (ছোট হাতের, স্পেস ছাড়া)
    $name_a = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $a['subject_name']));
    $name_b = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $b['subject_name']));

    // রোমান সংখ্যা থাকলে সাধারণ সংখ্যায় কনভার্ট করে সিরিয়াল ঠিক রাখা
    $name_a = str_replace(['banglai', 'banglaii', 'englishi', 'englishii'], ['bangla1', 'bangla2', 'english1', 'english2'], $name_a);
    $name_b = str_replace(['banglai', 'banglaii', 'englishi', 'englishii'], ['bangla1', 'bangla2', 'english1', 'english2'], $name_b);

    // সিরিয়াল লিস্ট
    $priority = [
        'bangla1' => 1, 'bangla1st' => 1,
        'bangla2' => 2, 'bangla2nd' => 2,
        'english1' => 3, 'english1st' => 3,
        'english2' => 4, 'english2nd' => 4,
        'math' => 5, 'mathematics' => 5,
        'ict' => 6,
        'religion' => 7, 'islam' => 7, 'hindu' => 7,
        'bgs' => 8, 'bangladesh' => 8, 'science' => 8, // Science/BGS একই পজিশনে
        // Group Subjects (Science/Com/Arts) will naturally fall here (Default 50)
        'physical' => 90, 
        'career' => 91
    ];

    // পজিশন নির্ধারণ
    $pos_a = 50; // ডিফল্ট পজিশন (গ্রুপ সাবজেক্টের জন্য)
    foreach($priority as $key => $val) { if(strpos($name_a, $key) !== false) { $pos_a = $val; break; } }
    
    $pos_b = 50;
    foreach($priority as $key => $val) { if(strpos($name_b, $key) !== false) { $pos_b = $val; break; } }

    if ($pos_a == $pos_b) return strcmp($name_a, $name_b); // সমান হলে নামের সিরিয়াল
    return ($pos_a < $pos_b) ? -1 : 1;
});
?>
<!DOCTYPE html>
<html>
<head>
    <title>Academic Transcript</title>
    <style>
        body { background: #525659; font-family: 'Times New Roman', serif; margin: 0; padding: 10px; }
        
        .page-container { 
            width: 210mm; min-height: 297mm; padding: 8mm 10mm; margin: auto; background: white; 
            border: 1px solid #ddd; position: relative; box-sizing: border-box;
            display: flex; flex-direction: column; justify-content: space-between; 
        }
        
        @media print {
            @page { size: A4 portrait; margin: 0.2cm; }
            body { background: white; margin: 0; padding: 0; -webkit-print-color-adjust: exact; }
            .no-print { display: none !important; }
            .page-container { width: 100% !important; height: 100vh; border: none !important; margin: 0 !important; padding: 5mm !important; page-break-after: always; }
            th, .head-dark { background-color: white !important; color: black !important; border: 1px solid black !important; font-weight: bold !important; }
            .bg-gray { background-color: transparent !important; }
        }

        .header-table { width: 100%; border-collapse: collapse; border: none; margin-bottom: 5px; }
        .header-table td { border: none; vertical-align: top; }
        h1 { font-size: 28px; margin: 0; text-transform: uppercase; color: #000; letter-spacing: 1px; font-weight: 900; }
        h4 { font-size: 16px; margin: 3px 0; }
        .badge { background: #000; color: #fff; padding: 5px 15px; border-radius: 5px; font-size: 13px; font-weight: bold; display: inline-block; margin-top: 3px; }
        @media print { .badge { border: 1px solid black; background: white !important; color: black !important; } }
        .info-box { width: 100%; margin: 8px 0; font-size: 13px; border-collapse: collapse; }
        .info-box td { padding: 3px; }
        
        /* Table Styles */
        .marks-table { width: 100%; border-collapse: collapse; margin-top: 2px; font-size: 12px; text-align: center; }
        .marks-table th { border: 1px solid #000; padding: 4px 2px; font-size: 13px; background: #343a40; color: white; }
        .marks-table td { border: 1px solid #000; padding: 4px 2px; font-weight: 500; }
        
        /* MERGED CELL ALIGNMENT */
        .merged-cell { vertical-align: middle !important; background-color: #fff; } 

        .text-start { text-align: left !important; padding-left: 8px !important; }
        .signatures { display: flex; justify-content: space-between; margin-top: 20px; margin-bottom: 0px; }
        .signatures div { width: 28%; text-align: center; border-top: 1px solid #000; padding-top: 5px; font-weight: bold; font-size: 13px; }
        .footer { text-align: center; font-size: 10px; margin-top: 5px; color: #555; }
        .head-dark { background: #343a40; color: white; }
        .bg-gray { background: #f8f9fa; }
    </style>
</head>
<body>

<div class="no-print" style="text-align: center; margin-bottom: 20px;">
    <button onclick="window.print()" style="background: #ffc107; border: none; padding: 10px 25px; font-size: 18px; font-weight: bold; cursor: pointer; border-radius: 5px;">
        🖨️ Print All (Total: <?= count($students) ?>)
    </button>
</div>

<?php foreach($students as $student): 
    $att = getAttendance($pdo_att, $db_att, $student['id'], $student['class']);
    $q_ex = $pdo_result->prepare("SELECT exam_name, session_year FROM $db_res.exams WHERE id=?");
    $q_ex->execute([$exam_id]);
    $ex_info = $q_ex->fetch();
    $exam_title = ($result_type == 'grand_final') ? "GRAND FINAL RESULT - ".date('Y') : strtoupper($ex_info['exam_name'])." - ".$ex_info['session_year'];

    $class_num = preg_replace('/[^0-9]/', '', $student['class']);
    $is_senior = ($class_num == 9 || $class_num == 10); 

    // --- SMART GROUP DETECTION ---
    $stu_group = 'Common';
    $chk_com = $pdo_result->prepare("SELECT COUNT(*) FROM $db_res.marks m JOIN $db_res.subjects s ON m.subject_id = s.id WHERE m.student_id = ? AND m.exam_id = ? AND (s.subject_name LIKE '%Accounting%' OR s.subject_name LIKE '%Finance%') AND (m.written_mark > 0 OR m.mcq_mark > 0)");
    $chk_com->execute([$student['id'], $exam_id]);
    if($chk_com->fetchColumn() > 0) {
        $stu_group = 'Commerce';
    } else {
        $chk_sci = $pdo_result->prepare("SELECT COUNT(*) FROM $db_res.marks m JOIN $db_res.subjects s ON m.subject_id = s.id WHERE m.student_id = ? AND m.exam_id = ? AND (s.subject_name LIKE '%Physics%' OR s.subject_name LIKE '%Chemistry%') AND (m.written_mark > 0 OR m.mcq_mark > 0)");
        $chk_sci->execute([$student['id'], $exam_id]);
        if($chk_sci->fetchColumn() > 0) $stu_group = 'Science';
        else {
            $chk_arts = $pdo_result->prepare("SELECT COUNT(*) FROM $db_res.marks m JOIN $db_res.subjects s ON m.subject_id = s.id WHERE m.student_id = ? AND m.exam_id = ? AND (s.subject_name LIKE '%History%' OR s.subject_name LIKE '%Civics%') AND (m.written_mark > 0 OR m.mcq_mark > 0)");
            $chk_arts->execute([$student['id'], $exam_id]);
            if($chk_arts->fetchColumn() > 0) $stu_group = 'Arts';
        }
    }

    // --- VARIABLES ---
    $rows = []; 
    $total_marks_obtained = 0; 
    $total_gpa_sum = 0;        
    $main_sub_count = 0;       
    $is_fail = false;          
    $optional_bonus_mark = 0;  
    $optional_bonus_gp = 0;    
    $processed_ids = [];

    foreach($subjects as $sub) {
        if(in_array($sub['id'], $processed_ids)) continue;

        // --- SUBJECT FILTERING ---
        $sub_name_clean = strtolower($sub['subject_name']);
        if($stu_group == 'Science') {
            if($sub_name_clean == 'science' || $sub_name_clean == 'general science') continue; 
            if(strpos($sub_name_clean, 'accounting')!==false || strpos($sub_name_clean, 'finance')!==false || strpos($sub_name_clean, 'banking')!==false || strpos($sub_name_clean, 'entrepreneurship')!==false) continue;
            if(strpos($sub_name_clean, 'history')!==false || strpos($sub_name_clean, 'civics')!==false || strpos($sub_name_clean, 'geography')!==false || strpos($sub_name_clean, 'agri')!==false) continue;
        }
        if($stu_group == 'Commerce') {
            if(strpos($sub_name_clean, 'bgs') !== false || strpos($sub_name_clean, 'bangladesh and global') !== false) continue;
            if(strpos($sub_name_clean, 'physics')!==false || strpos($sub_name_clean, 'chemistry')!==false || strpos($sub_name_clean, 'biology')!==false || strpos($sub_name_clean, 'higher math')!==false) continue;
            if(strpos($sub_name_clean, 'history')!==false || strpos($sub_name_clean, 'civics')!==false || strpos($sub_name_clean, 'geography')!==false) continue;
        }
        if($stu_group == 'Arts') {
            if(strpos($sub_name_clean, 'bgs') !== false || strpos($sub_name_clean, 'bangladesh and global') !== false) continue;
            if(strpos($sub_name_clean, 'physics')!==false || strpos($sub_name_clean, 'chemistry')!==false || strpos($sub_name_clean, 'biology')!==false || strpos($sub_name_clean, 'higher math')!==false) continue;
            if(strpos($sub_name_clean, 'accounting')!==false || strpos($sub_name_clean, 'finance')!==false || strpos($sub_name_clean, 'banking')!==false || strpos($sub_name_clean, 'entrepreneurship')!==false) continue;
        }

        // Fetch Marks
        $q1 = $pdo_result->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
        $q1->execute([$student['id'], $sub['id'], $exam_id]);
        $m = $q1->fetch(PDO::FETCH_ASSOC);
        
        $m_prev = null;
        if($result_type == 'grand_final' && !$is_senior) {
            $q2 = $pdo_result->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
            $q2->execute([$student['id'], $sub['id'], $prev_exam_id]);
            $m_prev = $q2->fetch(PDO::FETCH_ASSOC);
        }

        $wr = getMarkValue($m, ['written_mark']); $mcq = getMarkValue($m, ['mcq_mark']); $prac = getMarkValue($m, ['practical_mark']);
        
        if($is_senior) {
            $total = $wr + $mcq + $prac;
        } else {
            $wr_p = getMarkValue($m_prev, ['written_mark']); $mcq_p = getMarkValue($m_prev, ['mcq_mark']);
            $avg_wr = $result_type == 'grand_final' ? round(($wr + $wr_p)/2) : $wr;
            $avg_mcq = $result_type == 'grand_final' ? round(($mcq + $mcq_p)/2) : $mcq;
            $total = $avg_wr + $avg_mcq + $prac;
        }

        // --- MERGE LOGIC (Bangla-I/II, English-I/II) ---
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
                        $total2 = $wr2 + $mcq2 + $prac2;
                        $partner = [
                            'name'=>$s2['subject_name'], 'fm'=>$s2['full_mark'], 
                            'wr'=>$wr2, 'mcq'=>$mcq2, 'prac'=>$prac2, 'total'=>$total2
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
        $is_extra_subject = false;
        if(stripos($sub['subject_name'], 'Physical') !== false || stripos($sub['subject_name'], 'Career') !== false) {
            $is_extra_subject = true;
        }
        $is_optional = false;
        if(!$is_extra_subject) { 
            if(isset($student['optional_subject_id']) && $student['optional_subject_id'] == $sub['id']) {
                $is_optional = true;
            } elseif($stu_group != 'Science' && (stripos($sub['subject_name'], 'Agri') !== false || stripos($sub['subject_name'], 'Agriculture') !== false)) {
                $is_optional = true;
            } elseif($stu_group == 'Science' && stripos($sub['subject_name'], 'Higher Math') !== false) {
               // Logic
            }
        }

        // --- CALCULATION ---
        $is_sub_fail = false;

        if($is_merged && $partner) {
            $comb_total = $total + $partner['total'];
            $comb_full = $sub['full_mark'] + $partner['fm'];
            
            $total_wr_obt = $wr + $partner['wr'];
            $total_mcq_obt = $mcq + $partner['mcq'];

            // 🔴🔴 SPECIAL PASS LOGIC (Bangla & English) 🔴🔴
            
            if(stripos($sub['subject_name'], 'Bangla') !== false) {
                // Bangla: MCQ < 20 OR CQ < 46 = Fail
                if($total_mcq_obt < 20 || $total_wr_obt < 46) {
                    $is_sub_fail = true;
                }
            }
            elseif(stripos($sub['subject_name'], 'English') !== false) {
                // English: Total < 66 = Fail
                if($comb_total < 66) {
                    $is_sub_fail = true;
                }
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
            // Single Subject Pass Logic
            $is_sub_fail = !checkSubjectPass($wr, $sub['wr_pass'], $mcq, $sub['mcq_pass'], $prac, $sub['prac_pass'], $sub['is_combined_pass']);

            $lg = $is_sub_fail ? 'F' : getGrade($total, $sub['full_mark']);
            $gp = $is_sub_fail ? 0.00 : getGP($total, $sub['full_mark']);
            
            if($is_extra_subject) {
                // No Calc
            } elseif($is_optional) {
                if(!$is_sub_fail) {
                    if($gp > 2.00) $optional_bonus_gp = $gp - 2.00;
                    if($total > 40) $optional_bonus_mark = $total - 40;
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

    $final_gpa = 0.00;
    if(!$is_fail && $main_sub_count > 0) {
        $final_gpa = ($total_gpa_sum + $optional_bonus_gp) / $main_sub_count;
        if($final_gpa > 5.00) $final_gpa = 5.00;
    }

    $final_lg = $is_fail ? 'F' : getGrade(($final_gpa * 100), 500); 
    if(!$is_fail) {
        if($final_gpa >= 5) $final_lg = 'A+'; elseif($final_gpa >= 4) $final_lg = 'A'; elseif($final_gpa >= 3.5) $final_lg = 'A-';
        elseif($final_gpa >= 3) $final_lg = 'B'; elseif($final_gpa >= 2) $final_lg = 'C'; elseif($final_gpa >= 1) $final_lg = 'D';
    } else {
        $final_lg = 'F';
        $final_gpa = 0.00;
    }
?>

<div class="page-container">
    <div>
        <table class="header-table">
            <tr>
                <td style="width: 15%; text-align: left;">
                    <img src="../assets/logo.png" style="height: 70px;">
                </td>
                <td style="width: 85%; text-align: center;">
                    <h1>BM UNION SCHOOL & COLLEGE</h1>
                    <p style="margin:0; font-size:14px; font-weight: bold;">Bandar, Narayanganj</p>
                    <h4 style="text-decoration: underline;">ACADEMIC TRANSCRIPT</h4>
                    <div class="badge"><?= $exam_title ?></div>
                </td>
            </tr>
        </table>

        <table class="info-box">
            <tr>
                <td width="15%"><strong>Name:</strong></td> <td width="35%"><?= $student['name'] ?></td>
                <td width="15%" align="right"><strong>Roll No:</strong></td> <td width="35%" style="border:1px solid #000; text-align:center;"><b><?= $student['roll_number'] ?></b></td>
            </tr>
            <tr>
                <td><strong>Student ID:</strong></td> <td><?= $student['id'] ?></td>
                <td align="right"><strong>Class:</strong></td> <td align="center"><?= $student['class'] ?> (<?= $stu_group ?>)</td>
            </tr>
            <tr>
                <td><strong>Working Days:</strong></td> <td><?= $att['total'] ?></td>
                <td align="right"><strong>Present:</strong></td> <td align="center"><?= $att['present'] ?></td>
            </tr>
        </table>

        <table class="marks-table">
            <?php if($is_senior): ?>
                <thead>
                    <tr>
                        <th class="head-dark" width="30%">Subject</th> <th class="head-dark">Full Mark</th> 
                        <th class="head-dark">CQ</th> <th class="head-dark">MCQ</th> <th class="head-dark">Pract</th> 
                        <th class="head-dark">Total</th> <th class="head-dark">L.G</th> <th class="head-dark">G.P</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($rows as $r): ?>
                        <?php if($r['is_merged']): ?>
                            <tr>
                                <td class="text-start"><?= $r['name'] ?></td> <td><?= $r['fm'] ?></td> 
                                <td><?= $r['wr'] ?></td> <td><?= $r['mcq'] ?></td> <td><?= ($r['prac']>0?$r['prac']:'-') ?></td>
                                <td><b><?= $r['total'] ?></b></td>
                                
                                <td rowspan="2" class="merged-cell"><b><?= $r['lg'] ?></b></td>
                                <td rowspan="2" class="merged-cell"><b><?= number_format($r['gp'], 2) ?></b></td>
                            </tr>
                            
                            <tr>
                                <td class="text-start"><?= $r['partner']['name'] ?></td> <td><?= $r['partner']['fm'] ?></td> 
                                <td><?= $r['partner']['wr'] ?></td> <td><?= $r['partner']['mcq'] ?></td> <td><?= ($r['partner']['prac']>0?$r['partner']['prac']:'-') ?></td>
                                <td><b><?= $r['partner']['total'] ?></b></td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <td class="text-start">
                                    <?= $r['name'] ?> 
                                    <?php if($r['is_optional']) echo " <small><b>(Opt)</b></small>"; ?>
                                </td> 
                                <td><?= $r['fm'] ?></td> 
                                <td><?= $r['wr'] ?></td> <td><?= $r['mcq'] ?></td> <td><?= ($r['prac']>0?$r['prac']:'-') ?></td>
                                <td><b><?= $r['total'] ?></b></td>
                                <td><b><?= $r['lg'] ?></b></td> <td><b><?= number_format($r['gp'], 2) ?></b></td>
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
                        <?php if($optional_bonus_mark > 0): ?>
                            <br><span style="font-size: 11px; font-weight: normal; color: #555;">
                                (Main: <?= $total_marks_obtained ?> + Opt Bonus: <?= $optional_bonus_mark ?>)
                            </span>
                        <?php endif; ?>
                    </td>
                    <td style="vertical-align: middle; font-size:16px;"><?= $grand_total_marks ?></td>
                    <td style="vertical-align: middle; font-size:16px;"><?= $final_lg ?></td>
                    <td style="vertical-align: middle; font-size:16px;">
                        <?= number_format($final_gpa, 2) ?>
                        <?php if($optional_bonus_gp > 0 && !$is_fail): ?>
                            <br><span style="font-size: 10px; font-weight: normal; color: #555;">
                                (+<?= number_format($optional_bonus_gp, 2) ?> Bonus)
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div> 
        <div class="signatures">
            <div>Class Teacher</div>
            <div>Guardian</div>
            <div>Headmaster</div>
        </div>
        
        <div class="footer">Generated on: <?= date('d-M-Y h:i A') ?> | BM Union School IT System</div>
    </div>
</div>

<?php endforeach; ?>

<script>
    window.onload = function() { setTimeout(function(){ window.print(); }, 1000); }
</script>

</body>
</html>