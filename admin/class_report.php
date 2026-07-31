<?php
session_start();
require 'config.php';

// অথেন্টিকেশন চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    die('Access Denied');
}

try {
    // ১. ক্লাস অনুযায়ী সামারি কুয়েরি (বকেয়া এবং জরিমানা)
    $sql = "SELECT 
                class, 
                COUNT(DISTINCT student_id) as total_students,
                SUM(CASE WHEN fine_status = 'unpaid' THEN fine_amount ELSE 0 END) as total_fine_due,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as total_absences
            FROM attendance 
            GROUP BY class 
            ORDER BY CAST(class AS UNSIGNED) ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $class_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

require 'header_admin.php';
?>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <h3 class="fw-bold text-primary">📊 ক্লাসভিত্তিক বকেয়া ও জরিমানা রিপোর্ট</h3>
            <p class="text-muted">স্কুলের সকল ক্লাসের উপস্থিতিকালীন জরিমানার বর্তমান অবস্থা।</p>
        </div>
        <div class="col-md-4 text-end">
            <button onclick="window.print()" class="btn btn-outline-secondary">
                <i class="fas fa-print me-2"></i> প্রিন্ট রিপোর্ট
            </button>
        </div>
    </div>

    <div class="row g-3">
        <?php 
        $grand_total_fine = 0;
        foreach ($class_summary as $row): 
            $grand_total_fine += $row['total_fine_due'];
        ?>
        <div class="col-md-6 col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <h5 class="card-title mb-0">ক্লাস: <span class="text-primary"><?php echo htmlspecialchars($row['class']); ?></span></h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">মোট শিক্ষার্থী (অনুপস্থিত):</span>
                        <span class="fw-bold"><?php echo $row['total_students']; ?> জন</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">মোট অনুপস্থিতি রেকর্ড:</span>
                        <span class="fw-bold"><?php echo $row['total_absences']; ?> বার</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-bold">মোট পাওনা জরিমানা:</span>
                        <span class="h5 mb-0 fw-bold text-danger">৳<?php echo number_format($row['total_fine_due'], 2); ?></span>
                    </div>
                </div>
                <div class="card-footer bg-light border-0">
                    <a href="student_wise_details.php?class=<?php echo urlencode($row['class']); ?>" class="btn btn-sm btn-primary w-100">বিস্তারিত দেখুন</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card mt-5 border-0 shadow-sm bg-primary text-white">
        <div class="card-body p-4 text-center">
            <h4 class="mb-1">পুরো স্কুলের মোট বকেয়া জরিমানা</h4>
            <div class="display-5 fw-bold">৳<?php echo number_format($grand_total_fine, 2); ?></div>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>