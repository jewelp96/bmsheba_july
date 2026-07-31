<?php
session_start(); 
require '../config.php';

// ১. লগইন চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher','admin'])) {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Attendance Report (Custom Date)'; 

// --- ২. ডাটাবেস থেকে ডাইনামিক ক্লাস ও সেকশন লোড করা ---
$class_sections_map = [];
try {
    // class_section টেবিল থেকে ডাটা আনা
    $stmt_sec = $pdo->query("SELECT class_name, section_name FROM class_section ORDER BY (class_name + 0) ASC, section_name ASC");
    $all_data = $stmt_sec->fetchAll(PDO::FETCH_ASSOC);

    // ডাটা অ্যারেতে সাজানো: Class => [Section1, Section2]
    foreach ($all_data as $row) {
        $class_sections_map[$row['class_name']][] = $row['section_name'];
    }
} catch (PDOException $e) {
    die("DB Error: " . $e->getMessage());
}
// -------------------------------------------------------

$class      = $_GET['class']    ?? '';
$section    = $_GET['section']  ?? '';
$from_date  = $_GET['from_date'] ?? date('Y-m-01'); // মাসের ১ম দিন
$to_date    = $_GET['to_date']   ?? date('Y-m-d');    // আজকের দিন

$data = [];
$msg  = '';

if ($class && $section && $from_date && $to_date) {

    // Students fetching
    $stu = $pdo->prepare("
        SELECT id, name, roll_number
        FROM students
        WHERE class=? AND section=?
        ORDER BY roll_number
    ");
    $stu->execute([$class, $section]);
    $students = $stu->fetchAll(PDO::FETCH_ASSOC);

    if (!$students) {
        $msg = "কোনো শিক্ষার্থী পাওয়া যায়নি";
    } else {
        foreach ($students as $s) {
            // Morning Present
            $mp = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE student_id=? AND attendance_session='morning' AND status='present' AND attendance_date BETWEEN ? AND ?");
            $mp->execute([$s['id'], $from_date, $to_date]);
            $morning_present = $mp->fetchColumn();

            // Morning Absent
            $ma = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE student_id=? AND attendance_session='morning' AND status='absent' AND attendance_date BETWEEN ? AND ?");
            $ma->execute([$s['id'], $from_date, $to_date]);
            $morning_absent = $ma->fetchColumn();

            // Afternoon Absent
            $aa = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE student_id=? AND attendance_session='afternoon' AND status='absent' AND attendance_date BETWEEN ? AND ?");
            $aa->execute([$s['id'], $from_date, $to_date]);
            $afternoon_absent = $aa->fetchColumn();

            $data[] = [
                'roll' => $s['roll_number'],
                'name' => $s['name'],
                'mp'   => $morning_present,
                'ma'   => $morning_absent,
                'aa'   => $afternoon_absent
            ];
        }
    }
}

require '../header.php'; 
?>

<div class="container mt-4 main-content">
    <div class="bg-white p-4 shadow rounded border">
        <h3 class="mb-4 text-primary font-weight-bold">📅 Date-wise Attendance Report</h3>

        <form method="get" class="row g-3 mb-4 no-print">
            <div class="col-md-2">
                <label class="form-label fw-bold">Class</label>
                <select name="class" id="classSelect" class="form-select" onchange="updateSections()" required>
                    <option value="">Choose Class</option>
                    <?php 
                    foreach ($class_sections_map as $cls => $secs) {
                        $selected = ($class == $cls) ? 'selected' : '';
                        echo "<option value='$cls' $selected>Class $cls</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Section</label>
                <select name="section" id="sectionSelect" class="form-select" required>
                    <option value="">Choose Section</option>
                    </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">From Date</label>
                <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">To Date</label>
                <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>" required>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-primary w-100 shadow-sm">Show Report</button>
            </div>
        </form>

        <?php if ($msg): ?>
            <div class="alert alert-warning border-0 shadow-sm"><?= $msg ?></div>
        <?php endif; ?>

        <?php if ($data): ?>
            <div class="d-flex justify-content-between mb-2">
                <h5>Report Period: <span class="text-secondary"><?= date('d M Y', strtotime($from_date)) ?> to <?= date('d M Y', strtotime($to_date)) ?></span></h5>
                <button onclick="window.print()" class="btn btn-sm btn-outline-secondary no-print">Print Report</button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-dark text-center">
                        <tr>
                            <th>Roll</th>
                            <th>Name</th>
                            <th>Morning Present</th>
                            <th>Morning Absent</th>
                            <th>Afternoon Absent</th>
                        </tr>
                    </thead>
                    <tbody class="text-center">
                        <?php foreach ($data as $r): ?>
                        <tr>
                            <td class="fw-bold"><?= $r['roll'] ?></td>
                            <td class="text-start"><?= htmlspecialchars($r['name']) ?></td>
                            <td class="text-success fw-bold"><?= $r['mp'] ?> Days</td>
                            <td class="text-danger fw-bold"><?= $r['ma'] ?> Days</td>
                            <td class="text-warning fw-bold"><?= $r['aa'] ?> Days</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// ৪. PHP থেকে ডাটা JS ভেরিয়েবলে নেওয়া (JSON Encode)
const sectionsByClass = <?php echo json_encode($class_sections_map); ?>;

function updateSections() {
    const classVal = document.getElementById('classSelect').value;
    const sectionSelect = document.getElementById('sectionSelect');
    const currentSection = "<?= $section ?>"; 

    sectionSelect.innerHTML = '<option value="">Choose Section</option>';

    if (classVal && sectionsByClass[classVal]) {
        sectionsByClass[classVal].forEach(sec => {
            const option = document.createElement('option');
            option.value = sec;
            option.textContent = sec;
            if (sec === currentSection) option.selected = true;
            sectionSelect.appendChild(option);
        });
    }
}

// পেজ লোড হলে সেকশন আপডেট হবে (যাতে সার্চের পর সেকশন সিলেক্টেড থাকে)
window.onload = updateSections;
</script>

<?php require '../footer.php'; ?>