<?php
// ১. সেশন এবং পাথ সেটআপ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__); 
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../common_links.php';

// ২. লগইন ও রোল চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'teacher'])) {
    header("Location: " . ROOT_URL . "login.php");
    exit;
}

$role = $_SESSION['role'];
$page_title = 'শিক্ষার্থী পরিচালনা'; 

// ৩. ডাটাবেজ থেকে ক্লাস এবং সেকশন লোড করা (নতুন অংশ)
// এটি class_section টেবিল থেকে সব ডাটা আনবে যাতে ড্রপডাউন ডাইনামিক হয়
$stmt_sec = $pdo->query("SELECT class_name, section_name FROM class_section ORDER BY (class_name + 0) ASC, section_name ASC");
$all_sections_db = $stmt_sec->fetchAll(PDO::FETCH_ASSOC);

// ডাটা অ্যারেতে সাজানো (Class => [Section1, Section2])
$sections_map = [];
foreach ($all_sections_db as $row) {
    $sections_map[$row['class_name']][] = $row['section_name'];
}

// ৪. সার্চ প্যারামিটার হ্যান্ডলিং
$search_class   = $_GET['class']   ?? '';
$search_section = $_GET['section'] ?? '';
$search_roll    = $_GET['roll']    ?? '';

// ---------------- SQL কোড ----------------
$sql = "SELECT * FROM students WHERE 1=1";
$params = [];

if ($search_class) {
    $sql .= " AND class = :class";
    $params['class'] = $search_class;
}
if ($search_section) {
    $sql .= " AND section = :section";
    $params['section'] = $search_section;
}
if ($search_roll) {
    $sql .= " AND roll_number = :roll";
    $params['roll'] = $search_roll;
}

$sql .= " ORDER BY class, section, roll_number";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ৫. হেডার সিলেকশন
if ($role === 'admin') {
    require_once $rootPath . '/admin/header_admin.php'; 
} else {
    require_once $rootPath . '/header.php'; 
}
?>

<div class="main-content container my-4">

    <?php
    if (isset($_SESSION['success'])) {
        echo '<div class="alert alert-success mb-3">'.htmlspecialchars($_SESSION['success']).'</div>';
        unset($_SESSION['success']);
    }
    if (isset($_SESSION['error'])) {
        echo '<div class="alert alert-danger mb-3">'.htmlspecialchars($_SESSION['error']).'</div>';
        unset($_SESSION['error']);
    }
    ?>

    <h3 class="mb-3">📋 শিক্ষার্থী পরিচালনা</h3>

    <form method="get" class="mb-4 shadow-sm p-3 bg-white rounded border">
        <div class="row g-2">
            <div class="col-md-3">
                <select name="class" id="classSelect" class="form-select" onchange="updateSections()">
                    <option value="">ক্লাস বেছে নিন</option>
                    <?php 
                    // ডাটাবেস থেকে পাওয়া ক্লাসগুলো লুপ করা হচ্ছে
                    foreach ($sections_map as $cls => $secs) {
                        $selected = ($search_class == $cls) ? 'selected' : '';
                        echo "<option value='$cls' $selected>Class $cls</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="section" id="sectionSelect" class="form-select">
                    <option value="">আগে ক্লাস বেছে নিন</option>
                </select>
            </div>
            <div class="col-md-3">
                <input type="text" name="roll" class="form-control" placeholder="Roll দিয়ে search" value="<?= htmlspecialchars($search_roll) ?>">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100">🔍 Search</button>
            </div>
        </div>
    </form>

    <div class="mb-3 text-end">
        <a href="<?= ROOT_URL ?>" class="btn btn-success">
            ➕ একাধিক শিক্ষার্থী যোগ করুন
        </a>
    </div>

    <div class="table-responsive shadow-sm bg-white rounded">
        <table class="table table-hover table-bordered align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th>ID</th><th>নাম</th><th>ক্লাস</th><th>সেকশন</th><th>রোল</th><th>মোবাইল</th><th>অ্যাকশন</th>
                </tr>
            </thead>
            <tbody>
            <?php if($students): foreach($students as $st): ?>
                <tr>
                    <td><?= $st['id'] ?></td>
                    <td><strong><?= htmlspecialchars($st['name']) ?></strong></td>
                    <td><span class="badge bg-info text-dark"><?= htmlspecialchars($st['class']) ?></span></td>
                    <td><?= htmlspecialchars($st['section']) ?></td>
                    <td><?= htmlspecialchars($st['roll_number']) ?></td>
                    <td><?= htmlspecialchars($st['parent_phone']) ?></td>
                    <td>
                        <a href="../admin/edit_student.php?id=<?= $st['id'] ?>" class="btn btn-sm btn-warning">✏️ Edit</a>
                        
                        <?php if ($role === 'admin'): ?>
                            <a href="<?= ROOT_URL ?>admin/delete_student.php?id=<?= $st['id'] ?>" onclick="return confirm('নিশ্চিত ডিলিট করতে চান?')" class="btn btn-sm btn-danger">🗑️ Delete</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="7" class="text-center py-4 text-muted">কোনও রেকর্ড পাওয়া যায়নি।</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// PHP থেকে ডাটাবেসের ডাটা সরাসরি জাভাস্ক্রিপ্ট ভেরিয়েবলে পাস করা হলো
const sectionsByClass = <?= json_encode($sections_map) ?>;

function updateSections() {
    const classVal = document.getElementById('classSelect').value;
    const sectionSelect = document.getElementById('sectionSelect');
    const currentSection = "<?= $search_section ?>";

    sectionSelect.innerHTML = '<option value="">সেকশন বেছে নিন</option>';

    if (classVal && sectionsByClass[classVal]) {
        sectionsByClass[classVal].forEach(sec => {
            const option = document.createElement('option');
            option.value = sec;
            option.textContent = sec;
            if(sec === currentSection) option.selected = true;
            sectionSelect.appendChild(option);
        });
    }
}
// পেজ লোড হওয়ার সাথে সাথে সেকশন আপডেট হবে (যাতে সার্চের পর সেকশন সিলেক্টেড থাকে)
window.onload = updateSections;
</script>

<?php
// ৬. ফুটার সিলেকশন
if ($role === 'admin') {
    require_once $rootPath . '/admin/footer_admin.php';
} else {
    require_once $rootPath . '/footer.php';
}
?>