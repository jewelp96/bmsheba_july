<?php
// ফাইল: Result_system/result_analysis.php
session_start();
ini_set('memory_limit', '512M'); 

include 'header.php'; 
include 'db_config.php'; 

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

$message = "";

function getGradePoint($mark, $full_mark) {
    if ($full_mark <= 0) return 0;
    $percent = ($mark / $full_mark) * 100;
    if ($percent >= 80) return 5.00;
    elseif ($percent >= 70) return 4.00;
    elseif ($percent >= 60) return 3.50;
    elseif ($percent >= 50) return 3.00;
    elseif ($percent >= 40) return 2.00;
    elseif ($percent >= 33) return 1.00;
    else return 0.00; 
}

if (isset($_POST['migrate_students'])) {
    if (!empty($_POST['selected_students'])) {
        $next_class = $_POST['next_class']; 
        $next_section = $_POST['next_section'];
        
        if(empty($next_section)){
             $message = "<div class='alert alert-danger'>দয়া করে সেকশন সিলেক্ট করুন!</div>";
        } else {
            $count = 0;
            // রোল নম্বর আপাতত ০ রাখা হচ্ছে, পরে অ্যাডমিন ঠিক করবে
            $new_roll = 0; 
    
            foreach ($_POST['selected_students'] as $stu_id) {
                $update = $pdo_att->prepare("UPDATE $db_att.students SET class = ?, section = ?, roll_number = ? WHERE id = ?");
                $update->execute([$next_class, $next_section, $new_roll, $stu_id]);
                $count++;
            }
            $message = "<div class='alert alert-success shadow'>সফলভাবে $count জন ছাত্রকে ক্লাস $next_class, সেকশন $next_section এ মাইগ্রেট করা হয়েছে।</div>";
        }
    } else {
        $message = "<div class='alert alert-warning'>কাউকে সিলেক্ট করা হয়নি!</div>";
    }
}

$merit_list = [];
$fail_list = [];
$combined_print_list = []; 

$merit_limit = !empty($_POST['merit_limit']) ? (int)$_POST['merit_limit'] : 60;
$sort_by = !empty($_POST['sort_by']) ? $_POST['sort_by'] : 'gpa';
$exam1 = $_POST['exam1'] ?? '';
$exam2 = $_POST['exam2'] ?? '';
$class_name = $_POST['class_name'] ?? '';
$result_type = $_POST['result_type'] ?? 'single';

if (isset($_POST['analyze_result'])) {
    
    $stmt_stu = $pdo_att->prepare("SELECT id, name, roll_number, section FROM $db_att.students WHERE class = ?");
    $stmt_stu->execute([$class_name]);
    $students = $stmt_stu->fetchAll(PDO::FETCH_ASSOC);

    $stmt_sub = $pdo_result->prepare("SELECT * FROM $db_res.subjects WHERE class_name = ?");
    $stmt_sub->execute([$class_name]);
    $subjects = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);

    foreach ($students as $stu) {
        $sid = $stu['id'];
        $total_gpa_sum = 0; $total_mark_sum = 0;
        $fail_count = 0; $subject_count = 0;
        $is_fail = false;
        $failed_subjects = []; 

        foreach ($subjects as $sub) {
            $sub_id = $sub['id'];
            $full_mark = $sub['full_mark'];
            $sub_name = substr($sub['subject_name'], 0, 3);
            
            $mark_val = 0;
            if ($result_type == 'combined' && !empty($exam2)) {
                $stmt_m = $pdo_result->prepare("SELECT total_mark FROM $db_res.marks WHERE student_id = ? AND subject_id = ? AND exam_id IN (?, ?)");
                $stmt_m->execute([$sid, $sub_id, $exam1, $exam2]);
                $marks_rows = $stmt_m->fetchAll(PDO::FETCH_COLUMN);
                $mark_val = array_sum($marks_rows);
                $full_mark *= 2; 
            } else {
                $stmt_m = $pdo_result->prepare("SELECT total_mark FROM $db_res.marks WHERE student_id = ? AND subject_id = ? AND exam_id = ?");
                $stmt_m->execute([$sid, $sub_id, $exam1]);
                $mark_val = $stmt_m->fetchColumn() ?: 0;
            }

            $gp = getGradePoint($mark_val, $full_mark);
            if ($gp == 0.00) { 
                $fail_count++; 
                $is_fail = true;
                $failed_subjects[] = $sub_name;
            }
            $total_gpa_sum += $gp;
            $total_mark_sum += $mark_val;
            $subject_count++;
        }

        $final_gpa = ($subject_count > 0) ? ($total_gpa_sum / $subject_count) : 0;
        if ($is_fail) $final_gpa = 0.00;

        $stu_data = [
            'id' => $stu['id'], 'name' => $stu['name'], 'roll' => $stu['roll_number'],
            'section' => $stu['section'], 'gpa' => number_format($final_gpa, 2),
            'total_mark' => $total_mark_sum,
            'fail_sub_count' => $fail_count,
            'fail_sub_list' => implode(', ', $failed_subjects)
        ];

        if ($fail_count == 0) { $merit_list[] = $stu_data; } 
        else { $fail_list[$fail_count][] = $stu_data; }
    }

    $sort_function = function ($a, $b) use ($sort_by) {
        if ($sort_by == 'total_mark') { return $b['total_mark'] <=> $a['total_mark']; } 
        else {
            if ($a['gpa'] == $b['gpa']) { return $b['total_mark'] <=> $a['total_mark']; }
            return $b['gpa'] <=> $a['gpa'];
        }
    };

    usort($merit_list, $sort_function);
    foreach($fail_list as $key => $val){ usort($fail_list[$key], $sort_function); }

    if ($merit_limit > 0) { $merit_list = array_slice($merit_list, 0, $merit_limit); }

    $combined_print_list = $merit_list;
    for ($i = 1; $i <= 10; $i++) {
        if (isset($fail_list[$i])) {
            foreach($fail_list[$i] as $f_stu) {
                $combined_print_list[] = $f_stu;
            }
        }
    }
}
?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<div class="container-fluid mt-4 mb-5">
    <?= $message ?>
    
    <div class="card shadow border-0 mb-4 no-print">
        <div class="card-header bg-primary text-white">
            <h5 class="m-0"><i class="fas fa-filter"></i> অ্যাডভান্সড রেজাল্ট ফিল্টার ও প্রোমোশন</h5>
        </div>
        <div class="card-body bg-light">
            <form method="POST" class="row g-3">
                <div class="col-md-2">
                    <label class="fw-bold small">ক্লাস</label>
                    <select name="class_name" class="form-control" required>
                        <option value="">বাছুন...</option>
                        <?php
                        $classes = $pdo_att->query("SELECT DISTINCT class FROM $db_att.students ORDER BY class ASC")->fetchAll();
                        foreach($classes as $c) {
                            $sel = ($class_name == $c['class']) ? 'selected' : '';
                            echo "<option value='{$c['class']}' $sel>{$c['class']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small">ফলাফলের ধরন</label>
                    <select name="result_type" class="form-control" onchange="toggleExam(this.value)">
                        <option value="single" <?= ($result_type == 'single') ? 'selected' : '' ?>>Single Exam</option>
                        <option value="combined" <?= ($result_type == 'combined') ? 'selected' : '' ?>>Combined (Final)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small text-primary">১ম পরীক্ষা (Half Yearly)</label>
                    <select name="exam1" class="form-control" required>
                        <option value="">বাছুন...</option>
                        <?php
                        $exams = $pdo_result->query("SELECT * FROM $db_res.exams ORDER BY id DESC")->fetchAll();
                        foreach($exams as $ex) {
                            $sel = ($exam1 == $ex['id']) ? 'selected' : '';
                            echo "<option value='{$ex['id']}' $sel>{$ex['exam_name']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2" id="exam2_div" style="display:<?= ($result_type == 'combined') ? 'block' : 'none' ?>;">
                    <label class="fw-bold small text-danger">২য় পরীক্ষা (Annual)</label>
                    <select name="exam2" class="form-control">
                        <option value="">বাছুন...</option>
                        <?php foreach($exams as $ex) {
                            $sel = ($exam2 == $ex['id']) ? 'selected' : '';
                            echo "<option value='{$ex['id']}' $sel>{$ex['exam_name']}</option>";
                        } ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small text-success">মেধা তালিকা লিমিট</label>
                    <input type="number" name="merit_limit" class="form-control" value="<?= $merit_limit ?>">
                </div>
                <div class="col-md-2">
                    <label class="fw-bold small text-success">সাজানোর ধরন</label>
                    <select name="sort_by" class="form-control">
                        <option value="gpa" <?= ($sort_by == 'gpa') ? 'selected' : '' ?>>GPA অনুযায়ী</option>
                        <option value="total_mark" <?= ($sort_by == 'total_mark') ? 'selected' : '' ?>>Total Number অনুযায়ী</option>
                    </select>
                </div>
                <div class="col-12 text-center mt-3">
                    <button type="submit" name="analyze_result" class="btn btn-success fw-bold px-5">
                        <i class="fas fa-search"></i> তালিকা তৈরি করুন
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if (isset($_POST['analyze_result'])): ?>
    
    <form method="POST" onsubmit="return confirm('সতর্কতা: আপনি কি নিশ্চিত যে সিলেক্ট করা ছাত্রদের নতুন ক্লাসে প্রমোট করতে চান? এটি ডাটাবেস আপডেট করবে।');">
        
        <div class="card shadow mb-4 border-start border-primary border-5 no-print">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="m-0 text-primary"><i class="fas fa-user-graduate"></i> অটো প্রোমোশন প্যানেল</h5>
                
                <div class="d-flex gap-2 align-items-end p-2 bg-light rounded border">
                    <div>
                        <label class="small fw-bold">পরবর্তী ক্লাস:</label>
                        <select name="next_class" id="next_class_select" class="form-select form-select-sm" required>
                            <option value="">ক্লাস বাছুন...</option>
                            <?php 
                            // এখানে সব ক্লাস দেখানো হচ্ছে (6 থেকে 10)
                            for($i=6; $i<=10; $i++) echo "<option value='$i'>Class $i</option>"; 
                            ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="small fw-bold">নতুন সেকশন:</label>
                        <select name="next_section" id="next_section_select" class="form-select form-select-sm" required style="width: 150px;">
                            <option value="">আগে ক্লাস বাছুন</option>
                        </select>
                    </div>

                    <button type="submit" name="migrate_students" class="btn btn-danger btn-sm fw-bold px-3">
                        <i class="fas fa-rocket"></i> Migrate Selected
                    </button>
                </div>
            </div>
        </div>

        <div class="text-end mb-3 no-print">
             <button type="button" onclick="printInNewWindow('printableArea')" class="btn btn-lg btn-dark fw-bold">
                <i class="fas fa-print me-2"></i> অফিসিয়াল প্রিন্ট (PDF View)
            </button>
        </div>

        <?php $global_rank = 1; ?>

        <div class="card shadow mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="m-0">🏆 মেধা তালিকা (Top <?php echo $merit_limit; ?>)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover text-center align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th width="5%"><input type="checkbox" onclick="toggleAll(this, 'merit-check')" checked> All</th>
                                <th>New Roll</th>
                                <th>Name</th>
                                <th>ID</th>
                                <th>Prev. Roll</th>
                                <th>Sec</th>
                                <th>GPA</th>
                                <th>Total Mark</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if(empty($merit_list)) {
                                echo "<tr><td colspan='8' class='text-danger p-3'>কোনো ছাত্র পাওয়া যায়নি!</td></tr>";
                            } else {
                                foreach ($merit_list as $m) {
                                    echo "<tr>
                                        <td><input type='checkbox' name='selected_students[]' value='{$m['id']}' class='merit-check' checked></td>
                                        <td><span class='badge bg-warning text-dark rounded-circle p-2 fs-6'>{$global_rank}</span></td>
                                        <td class='text-start ps-3 fw-bold'>{$m['name']}</td>
                                        <td>{$m['id']}</td>
                                        <td>{$m['roll']}</td>
                                        <td>{$m['section']}</td>
                                        <td class='fw-bold text-success'>{$m['gpa']}</td>
                                        <td class='fw-bold'>{$m['total_mark']}</td>
                                    </tr>";
                                    $global_rank++; 
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <h4 class="text-danger fw-bold mt-5 mb-3 border-bottom pb-2 no-print"><i class="fas fa-exclamation-triangle"></i> অকৃতকার্য তালিকা (Fail List)</h4>
        
        <?php 
        for ($i = 1; $i <= 10; $i++): 
            if (isset($fail_list[$i]) && count($fail_list[$i]) > 0):
        ?>
        <div class="card shadow mb-4 border-start border-danger border-5">
            <div class="card-header bg-white">
                <h6 class="m-0 fw-bold text-danger">🔴 যারা <?php echo $i; ?> টি বিষয়ে ফেল করেছে (মোট: <?php echo count($fail_list[$i]); ?> জন)</h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 text-center">
                        <thead class="table-danger">
                            <tr>
                                <th width="5%"><input type="checkbox" onclick="toggleAll(this, 'fail-group-<?php echo $i; ?>')"> All</th>
                                <th>New Roll</th>
                                <th>ID</th>
                                <th class="text-start ps-3">Name</th>
                                <th>Roll</th>
                                <th>Section</th>
                                <th class="text-danger fw-bold">Failed Subjects</th>
                                <th>Total Mark</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fail_list[$i] as $f): ?>
                            <tr>
                                <td><input type='checkbox' name='selected_students[]' value='<?php echo $f['id']; ?>' class='fail-group-<?php echo $i; ?>'></td>
                                <td><span class='badge bg-secondary rounded-circle p-2 fs-6'><?php echo $global_rank; ?></span></td>
                                <td><?php echo $f['id']; ?></td>
                                <td class="text-start ps-3 fw-bold"><?php echo $f['name']; ?></td>
                                <td><?php echo $f['roll']; ?></td>
                                <td><?php echo $f['section']; ?></td>
                                <td class="text-danger small fw-bold text-uppercase"><?php echo $f['fail_sub_list']; ?></td>
                                <td class="fw-bold"><?php echo $f['total_mark']; ?></td>
                            </tr>
                            <?php $global_rank++; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; endfor; ?>

    </form>

    <div id="printableArea" style="display:none;">
        <div class="text-center mb-4">
            <h2 class="fw-bold text-uppercase" style="color: #dc3545;">BM Union School And College Merit List ( Class Wise-2026)</h2>
            <h4 class="fw-bold">Bandar, Narayanganj</h4>
            <div class="mt-3 border-top border-bottom py-2">
                <span class="fw-bold me-3">Class: <?php echo $class_name; ?></span> | 
                <span class="fw-bold mx-3">Total Students Found: <?php echo count($combined_print_list); ?></span> |
                <span class="fw-bold ms-3">Exam Year: 2026</span>
            </div>
        </div>

        <table class="table table-bordered text-center align-middle table-striped">
            <thead style="background-color: #dc3545 !important; color: white !important; -webkit-print-color-adjust: exact;">
                <tr>
                    <th>SL (New Roll)</th>
                    <th>ID</th>
                    <th class="text-start">Name</th>
                    <th>Prev. Roll</th>
                    <th>Section</th>
                    <th>GPA</th>
                    <th>Total Mark</th>
                    <th>Status / Failed Sub</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $print_sl = 1;
                foreach($combined_print_list as $row): 
                    $status = ($row['fail_sub_count'] == 0) ? '<span class="badge bg-success">Passed</span>' : '<span class="text-danger small fw-bold">' . $row['fail_sub_list'] . '</span>';
                ?>
                <tr>
                    <td class="fw-bold"><?php echo $print_sl++; ?></td>
                    <td><?php echo $row['id']; ?></td>
                    <td class="text-start fw-bold"><?php echo $row['name']; ?></td>
                    <td><?php echo $row['roll']; ?></td>
                    <td><?php echo $row['section']; ?></td>
                    <td class="fw-bold"><?php echo $row['gpa']; ?></td>
                    <td class="fw-bold"><?php echo $row['total_mark']; ?></td>
                    <td><?php echo $status; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="row mt-5">
             <div class="col-4 text-center"><p style="border-top: 1px solid #000; width: 80%; margin: 0 auto;">Class Teacher Signature</p></div>
             <div class="col-4 text-center"><p style="border-top: 1px solid #000; width: 80%; margin: 0 auto;">Headmaster Signature</p></div>
             <div class="col-4 text-center">Does & Date: <?php echo date('d-M-Y'); ?></div>
        </div>
    </div>
    
    <?php endif; ?>
</div>

<script>
// New Window Print Function
function printInNewWindow(divId) {
    var divToPrint = document.getElementById(divId).innerHTML;
    var newWin = window.open('', 'Print-Window', 'height=800,width=1000');
    newWin.document.open();
    newWin.document.write('<html><head><title>Merit List Print</title>');
    newWin.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
    newWin.document.write('<style>body{ font-family: "Times New Roman", serif; } .table thead th { background-color: #dc3545 !important; color: white !important; -webkit-print-color-adjust: exact; } h2 { color: #dc3545 !important; -webkit-print-color-adjust: exact; }</style>');
    newWin.document.write('</head><body onload="setTimeout(function(){window.print();}, 500)">');
    newWin.document.write(divToPrint);
    newWin.document.write('</body></html>');
    newWin.document.close();
}

// Auto Section Load (AJAX)
$(document).ready(function() {
    $('#next_class_select').change(function() {
        var class_name = $(this).val();
        if(class_name != '') {
            $.ajax({
                url: "get_dropdown_data.php",
                method: "POST",
                data: {action: 'get_sections', class_name: class_name},
                success: function(data) {
                    $('#next_section_select').html(data);
                },
                error: function() {
                    alert('Section load failed');
                }
            });
        } else {
            $('#next_section_select').html('<option value="">আগে ক্লাস বাছুন</option>');
        }
    });
});

function toggleAll(source, className) {
    const checkboxes = document.querySelectorAll('.' + className);
    checkboxes.forEach(cb => cb.checked = source.checked);
}

function toggleExam(val) {
    document.getElementById('exam2_div').style.display = (val === 'combined') ? 'block' : 'none';
}
</script>

<style>
@media print {
    .no-print, header, footer, .sidebar { display: none !important; }
    .card { border: none !important; box-shadow: none !important; }
    #printableArea { display: block !important; } 
}
</style>

<?php include 'footer.php'; ?>