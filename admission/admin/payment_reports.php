<?php
session_start();

// ১. সিকিউরিটি চেক: লগিন না থাকলে লগিন পেজে পাঠাবে
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

// ডাটাবেস কানেকশন
require_once __DIR__ . '/../config/database.php';

// ২. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';

// ফিল্টার লজিক
$status_filter = $_GET['status'] ?? 'All';
$where_clause = "";

if ($status_filter != 'All') {
    $where_clause = "WHERE payment_status = '$status_filter'";
}

// ডাটা ফেচ করা
try {
    $sql = "SELECT * FROM students $where_clause ORDER BY id DESC";
    $stmt = $pdo->query($sql);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}
?>

<style>
    .badge-pending { background-color: #ffc107; color: #000; }
    .badge-completed { background-color: #198754; }
    .badge-failed { background-color: #dc3545; }
    .badge-unpaid { background-color: #6c757d; }
</style>

<div class="container mt-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3>📋 পেমেন্ট স্ট্যাটাস রিপোর্ট</h3>
        
        <div class="btn-group">
            <a href="payment_reports.php?status=All" class="btn btn-outline-primary <?= $status_filter == 'All' ? 'active' : '' ?>">All</a>
            <a href="payment_reports.php?status=Completed" class="btn btn-outline-success <?= $status_filter == 'Completed' ? 'active' : '' ?>">Paid</a>
            <a href="payment_reports.php?status=Pending" class="btn btn-outline-warning <?= $status_filter == 'Pending' ? 'active' : '' ?>">Pending</a>
            <a href="payment_reports.php?status=Failed" class="btn btn-outline-danger <?= $status_filter == 'Failed' ? 'active' : '' ?>">Failed</a>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>App No</th>
                            <th>Student Name</th>
                            <th>Mobile</th>
                            <th>Amount</th>
                            <th>Tran ID</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($students) > 0): ?>
                            <?php foreach ($students as $std): ?>
                                <?php 
                                    // স্ট্যাটাস অনুযায়ী ব্যাজ কালার সেট করা
                                    $badgeClass = 'badge-unpaid';
                                    if ($std['payment_status'] == 'Completed') $badgeClass = 'badge-completed';
                                    elseif ($std['payment_status'] == 'Pending') $badgeClass = 'badge-pending';
                                    elseif ($std['payment_status'] == 'Failed') $badgeClass = 'badge-failed';
                                ?>
                                <tr>
                                    <td><?= $std['id'] ?></td>
                                    <td><span class="fw-bold text-primary"><?= $std['application_no'] ?></span></td>
                                    <td><?= $std['student_name_en'] ?></td>
                                    <td><?= $std['guardian_mobile'] ?></td>
                                    <td>
                                        <?= $std['amount'] > 0 ? number_format($std['amount'], 2) . ' TK' : '-' ?>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?= $std['transaction_id'] ?? 'N/A' ?></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge rounded-pill <?= $badgeClass ?>">
                                            <?= ucfirst($std['payment_status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small><?= date('d M Y, h:i A', strtotime($std['created_at'])) ?></small>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted p-4">
                                    <h5>কোনো ডাটা পাওয়া যায়নি!</h5>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php 
// ৩. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>