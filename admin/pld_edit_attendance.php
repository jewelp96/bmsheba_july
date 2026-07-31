<?php
// ===============================
// Admin Only – Edit Attendance (Updated with Auto Section)
// URL: admin/edit_attendance.php
// ===============================
if (session_status() === PHP_SESSION_NONE) session_start();

require_once '../config.php';

// ✅ Only ADMIN can access
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = "Edit Attendance (Admin)";
require_once 'header_admin.php';

// ---------- Inputs ----------
$class   = $_GET['class'] ?? '';
$section = $_GET['section'] ?? '';
$date    = $_GET['date'] ?? date('Y-m-d');
$session = $_GET['session'] ?? 'morning';

if (!in_array($session, ['morning','afternoon'])) $session = 'morning';

$message = '';
$error   = '';

// ডাটাবেজ থেকে ইউনিক ক্লাসের লিস্ট আনা ড্রপডাউনের জন্য
$classes_query = $pdo->query("SELECT DISTINCT class_name FROM class_section ORDER BY class_name ASC");
$class_list = $classes_query->fetchAll(PDO::FETCH_ASSOC);

// ---------- Save (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_edit'])) {
    $class   = $_POST['class'] ?? '';
    $section = $_POST['section'] ?? '';
    $date    = $_POST['date'] ?? '';
    $session = $_POST['session'] ?? 'morning';
    $statuses = $_POST['status'] ?? []; 
    $admin_id = (int)$_SESSION['user_id'];

    if (!$class || !$section || !$date) {
        $error = "Class/Section/Date missing!";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt_delete = $pdo->prepare("DELETE FROM attendance WHERE student_id = ? AND attendance_date = ? AND attendance_session = ?");
            $stmt_insert = $pdo->prepare("INSERT INTO attendance (student_id, attendance_date, attendance_session, status, teacher_id, class, fine_amount, fine_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            // Fine rates calculation (আপনার আগের লজিক ঠিক আছে)
            $morning_fine_rate = 0; $afternoon_fine_rate = 0;
            $fine_rules = $pdo->query("SELECT * FROM fine_setting")->fetchAll(PDO::FETCH_ASSOC);
            $matched_rule = null;
            foreach ($fine_rules as $rule) { if (strcasecmp(trim($rule['class_group']), trim($section)) == 0) { $matched_rule = $rule; break; } }
            if (!$matched_rule) {
                foreach ($fine_rules as $rule) {
                    $rule_name = trim($rule['class_group']);
                    if (strpos($rule_name, '-') !== false) {
                        $range = explode('-', $rule_name);
                        if (count($range) == 2 && (int)$class >= (int)$range[0] && (int)$class <= (int)$range[1]) { $matched_rule = $rule; break; }
                    } elseif (is_numeric($rule_name) && (int)$rule_name == (int)$class) { $matched_rule = $rule; break; }
                }
            }
            if ($matched_rule) {
                $morning_fine_rate = (float)$matched_rule['morning_fine'];
                $afternoon_fine_rate = (float)($matched_rule['afternoon_fine'] ?? 0);
            }

            $stmt_check_morning = $pdo->prepare("SELECT status FROM attendance WHERE student_id=? AND attendance_date=? AND attendance_session='morning' LIMIT 1");
            $st = $pdo->prepare("SELECT id, roll_number, name FROM students WHERE class=? AND section=? ORDER BY roll_number ASC");
            $st->execute([$class, $section]);
            $students_to_save = $st->fetchAll(PDO::FETCH_ASSOC);

            foreach ($students_to_save as $stu) {
                $sid = (int)$stu['id'];
                $status = $statuses[$sid] ?? 'present';
                $fine_amount = 0;
                if ($status === 'absent') {
                    if ($session === 'morning') { $fine_amount = $morning_fine_rate; } 
                    else {
                        $stmt_check_morning->execute([$sid, $date]);
                        if (strtolower($stmt_check_morning->fetchColumn() ?: '') === 'present') { $fine_amount = $afternoon_fine_rate; }
                    }
                }
                $fine_status = ($fine_amount > 0) ? 'unpaid' : 'none';
                $stmt_delete->execute([$sid, $date, $session]);
                $stmt_insert->execute([$sid, $date, $session, $status, $admin_id, $class, $fine_amount, $fine_status]);
            }

            $pdo->commit();
            $message = "✅ Attendance Updated & Fine Fixed Successfully!";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "❌ Error: " . $e->getMessage();
        }
    }
}

// ---------- Load students ----------
$students = [];
if ($class && $section) {
    $st = $pdo->prepare("SELECT id, roll_number, name FROM students WHERE class=? AND section=? ORDER BY roll_number ASC");
    $st->execute([$class, $section]);
    $students = $st->fetchAll(PDO::FETCH_ASSOC);
}

$attendance_map = [];
if ($students) {
    $ids = array_map(fn($x)=> (int)$x['id'], $students);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stA = $pdo->prepare("SELECT student_id, status FROM attendance WHERE attendance_date=? AND attendance_session=? AND student_id IN ($in)");
    $stA->execute(array_merge([$date, $session], $ids));
    foreach ($stA->fetchAll(PDO::FETCH_ASSOC) as $r) { $attendance_map[(int)$r['student_id']] = strtolower($r['status']); }
}
?>

<div class="container my-4">
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-dark text-white">
            <h5 class="m-0">Edit Attendance & Fix Fine (Admin)</h5>
        </div>
        <div class="card-body">
            <?php if($message): ?> <div class="alert alert-success"><?= $message ?></div> <?php endif; ?>
            <?php if($error): ?> <div class="alert alert-danger"><?= $error ?></div> <?php endif; ?>

            <form method="get" class="row g-2 mb-3">
                <div class="col-md-2">
                    <label class="small fw-bold">Class</label>
                    <select name="class" id="class_select" class="form-select" required>
                        <option value="">Select Class</option>
                        <?php foreach($class_list as $c): ?>
                            <option value="<?= $c['class_name'] ?>" <?= ($class == $c['class_name']?'selected':'') ?>>
                                Class <?= $c['class_name'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="small fw-bold">Section</label>
                    <select name="section" id="section_select" class="form-select" required>
                        <option value="">Select Section</option>
                        <?php if($section): ?>
                            <option value="<?= $section ?>" selected><?php echo $section; ?></option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="small fw-bold">Date</label>
                    <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($date) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold">Session</label>
                    <select name="session" class="form-select">
                        <option value="morning" <?= ($session==='morning'?'selected':'') ?>>Morning</option>
                        <option value="afternoon" <?= ($session==='afternoon'?'selected':'') ?>>Afternoon</option>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <label>&nbsp;</label>
                    <button class="btn btn-primary fw-bold">Load</button>
                </div>
            </form>

            <?php if($students): ?>
                <form method="post" onsubmit="return confirm('Confirm Update?');">
                    <input type="hidden" name="class" value="<?= $class ?>">
                    <input type="hidden" name="section" value="<?= $section ?>">
                    <input type="hidden" name="date" value="<?= $date ?>">
                    <input type="hidden" name="session" value="<?= $session ?>">

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead class="table-secondary text-center">
                                <tr><th>Roll</th><th class="text-start">Name</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach($students as $stu): 
                                    $sid = (int)$stu['id'];
                                    $cur = $attendance_map[$sid] ?? 'present'; 
                                ?>
                                    <tr>
                                        <td class="text-center fw-bold"><?= $stu['roll_number'] ?></td>
                                        <td><?= $stu['name'] ?></td>
                                        <td class="text-center">
                                            <select name="status[<?= $sid ?>]" class="form-select form-select-sm" style="max-width:160px;margin:0 auto;">
                                                <option value="present" <?= ($cur==='present'?'selected':'') ?>>Present</option>
                                                <option value="absent" <?= ($cur==='absent'?'selected':'') ?>>Absent</option>
                                            </select>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3">
                        <button type="submit" name="save_edit" class="btn btn-success btn-lg px-5 fw-bold">✅ Save & Fix Fine</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="alert alert-info mb-0">Please load Class/Section first.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    $('#class_select').on('change', function() {
        var className = $(this).val();
        var sectionSelect = $('#section_select');
        
        // আগে সেকশন ড্রপডাউন খালি করুন
        sectionSelect.html('<option value="">Loading...</option>');
        
        if (className) {
            $.ajax({
                url: 'get_sections_ajax.php',
                type: 'GET',
                data: { class: className }, // এখানে JSON ডাটা আসবে
                dataType: 'json',
                success: function(sections) {
                    var options = '<option value="">Select Section</option>';
                    if(sections.length > 0) {
                        $.each(sections, function(index, sec) {
                            options += '<option value="' + sec + '">' + sec + '</option>';
                        });
                    } else {
                        options = '<option value="">No Section Found</option>';
                    }
                    sectionSelect.html(options);
                },
                error: function() {
                    sectionSelect.html('<option value="">Error loading sections</option>');
                }
            });
        } else {
            sectionSelect.html('<option value="">Select Section</option>');
        }
    });
});
</script>

<?php require_once 'footer_admin.php'; ?>