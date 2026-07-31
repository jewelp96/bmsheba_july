<?php
session_start();
require 'config.php';

// অথেন্টিকেশন চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    die('Access Denied');
}

// ইউআরএল থেকে ক্লাস সংগ্রহ
$class_name = isset($_GET['class']) ? $_GET['class'] : '';

if (empty($class_name)) {
    die('কোনো ক্লাস সিলেক্ট করা হয়নি।');
}

try {
    // শিক্ষার্থীরা যারা এই ক্লাসে আছে এবং তাদের বকেয়া জরিমানার হিসাব
    $sql = "SELECT 
                s.id, 
                s.name, 
                s.roll_number, 
                s.parent_phone,
                SUM(CASE WHEN a.fine_status = 'unpaid' THEN a.fine_amount ELSE 0 END) as individual_due,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as total_absent_days
            FROM students s
            LEFT JOIN attendance a ON s.id = a.student_id
            WHERE s.class = :class
            GROUP BY s.id
            HAVING individual_due > 0
            ORDER BY s.roll_number ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['class' => $class_name]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

require 'header_admin.php';
?>

<div class="container mt-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="class_report.php">ক্লাস রিপোর্ট</a></li>
            <li class="breadcrumb-item active">ক্লাস <?php echo htmlspecialchars($class_name); ?> - বিস্তারিত</li>
        </ol>
    </nav>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold text-dark">
                <i class="fas fa-users me-2 text-primary"></i> 
                ক্লাস <?php echo htmlspecialchars($class_name); ?> এর বকেয়া তালিকা
            </h5>
            <span class="badge bg-danger"><?php echo count($students); ?> জন শিক্ষার্থীর বকেয়া আছে</span>
        </div>
        
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>রোল</th>
                            <th>শিক্ষার্থীর নাম ও আইডি</th>
                            <th>অভিভাবকের ফোন</th>
                            <th class="text-center">মোট অনুপস্থিতি</th>
                            <th class="text-end">মোট বকেয়া জরিমানা</th>
                            <th class="text-center">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($students)): ?>
                            <?php foreach ($students as $row): ?>
                            <tr>
                                <td><span class="fw-bold"><?php echo htmlspecialchars($row['roll_number']); ?></span></td>
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($row['name']); ?></div>
                                    <small class="text-muted">ID: <?php echo htmlspecialchars($row['id']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($row['parent_phone']); ?></td>
                                <td class="text-center">
                                    <span class="badge rounded-pill bg-light text-dark border">
                                        <?php echo $row['total_absent_days']; ?> দিন
                                    </span>
                                </td>
                                <td class="text-end text-danger fw-bold">
                                    ৳<?php echo number_format($row['individual_due'], 2); ?>
                                </td>
                                <td class="text-center">
                                    <a href="sms_remind.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-paper-plane"></i> SMS পাঠান
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">এই ক্লাসে কোনো বকেয়া জরিমানা পাওয়া যায়নি।</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>