<?php
// ১. অথেনটিকেশন ও কনফিগ লোড করা
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$page_title = 'ড্যাশবোর্ড'; 
require '../header.php';

// --- ২. ডাটাবেস কানেকশন ---
if (!isset($pdo_att)) {
    try {
        $pdo_att = new PDO("mysql:host=localhost;dbname=attendance;charset=utf8mb4", "root", "");
        $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        $pdo_att = $pdo; 
    }
}

$today_date = date('Y-m-d');

// ক্লাস, সেকশন এবং টিচারের নাম আনা
$sql_sections = "SELECT cs.class_name, cs.section_name, u.username as teacher_name 
                 FROM class_section cs
                 LEFT JOIN users u ON cs.class_teacher = u.id 
                 ORDER BY (cs.class_name + 0) ASC, cs.section_name ASC";
$stmt_sec = $pdo_att->query($sql_sections);
$all_sections = $stmt_sec->fetchAll(PDO::FETCH_ASSOC);

// আজকের হাজিরা সামারি
$sql_summary = "SELECT UPPER(TRIM(s.class)) as class_key, UPPER(TRIM(s.section)) as section_key, 
                SUM(CASE WHEN LOWER(TRIM(a.status)) = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN LOWER(TRIM(a.status)) = 'absent' THEN 1 ELSE 0 END) as absent
                FROM attendance a
                JOIN students s ON a.student_id = s.id 
                WHERE a.attendance_date = :today 
                GROUP BY UPPER(TRIM(s.class)), UPPER(TRIM(s.section))";

try {
    $stmt_summary = $pdo_att->prepare($sql_summary);
    $stmt_summary->execute(['today' => $today_date]);
    $summary_data = $stmt_summary->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $summary_data = [];
}

$section_stats = [];
// সর্বমোট হিসাবের জন্য ভেরিয়েবল
$grand_total_present = 0;
$grand_total_absent = 0;

foreach ($summary_data as $row) {
    $key = $row['class_key'] . '_' . $row['section_key'];
    $section_stats[$key] = $row;
    // টোটাল যোগ করা
    $grand_total_present += $row['present'];
    $grand_total_absent += $row['absent'];
}
?>

<style>
    .menu-card { transition: transform 0.2s; border: none; border-radius: 8px; color: #fff; }
    .menu-card:hover { transform: translateY(-5px); opacity: 0.9; }
    .card-title { font-size: 1.1rem; font-weight: bold; margin-bottom: 5px; }
    .card-text { font-size: 0.8rem; opacity: 0.9; }
    .table-total { background-color: #f8f9fa; border-top: 2px solid #dee2e6; }
</style>

<h2 class="mb-4 fw-bold">ড্যাশবোর্ড</h2>

<div class="row g-3 mb-5">
    <?php
    $menus = [
        ['title' => 'উপস্থিতি নিন', 'desc' => 'শিক্ষার্থীদের উপস্থিতি নিবন্ধন করুন', 'link' => 'take_attendance.php', 'bg' => '#007bff'],
        ['title' => 'ছাত্র রিপোর্ট', 'desc' => 'ছাত্রদের রিপোর্ট দেখুন', 'link' => 'student_report.php', 'bg' => '#ffc107', 'text' => 'text-dark'],
        ['title' => 'অনুপস্থিত রিপোর্ট', 'desc' => 'অনুপস্থিত ছাত্রদের রিপোর্ট দেখুন', 'link' => 'absent_report.php', 'bg' => '#dc3545'],
        ['title' => 'মাসিক জরিমানা রিপোর্ট', 'desc' => 'মাসভিত্তিক জরিমানার হিসাব দেখুন', 'link' => 'student_fine_report.php', 'bg' => '#212529'],
        ['title' => 'Student Add', 'desc' => 'নতুন ছাত্র যুক্ত করুন', 'link' => 'add_student.php', 'bg' => '#17a2b8'],
        ['title' => 'Manage Students', 'desc' => 'ছাত্রদের ম্যানেজ করুন', 'link' => 'manage_students.php', 'bg' => '#6c757d'],
        ['title' => 'Monthly Report', 'desc' => 'মাসিক রিপোর্ট', 'link' => 'monthly_report.php', 'bg' => '#0d6efd'],
        ['title' => 'Fugitive Report', 'desc' => 'পলাতক রিপোর্ট', 'link' => 'afternoon_attendance.php', 'bg' => '#0d6efd']
    ];
    foreach ($menus as $m): ?>
    <div class="col-md-3">
        <a href="<?php echo $m['link']; ?>" class="text-decoration-none">
            <div class="card menu-card shadow-sm h-100" style="background-color: <?php echo $m['bg']; ?>;">
                <div class="card-body text-center <?php echo $m['text'] ?? ''; ?>">
                    <div class="card-title"><?php echo $m['title']; ?></div>
                    <div class="card-text"><?php echo $m['desc']; ?></div>
                </div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h5 class="m-0 fw-bold text-primary">আজকের হাজিরা রিপোর্ট (<?php echo date('d M Y'); ?>)</h5>
        <span class="badge bg-danger">লাইভ</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover text-center align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>ক্লাস</th>
                        <th>সেকশন (Section)</th>
                        <th>C.TN (টিচার)</th> 
                        <th>স্ট্যাটাস</th>
                        <th>উপস্থিত</th>
                        <th>অনুপস্থিত</th>
                        <th>অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(!empty($all_sections)): ?>
                        <?php foreach ($all_sections as $row): ?>
                            <?php 
                                $cls_name = trim($row['class_name']);
                                $sec_name = trim($row['section_name']);
                                $key = strtoupper($cls_name) . '_' . strtoupper($sec_name);
                                $has_data = isset($section_stats[$key]);
                                
                                $present = $has_data ? $section_stats[$key]['present'] : '-';
                                $absent = $has_data ? $section_stats[$key]['absent'] : '-';
                            ?>
                            <tr>
                                <td class="fw-bold">Class <?php echo $cls_name; ?></td>
                                <td><span class="badge bg-light text-dark border"><?php echo $sec_name; ?></span></td>
                                <td class="text-primary fw-bold"><?php echo $row['teacher_name'] ?: 'N/A'; ?></td>
                                <td>
                                    <?php if ($has_data): ?>
                                        <span class="badge bg-success rounded-pill px-3">সম্পন্ন</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark rounded-pill px-3">পেন্ডিং</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-success fw-bold fs-5"><?php echo $present; ?></td>
                                <td class="text-danger fw-bold fs-5"><?php echo $absent; ?></td>
                                <td>
                                    <?php if (!$has_data): ?>
                                        <a href="take_attendance.php?class=<?php echo urlencode($cls_name); ?>&section=<?php echo urlencode($sec_name); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">হাজিরা</a>
                                    <?php else: ?>
                                        <a href="view_attendance.php?class=<?php echo urlencode($cls_name); ?>&section=<?php echo urlencode($sec_name); ?>&date=<?php echo $today_date; ?>" class="btn btn-outline-secondary btn-sm px-3">দেখুন</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="table-total">
                    <tr class="bg-dark text-white">
                        <td colspan="4" class="text-end fw-bold fs-5">সর্বমোট (Total):</td>
                        <td class="fw-bold fs-4 text-warning"><?php echo $grand_total_present; ?></td>
                        <td class="fw-bold fs-4 text-warning"><?php echo $grand_total_absent; ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php require '../footer.php'; ?>