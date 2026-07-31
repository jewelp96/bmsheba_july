<?php
session_start();
require '../config.php';

// ১. শুধুমাত্র অ্যাডমিন এক্সেস চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$page_title = 'জরিমানা সেটিংস';

// --- ২. অ্যাকশন হ্যান্ডলিং ---

// ক) নতুন রুল যুক্ত করা (CREATE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_new_rule'])) {
    $class_group = trim($_POST['new_class_group']);
    $morning = $_POST['new_morning_fine'];
    $afternoon = $_POST['new_afternoon_fine'];

    if (!empty($class_group)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO fine_setting (class_group, morning_fine, afternoon_fine, updated_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$class_group, $morning, $afternoon]);
            $_SESSION['success'] = "নতুন রুল সফলভাবে যুক্ত হয়েছে!";
        } catch (Exception $e) {
            $_SESSION['error'] = "ত্রুটি: রুল যুক্ত করা যায়নি (সম্ভবত ডুপ্লিকেট নাম)।";
        }
    }
    header("Location: fine_setting.php");
    exit;
}

// খ) বিদ্যমান রুল আপডেট করা (UPDATE - Bulk)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    try {
        $pdo->beginTransaction();
        foreach ($_POST['id'] as $index => $id) {
            $morning = $_POST['morning_fine'][$index];
            $afternoon = $_POST['afternoon_fine'][$index];
            
            $up = $pdo->prepare("UPDATE fine_setting SET morning_fine = ?, afternoon_fine = ?, updated_at = NOW() WHERE id = ?");
            $up->execute([$morning, $afternoon, $id]);
        }
        $pdo->commit();
        $_SESSION['success'] = "সকল সেটিংস সফলভাবে আপডেট করা হয়েছে!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "আপডেট ত্রুটি: " . $e->getMessage();
    }
    header("Location: fine_setting.php");
    exit;
}

// গ) রুল ডিলিট করা (DELETE)
if (isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    try {
        $del = $pdo->prepare("DELETE FROM fine_setting WHERE id = ?");
        $del->execute([$id]);
        $_SESSION['success'] = "রুলটি ডিলিট করা হয়েছে!";
    } catch (Exception $e) {
        $_SESSION['error'] = "ডিলিট করা সম্ভব হয়নি।";
    }
    header("Location: fine_setting.php");
    exit;
}

// ৪. বর্তমান সেটিংস লোড করা (READ)
$stmt = $pdo->query("SELECT * FROM fine_setting ORDER BY id ASC");
$current_settings = $stmt->fetchAll(PDO::FETCH_ASSOC);

require 'header_admin.php'; 
?>

<style>
    /* মোবাইল রেসপনসিভ ডিজাইন ফিক্স */
    .fine-input {
        min_width: 80px;
        text-align: center;
        font-weight: bold;
        border: 1px solid #ced4da;
    }
    .fine-input:focus {
        background-color: #f0f8ff;
        border-color: #80bdff;
    }
    .table td {
        vertical_align: middle;
    }
    @media (max-width: 768px) {
        .card-header h5 { font-size: 1rem; }
        .btn-sm-mobile { padding: 5px 10px; font-size: 0.8rem; }
    }
</style>

<div class="container py-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="text-primary m-0"><i class="fas fa-cog fa-spin"></i> জরিমানা সেটিংস</h3>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addModal">
            <i class="fas fa-plus-circle"></i> নতুন রুল যুক্ত করুন
        </button>
    </div>

    <?php if (!empty($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?= $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['error'])): ?>
        <div class="alert alert-danger shadow-sm">
            <i class="fas fa-exclamation-triangle me-2"></i> <?= $_SESSION['error']; unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <div class="card shadow border-0 rounded-3">
        <div class="card-header bg-primary text-white py-3">
            <h5 class="mb-0"><i class="fas fa-list-alt me-2"></i>বর্তমান ক্লাসের তালিকা ও জরিমানার হার</h5>
        </div>
        <div class="card-body p-0">
            <form method="POST">
                <div class="table-responsive">
                    <table class="table table-hover table-striped mb-0 text-center">
                        <thead class="table-dark text-nowrap">
                            <tr>
                                <th class="text-start ps-4">ক্লাস গ্রুপ / সেকশন</th>
                                <th>সকালের জরিমানা (৳)</th>
                                <th>বিকেলের জরিমানা (৳)</th>
                                <th>অ্যাকশন</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($current_settings)): ?>
                                <tr><td colspan="4" class="py-4 text-muted">কোনো ডাটা পাওয়া যায়নি। নতুন রুল যুক্ত করুন।</td></tr>
                            <?php else: ?>
                                <?php foreach ($current_settings as $index => $row): ?>
                                <tr>
                                    <td class="text-start ps-4 fw-bold text-dark text-nowrap">
                                        <?= htmlspecialchars($row['class_group']); ?>
                                        <input type="hidden" name="id[]" value="<?= $row['id']; ?>">
                                    </td>
                                    <td>
                                        <input type="number" class="form-control fine-input mx-auto" name="morning_fine[]" 
                                               value="<?= $row['morning_fine']; ?>" required min="0">
                                    </td>
                                    <td>
                                        <input type="number" class="form-control fine-input mx-auto" name="afternoon_fine[]" 
                                               value="<?= $row['afternoon_fine']; ?>" required min="0">
                                    </td>
                                    <td>
                                        <a href="?delete_id=<?= $row['id']; ?>" class="btn btn-outline-danger btn-sm" 
                                           onclick="return confirm('আপনি কি নিশ্চিত যে এই রুলটি ডিলিট করতে চান?');">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if(!empty($current_settings)): ?>
                <div class="card-footer bg-white py-3 text-end">
                    <button type="submit" name="update_settings" class="btn btn-primary px-4 fw-bold shadow">
                        <i class="fas fa-save me-2"></i> পরিবর্তন সেভ করুন
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="addModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>নতুন রুল যুক্ত করুন</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">ক্লাস গ্রুপ / সেকশন নাম:</label>
                        <input type="text" name="new_class_group" class="form-control" placeholder="যেমন: SSC-A3 বা 11-12" required>
                        <small class="text-muted">অনন্য নাম ব্যবহার করুন (Unique Name)</small>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label fw-bold">সকালের জরিমানা:</label>
                            <div class="input-group">
                                <span class="input-group-text">৳</span>
                                <input type="number" name="new_morning_fine" class="form-control" value="0" min="0" required>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label fw-bold">বিকেলের জরিমানা:</label>
                            <div class="input-group">
                                <span class="input-group-text">৳</span>
                                <input type="number" name="new_afternoon_fine" class="form-control" value="0" min="0" required>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">বন্ধ করুন</button>
                    <button type="submit" name="add_new_rule" class="btn btn-success"><i class="fas fa-save me-1"></i> যুক্ত করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>