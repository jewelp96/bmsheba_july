<?php
session_start();
require '../config.php';

// ✅ Admin এবং Teacher - দুইজনেরই অনুমতি
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'teacher' && $_SESSION['role'] != 'admin')) {
    header('Location: login.php');
    exit;
}

// ক্লাস লিস্ট
$stmt_classes = $pdo->query("SELECT DISTINCT class FROM students ORDER BY class ASC");
$classes = $stmt_classes->fetchAll(PDO::FETCH_COLUMN);

// ফিল্টার ডেটা
$report_date = $_GET['date'] ?? date('Y-m-d');
$selected_class = $_GET['class'] ?? '';
$attendance_report = [];

try {
    // পরিবর্তন: এখানে status = 'absent' সরিয়ে দেওয়া হয়েছে যাতে সবাই আসে
    // এবং status কলামটি সিলেক্ট করা হয়েছে যাতে আমরা টেবিলে কালার দেখাতে পারি
    $sql = "
        SELECT 
            s.name AS student_name, 
            s.roll_number,
            s.class, 
            s.section,
            a.attendance_session,
            a.status
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        WHERE a.attendance_date = ?
    ";

    $params = [$report_date];

    if (!empty($selected_class)) {
        $sql .= " AND s.class = ?";
        $params[] = $selected_class;
    }

    $sql .= " ORDER BY s.class, s.section, a.attendance_session, s.roll_number";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $attendance_report = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8" />
    <title>হাজিরা রিপোর্ট</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        body { display: flex; flex-direction: column; min-height: 100vh; }
        .container { flex: 1; } 
        .present-badge { background-color: #d1e7dd; color: #0f5132; padding: 5px 10px; border-radius: 5px; font-weight: bold; }
        .absent-badge { background-color: #f8d7da; color: #842029; padding: 5px 10px; border-radius: 5px; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4 no-print">
    <div class="container">
        <a class="navbar-brand" href="dashboard.php">📊 হাজিরা সিস্টেম</a>
        <div class="collapse navbar-collapse" id="navMenu">
          <ul class="navbar-nav ms-auto">
            <li class="nav-item">
              <span class="nav-link disabled text-white">👤 <?php echo htmlspecialchars($_SESSION['username']); ?></span>
            </li>
          </ul>
        </div>
    </div>
</nav>

<div class="container">
    <h2 class="mb-4 text-center">📋 হাজিরা রিপোর্ট (বিস্তারিত)</h2>

    <form action="" method="get" class="row g-3 justify-content-center mb-4 no-print">
        <div class="col-md-3 col-6">
            <label for="date" class="form-label fw-bold">📅 তারিখ</label>
            <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($report_date); ?>" class="form-control" required>
        </div>
        <div class="col-md-3 col-6">
            <label for="class" class="form-label fw-bold">🏫 ক্লাস</label>
            <select name="class" id="class" class="form-select">
                <option value="">সকল ক্লাস</option>
                <?php foreach ($classes as $class_name): ?>
                    <option value="<?php echo htmlspecialchars($class_name); ?>" <?php if ($class_name == $selected_class) echo 'selected'; ?>>
                        Class <?php echo htmlspecialchars($class_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-12 d-flex align-items-end">
            <button type="submit" class="btn btn-primary w-100 fw-bold">🔍 দেখুন</button>
        </div>
    </form>

    <?php if (!empty($attendance_report)): ?>
        <div class="mb-3 text-center">
            <p class="h5">
                তারিখ: <strong><?php echo date('d-m-Y', strtotime($report_date)); ?></strong>
                <?php if (!empty($selected_class)): ?>
                    | ক্লাস: <strong><?php echo htmlspecialchars($selected_class); ?></strong>
                <?php endif; ?>
            </p>
        </div>

        <div class="table-responsive shadow-sm bg-white rounded">
            <table class="table table-bordered table-striped align-middle mb-0 text-center">
                <thead class="table-dark">
                    <tr>
                        <th>রোল</th>
                        <th>শিক্ষার্থীর নাম</th>
                        <th>ক্লাস ও সেকশন</th>
                        <th>সেশন</th>
                        <th>অবস্থা (Status)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendance_report as $student): ?>
                        <tr>
                            <td class="fw-bold"><?php echo htmlspecialchars($student['roll_number']); ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($student['student_name']); ?></td>
                            <td><?php echo htmlspecialchars($student['class']); ?> - <?php echo htmlspecialchars($student['section']); ?></td>
                            <td><?php echo ($student['attendance_session'] == 'morning') ? 'সকাল' : 'টিফিন-পর'; ?></td>
                            <td>
                                <?php if ($student['status'] == 'present'): ?>
                                    <span class="present-badge">উপস্থিত</span>
                                <?php else: ?>
                                    <span class="absent-badge">অনুপস্থিত</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="text-center mt-4 mb-5 no-print">
            <button onclick="window.print()" class="btn btn-success px-4">🖨 প্রিন্ট করুন</button>
            <a href="dashboard.php" class="btn btn-secondary px-4">⬅ ফিরে যান</a>
        </div>
    <?php else: ?>
        <div class="alert alert-info text-center shadow-sm">
            🚫 এই তারিখে কোনো হাজিরা রেকর্ড খুঁজে পাওয়া যায়নি।
        </div>
    <?php endif; ?>
</div>

<?php require '../footer.php'; ?>