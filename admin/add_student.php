<?php
/**
 * admin/add_student.php
 * এই কোডটি সরাসরি আপনার অ্যাডমিন ফোল্ডারে পেস্ট করুন।
 */

// ১. সেশন এবং পাথ সেটআপ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ২. পাথ কনফিগারেশন (অ্যাডমিন ফোল্ডার থেকে রুট এক ধাপ পেছনে)
$rootPath = dirname(__DIR__);
require_once $rootPath . '/config.php';
require_once $rootPath . '/common_links.php';

// ৩. অ্যাডমিন লগইন চেক (অ্যাডমিন ছাড়া অন্য কেউ এই ফোল্ডারে ঢুকতে পারবে না)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$role = $_SESSION['role'];
$page_title = 'নতুন শিক্ষার্থী যোগ করুন (অ্যাডমিন)';

// -------------------- ৪. ডাটাবেসে সেভ করার লজিক --------------------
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
                // ফোন নম্বর নরমালাইজেশন
                if (substr($phone, 0, 2) === '01' && strlen($phone) === 11) {
                    $phone = '88' . substr($phone, 1);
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
        
        // অ্যাডমিন ফোল্ডারের ভেতরেই রিডাইরেক্ট হবে
        header('Location: manage_students.php');
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "❌ এরর: " . $e->getMessage();
    }
}

// ৫. অ্যাডমিন হেডার লোড করা (আপনার অ্যাডমিন ফোল্ডার থেকে সরাসরি)
require_once 'header_admin.php'; 
?>

<div class="container mt-4">
    <h2 class="mb-4 text-center">➕ (Admin) একসাথে অনেক শিক্ষার্থী যোগ করুন</h2>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success mb-3"><?= $_SESSION['success']; unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger mb-3"><?= $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <form method="post" action="add_student.php">
        <div id="students-container">
            <div class="row mb-3 shadow-sm p-2 bg-light rounded border">
                <div class="col-md-3">
                    <input type="text" name="name[]" class="form-control" placeholder="নাম" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="roll_number[]" class="form-control" placeholder="রোল" required>
                </div>
                <div class="col-md-2">
                    <select name="class[]" class="form-select" required>
                        <option value="">ক্লাস</option>
                        <option>10</option><option>9</option><option>8</option>
                        <option>7</option><option>6</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="section[]" class="form-select" required>
                        <option value="">সেকশন</option>
                        <option>SC-A1</option><option>SC-A2</option>
                        <option>B.S-A</option><option>B.S-B</option>
                        <option>Hum-A</option><option>A</option><option>B</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="text" name="parent_phone[]" class="form-control" placeholder="অভিভাবকের ফোন" required>
                </div>
            </div>
        </div>

        <div class="text-center mb-3">
            <button type="button" onclick="addRow()" class="btn btn-secondary btn-sm">
                ➕ আরো ছাত্রের ঘর যোগ করুন
            </button>
        </div>

        <div class="text-center border-top pt-3">
            <button type="submit" class="btn btn-success px-5">💾 অ্যাডমিন প্যানেলে সেভ করুন</button>
        </div>

        <div class="mt-3 text-center">
            <a href="admin_dashboard.php" class="btn btn-outline-secondary">
                ← অ্যাডমিন ড্যাশবোর্ডে ফিরে যান
            </a>
        </div>
    </form>
</div>

<script>
function addRow() {
    const container = document.getElementById('students-container');
    const row = document.createElement('div');
    row.className = 'row mb-3 shadow-sm p-2 bg-light rounded border';
    row.innerHTML = `
        <div class="col-md-3">
            <input type="text" name="name[]" class="form-control" placeholder="নাম" required>
        </div>
        <div class="col-md-2">
            <input type="text" name="roll_number[]" class="form-control" placeholder="রোল" required>
        </div>
        <div class="col-md-2">
            <select name="class[]" class="form-select" required>
                <option value="">ক্লাস</option>
                <option>10</option><option>9</option><option>8</option>
                <option>7</option><option>6</option>
            </select>
        </div>
        <div class="col-md-2">
            <select name="section[]" class="form-select" required>
                <option value="">সেকশন</option>
                <option>SC-A1</option><option>SC-A2</option>
                <option>B.S-A</option><option>B.S-B</option>
                <option>Hum-A</option><option>A</option><option>B</option>
            </select>
        </div>
        <div class="col-md-3">
            <input type="text" name="parent_phone[]" class="form-control" placeholder="অভিভাবকের ফোন" required>
        </div>
    `;
    container.appendChild(row);
}
</script>

<?php
// ৬. অ্যাডমিন ফুটার লোড করা
require_once 'footer_admin.php'; 
?>