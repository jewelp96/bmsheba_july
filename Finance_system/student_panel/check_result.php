<?php
// ফাইল লোকেশন: Finance_system/student_panel/check_result.php
session_start();

// ১. ডাটাবেস কানেকশন পাথ চেক
if (file_exists('../../result_system/db_config.php')) {
    include '../../result_system/db_config.php';
} else {
    die("<h3 class='text-danger text-center'>Error: Database Config file not found at ../../result_system/db_config.php</h3>");
}

// ২. লগইন চেক (অটো আইডি ফিলাপ করার জন্য)
$logged_in_id = "";
if(isset($_SESSION['student_id'])) {
    $logged_in_id = $_SESSION['student_id'];
}

// ৩. ফাংশনসমূহ
function getComponentStatus($mark, $pass_mark, $is_combined = 0, $is_merged = false) {
    if ($pass_mark == 0) return ""; 
    if ($mark <= 0) return "";      
    if ($is_combined == 1 || $is_merged === true) return ""; 
    return ($mark >= $pass_mark) ? "" : " <span class='text-danger fw-bold' style='font-size:0.8em;'>(F)</span>";
}

function getFinalResult($marks) {
    $total_gp = 0; $total_marks = 0; $is_fail = false; $count = count($marks);
    if ($count == 0) return ['gpa' => '0.00', 'grade' => 'N/A', 'total' => 0];

    foreach ($marks as $m) {
        $total_gp += $m['grade_point'];
        $total_marks += $m['total_mark'];
        if ($m['letter_grade'] == 'F') $is_fail = true;
    }

    if ($is_fail) {
        return ['gpa' => '0.00', 'grade' => 'F', 'total' => $total_marks];
    } else {
        $gpa = $total_gp / $count;
        $grade = '';
        if ($gpa >= 5) $grade = 'A+';
        elseif ($gpa >= 4) $grade = 'A';
        elseif ($gpa >= 3.5) $grade = 'A-';
        elseif ($gpa >= 3) $grade = 'B';
        elseif ($gpa >= 2) $grade = 'C';
        elseif ($gpa >= 1) $grade = 'D';
        else $grade = 'F';
        return ['gpa' => number_format($gpa, 2), 'grade' => $grade, 'total' => $total_marks];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Check Result</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f0f2f5; }
        .search-card { max-width: 600px; margin: 50px auto; border-radius: 15px; border: none; }
        .result-card { max-width: 900px; margin: 20px auto; border-radius: 10px; border: none; }
        @media print {
            .no-print { display: none !important; }
            body { background-color: #fff; }
            .result-card { box-shadow: none !important; margin: 0; width: 100%; max-width: 100%; }
        }
    </style>
</head>
<body>

<div class="container no-print">
    <div class="card shadow search-card">
        <div class="card-header bg-primary text-white text-center py-3">
            <h4 class="mb-0"><i class="fas fa-graduation-cap"></i> ফলাফল দেখুন</h4>
        </div>
        <div class="card-body p-4">
            <form method="POST">
                <div class="mb-3">
                    <label class="fw-bold text-muted">পরীক্ষা নির্বাচন করুন</label>
                    <select name="exam_id" class="form-control" required>
                        <option value="">Select Exam</option>
                        <?php
                        // 🔴 শুধুমাত্র Published পরীক্ষাগুলো দেখাবে
                        try {
                            $exams = $pdo_result->query("SELECT * FROM exams WHERE is_published = 1 ORDER BY id DESC")->fetchAll();
                            foreach($exams as $ex) {
                                echo "<option value='{$ex['id']}'>{$ex['exam_name']} ({$ex['session_year']})</option>";
                            }
                        } catch(Exception $e) {
                            echo "<option>Error loading exams</option>";
                        }
                        ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="fw-bold text-muted">স্টুডেন্ট আইডি (Student ID)</label>
                    <input type="number" name="student_id" class="form-control" 
                           value="<?php echo $logged_in_id; ?>" 
                           <?php if($logged_in_id != "") { echo "readonly style='background-color: #e9ecef;'"; } ?> 
                           placeholder="Ex: 1986" required>
                </div>

                <div class="d-grid">
                    <button type="submit" name="search_result" class="btn btn-primary fw-bold">
                        <i class="fas fa-search"></i> রেজাল্ট দেখুন
                    </button>
                </div>
            </form>
            <div class="text-center mt-3">
                <a href="dashboard.php" class="text-decoration-none">← ড্যাশবোর্ড</a>
            </div>
        </div>
    </div>
</div>

<?php
if(isset($_POST['search_result'])) {
    $exam_id = $_POST['exam_id'];
    $student_id = trim($_POST['student_id']);

    try {
        // ১. ছাত্র চেক
        $student_info = $pdo_att->prepare("SELECT * FROM students WHERE id = ?");
        $student_info->execute([$student_id]);
        $stu = $student_info->fetch();

        // ২. পরীক্ষা চেক
        $exam_info = $pdo_result->prepare("SELECT * FROM exams WHERE id = ?");
        $exam_info->execute([$exam_id]);
        $exm = $exam_info->fetch();

        if($stu && $exm) {
            // ৩. মার্কস চেক
            $sql = "SELECT m.*, 
                    s.subject_name, s.full_mark,
                    s.wr_pass, s.mcq_pass, s.prac_pass, s.is_combined_pass 
                    FROM marks m 
                    JOIN subjects s ON m.subject_id = s.id 
                    WHERE m.student_id = ? AND m.exam_id = ?";
            
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$student_id, $exam_id]);
            $marks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if(!empty($marks)) {
                
                // ক্যালকুলেশন লজিক
                foreach ($marks as $key => $m) {
                    $final_grade = 'F'; $final_gp = 0.00; $is_comp_fail = false;
                    $is_combined = isset($m['is_combined_pass']) ? (int)$m['is_combined_pass'] : 0;
                    
                    if ($is_combined == 1) {
                        $total_pass = $m['wr_pass'] + $m['mcq_pass'] + $m['prac_pass'];
                        if ($m['total_mark'] < $total_pass) $is_comp_fail = true;
                    } else {
                        if ($m['wr_pass'] > 0 && $m['written_mark'] < $m['wr_pass']) $is_comp_fail = true;
                        if ($m['mcq_pass'] > 0 && $m['mcq_mark'] < $m['mcq_pass']) $is_comp_fail = true;
                        if ($m['prac_pass'] > 0 && $m['practical_mark'] < $m['prac_pass']) $is_comp_fail = true;
                    }

                    if (!$is_comp_fail && $m['full_mark'] > 0) {
                        $pct = ($m['total_mark'] / $m['full_mark']) * 100;
                        $stmt_g = $pdo_result->prepare("SELECT * FROM grading_system WHERE :p BETWEEN min_mark AND max_mark LIMIT 1");
                        $stmt_g->execute([':p' => round($pct)]);
                        $res = $stmt_g->fetch(PDO::FETCH_ASSOC);
                        if ($res) { $final_grade = $res['letter_grade']; $final_gp = $res['grade_point']; }
                    }
                    $marks[$key]['letter_grade'] = $final_grade;
                    $marks[$key]['grade_point'] = $final_gp;
                    $marks[$key]['is_merged_pass'] = false;
                }

                // মার্জ লজিক (Bangla/English)
                $merge_rules = [
                    'Bangla' => ['Bangla-1st', 'Bangla-1st paper', 'Bangla -2nd', 'Bangla-2nd'], 
                    'English' => ['English-1st', 'English-2nd']
                ];
                foreach ($merge_rules as $grp => $subs) {
                    $idx = []; $tot = 0; $cnt = 0;
                    foreach ($marks as $k => $v) {
                        if (in_array(trim($v['subject_name']), $subs)) { $idx[] = $k; $tot += $v['total_mark']; $cnt++; }
                    }
                    if ($cnt == 2 && $tot >= 50) {
                        foreach ($idx as $i) {
                            if ($marks[$i]['letter_grade'] == 'F') { 
                                $marks[$i]['letter_grade'] = 'D'; $marks[$i]['grade_point'] = 1.00; 
                            }
                            $marks[$i]['is_merged_pass'] = true;
                        }
                    }
                }

                $final = getFinalResult($marks);
                ?>

                <div class="card shadow-lg result-card" id="marksheet">
                    <div class="card-body p-5">
                        <div class="text-center border-bottom pb-3 mb-4">
                            <h2 class="fw-bold text-uppercase text-dark">BM UNION SCHOOL & COLLEGE</h2>
                            <p class="text-muted">Bandar, Narayanganj</p>
                            <h5 class="badge bg-dark px-3 py-2">ACADEMIC TRANSCRIPT</h5>
                        </div>

                        <div class="row mb-4">
                            <div class="col-md-8">
                                <table class="table table-borderless table-sm">
                                    <tr><td width="100" class="fw-bold">Name</td><td>: <?php echo $stu['name']; ?></td></tr>
                                    <tr><td class="fw-bold">ID</td><td>: <?php echo $stu['id']; ?></td></tr>
                                    <tr><td class="fw-bold">Roll</td><td>: <?php echo $stu['roll_number']; ?></td></tr>
                                    <tr><td class="fw-bold">Class</td><td>: <?php echo $stu['class']; ?> (<?php echo $stu['section']; ?>)</td></tr>
                                </table>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="border p-2 rounded">
                                    <h6 class="fw-bold m-0"><?php echo $exm['exam_name']; ?></h6>
                                    <small>Year: <?php echo $exm['session_year']; ?></small>
                                </div>
                            </div>
                        </div>

                        <table class="table table-bordered text-center align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-start">Subject</th>
                                    <th>Full</th>
                                    <th>CQ</th>
                                    <th>MCQ</th>
                                    <th>Total</th>
                                    <th>L.G</th>
                                    <th>G.P</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($marks as $m): 
                                    $is_comb = isset($m['is_combined_pass']) ? $m['is_combined_pass'] : 0;
                                    $is_mrg = $m['is_merged_pass'];
                                ?>
                                <tr>
                                    <td class="text-start fw-bold">
                                        <?php echo $m['subject_name']; ?>
                                        <?php if($is_comb): ?><span class="badge bg-success" style="font-size:0.6em;">Comb</span><?php endif; ?>
                                        <?php if($is_mrg): ?><span class="badge bg-info text-dark" style="font-size:0.6em;">Merged</span><?php endif; ?>
                                    </td>
                                    <td><?php echo $m['full_mark']; ?></td>
                                    <td><?php echo ($m['written_mark']>0)?(int)$m['written_mark'].getComponentStatus($m['written_mark'], $m['wr_pass'], $is_comb, $is_mrg):'-'; ?></td>
                                    <td><?php echo ($m['mcq_mark']>0)?(int)$m['mcq_mark'].getComponentStatus($m['mcq_mark'], $m['mcq_pass'], $is_comb, $is_mrg):'-'; ?></td>
                                    <td class="fw-bold"><?php echo (int)$m['total_mark']; ?></td>
                                    <td class="<?php echo ($m['letter_grade']=='F')?'text-danger fw-bold':''; ?>"><?php echo $m['letter_grade']; ?></td>
                                    <td><?php echo number_format($m['grade_point'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="bg-light fw-bold">
                                <tr>
                                    <td colspan="4" class="text-end">GRAND TOTAL</td>
                                    <td><?php echo $final['total']; ?></td>
                                    <td class="text-end">GPA</td>
                                    <td><?php echo $final['gpa']; ?></td>
                                </tr>
                                <tr class="table-secondary">
                                    <td colspan="6" class="text-end">FINAL RESULT</td>
                                    <td class="<?php echo ($final['grade']=='F')?'text-danger':'text-success'; ?> fs-5">
                                        <?php echo $final['grade']; ?>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>

                        <div class="text-center mt-4 no-print">
                            <button onclick="window.print()" class="btn btn-success fw-bold px-4 shadow">
                                <i class="fas fa-print"></i> Print / Save PDF
                            </button>
                        </div>
                    </div>
                </div>

                <?php
            } else {
                echo "<div class='alert alert-warning text-center mt-4 container search-card'>এই পরীক্ষার রেজাল্ট এখনো তৈরি হয়নি।</div>";
            }
        } else {
            if(!$stu) echo "<div class='alert alert-danger text-center mt-4 container search-card'>ছাত্রের আইডি সঠিক নয়!</div>";
            if(!$exm) echo "<div class='alert alert-danger text-center mt-4 container search-card'>পরীক্ষা খুঁজে পাওয়া যায়নি!</div>";
        }

    } catch(PDOException $e) {
        echo "<div class='alert alert-danger text-center mt-4'>Database Error: " . $e->getMessage() . "</div>";
    }
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>