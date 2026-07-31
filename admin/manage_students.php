<?php
session_start(); 
require '../config.php';

// লগইন চেক
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$page_title = 'শিক্ষার্থী পরিচালনা'; 
$role = $_SESSION['role'] ?? '';

if (!isset($pdo)) {
    try {
        // আপনার লোকালহোস্টের পোর্ট ৩৩০৭ এবং ডাটাবেজ নাম attendance ব্যবহার করা হয়েছে
        $pdo = new PDO("mysql:host=localhost;port=3307;dbname=attendance;charset=utf8mb4", "root", "");
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) { die("DB Error"); }
}

// ১. ডাইনামিক ক্লাস এবং সেকশন লিস্ট আনা
$stmt_sec = $pdo->query("SELECT class_name, section_name FROM class_section ORDER BY (class_name + 0) ASC, section_name ASC");
$all_sections_db = $stmt_sec->fetchAll(PDO::FETCH_ASSOC);

$sections_map = [];
foreach ($all_sections_db as $row) {
    $sections_map[$row['class_name']][] = $row['section_name'];
}

// 🔍 Search Parameters
$search_class   = $_GET['class']   ?? '';
$search_section = $_GET['section'] ?? '';
$search_roll    = $_GET['roll']    ?? '';

$current_query = "class=" . urlencode($search_class) . "&section=" . urlencode($search_section) . "&roll=" . urlencode($search_roll);

// 🔍 Single Delete Logic
if (isset($_GET['delete_id']) && $role === 'admin') {
    $id = $_GET['delete_id'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM attendance WHERE student_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM students WHERE id = ?")->execute([$id]);
        $pdo->commit();
        $_SESSION['success'] = "সফলভাবে ডিলিট করা হয়েছে।";
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Error: " . $e->getMessage();
    }
    header("Location: manage_students.php?$current_query");
    exit;
}

// 🔍 Bulk Delete Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete']) && $role === 'admin') {
    if (!empty($_POST['student_ids'])) {
        $ids = $_POST['student_ids'];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM attendance WHERE student_id IN ($placeholders)")->execute($ids);
            $pdo->prepare("DELETE FROM students WHERE id IN ($placeholders)")->execute($ids);
            $pdo->commit();
            $_SESSION['success'] = count($ids) . " জন ডিলিট করা হয়েছে।";
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }
    }
    header("Location: manage_students.php?$current_query");
    exit;
}

// 🔍 Fetch Students
$sql = "SELECT * FROM students WHERE 1=1";
$params = [];
if ($search_class) { $sql .= " AND class = :class"; $params['class'] = $search_class; }
if ($search_section) { $sql .= " AND section = :section"; $params['section'] = $search_section; }
if ($search_roll) { $sql .= " AND roll_number = :roll"; $params['roll'] = $search_roll; }
$sql .= " ORDER BY class, section, roll_number";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

require ($role === 'admin') ? 'header_admin.php' : '../header.php';
?>

<div class="main-content container my-4">
    <div id="alert-container">
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success shadow-sm auto-close-alert">
                <i class="fas fa-check-circle me-2"></i><?= $_SESSION['success']; unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger shadow-sm auto-close-alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?= $_SESSION['error']; unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>
    </div>

    <form method="get" class="mb-4 shadow-sm p-3 bg-white rounded border no-print">
        <div class="row g-2">
            <div class="col-md-3">
                <select name="class" id="classSelect" class="form-select" onchange="updateSections()">
                    <option value="">ক্লাস বেছে নিন</option>
                    <?php foreach ($sections_map as $cls => $secs): ?>
                        <option value='<?= $cls ?>' <?= ($search_class == $cls) ? 'selected' : '' ?>>Class <?= $cls ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="section" id="sectionSelect" class="form-select">
                    <option value="">সেকশন বেছে নিন</option>
                </select>
            </div>
            <div class="col-md-3">
                <input type="text" name="roll" class="form-control" placeholder="Roll" value="<?= htmlspecialchars($search_roll) ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary w-100">🔍 Search</button>
            </div>
        </div>
    </form>

    <div class="table-responsive bg-white p-3 rounded shadow-sm">
        <form method="POST">
            <table class="table table-bordered text-center align-middle">
                <thead class="table-dark">
                    <tr>
                        <th class="no-print">Select</th>
                        <th>নাম</th>
                        <th>ক্লাস</th>
                        <th>সেকশন</th>
                        <th>রোল</th>
                        <th class="no-print">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($students): foreach($students as $st): ?>
                    <tr>
                        <td class="no-print"><input type="checkbox" name="student_ids[]" value="<?= $st['id'] ?>"></td>
                        <td class="text-start"><?= htmlspecialchars($st['name']) ?></td>
                        <td><?= htmlspecialchars($st['class']) ?></td>
                        <td><?= htmlspecialchars($st['section']) ?></td>
                        <td><?= htmlspecialchars($st['roll_number']) ?></td>
                        <td class="no-print text-nowrap">
                            <a href="edit_student.php?id=<?= $st['id'] ?>&return_url=<?= urlencode($current_query) ?>" class="btn btn-warning btn-sm">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <?php if ($role === 'admin'): ?>
                            <a href="manage_students.php?delete_id=<?= $st['id'] ?>&<?= $current_query ?>" class="btn btn-danger btn-sm" onclick="return confirm('নিশ্চিত?')">
                                <i class="fas fa-trash"></i> Delete
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="6">কোনো তথ্য নেই।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <?php if ($students && $role === 'admin'): ?>
                <button type="submit" name="bulk_delete" class="btn btn-danger mt-3" onclick="return confirm('নির্বাচিত সব শিক্ষার্থী ডিলিট করবেন?')">
                    <i class="fas fa-trash-alt me-1"></i> নির্বাচিতগুলো ডিলিট করুন
                </button>
            <?php endif; ?>
        </form>
    </div>
</div>

<script>
// ১. মেসেজ অটো হাইড করার লজিক (৩ সেকেন্ড)
document.addEventListener("DOMContentLoaded", function() {
    const alerts = document.querySelectorAll('.auto-close-alert');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            alert.style.transition = "all 0.6s ease";
            alert.style.opacity = "0";
            alert.style.transform = "translateY(-20px)"; // উপরে উঠে মিলিয়ে যাবে
            setTimeout(function() {
                alert.remove();
            }, 600);
        }, 3000); // ৩০০০ মিলিসেকেন্ড = ৩ সেকেন্ড
    });
});

// ২. সেকশন আপডেট লজিক
const sectionsByClass = <?= json_encode($sections_map) ?>;
const searchSection = "<?= $search_section ?>";

function updateSections() {
    const classVal = document.getElementById('classSelect').value;
    const sectionSelect = document.getElementById('sectionSelect');
    sectionSelect.innerHTML = '<option value="">সেকশন বেছে নিন</option>';
    if (classVal && sectionsByClass[classVal]) {
        sectionsByClass[classVal].forEach(sec => {
            const option = document.createElement('option');
            option.value = sec; option.textContent = sec;
            if(sec === searchSection) option.selected = true;
            sectionSelect.appendChild(option);
        });
    }
}
window.onload = updateSections;
</script>

<?php require ($role === 'admin') ? 'footer_admin.php' : '../footer.php'; ?>