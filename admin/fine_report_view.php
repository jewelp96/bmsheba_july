<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

// অ্যাডমিন চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$month   = $_GET['month'] ?? date("Y-m");
$class   = $_GET['class'] ?? '';
$section = $_GET['section'] ?? '';

try {
    // ডায়নামিক কুয়েরি যা ক্লাস ও সেকশন ফিল্টার করতে পারে
    $query = "
        SELECT 
            mfo.*, 
            s.name as real_name, 
            s.roll_number as real_roll, 
            s.class as real_class, 
            s.section as real_section,
            u.username as updated_by_name
        FROM monthly_fine_overrides mfo
        JOIN students s ON mfo.student_id = s.id
        LEFT JOIN users u ON mfo.updated_by = u.id
        WHERE mfo.month = :month
    ";

    $params = [':month' => $month];

    if ($class !== '') {
        $query .= " AND s.class = :class";
        $params[':class'] = $class;
    }
    if ($section !== '') {
        $query .= " AND s.section = :section";
        $params[':section'] = $section;
    }

    $query .= " ORDER BY s.class ASC, CAST(s.roll_number AS UNSIGNED) ASC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("<div class='alert alert-danger m-3'>ডাটাবেজ এরর: " . $e->getMessage() . "</div>");
}

// সামারি ক্যালকুলেশন
$total_students = count($reports);
$total_fine = array_sum(array_column($reports, 'final_amount'));

// ইউনিক ক্লাসগুলো লোড করা (ড্রপডাউনের জন্য)
$class_stmt = $pdo->query("SELECT DISTINCT class_name FROM class_section ORDER BY CAST(class_name AS UNSIGNED) ASC");
$classes = $class_stmt->fetchAll(PDO::FETCH_COLUMN);

require 'header_admin.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="text-primary mb-0"><i class="fas fa-search me-2"></i> জরিমানা রিপোর্ট ফিল্টার</h3>
        </div>
        <div class="d-print-none">
            <button onclick="window.print()" class="btn btn-dark shadow-sm"><i class="fas fa-print"></i> প্রিন্ট</button>
            <a href="manage_fine.php" class="btn btn-outline-primary shadow-sm"><i class="fas fa-edit"></i> এডিট মোড</a>
        </div>
    </div>

    <div class="card shadow-sm mb-4 d-print-none border-0 bg-white">
        <div class="card-body p-4">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-bold">মাস</label>
                    <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" class="form-control shadow-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">ক্লাস</label>
                    <select name="class" id="class_select" class="form-select shadow-sm">
                        <option value="">সকল ক্লাস</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?= $c ?>" <?= ($class == $c ? 'selected' : '') ?>><?= $c ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">সেকশন</label>
                    <select name="section" id="section_select" class="form-select shadow-sm">
                        <option value="">সকল সেকশন</option>
                        </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm fw-bold">রিপোর্ট লোড করুন</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm bg-primary text-white">
                <div class="card-body text-center">
                    <div class="small opacity-75">মোট শিক্ষার্থী</div>
                    <h4 class="mb-0 fw-bold"><?= $total_students ?> জন</h4>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm bg-success text-white">
                <div class="card-body text-center">
                    <div class="small opacity-75">মোট জরিমানা</div>
                    <h4 class="mb-0 fw-bold">৳ <?= number_format($total_fine, 2) ?></h4>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow border-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="bg-dark text-white text-center">
                    <tr>
                        <th>রোল</th>
                        <th class="text-start">শিক্ষার্থীর নাম</th>
                        <th>শ্রেণী ও শাখা</th>
                        <th>জরিমানা</th>
                        <th>সংশোধনের কারণ</th>
                        <th class="d-print-none">অপারেটর</th>
                    </tr>
                </thead>
                <tbody class="text-center">
                    <?php if ($reports): ?>
                        <?php foreach($reports as $row): ?>
                        <tr>
                            <td class="fw-bold">#<?= htmlspecialchars($row['real_roll']) ?></td>
                            <td class="text-start">
                                <span class="fw-bold d-block text-dark"><?= htmlspecialchars($row['real_name']) ?></span>
                                <small class="text-muted">ID: <?= htmlspecialchars($row['student_id']) ?></small>
                            </td>
                            <td>
                                <span class="badge bg-info text-dark">
                                    Class: <?= htmlspecialchars($row['real_class']) ?> - 
                                    Sec: <?= htmlspecialchars($row['real_section']) ?>
                                </span>
                            </td>
                            <td><span class="fw-bold text-danger">৳ <?= number_format($row['final_amount'], 2) ?></span></td>
                            <td><span class="small text-muted"><?= htmlspecialchars($row['reason'] ?: '-') ?></span></td>
                            <td class="d-print-none"><span class="badge bg-light text-dark border"><?= htmlspecialchars($row['updated_by_name'] ?: 'Admin') ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="py-5 text-center text-muted">কোনো রেকর্ড পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    function loadSections(className, selectedSection = '') {
        if (className) {
            $.ajax({
                url: 'get_sections_ajax.php',
                type: 'GET',
                data: { class: className, format: 'html' },
                success: function(data) {
                    $('#section_select').html(data);
                    if (selectedSection) {
                        $('#section_select').val(selectedSection);
                    }
                }
            });
        } else {
            $('#section_select').html('<option value="">সকল সেকশন</option>');
        }
    }

    // ক্লাস চেঞ্জ হলে সেকশন লোড হবে
    $('#class_select').change(function() {
        loadSections($(this).val());
    });

    // পেজ লোড হওয়ার সময় যদি ক্লাস সিলেক্ট করা থাকে (ফিল্টার বজায় রাখা)
    <?php if ($class): ?>
        loadSections('<?= $class ?>', '<?= $section ?>');
    <?php endif; ?>
});
</script>

<?php require 'footer_admin.php'; ?>