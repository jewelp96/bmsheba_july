<?php
// ১. সেশন এবং পাথ সেটআপ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__);
require_once $rootPath . '/config.php';
require_once $rootPath . '/common_links.php';

// ৩. লগইন ও রোল চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'teacher'])) {
    header("Location: " . ROOT_URL . "login.php");
    exit;
}

$role = $_SESSION['role'];
$page_title = 'একসাথে অনেক শিক্ষার্থী যোগ করুন';

// --- ডাটাবেস থেকে ক্লাস এবং সেকশন লোড করা ---
$class_sections_map = [];
try {
    $stmt_sec = $pdo->query("SELECT class_name, section_name FROM class_section ORDER BY (class_name + 0) ASC, section_name ASC");
    $all_data = $stmt_sec->fetchAll(PDO::FETCH_ASSOC);

    foreach ($all_data as $row) {
        $class_sections_map[$row['class_name']][] = $row['section_name'];
    }
} catch (PDOException $e) {
    die("DB Error: " . $e->getMessage());
}

// -------------------- ৪. ফরম হ্যান্ডেল (POST) --------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $names         = $_POST['name'];
    $roll_numbers  = $_POST['roll_number'];
    $classes       = $_POST['class'];
    $sections      = $_POST['section'];
    $parentPhones  = $_POST['parent_phone'];

    try {
        $pdo->beginTransaction(); 

        for ($i = 0; $i < count($names); $i++) {
            $name   = trim($names[$i]);
            $roll   = trim($roll_numbers[$i]);
            $class  = trim($classes[$i]);
            $sec    = trim($sections[$i]);
            $phone  = trim($parentPhones[$i]);

            if ($name && $class) {
                // --- ফোন নম্বর লজিক পরিবর্তন (88 বাদ দিয়ে 0 রাখা) ---
                // নম্বর থেকে স্পেস বা অন্য চিহ্ন মুছে ফেলা
                $phone = str_replace([' ', '-', '+'], '', $phone);

                // যদি নম্বরটি '880' দিয়ে শুরু হয় তবে '88' বাদ দিয়ে '0' রাখা
                if (substr($phone, 0, 3) === '880') {
                    $phone = substr($phone, 2);
                }
                // যদি নম্বরটি '88' দিয়ে শুরু হয় কিন্তু ০ নেই (যেমন 8817...) তবে শুরুতে ০ যোগ করা
                elseif (substr($phone, 0, 2) === '88') {
                    $phone = '0' . substr($phone, 2);
                }
                // যদি ইউজার ০ ছাড়াই ১০ ডিজিট দেয় (যেমন 1712...) তবে শুরুতে ০ যোগ করা
                elseif (strlen($phone) === 10 && substr($phone, 0, 1) !== '0') {
                    $phone = '0' . $phone;
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO students (name, roll_number, class, section, parent_phone)
                     VALUES (?,?,?,?,?)"
                );
                $stmt->execute([$name, $roll, $class, $sec, $phone]);
            }
        }
        
        $pdo->commit(); 
        $_SESSION['success'] = "✅ শিক্ষার্থীরা সফলভাবে যোগ হয়েছে";
        
        $redirect_url = ($role === 'admin') ? '../admin/manage_students.php' : 'manage_students.php';
        header('Location: ' . $redirect_url);
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "❌ এরর: " . $e->getMessage();
    }
}

// ৫. হেডার সিলেকশন
if ($role === 'admin') {
    require_once $rootPath . '/admin/header_admin.php';
} else {
    require_once $rootPath . '/header.php';
}
?>

<div class="container mt-4 main-content">
    <h2 class="mb-4 text-center">➕ একসাথে অনেক শিক্ষার্থী যোগ করুন</h2>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success mb-3"><?= $_SESSION['success']; unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger mb-3"><?= $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <form method="post" action="">
        <div id="students-container">
            <div class="row mb-3 shadow-sm p-2 bg-light rounded student-row">
                <div class="col-md-3">
                    <input type="text" name="name[]" class="form-control" placeholder="নাম" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="roll_number[]" class="form-control" placeholder="রোল" required>
                </div>
                <div class="col-md-2">
                    <select name="class[]" class="form-select class-select" required onchange="updateSectionOptions(this)">
                        <option value="">ক্লাস</option>
                        <?php foreach ($class_sections_map as $cls => $secs): ?>
                            <option value="<?= $cls ?>"><?= $cls ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="section[]" class="form-select section-select" required>
                        <option value="">আগে ক্লাস দিন</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="text" name="parent_phone[]" class="form-control" placeholder="ফোন (যেমন: 017...)" required pattern="[0-9]{11,13}" title="১১ ডিজিটের মোবাইল নম্বর দিন">
                </div>
            </div>
        </div>

        <div class="text-center mb-3">
            <button type="button" onclick="addRow()" class="btn btn-secondary">➕ আরো শিক্ষার্থী যোগ করুন</button>
        </div>

        <div class="text-center border-top pt-3">
            <button type="submit" class="btn btn-success px-5">💾 সেভ করুন</button>
        </div>
    </form>
</div>

<script>
const classData = <?php echo json_encode($class_sections_map); ?>;
function updateSectionOptions(classSelectElement) {
    const row = classSelectElement.closest('.student-row');
    const sectionSelect = row.querySelector('.section-select');
    const selectedClass = classSelectElement.value;
    sectionSelect.innerHTML = '<option value="">সেকশন</option>';
    if (selectedClass && classData[selectedClass]) {
        classData[selectedClass].forEach(sec => {
            const option = document.createElement('option');
            option.value = sec;
            option.textContent = sec;
            sectionSelect.appendChild(option);
        });
    }
}

function addRow() {
    const container = document.getElementById('students-container');
    const row = document.createElement('div');
    row.className = 'row mb-3 shadow-sm p-2 bg-light rounded student-row';
    let classOptions = '<option value="">ক্লাস</option>';
    for (let cls in classData) { classOptions += `<option value="${cls}">${cls}</option>`; }

    row.innerHTML = `
        <div class="col-md-3"><input type="text" name="name[]" class="form-control" placeholder="নাম" required></div>
        <div class="col-md-2"><input type="text" name="roll_number[]" class="form-control" placeholder="রোল" required></div>
        <div class="col-md-2"><select name="class[]" class="form-select class-select" required onchange="updateSectionOptions(this)">${classOptions}</select></div>
        <div class="col-md-2"><select name="section[]" class="form-select section-select" required><option value="">আগে ক্লাস দিন</option></select></div>
        <div class="col-md-3"><input type="text" name="parent_phone[]" class="form-control" placeholder="ফোন" required></div>
    `;
    container.appendChild(row);
}
</script>

<?php
if ($role === 'admin') { require_once $rootPath . '/admin/footer_admin.php'; } 
else { require_once $rootPath . '/footer.php'; }
?>