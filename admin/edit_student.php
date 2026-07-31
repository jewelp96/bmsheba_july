<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__);
require_once $rootPath . '/config.php';
require_once $rootPath . '/common_links.php';

// লগইন এবং রোল চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'teacher'])) {
    header("Location: " . ROOT_URL . "login.php");
    exit;
}

$role = $_SESSION['role'];
$student_id = $_GET['id'] ?? null;
// আগের পেজের ফিল্টার ডাটা ধরা (URL থেকে)
$return_url = $_GET['return_url'] ?? ''; 

if (!$student_id) {
    header("Location: " . (($role === 'admin') ? ADMIN_URL : ROOT_URL . "attendance/") . "manage_students.php?" . $return_url);
    exit;
}

// ডাটাবেস থেকে শিক্ষার্থীর তথ্য আনা
$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch();

if (!$student) {
    die("Error: শিক্ষার্থী পাওয়া যায়নি!");
}

// আপডেট লজিক
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $roll = trim($_POST['roll_number']);
    $class = $_POST['class'];
    $section = $_POST['section'];
    $phone = trim($_POST['parent_phone']);

    if ($name && $roll) {
        $update = $pdo->prepare("UPDATE students SET name=?, roll_number=?, class=?, section=?, parent_phone=? WHERE id=?");
        if ($update->execute([$name, $roll, $class, $section, $phone, $student_id])) {
            $_SESSION['success'] = "✅ তথ্য সফলভাবে আপডেট হয়েছে";
            
            // সাকসেস হওয়ার পর আগের সার্চ ফিল্টার সহ রিডাইরেক্ট
            $base_url = ($role === 'admin') ? ADMIN_URL . "manage_students.php" : ROOT_URL . "attendance/manage_students.php";
            header("Location: " . $base_url . "?" . $return_url);
            exit;
        }
    }
}

// হেডার সিলেকশন
if ($role === 'admin') {
    require_once 'header_admin.php';
} else {
    require_once $rootPath . '/header.php';
}
?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<div class="container mt-4">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white d-flex justify-content-between">
            <h4 class="mb-0">✏️ শিক্ষার্থীর তথ্য পরিবর্তন করুন</h4>
            <span class="badge bg-light text-dark">লগইন: <?= ucfirst($role) ?></span>
        </div>
        <div class="card-body">
            <form method="POST" action="edit_student.php?id=<?= $student_id ?>&return_url=<?= urlencode($return_url) ?>">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">নাম</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($student['name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">রোল নম্বর</label>
                        <input type="text" name="roll_number" class="form-control" value="<?= htmlspecialchars($student['roll_number']) ?>" required>
                    </div>
                    
                    <div class="col-md-4 mb-3">
                        <label class="form-label">ক্লাস</label>
                        <select name="class" id="class_select" class="form-select" required>
                            <option value="">নির্বাচন করুন</option>
                            <?php for($i=6; $i<=10; $i++): ?>
                                <option value="<?= $i ?>" <?= $student['class'] == $i ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">সেকশন</label>
                        <select name="section" id="section_select" class="form-select" required>
                            <option value="<?= $student['section'] ?>"><?= $student['section'] ?></option>
                        </select>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">অভিভাবকের ফোন</label>
                        <input type="text" name="parent_phone" class="form-control" value="<?= htmlspecialchars($student['parent_phone']) ?>" required>
                    </div>
                </div>

                <div class="mt-4 border-top pt-3 text-center">
                    <button type="submit" class="btn btn-success px-5">💾 আপডেট সেভ করুন</button>
                    <a href="<?= ($role === 'admin') ? ADMIN_URL.'manage_students.php' : ROOT_URL.'attendance/manage_students.php' ?>?<?= $return_url ?>" class="btn btn-outline-secondary">❌ বাতিল</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// আপনার আগের জাভাস্ক্রিপ্ট কোডটি এখানে একই থাকবে...
$(document).ready(function() {
    var currentSection = "<?= $student['section'] ?>";
    var currentClass = "<?= $student['class'] ?>";
    loadSections(currentClass, currentSection);

    $('#class_select').change(function() {
        var class_name = $(this).val();
        loadSections(class_name, ""); 
    });

    function loadSections(className, selectedSec) {
        if(className) {
            $.ajax({
                url: 'get_sections_ajax.php',
                type: 'GET',
                data: {class: className},
                dataType: 'json',
                success: function(response) {
                    var options = '<option value="">সেকশন বাছুন</option>';
                    if(response.length > 0) {
                        $.each(response, function(index, sec) {
                            var isSelected = (sec == selectedSec) ? 'selected' : '';
                            options += '<option value="' + sec + '" ' + isSelected + '>' + sec + '</option>';
                        });
                    } else {
                        options += '<option value="A">A (Default)</option>';
                    }
                    $('#section_select').html(options);
                }
            });
        }
    }
});
</script>

<?php
if ($role === 'admin') {
    require_once 'footer_admin.php';
} else {
    require_once $rootPath . '/footer.php';
}
?>