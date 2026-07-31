<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$page_title = "Backdate Attendance";
if (file_exists('header_admin.php')) require 'header_admin.php';
elseif (file_exists('../header.php')) require '../header.php';

if (!isset($pdo)) die("DB connection missing in config.php");

// Class list
$class_stmt = $pdo->query("SELECT DISTINCT class_name FROM class_section ORDER BY class_name ASC");
$classes = $class_stmt->fetchAll(PDO::FETCH_COLUMN);

$selected_class   = $_GET['class'] ?? '';
$selected_section = $_GET['section'] ?? '';

$students = [];
if ($selected_class && $selected_section) {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE class = ? AND section = ? ORDER BY roll_number ASC");
    $stmt->execute([$selected_class, $selected_section]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<div class="container my-4">
    <div class="alert alert-warning border-start border-5 border-warning shadow-sm">
        <h4 class="alert-heading"><i class="fas fa-history"></i> ব্যাক-ডেট (Back Date) হাজিরা</h4>
        <p class="mb-0">এই পেজটি শুধুমাত্র <strong>মিস হয়ে যাওয়া</strong> হাজিরা এন্ট্রি করার জন্য।</p>
    </div>
    <?php if (isset($_GET['saved']) && $_GET['saved'] == 1): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        ✅ হাজিরা সফলভাবে সেভ হয়েছে!
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
    <form method="GET" class="row g-3 mb-4 p-4 border rounded bg-white shadow-sm">
        <div class="col-md-4">
            <label class="form-label fw-bold">ক্লাস</label>
            <select name="class" class="form-select" required onchange="this.form.submit()">
                <option value="">-- নির্বাচন --</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= $cls ?>" <?= $selected_class == $cls ? 'selected' : '' ?>><?= $cls ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label fw-bold">সেকশন</label>
            <select name="section" class="form-select" required onchange="this.form.submit()">
                <option value="">-- নির্বাচন --</option>
                <?php
                if ($selected_class) {
                    $sec_stmt = $pdo->prepare("SELECT section_name FROM class_section WHERE class_name = ?");
                    $sec_stmt->execute([$selected_class]);
                    $sections = $sec_stmt->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($sections as $sec) {
                        echo "<option value='$sec' ".($selected_section == $sec ? 'selected' : '').">$sec</option>";
                    }
                }
                ?>
            </select>
        </div>

        <div class="col-md-4 d-flex align-items-end">
            <a href="backdate_attendance.php" class="btn btn-secondary w-100">রিসেট</a>
        </div>
    </form>

    <?php if ($students): ?>
    <form action="save_backdate_attendance.php" method="POST" class="card shadow">
        <input type="hidden" name="class" value="<?= htmlspecialchars($selected_class) ?>">
        <input type="hidden" name="section" value="<?= htmlspecialchars($selected_section) ?>">

        <div class="card-header bg-dark text-white">
            <h5 class="m-0">শিক্ষার্থীর তালিকা (মোট: <?= count($students) ?>)</h5>
        </div>

        <div class="card-body bg-light">
            <div class="row mb-4 p-3 bg-white border rounded mx-1 align-items-center">
                <div class="col-md-4">
                    <label class="fw-bold text-danger">তারিখ নির্বাচন করুন:</label>
                    <input type="date" name="b_date" id="b_date" class="form-control border-danger fw-bold" required>
                    <small class="text-muted">যেই দিনের হাজিরা মিস হয়েছে, সেই তারিখ দিন।</small>
                </div>

                <div class="col-md-3 mt-3 mt-md-0">
                    <label class="fw-bold">Session</label>
                    <select name="session" class="form-select" required>
                        <option value="morning">Morning</option>
                        <option value="afternoon">Afternoon</option>
                    </select>
                </div>

                <div class="col-md-5 mt-3 mt-md-0">
                    <div class="form-check form-switch p-3 border rounded bg-light">
                        <input class="form-check-input" type="checkbox" name="send_sms" id="smsSwitch" style="cursor: pointer;">
                        <label class="form-check-label fw-bold ms-2" for="smsSwitch" style="cursor: pointer;">
                            SMS পাঠাতে চান? (শুধু আজকের তারিখ হলে কাজ করবে)
                        </label>
                        <div class="text-muted small ms-2 text-danger">ব্যাক-ডেটে SMS যাবে না (Auto OFF)।</div>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover text-center bg-white align-middle">
                    <thead class="table-secondary">
                        <tr>
                            <th>রোল</th>
                            <th>নাম</th>
                            <th>উপস্থিতি (Tick থাকলে Present, উঠালে Absent)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                        <tr>
                            <td class="fw-bold"><?= $student['roll_number'] ?></td>
                            <td class="text-start"><?= $student['name'] ?></td>
                            <td>
                                <!-- ✅ Default checked = Present -->
                                <input type="checkbox"
                                       name="attendance[<?= $student['id'] ?>]"
                                       value="present"
                                       class="form-check-input"
                                       id="chk-<?= $student['id'] ?>"
                                       checked>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card-footer text-center p-3">
            <button type="submit" class="btn btn-warning btn-lg px-5 shadow fw-bold text-dark">
                <i class="fas fa-save"></i> ব্যাক-ডেট সেভ করুন
            </button>
        </div>
    </form>

    <script>
    const dateInput = document.getElementById('b_date');
    const smsSwitch = document.getElementById('smsSwitch');

    function enforceSmsRule() {
        const picked = dateInput.value;
        if (!picked) return;

        const today = new Date();
        today.setHours(0,0,0,0);

        const d = new Date(picked);
        d.setHours(0,0,0,0);

        if (d < today) {
            smsSwitch.checked = false;
            smsSwitch.disabled = true;
        } else {
            smsSwitch.disabled = false;
        }
    }
    dateInput.addEventListener('change', enforceSmsRule);
    </script>

    <?php elseif ($selected_class): ?>
        <div class="alert alert-info text-center">কোনো ছাত্র পাওয়া যায়নি।</div>
    <?php endif; ?>
</div>

<?php
if (file_exists('footer_admin.php')) require 'footer_admin.php';
elseif (file_exists('../footer.php')) require '../footer.php';
?>
