<?php
session_start();
require '../config.php'; // কনফিগ ফাইল

// ১. লগইন চেক
if (!isset($_SESSION['user_id'])) {
    header('Location: ../admin/login.php');
    exit;
}

$page_title = 'হাজিরা বিস্তারিত';
require '../header.php'; // হেডার ফাইল

// ২. ডাটাবেজ কানেকশন (যদি গ্লোবালি না থাকে)
if (!isset($pdo_att)) {
    try {
        $pdo_att = new PDO("mysql:host=localhost;port=3307;dbname=attendance;charset=utf8mb4", "root", "");
        $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die("Database Error: " . $e->getMessage());
    }
}

// ৩. URL থেকে প্যারামিটার ধরা
$class = isset($_GET['class']) ? $_GET['class'] : '';
$section = isset($_GET['section']) ? $_GET['section'] : '';
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

$students = [];
$total_present = 0;
$total_absent = 0;

if ($class && $section && $date) {
    // ৪. ডাটা আনার কুয়েরি (Students + Attendance JOIN)
    // Screenshot 35 অনুযায়ী student_id = id
    $sql = "SELECT s.name, s.roll_number, s.parent_phone, a.status 
            FROM attendance a
            JOIN students s ON a.student_id = s.id
            WHERE s.class = :cls 
            AND s.section = :sec 
            AND a.attendance_date = :dt
            ORDER BY s.roll_number ASC";
            
    $stmt = $pdo_att->prepare($sql);
    $stmt->execute([':cls' => $class, ':sec' => $section, ':dt' => $date]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ৫. পরিসংখ্যান গণনা
    foreach ($students as $stu) {
        if ($stu['status'] == 'present') {
            $total_present++;
        } else {
            $total_absent++;
        }
    }
}
?>

<div class="container py-4">
    
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h5 class="mb-0 text-primary fw-bold">
                        <i class="fas fa-list-alt me-2"></i>হাজিরা বিস্তারিত
                    </h5>
                    <p class="text-muted mb-0 small mt-1">
                        ক্লাস: <strong><?= htmlspecialchars($class) ?></strong> | 
                        সেকশন: <strong><?= htmlspecialchars($section) ?></strong> | 
                        তারিখ: <strong><?= date('d M, Y', strtotime($date)) ?></strong>
                    </p>
                </div>
                <div class="col-md-6 text-md-end mt-3 mt-md-0">
                    <span class="badge bg-success px-3 py-2 fs-6 me-2">
                        উপস্থিত: <?= $total_present ?>
                    </span>
                    <span class="badge bg-danger px-3 py-2 fs-6">
                        অনুপস্থিত: <?= $total_absent ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4">রোল (Roll)</th>
                            <th>শিক্ষার্থীর নাম</th>
                            <th>অভিভাবক মোবাইল</th>
                            <th class="text-center">স্ট্যাটাস</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($students) > 0): ?>
                            <?php foreach ($students as $row): ?>
                                <tr>
                                    <td class="ps-4 fw-bold"><?= htmlspecialchars($row['roll_number']) ?></td>
                                    <td>
                                        <span class="fw-bold text-dark"><?= htmlspecialchars($row['name']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($row['parent_phone']) ?></td>
                                    <td class="text-center">
                                        <?php if ($row['status'] == 'present'): ?>
                                            <span class="badge rounded-pill bg-success px-3">
                                                <i class="fas fa-check me-1"></i> Present
                                            </span>
                                        <?php else: ?>
                                            <span class="badge rounded-pill bg-danger px-3">
                                                <i class="fas fa-times me-1"></i> Absent
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center py-5 text-muted">
                                    <i class="fas fa-exclamation-circle fa-2x mb-3 text-warning"></i><br>
                                    এই তারিখের জন্য কোনো হাজিরার তথ্য পাওয়া যায়নি।
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white py-3 text-center">
            <a href="dashboard.php" class="btn btn-secondary px-4">
                <i class="fas fa-arrow-left me-2"></i>ড্যাশবোর্ডে ফিরে যান
            </a>
        </div>
    </div>
</div>

<?php require '../footer.php'; ?>