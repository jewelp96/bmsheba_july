<?php
/**
 * ফাইল: morning_attendance.php (বা আপনার সকালের অ্যাটেনডেন্স ফাইলের নাম)
 * উদ্দেশ্য: সকালের উপস্থিতি নেওয়া এবং সেশন 'morning' ফিক্সড রাখা
 */
session_start();
require '../config.php';

// ১. লগইন এবং রোল চেক
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'teacher' && $_SESSION['role'] != 'admin')) {
    header('Location: login.php');
    exit;
}

// ২. ইনপুট ভ্যালিডেশন
$class = isset($_GET['class']) ? $_GET['class'] : '';
$section = isset($_GET['section']) ? $_GET['section'] : '';

// 🔴 পরিবর্তন: এখানে সেশন ইনপুট না নিয়ে সরাসরি 'morning' বসিয়ে দেওয়া হলো
$session = 'morning'; 

if (empty($class) || empty($section)) {
    // ক্লাস সিলেক্ট না থাকলে রিডাইরেক্ট
    header('Location: select_class.php');
    exit;
}

$already_submitted = false;

try {
    $today = date('Y-m-d');
    
    // ৩. ইতিমধ্যে সাবমিট করা হয়েছে কি না চেক করা
    // students টেবিলের সাথে JOIN করে চেক করা হচ্ছে কারণ attendance টেবিলে section নেই
    $check_sql = "SELECT COUNT(*) FROM attendance a 
                  JOIN students s ON a.student_id = s.id 
                  WHERE s.class = :class 
                  AND s.section = :section 
                  AND a.attendance_session = :session 
                  AND a.attendance_date = :today";
                  
    $check_stmt = $pdo->prepare($check_sql);
    $check_stmt->execute([
        ':class' => $class,
        ':section' => $section,
        ':session' => $session, // এখানে 'morning' যাচ্ছে
        ':today' => $today
    ]);
    
    if ($check_stmt->fetchColumn() > 0) {
        $already_submitted = true;
    }

    // ৪. শিক্ষার্থীদের তালিকা আনা (রোল অনুযায়ী সাজানো)
    $stmt = $pdo->prepare("SELECT id, name, roll_number FROM students WHERE class = :class AND section = :section ORDER BY roll_number ASC");
    $stmt->execute([':class' => $class, ':section' => $section]);
    $students_on_current_page = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ৫. সব স্টুডেন্ট আইডি একসাথে নেওয়া (সেভ করার সময় লাগবে)
    $all_students_ids_stmt = $pdo->prepare("SELECT GROUP_CONCAT(id) FROM students WHERE class = :class AND section = :section");
    $all_students_ids_stmt->execute([':class' => $class, ':section' => $section]);
    $all_student_ids = $all_students_ids_stmt->fetchColumn();

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>সকালের অ্যাটেনডেন্স নিন</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
  <div class="container">
    <a class="navbar-brand" href="dashboard.php">স্কুল সিস্টেম</a>
    <div class="ms-auto text-white">
        স্বাগতম, <?= htmlspecialchars($_SESSION['username'] ?? 'User'); ?> | <a href="logout.php" class="text-white text-decoration-none fw-bold">লগআউট</a>
    </div>
  </div>
</nav>

<div class="container">
    <div class="card shadow-sm border-0">
        <div class="card-body">
            <h2 class="card-title h4 mb-3 text-primary"><i class="fas fa-sun"></i> সকালের অ্যাটেনডেন্স ফরম</h2>

            <?php if ($already_submitted): ?>
                <div class="alert alert-danger d-flex align-items-center" role="alert">
                    <div>
                        <strong>সতর্কতা:</strong> আজকের জন্য এই ক্লাসের সকালের (Morning) অ্যাটেনডেন্স ইতিমধ্যে নেওয়া হয়েছে।
                    </div>
                </div>
            <?php endif; ?>

            <div class="p-3 mb-4 bg-info bg-opacity-10 border border-info rounded text-dark">
                ক্লাস: <strong><?= htmlspecialchars($class); ?></strong> | 
                সেকশন: <strong><?= htmlspecialchars($section); ?></strong> | 
                শিফট/সেশন: <strong class="text-uppercase text-primary"><?= htmlspecialchars($session); ?></strong>
            </div>

            <form action="save_attendance.php" method="post">
                <input type="hidden" name="class" value="<?= htmlspecialchars($class); ?>">
                <input type="hidden" name="section" value="<?= htmlspecialchars($section); ?>">
                
                <input type="hidden" name="session" value="morning">
                
                <input type="hidden" name="all_student_ids" value="<?= htmlspecialchars($all_student_ids); ?>">

                <div class="table-responsive">
                    <table class="table table-hover align-middle border">
                        <thead class="table-dark">
                            <tr>
                                <th>রোল</th>
                                <th>শিক্ষার্থীর নাম</th>
                                <th class="text-center">উপস্থিতি (টিক দিন)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($students_on_current_page)): ?>
                                <?php foreach ($students_on_current_page as $student): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($student['roll_number']); ?></td>
                                        <td><?= htmlspecialchars($student['name']); ?></td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input border-dark" style="transform: scale(1.3);" 
                                                   name="attendance[<?= $student['id']; ?>]" value="present" 
                                                   checked <?= $already_submitted ? 'disabled' : ''; ?>>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="3" class="text-center py-4 text-muted">কোনো শিক্ষার্থী পাওয়া যায়নি।</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 d-flex gap-2 justify-content-center">
                    <button type="submit" name="save_attendance" class="btn btn-success px-5 fw-bold shadow" 
                    <?= $already_submitted ? 'disabled' : ''; ?>>
                        <?= $already_submitted ? 'সেভ করা হয়েছে' : '💾 ডাটা সেভ করুন'; ?>
                    </button>
                    <a href="dashboard.php" class="btn btn-outline-secondary px-4">ফিরে যান</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</body>
</html>