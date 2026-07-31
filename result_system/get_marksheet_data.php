<?php
// ফাইল: result_system/get_marksheet_data.php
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
$print_all = $_POST['print_all'] ?? 0;
$roll_number = trim($_POST['roll_number'] ?? '');
$student_id_input = trim($_POST['student_id'] ?? '');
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

function getAttendanceStats($pdo, $db_name, $student_id, $class) {
    $year = date('Y');
    $q1 = $pdo->prepare("SELECT COUNT(DISTINCT attendance_date) FROM $db_name.attendance WHERE class = ? AND YEAR(attendance_date) = ?");
    $q1->execute([$class, $year]);
    $total = $q1->fetchColumn();
    $q2 = $pdo->prepare("SELECT COUNT(*) FROM $db_name.attendance WHERE student_id = ? AND (status='Present' OR status='Late') AND YEAR(attendance_date) = ?");
    $q2->execute([$student_id, $year]);
    $present = $q2->fetchColumn();
    return ['total' => $total, 'present' => $present];
}

// ---------------------------------------------------------
// 🟢 HTML Structure Generator
// ---------------------------------------------------------
function generateHTMLStructure($student, $att, $exam_title, $rows_html, $total_mark, $lg, $gpa, $type) {
    
    // গ্র্যান্ড ফাইনাল হেডারের স্টাইল (ইমেজের মতো নীল, সবুজ, বেগুনি)
    $table_head = "";
    $footer_colspan = 0;

    if($type == 'grand_final') {
        $footer_colspan = 8;
        $table_head = '
        <thead>
            <tr style="color: white; font-size:12px;">
                <th rowspan="2" style="background:#343a40; width: 20%;">Subject</th>
                <th rowspan="2" style="background:#343a40; width: 6%;">FM</th>
                <th colspan="2" style="background:#4e73df;">Half Yearly</th>
                <th colspan="2" style="background:#1cc88a;">Annual</th>
                <th colspan="2" style="background:#6f42c1;">Average</th>
                <th rowspan="2" style="background:#343a40; width: 6%;">Grand Total</th>
                <th rowspan="2" style="background:#343a40; width: 5%;">LG</th>
                <th rowspan="2" style="background:#343a40; width: 5%;">GP</th>
            </tr>
            <tr style="color: white; font-size:11px;">
                <th style="background:#6c757d;">WR</th> <th style="background:#6c757d;">MCQ</th>
                <th style="background:#6c757d;">WR</th> <th style="background:#6c757d;">MCQ</th>
                <th style="background:#6c757d;">WR</th> <th style="background:#6c757d;">MCQ</th>
            </tr>
        </thead>';
    } else {
        $footer_colspan = 5;
        $table_head = '
        <thead>
            <tr style="background-color: #343a40; color: white;">
                <th width="30%">Subject</th> <th width="8%">FM</th> <th>Written</th> <th>MCQ</th> <th>Prac</th> <th>Total</th> <th>LG</th> <th>GP</th>
            </tr>
        </thead>';
    }

    return '
    <div class="page-container portrait">
        <img src="../assets/logo.png" class="watermark">
        
        <div class="header text-center position-relative">
            <img src="../assets/logo.png" style="height: 60px; margin-bottom:5px;">
            <h2 class="m-0 text-uppercase fw-bold" style="font-size:24px; color:#2c3e50;">BM UNION SCHOOL & COLLEGE</h2>
            <p class="m-0 text-muted" style="font-size:13px;">Bandar, Narayanganj</p>
            <div class="mt-1">
                <span style="font-weight:bold; font-size:15px; text-decoration: underline;">ACADEMIC TRANSCRIPT</span>
            </div>
            <div class="badge bg-dark text-white p-2 px-3 mt-1" style="font-size:12px;">'. $exam_title .'</div>
        </div>
        
        <div class="info-box mt-2">
            <table class="w-100" style="font-size:13px;">
                <tr>
                    <td width="15%"><strong>Name:</strong></td> <td width="40%">'.$student['name'].'</td>
                    <td width="15%" class="text-end"><strong>Roll No:</strong></td> <td width="30%" class="text-center fw-bold border">'.$student['roll_number'].'</td>
                </tr>
                <tr>
                    <td><strong>Student ID:</strong></td> <td>'.$student['id'].'</td>
                    <td class="text-end"><strong>Class:</strong></td> <td class="text-center">'.$student['class'].' ('.$student['section'].')</td>
                </tr>
                <tr>
                    <td><strong>Working Days:</strong></td> <td>'.$att['total'].'</td>
                    <td class="text-end"><strong>Present Days:</strong></td> <td class="text-center fw-bold text-success">'.$att['present'].'</td>
                </tr>
            </table>
        </div>

        <table class="marks-table mt-2">
            '.$table_head.'
            <tbody>'.$rows_html.'</tbody>
            <tfoot>
                <tr class="bg-light fw-bold text-center" style="font-size:12px;">
                    <td colspan="'.$footer_colspan.'" class="text-end pe-3 align-middle">TOTAL RESULT:</td>
                    <td class="align-middle fw-bold">'.round($total_mark).'</td>
                    <td class="align-middle fw-bold">'.$lg.'</td>
                    <td class="align-middle fw-bold">'.number_format($gpa, 2).'</td>
                </tr>
            </tfoot>
        </table>
        
        <div class="signatures">
            <div><p>Class Teacher</p></div>
            <div><p>Guardian</p></div>
            <div><p>Headmaster</p></div>
        </div>
        
        <div class="footer-credit">
            Generated: '.date('d-M-Y h:i A').' | Developed by BM Union School IT
        </div>
    </div>';
}

// ---------------------------------------------------------
// 🔵 গ্র্যান্ড ফাইনাল লজিক (ইমেজ অনুযায়ী)
// ---------------------------------------------------------
function renderDetailedGrandFinal($student, $subjects, $pdo, $db_res, $pdo_att, $db_att, $exam1, $exam2) {
    $exam_title = "GRAND FINAL RESULT - " . date('Y');
    $att = getAttendanceStats($pdo_att, $db_att, $student['id'], $student['class']);

    // ১. সব ডাটা ফেচ করা
    $processed_subjects = [];
    foreach($subjects as $sub) {
        // Half Yearly
        $q1 = $pdo->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
        $q1->execute([$student['id'], $sub['id'], $exam1]);
        $m1 = $q1->fetch(PDO::FETCH_ASSOC);

        // Annual
        $q2 = $pdo->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
        $q2->execute([$student['id'], $sub['id'], $exam2]);
        $m2 = $q2->fetch(PDO::FETCH_ASSOC);

        $hy_wr = getMarkValue($m1, ['written_mark']); $hy_mcq = getMarkValue($m1, ['mcq_mark']);
        $an_wr = getMarkValue($m2, ['written_mark']); $an_mcq = getMarkValue($m2, ['mcq_mark']);

        // গড়: (Half + Annual) / 2
        $avg_wr = round(($hy_wr + $an_wr) / 2);
        $avg_mcq = round(($hy_mcq + $an_mcq) / 2);
        $grand_total = $avg_wr + $avg_mcq;

        $processed_subjects[] = [
            'id' => $sub['id'], 'name' => trim($sub['subject_name']), 'full_mark' => $sub['full_mark'],
            'hy_wr' => $hy_wr, 'hy_mcq' => $hy_mcq,
            'an_wr' => $an_wr, 'an_mcq' => $an_mcq,
            'avg_wr' => $avg_wr, 'avg_mcq' => $avg_mcq,
            'grand_total' => $grand_total,
            'processed' => false
        ];
    }

    $rows_html = '';
    $total_marks_obtained = 0; $total_gpa_point = 0; $subject_count = 0; $is_fail = false;

    // ২. লুপ চালিয়ে টেবিল রো তৈরি
    for ($i = 0; $i < count($processed_subjects); $i++) {
        if ($processed_subjects[$i]['processed']) continue;
        
        $curr = $processed_subjects[$i];
        $is_merged = false; $partner = null;

        // বাংলা/ইংরেজি মার্জ চেক
        if (stripos($curr['name'], 'Bangla-1st') !== false || stripos($curr['name'], 'English-1st') !== false) {
            $base_name = (stripos($curr['name'], 'Bangla') !== false) ? 'Bangla-2nd' : 'English-2nd';
            for ($j = $i + 1; $j < count($processed_subjects); $j++) {
                if (!$processed_subjects[$j]['processed'] && stripos($processed_subjects[$j]['name'], $base_name) !== false) {
                    $partner = $processed_subjects[$j];
                    $processed_subjects[$j]['processed'] = true; $is_merged = true; break;
                }
            }
        }

        // অপশনাল সাবজেক্ট চেক (Total থেকে বাদ যাবে)
        $is_optional = false;
        if (stripos($curr['name'], 'Agriculture') !== false || stripos($curr['name'], 'Physical') !== false) {
            $is_optional = true;
        }

        // --- রো প্রিন্টিং ---
        if ($is_merged && $partner) {
            // মার্জ লজিক (Bangla/English)
            $combined_full = $curr['full_mark'] + $partner['full_mark'];
            $combined_obtained = $curr['grand_total'] + $partner['grand_total'];
            
            $lg = getGrade($combined_obtained, $combined_full);
            $gp = getGP($combined_obtained, $combined_full);

            if($gp == 0) $is_fail = true;
            $total_gpa_point += $gp; 
            $total_marks_obtained += $combined_obtained; 
            $subject_count++;

            // ১ম পেপার (LG/GP Rowspan হবে)
            $rows_html .= "<tr>
                <td class='text-start ps-2'>{$curr['name']}</td> <td>{$curr['full_mark']}</td>
                <td>{$curr['hy_wr']}</td> <td>{$curr['hy_mcq']}</td>
                <td>{$curr['an_wr']}</td> <td>{$curr['an_mcq']}</td>
                <td style='background:#f8f9fa;'>{$curr['avg_wr']}</td> <td style='background:#f8f9fa;'>{$curr['avg_mcq']}</td>
                <td class='fw-bold'>{$curr['grand_total']}</td>
                <td rowspan='2' class='fw-bold align-middle bg-white'>{$lg}</td> <td rowspan='2' class='fw-bold align-middle bg-white'>".number_format($gp, 2)."</td>
            </tr>";
            
            // ২য় পেপার
            $rows_html .= "<tr>
                <td class='text-start ps-2'>{$partner['name']}</td> <td>{$partner['full_mark']}</td>
                <td>{$partner['hy_wr']}</td> <td>{$partner['hy_mcq']}</td>
                <td>{$partner['an_wr']}</td> <td>{$partner['an_mcq']}</td>
                <td style='background:#f8f9fa;'>{$partner['avg_wr']}</td> <td style='background:#f8f9fa;'>{$partner['avg_mcq']}</td>
                <td class='fw-bold'>{$partner['grand_total']}</td>
            </tr>";

        } else {
            // সাধারণ বা অপশনাল সাবজেক্ট
            $lg = getGrade($curr['grand_total'], $curr['full_mark']);
            $gp = getGP($curr['grand_total'], $curr['full_mark']);

            // যদি অপশনাল না হয়, তবেই টোটালে যোগ হবে
            if (!$is_optional) {
                if($gp == 0) $is_fail = true;
                $total_gpa_point += $gp; 
                $total_marks_obtained += $curr['grand_total']; 
                $subject_count++;
            }

            $rows_html .= "<tr>
                <td class='text-start ps-2'>{$curr['name']}</td> <td>{$curr['full_mark']}</td>
                <td>{$curr['hy_wr']}</td> <td>{$curr['hy_mcq']}</td>
                <td>{$curr['an_wr']}</td> <td>{$curr['an_mcq']}</td>
                <td style='background:#f8f9fa;'>{$curr['avg_wr']}</td> <td style='background:#f8f9fa;'>{$curr['avg_mcq']}</td>
                <td class='fw-bold'>{$curr['grand_total']}</td>
                <td class='fw-bold'>{$lg}</td> <td class='fw-bold'>".number_format($gp, 2)."</td>
            </tr>";
        }
        $processed_subjects[$i]['processed'] = true;
    }

    $final_gpa = $is_fail ? 0.00 : ($subject_count > 0 ? $total_gpa_point / $subject_count : 0);
    $final_lg = $is_fail ? 'F' : getGrade($total_marks_obtained, ($subject_count * 100)); // আনুমানিক গ্রেড
    
    if(!$is_fail) {
        if($final_gpa >= 5) $final_lg = 'A+'; elseif($final_gpa >= 4) $final_lg = 'A'; elseif($final_gpa >= 3.5) $final_lg = 'A-';
        elseif($final_gpa >= 3) $final_lg = 'B'; elseif($final_gpa >= 2) $final_lg = 'C'; elseif($final_gpa >= 1) $final_lg = 'D';
    }

    return generateHTMLStructure($student, $att, $exam_title, $rows_html, $total_marks_obtained, $final_lg, $final_gpa, 'grand_final');
}

// ---------------------------------------------------------
// 🔵 সিঙ্গেল এক্সাম লজিক (Single)
// ---------------------------------------------------------
function renderSingleExamSheet($student, $subjects, $pdo, $db_res, $pdo_att, $db_att, $exam_id) {
    $q_ex = $pdo->prepare("SELECT exam_name, session_year FROM $db_res.exams WHERE id=?");
    $q_ex->execute([$exam_id]);
    $ex_info = $q_ex->fetch();
    $exam_title = $ex_info ? strtoupper($ex_info['exam_name']) . " EXAMINATION - " . $ex_info['session_year'] : "EXAMINATION";
    $att = getAttendanceStats($pdo_att, $db_att, $student['id'], $student['class']);

    $processed_subjects = [];
    foreach($subjects as $sub) {
        $q1 = $pdo->prepare("SELECT * FROM $db_res.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
        $q1->execute([$student['id'], $sub['id'], $exam_id]);
        $m = $q1->fetch(PDO::FETCH_ASSOC);

        $wr = getMarkValue($m, ['written_mark']);
        $mcq = getMarkValue($m, ['mcq_mark']);
        $prac = getMarkValue($m, ['practical_mark']);
        $total = $wr + $mcq + $prac;

        $processed_subjects[] = [
            'id' => $sub['id'], 'name' => trim($sub['subject_name']), 'full_mark' => $sub['full_mark'],
            'wr' => $wr, 'mcq' => $mcq, 'prac' => $prac, 'total' => $total, 'processed' => false
        ];
    }

    $rows_html = '';
    $total_marks_obtained = 0; $total_gpa_point = 0; $subject_count = 0; $is_fail = false;

    for ($i = 0; $i < count($processed_subjects); $i++) {
        if ($processed_subjects[$i]['processed']) continue;
        $curr = $processed_subjects[$i];
        $is_merged = false; $partner = null;

        if (stripos($curr['name'], 'Bangla-1st') !== false || stripos($curr['name'], 'English-1st') !== false) {
            $base_name = (stripos($curr['name'], 'Bangla') !== false) ? 'Bangla-2nd' : 'English-2nd';
            for ($j = $i + 1; $j < count($processed_subjects); $j++) {
                if (!$processed_subjects[$j]['processed'] && stripos($processed_subjects[$j]['name'], $base_name) !== false) {
                    $partner = $processed_subjects[$j];
                    $processed_subjects[$j]['processed'] = true; $is_merged = true; break;
                }
            }
        }

        $is_optional = false;
        if (stripos($curr['name'], 'Agriculture') !== false || stripos($curr['name'], 'Physical') !== false) {
            $is_optional = true;
        }

        if ($is_merged && $partner) {
            $combined_full = $curr['full_mark'] + $partner['full_mark'];
            $combined_obtained = $curr['total'] + $partner['total'];
            $lg = getGrade($combined_obtained, $combined_full);
            $gp = getGP($combined_obtained, $combined_full);

            if($gp == 0) $is_fail = true;
            $total_gpa_point += $gp; $total_marks_obtained += $combined_obtained; $subject_count++;

            $rows_html .= "<tr>
                <td class='text-start ps-2'>{$curr['name']}</td> <td>{$curr['full_mark']}</td> <td>{$curr['wr']}</td> <td>{$curr['mcq']}</td> <td>{$curr['prac']}</td> <td>{$curr['total']}</td>
                <td rowspan='2' class='fw-bold align-middle bg-white'>{$lg}</td> <td rowspan='2' class='fw-bold align-middle bg-white'>".number_format($gp, 2)."</td>
            </tr>
            <tr>
                <td class='text-start ps-2'>{$partner['name']}</td> <td>{$partner['full_mark']}</td> <td>{$partner['wr']}</td> <td>{$partner['mcq']}</td> <td>{$partner['prac']}</td> <td>{$partner['total']}</td>
            </tr>";
        } else {
            $lg = getGrade($curr['total'], $curr['full_mark']);
            $gp = getGP($curr['total'], $curr['full_mark']);
            
            if (!$is_optional) {
                if($gp == 0) $is_fail = true;
                $total_gpa_point += $gp; $total_marks_obtained += $curr['total']; $subject_count++;
            }

            $rows_html .= "<tr>
                <td class='text-start ps-2'>{$curr['name']}</td> <td>{$curr['full_mark']}</td> <td>{$curr['wr']}</td> <td>{$curr['mcq']}</td> <td>{$curr['prac']}</td> <td>{$curr['total']}</td>
                <td class='fw-bold'>{$lg}</td> <td class='fw-bold'>".number_format($gp, 2)."</td>
            </tr>";
        }
        $processed_subjects[$i]['processed'] = true;
    }

    $final_gpa = $is_fail ? 0.00 : ($subject_count > 0 ? $total_gpa_point / $subject_count : 0);
    $final_lg = $is_fail ? 'F' : getGrade($total_marks_obtained, ($subject_count * 100));
    
    if(!$is_fail) {
        if($final_gpa >= 5) $final_lg = 'A+'; elseif($final_gpa >= 4) $final_lg = 'A'; elseif($final_gpa >= 3.5) $final_lg = 'A-';
        elseif($final_gpa >= 3) $final_lg = 'B'; elseif($final_gpa >= 2) $final_lg = 'C'; elseif($final_gpa >= 1) $final_lg = 'D';
    }

    return generateHTMLStructure($student, $att, $exam_title, $rows_html, $total_marks_obtained, $final_lg, $final_gpa, 'single');
}

// =========================================================
// Main Execution
// =========================================================

$students_to_print = [];

if ($print_all == 1) {
    $sql = "SELECT * FROM $db_att.students WHERE TRIM(class) = ? AND TRIM(section) = ? ORDER BY roll_number ASC";
    $stmt = $pdo_att->prepare($sql);
    $stmt->execute([$class_name, $section_name]);
    $students_to_print = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif (!empty($student_id_input)) {
    $stmt = $pdo_att->prepare("SELECT * FROM $db_att.students WHERE id = ?");
    $stmt->execute([$student_id_input]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($student) $students_to_print[] = $student;
} elseif (!empty($roll_number)) {
    $stmt = $pdo_att->prepare("SELECT * FROM $db_att.students WHERE TRIM(class) = ? AND TRIM(section) = ? AND roll_number = ?");
    $stmt->execute([$class_name, $section_name, $roll_number]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($student) $students_to_print[] = $student;
}

$stmt_sub = $pdo_result->prepare("SELECT * FROM $db_res.subjects WHERE class_name = ? ORDER BY id ASC");
$stmt_sub->execute([$class_name]);
$subjects = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);

// --- Output ---
if (empty($students_to_print)) {
    echo '<div class="alert alert-warning text-center mt-5">⚠️ কোনো ছাত্র খুঁজে পাওয়া যায়নি! (বানান চেক করুন)</div>';
} else {
    echo '
    <style>
        @page { margin: 0; size: A4; }
        body { background: #f8f9fc; font-family: "Times New Roman", serif; -webkit-print-color-adjust: exact; }
        .page-container.portrait { width: 210mm; min-height: 297mm; padding: 10mm; margin: auto; margin-bottom: 20px; background: white; border: 1px solid #ddd; position: relative; overflow: hidden; }
        .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 300px; opacity: 0.08; pointer-events: none; z-index: 0; }
        .info-box { border: 1px solid #000; padding: 10px; z-index: 1; position: relative; }
        .marks-table { width: 100%; border-collapse: collapse; font-size: 11px; text-align: center; z-index: 1; position: relative; }
        .marks-table th, .marks-table td { border: 1px solid #000; padding: 5px 2px; }
        .text-start { text-align: left !important; padding-left: 8px !important; }
        .signatures { display: flex; justify-content: space-between; margin-top: 60px; position: relative; z-index: 1; }
        .signatures div { width: 30%; text-align: center; }
        .signatures div p { border-top: 1px solid #000; display: inline-block; width: 100%; padding-top: 5px; font-weight: bold; font-size: 13px; }
        .footer-credit { text-align: center; font-size: 10px; margin-top: 30px; color: #777; position: absolute; bottom: 10mm; width: 100%; left: 0; }
        .no-print { display: none !important; }
        @media print { body { background: white; margin: 0; } .page-container { border: none; margin: 0; margin-bottom: 0; page-break-after: always; height: 100vh; } .no-print { display: none !important; } .sticky-top { position: static !important; } }
    </style>';

    foreach ($students_to_print as $student) {
        if ($result_type == 'grand_final') {
            echo renderDetailedGrandFinal($student, $subjects, $pdo_result, $db_res, $pdo_att, $db_att, $prev_exam_id, $exam_id);
        } else {
            echo renderSingleExamSheet($student, $subjects, $pdo_result, $db_res, $pdo_att, $db_att, $exam_id);
        }
    }
}
?>