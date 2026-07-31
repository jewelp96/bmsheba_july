<?php
session_start();
require '../config.php';

// লগইন এবং রোল চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    header('Location: ../login.php');
    exit;
}

// --- ১. ডাটাবেস থেকে ডাইনামিক ক্লাস ও সেকশন লোড করা ---
$class_sections = [];
try {
    // class_section টেবিল থেকে ডাটা আনা
    $stmt_sec = $pdo->query("SELECT class_name, section_name FROM class_section ORDER BY (class_name + 0) ASC, section_name ASC");
    $all_sections_db = $stmt_sec->fetchAll(PDO::FETCH_ASSOC);

    foreach ($all_sections_db as $row) {
        $class_sections[$row['class_name']][] = $row['section_name'];
    }
} catch (PDOException $e) {
    die("DB Error: " . $e->getMessage());
}
// -------------------------------------------------------

// Get form data
$class = isset($_GET['class']) ? $_GET['class'] : '';
$section = isset($_GET['section']) ? $_GET['section'] : '';
$roll_number = isset($_GET['roll_number']) ? $_GET['roll_number'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

$report_data = [];
$student_info = null;
$message = '';

// পেজিনেশন কনফিগারেশন
$records_per_page = 20;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;
$start_from = ($current_page - 1) * $records_per_page;
$total_pages = 1; // ডিফল্ট

if (!empty($class) && !empty($section) && !empty($roll_number) && !empty($date_from) && !empty($date_to)) {
    try {
        $student_stmt = $pdo->prepare("SELECT id, name, roll_number FROM students WHERE class = :class AND section = :section AND roll_number = :roll_number");
        $student_stmt->execute([':class' => $class, ':section' => $section, ':roll_number' => $roll_number]);
        $student_info = $student_stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student_info) {
            $message = "এই রোল নম্বরের কোনো শিক্ষার্থী পাওয়া যায়নি।";
        } else {
            // মোট রেকর্ড কাউন্ট (পেজিনেশনের জন্য)
            $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE student_id = :student_id AND attendance_date BETWEEN :date_from AND :date_to");
            $count_stmt->execute([
                ':student_id' => $student_info['id'],
                ':date_from' => $date_from,
                ':date_to' => $date_to
            ]);
            $total_records = $count_stmt->fetchColumn();
            $total_pages = ceil($total_records / $records_per_page);

            // মেইন ডাটা কুয়েরি (LIMIT সহ)
            $attendance_stmt = $pdo->prepare("SELECT status, attendance_date, attendance_session FROM attendance WHERE student_id = :student_id AND attendance_date BETWEEN :date_from AND :date_to ORDER BY attendance_date DESC, attendance_session DESC LIMIT :limit OFFSET :offset");
            
            // প্যারামিটার বাইন্ডিং
            $attendance_stmt->bindValue(':student_id', $student_info['id'], PDO::PARAM_INT);
            $attendance_stmt->bindValue(':date_from', $date_from);
            $attendance_stmt->bindValue(':date_to', $date_to);
            $attendance_stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
            $attendance_stmt->bindValue(':offset', $start_from, PDO::PARAM_INT);
            
            $attendance_stmt->execute();
            $report_data = $attendance_stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($report_data)) {
                $message = "এই সময়ের মধ্যে কোনো অ্যাটেনডেন্স ডেটা পাওয়া যায়নি।";
            }
        }
    } catch (PDOException $e) {
        $message = "ডাটাবেস ত্রুটি: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>শিক্ষার্থীর রিপোর্ট</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        body { display: flex; flex-direction: column; min-height: 100vh; }
        .container { flex: 1; }
        footer { flex-shrink: 0; }
        @media print {
            .no-print { display: none; }
            .container { box-shadow: none; border: none; max-width: 100%; margin: 0; padding: 0; }
        }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4 no-print">
    <div class="container">
        <a class="navbar-brand" href="dashboard.php">আমার সিস্টেম</a>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <span class="nav-link disabled text-white">স্বাগতম, <?= htmlspecialchars($_SESSION['username'] ?? 'ব্যবহারকারী'); ?></span>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white" href="../logout.php">লগআউট</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container">
    <h2 class="mb-4">শিক্ষার্থীর রিপোর্ট</h2>

    <form action="student_report.php" method="GET" class="row g-3 mb-4 no-print shadow-sm p-3 bg-white rounded">
        <div class="col-md-2 col-6">
            <label for="class" class="form-label">ক্লাস</label>
            <select id="class" name="class" class="form-select" required onchange="updateSections()">
                <option value="">ক্লাস বেছে নিন</option>
                <?php foreach($class_sections as $c_name => $secs): ?>
                    <option value="<?= $c_name ?>" <?= $class == $c_name ? 'selected' : '' ?>><?= $c_name ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-6">
            <label for="section" class="form-label">সেকশন</label>
            <select id="section" name="section" class="form-select" required>
                <option value="">সেকশন বেছে নিন</option>
                <?php 
                // আগে সিলেক্ট করা থাকলে সেটি দেখানোর জন্য
                if($class && isset($class_sections[$class])) {
                    foreach($class_sections[$class] as $sec) {
                        $sel = ($section == $sec) ? 'selected' : '';
                        echo "<option value='$sec' $sel>$sec</option>";
                    }
                }
                ?>
            </select>
        </div>
        <div class="col-md-2 col-6">
            <label for="roll_number" class="form-label">রোল নম্বর</label>
            <input type="text" id="roll_number" name="roll_number" value="<?= htmlspecialchars($roll_number); ?>" class="form-control" required>
        </div>
        <div class="col-md-2 col-6">
            <label for="date_from" class="form-label">শুরুর তারিখ</label>
            <input type="date" id="date_from" name="date_from" value="<?= htmlspecialchars($date_from); ?>" class="form-control" required>
        </div>
        <div class="col-md-2 col-6">
            <label for="date_to" class="form-label">শেষের তারিখ</label>
            <input type="date" id="date_to" name="date_to" value="<?= htmlspecialchars($date_to); ?>" class="form-control" required>
        </div>
        <div class="col-md-2 col-6 d-flex align-items-end">
            <button type="submit" class="btn btn-primary w-100">রিপোর্ট দেখুন</button>
        </div>
    </form>

    <?php if ($message): ?>
        <div class="alert alert-warning"><?= htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if (!empty($report_data) && $student_info): 
        $total_present = 0;
        $total_absent = 0;
        // মোট উপস্থিতি গণনা (পুরো রেঞ্জের জন্য, শুধু বর্তমান পেজের জন্য নয়)
        // এটি করতে হলে আলাদা কুয়েরি লাগত, আপাতত পেজের ডাটার ওপর ভিত্তি করে দেখাচ্ছি না।
        // ভালো প্র্যাকটিস হলো আলাদাভাবে কাউন্ট করা, কিন্তু এখানে বর্তমান পেজের ডাটা দেখাচ্ছি।
    ?>
        <div class="card mb-4 border-primary">
            <div class="card-body">
                <h4><?= htmlspecialchars($student_info['name']); ?> (রোল: <?= htmlspecialchars($student_info['roll_number']); ?>)</h4>
                <p class="mb-1">ক্লাস: <?= htmlspecialchars($class); ?>, সেকশন: <?= htmlspecialchars($section); ?></p>
                <p class="mb-1">তারিখ: <?= htmlspecialchars($date_from); ?> থেকে <?= htmlspecialchars($date_to); ?></p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle">
                <thead class="table-primary">
                    <tr>
                        <th>তারিখ</th>
                        <th>সেশন</th>
                        <th>উপস্থিতি</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report_data as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['attendance_date']); ?></td>
                            <td><?= htmlspecialchars($row['attendance_session'] === 'morning' ? 'সকাল' : 'দুপুর'); ?></td>
                            <td><?= $row['status'] === 'present' ? '<span class="badge bg-success">উপস্থিত</span>' : '<span class="badge bg-danger">অনুপস্থিত</span>'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="no-print mt-4">
            <ul class="pagination justify-content-center">
                
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page - 1])) ?>">Previous</a>
                </li>

                <?php 
                $range = 2;
                for ($i = 1; $i <= $total_pages; $i++): 
                    if ($i == 1 || $i == $total_pages || ($i >= $current_page - $range && $i <= $current_page + $range)):
                ?>
                    <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                    </li>
                <?php elseif ($i == $current_page - $range - 1 || $i == $current_page + $range + 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; endfor; ?>

                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page + 1])) ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>

        <button onclick="window.print()" class="btn btn-secondary no-print mt-3 mb-5">রিপোর্ট প্রিন্ট করুন</button>
    <?php endif; ?>

</div>

<footer class="bg-dark text-white mt-5 p-3 no-print">
    <div class="container text-center">
        <p class="mb-0">&copy; <?= date('Y'); ?> স্কুল ম্যানেজমেন্ট সিস্টেম। সর্বস্বত্ব সংরক্ষিত।</p>
    </div>
</footer>

<script>
// ক্লাস অনুযায়ী ডাইনামিক সেকশন লোড
const classSections = <?= json_encode($class_sections) ?>;
const selectedSection = "<?= $section ?>";

function updateSections() {
    const classSelect = document.getElementById('class');
    const sectionSelect = document.getElementById('section');
    const selectedClass = classSelect.value;
    
    // আগের অপশন ক্লিয়ার
    sectionSelect.innerHTML = '<option value="">সেকশন বেছে নিন</option>';
    
    if (selectedClass && classSections[selectedClass]) {
        classSections[selectedClass].forEach(sec => {
            const option = document.createElement('option');
            option.value = sec;
            option.textContent = sec;
            if (sec === selectedSection) option.selected = true;
            sectionSelect.appendChild(option);
        });
    }
}
// পেজ লোড হলে সেকশন ঠিক রাখা
// (PHP তে লুপ চালিয়ে অপশন প্রিন্ট করেছি, তাই এটি মূলত ক্লাস পরিবর্তনের জন্য)
// window.onload = updateSections; 
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>