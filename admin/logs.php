<?php
session_start();
// ১. পাথ কনফিগারেশন (এক ধাপ পেছনে গিয়ে config.php নেওয়া)
require '../config.php';

// ২. অ্যাডমিন এক্সেস চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'ইউজার লগইন হিস্ট্রি';

// ৩. লগ ডিলিট করার লজিক
if (isset($_GET['delete_id'])) {
    $stmt = $pdo->prepare("DELETE FROM login_logs WHERE id = ?");
    $stmt->execute([$_GET['delete_id']]);
    $_SESSION['success'] = "লগ সফলভাবে মুছে ফেলা হয়েছে।";
    header('Location: logs.php');
    exit;
}

// ৪. ডাটাবেস থেকে সব লগ নিয়ে আসা
$logs = $pdo->query("SELECT * FROM login_logs ORDER BY login_time DESC")->fetchAll(PDO::FETCH_ASSOC);

// ৫. অ্যাডমিন হেডার ইনক্লুড করা
require 'header_admin.php'; 
?>

<div class="container mt-4 main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="text-primary"><i class="fas fa-history"></i> ইউজার লগইন/লগআউট হিস্ট্রি</h3>
        <a href="admin_dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> ড্যাশবোর্ড
        </a>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th class="ps-4">ID</th>
                            <th>ইউজারনেম</th>
                            <th>লগইন সময়</th>
                            <th>লগআউট সময়</th>
                            <th class="text-center">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($logs)): foreach ($logs as $log): ?>
                            <tr>
                                <td class="ps-4 text-muted"><?= $log['id'] ?></td>
                                <td class="fw-bold text-primary">
                                    <i class="fas fa-user-circle"></i> <?= htmlspecialchars($log['username']) ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <i class="far fa-clock text-success"></i> <?= date('d M Y, h:i A', strtotime($log['login_time'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($log['logout_time']): ?>
                                        <span class="badge bg-light text-dark border">
                                            <i class="far fa-clock text-danger"></i> <?= date('d M Y, h:i A', strtotime($log['logout_time'])) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-soft-warning text-warning border border-warning">
                                            <i class="fas fa-spinner fa-spin"></i> সেশন সক্রিয়
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="logs.php?delete_id=<?= $log['id'] ?>" 
                                       class="btn btn-sm btn-outline-danger" 
                                       onclick="return confirm('আপনি কি নিশ্চিতভাবে এই লগটি মুছে ফেলতে চান?')">
                                        <i class="fas fa-trash-alt"></i> ডিলিট
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">কোনো লগইন রেকর্ড পাওয়া যায়নি।</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    .bg-soft-warning { background-color: #fff9e6; }
</style>

<?php 
// ৬. অ্যাডমিন ফুটার ইনক্লুড করা
require 'footer_admin.php'; 
?>