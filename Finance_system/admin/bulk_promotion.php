<?php
session_start();

// কনফিগ ফাইল ইনক্লুড (পাথ চেক করুন)
require '../config_fees.php';

// ========================================================
// 🔴 অটোমেটিক ডাটাবেস নাম ডিটেকশন (Localhost Fix)
// ========================================================
$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');

// লোকালহোস্টের জন্য ডাটাবেস নাম (আপনার phpMyAdmin এর নামের সাথে মিল থাকতে হবে)
if ($is_localhost) {
    $db_fin = 'school_finance';
    $db_att = 'attendance';      // নিশ্চিত করুন এই নামের DB আছে
    $db_adm = 'admission_bm';    // নিশ্চিত করুন এই নামের DB আছে
} else {
    // লাইভ সার্ভারের নাম
    $db_fin = 'mytkxyz1_school_finance';
    $db_att = 'mytkxyz1_attendance';
    $db_adm = 'mytkxyz1_admission_bm';
}
// ========================================================

$message = "";

// --- ১. প্রমোশন এবং রোল সেটআপ লজিক ---
if (isset($_POST['promote_students'])) {
    $selected_students = $_POST['student_ids'] ?? [];
    $target_class = $_POST['target_class'];
    $target_section = $_POST['target_section'];
    $target_year = "2026"; 

    if (!empty($selected_students)) {
        try {
            $pdo_finance->beginTransaction();
            foreach ($selected_students as $sid) {
                $new_roll = $_POST['roll_' . $sid] ?? 0;
                
                // ১. Attendance টেবিলে আপডেট (অন্য ডাটাবেস)
                // লোকালহোস্টে root ইউজার সব ডাটাবেস এক্সেস করতে পারে
                $update_student = $pdo_finance->prepare("UPDATE $db_att.students SET class = ?, section = ?, roll_number = ? WHERE id = ?");
                $update_student->execute([$target_class, $target_section, $new_roll, $sid]);

                // ২. Finance টেবিলে আপডেট (বর্তমান ডাটাবেস)
                // এখানে ডাটা সোর্স হিসাবে অন্য ডাটাবেস (attendance) ব্যবহার করা হচ্ছে
                $upsert_finance = $pdo_finance->prepare("
                    INSERT INTO $db_fin.fees_management (student_id, student_name, class, academic_year) 
                    SELECT id, name, ?, ? FROM $db_att.students WHERE id = ?
                    ON DUPLICATE KEY UPDATE class = VALUES(class), academic_year = VALUES(academic_year)
                ");
                $upsert_finance->execute([$target_class, $target_year, $sid]);
            }
            $pdo_finance->commit();
            $message = "success|সফলভাবে $target_section সেকশনে মাইগ্রেট করা হয়েছে।";
        } catch (Exception $e) { 
            $pdo_finance->rollBack(); 
            $message = "danger|ত্রুটি: " . $e->getMessage(); 
        }
    } else {
        $message = "warning|কোনো শিক্ষার্থী সিলেক্ট করা হয়নি।";
    }
}

require '../header01.php';
$class_list = ['6','7','8','9','10','SSC']; 
?>

<div class="container-fluid py-4">
    <div class="card shadow border-0 rounded-4">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">স্টুডেন্ট মাইগ্রেশন ও সেকশন সেটআপ</h5>
        </div>
        
        <div class="card-body">
            <?php if($message): $msg = explode('|', $message); ?>
                <div class="alert alert-<?php echo $msg[0]; ?> text-center shadow-sm alert-dismissible fade show">
                    <?php echo $msg[1]; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="GET" class="bg-light p-4 rounded border mb-4">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="small fw-bold text-primary">বর্তমান ক্লাস (Current Class):</label>
                        <select name="current_class" class="form-select border-primary shadow-none" required>
                            <option value="">ক্লাস বেছে নিন</option>
                            <?php foreach($class_list as $c) echo "<option value='$c' ".(@$_GET['current_class']==$c?'selected':'').">Class $c</option>"; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-7">
                        <label class="small fw-bold text-primary">লিস্ট পেস্ট করুন (App No / Mobile / ID):</label>
                        <textarea name="bulk_ids" class="form-control border-primary shadow-none" rows="2" placeholder="উদাহরণ: ADM202601 অথবা 01712345678 অথবা 3318..."><?php echo htmlspecialchars($_GET['bulk_ids'] ?? ''); ?></textarea>
                        <small class="text-muted fw-bold">
                            * নতুন ভর্তির জন্য: <span class="text-success">Application No</span><br>
                            * পুরাতন স্টুডেন্ট (6-7, 7-8) এর জন্য: <span class="text-danger">Mobile Number</span> বা <span class="text-danger">Student ID</span>
                        </small>
                    </div>

                    <div class="col-md-2 d-flex align-items-center">
                        <button type="submit" class="btn btn-primary w-100 fw-bold shadow-sm h-75 mt-3">
                            <i class="fas fa-search"></i> স্টুডেন্ট আনুন
                        </button>
                    </div>
                </div>
            </form>

            <?php 
            $curr_cls = $_GET['current_class'] ?? '';
            $bulk_ids = $_GET['bulk_ids'] ?? '';
            
            if(!empty($curr_cls) && !empty($bulk_ids)): 
                
                $raw_list = preg_split('/[\s,]+/', trim($bulk_ids));
                $clean_list = array_filter($raw_list);

                if(count($clean_list) > 0) {
                    $placeholders = str_repeat('?,', count($clean_list) - 1) . '?';
                    
                    $is_admission = false;
                    foreach($clean_list as $item) {
                        if(stripos($item, 'ADM') !== false) { $is_admission = true; break; }
                    }

                    if($is_admission) {
                        // Admission DB ব্যবহার হচ্ছে
                        $sql = "
                            SELECT s.id, s.name, s.class, s.section, s.roll_number, s.parent_phone, l.application_no
                            FROM $db_att.students s
                            JOIN $db_adm.lottery_results l ON s.parent_phone = l.guardian_mobile
                            WHERE s.class = ? 
                            AND l.application_no IN ($placeholders)
                            ORDER BY FIELD(l.application_no, $placeholders)
                        ";
                        $params = array_merge([$curr_cls], $clean_list, $clean_list);
                    } else {
                        // Attendance DB ব্যবহার হচ্ছে
                        $sql = "
                            SELECT s.id, s.name, s.class, s.section, s.roll_number, s.parent_phone, '' as application_no
                            FROM $db_att.students s
                            WHERE s.class = ? 
                            AND (s.id IN ($placeholders) OR s.parent_phone IN ($placeholders))
                            ORDER BY s.id ASC
                        ";
                        $params = array_merge([$curr_cls], $clean_list, $clean_list);
                    }
                    
                    try {
                        $stmt = $pdo_finance->prepare($sql);
                        $stmt->execute($params);
                        $stus = $stmt->fetchAll();
                        $count = count($stus);
                    } catch(PDOException $e) {
                        echo '<div class="alert alert-danger">ডাটাবেস এরর: '.$e->getMessage().'</div>';
                        $stus = []; $count = 0;
                    }
                } else { $stus = []; $count = 0; }
            ?>
            
            <?php if($count > 0): ?>
                <form method="POST">
                    <div class="row g-2 bg-success bg-opacity-10 p-3 rounded mb-3 border border-success shadow-sm align-items-end">
                        <div class="col-12 mb-2">
                            <h6 class="text-success fw-bold"><i class="fas fa-check-circle"></i> খুঁজে পাওয়া গেছে: <?php echo $count; ?> জন শিক্ষার্থী</h6>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="small fw-bold text-success">টার্গেট ক্লাস (Next Class):</label>
                            <select name="target_class" id="target_class" class="form-select border-success fw-bold" required>
                                <?php foreach($class_list as $c) echo "<option value='$c' ".($c == $curr_cls ? 'selected' : '').">Class $c</option>"; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="small fw-bold text-success">টার্গেট সেকশন:</label>
                            <select name="target_section" id="target_section" class="form-select border-success fw-bold" required>
                                <option value="">সেকশন বেছে নিন</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="small fw-bold text-dark">শুরুর রোল:</label>
                            <input type="number" id="start_roll_num" class="form-control border-dark text-center" value="1" min="1">
                        </div>
                        <div class="col-md-2">
                            <button type="button" onclick="autoFillRolls()" class="btn btn-dark w-100 btn-sm" style="height: 38px;">
                                <i class="fas fa-magic"></i> অটো রোল
                            </button>
                        </div>

                        <div class="col-md-2">
                            <button type="submit" name="promote_students" class="btn btn-success w-100 fw-bold" onclick="return confirm('নিশ্চিত? সিলেক্ট করা শিক্ষার্থীদের ক্লাস ও সেকশন আপডেট হবে।')">
                                <i class="fas fa-save"></i> সেভ করুন
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-bordered table-hover align-middle table-sm">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th width="40" class="text-center">
                                        <input type="checkbox" class="form-check-input" id="selectAll" onclick="toggleCheckboxes(this)" checked>
                                    </th>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Info</th>
                                    <th>Mobile</th>
                                    <th width="150" class="bg-warning text-dark">New Roll</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($stus as $s): ?>
                                <tr>
                                    <td class="text-center">
                                        <input type="checkbox" name="student_ids[]" value="<?php echo $s['id']; ?>" class="form-check-input s-check" checked>
                                    </td>
                                    <td class="fw-bold text-primary"><?php echo $s['id']; ?></td>
                                    <td><?php echo $s['name']; ?></td>
                                    <td>
                                        <span class="badge bg-secondary">Class <?php echo $s['class']; ?></span>
                                        <span class="badge bg-info text-dark"><?php echo $s['section']; ?></span>
                                    </td>
                                    <td><?php echo $s['parent_phone']; ?></td>
                                    <td>
                                        <input type="number" name="roll_<?php echo $s['id']; ?>" class="form-control form-control-sm text-center fw-bold roll-input" placeholder="Roll">
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </form>
            <?php else: ?>
                <div class="alert alert-warning text-center">
                    <i class="fas fa-exclamation-triangle"></i> কোনো শিক্ষার্থী পাওয়া যায়নি। <br>
                    * নতুন ভর্তির ক্ষেত্রে <b>Application No</b> চেক করুন।<br>
                    * পুরাতন স্টুডেন্টদের ক্ষেত্রে <b>Student ID</b> বা <b>Mobile Number</b> সঠিক কিনা দেখুন।
                </div>
            <?php endif; ?>
            
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// সেকশন লোডার (AJAX) - পাথ ঠিক করা হয়েছে
const targetClassEl = document.getElementById('target_class');
if(targetClassEl){
    fetchSections(targetClassEl.value, 'target_section');
    targetClassEl.addEventListener('change', function() {
        fetchSections(this.value, 'target_section');
    });
}

function fetchSections(className, targetId) {
    const select = document.getElementById(targetId);
    if(!className) { select.innerHTML = '<option value="">ক্লাস সিলেক্ট করুন</option>'; return; }
    
    // ../admin/get_sections_ajax.php (যেহেতু এই ফাইলটি admin ফোল্ডারে আছে)
    fetch('../admin/get_sections_ajax.php?class=' + className)
    .then(r => r.json())
    .then(data => {
        select.innerHTML = '<option value="">সেকশন বেছে নিন</option>';
        if(data.length > 0) {
            data.forEach(sec => select.innerHTML += `<option value="${sec}">${sec}</option>`);
        } else {
            select.innerHTML = '<option value="">A (Default)</option><option value="B">B</option>';
        }
    })
    .catch(e => {
        console.error('Section Load Error:', e);
        // এরর হলে ডিফল্ট অপশন
        select.innerHTML = '<option value="A">A</option><option value="B">B</option>';
    });
}

function toggleCheckboxes(source) {
    document.querySelectorAll('.s-check').forEach(c => c.checked = source.checked);
}

function autoFillRolls() {
    let startRoll = parseInt(document.getElementById('start_roll_num').value) || 1;
    let checkboxes = document.querySelectorAll('.s-check');
    let filledCount = 0;
    checkboxes.forEach((box) => {
        if (box.checked) {
            let row = box.closest('tr');
            let rollInput = row.querySelector('.roll-input');
            if (rollInput) { rollInput.value = startRoll; startRoll++; filledCount++; }
        }
    });
    if(filledCount === 0) alert('দয়া করে চেকবক্সে টিক দিন!');
}
</script>

<?php require '../footer_admin.php'; ?>