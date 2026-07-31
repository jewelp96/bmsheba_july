<?php
// ১. সেশন ও কনফিগ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require '../config.php';
require 'sms_helper.php';

// ✅ Admin Login Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// ২. PHP Logic (মেসেজ হ্যান্ডলিং)
$msg = $_SESSION['msg'] ?? '';
$err = $_SESSION['err'] ?? '';
unset($_SESSION['msg'], $_SESSION['err']); // একবার পড়ার পর সেশন খালি করে দিবে

$action = $_GET['action'] ?? '';
$edit_teacher = null;

/* ===============================
    Add / Update Teacher
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_teacher'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $role     = 'teacher';
    $id       = $_POST['id'] ?? null;

    if ($id) {
        try {
            if (!empty($password)) {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET username=?, password=?, role=? WHERE id=?");
                $stmt->execute([$username, $hashed, $role, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET username=?, role=? WHERE id=?");
                $stmt->execute([$username, $role, $id]);
            }
            $_SESSION['msg'] = "শিক্ষকের তথ্য সফলভাবে আপডেট করা হয়েছে।";
            header("Location: manage_teachers.php");
            exit;
        } catch (PDOException $e) {
            $_SESSION['err'] = "আপডেট করতে সমস্যা হয়েছে।";
        }
    } else {
        if (!empty($password) && !empty($phone)) {
            try {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
                $stmt->execute([$username, $hashed, $role]);

                // SMS পাঠানোর লজিক
                $sms = "আপনার Teacher Account তৈরি হয়েছে।\nUsername: $username\nPassword: $password";
                sendSMS($phone, $sms);

                $_SESSION['msg'] = "নতুন শিক্ষক যুক্ত হয়েছে এবং SMS পাঠানো হয়েছে।";
                header("Location: manage_teachers.php");
                exit;
            } catch (PDOException $e) {
                $_SESSION['err'] = ($e->getCode() == 23000) ? "এই ইউজারনেমটি ইতিমধ্যে আছে।" : "ত্রুটি ঘটেছে।";
            }
        } else {
            $_SESSION['err'] = "পাসওয়ার্ড এবং ফোন নম্বর দিন।";
        }
    }
}

/* ===============================
    Delete Teacher
================================ */
if ($action === 'delete' && isset($_GET['id'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id=? AND role='teacher'");
        $stmt->execute([$_GET['id']]);
        $_SESSION['msg'] = "শিক্ষক মুছে ফেলা হয়েছে।";
        header("Location: manage_teachers.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['err'] = "মুছে ফেলতে সমস্যা হয়েছে।";
    }
}

// এডিট ডাটা আনা
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE id=? AND role='teacher'");
    $stmt->execute([$_GET['id']]);
    $edit_teacher = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Pagination & List Fetching
$limit = 10; 
$page = max((int)($_GET['page'] ?? 1), 1);
$offset = ($page - 1) * $limit;
$total_teachers = $pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher'")->fetchColumn();
$total_pages = ceil($total_teachers / $limit);
$stmt = $pdo->prepare("SELECT id, username FROM users WHERE role='teacher' ORDER BY id DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $limit, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

require 'header_admin.php';
?>

<div class="row">
    <div class="col-md-12 text-center">
        <div id="alert-wrapper" style="min-height: 60px;">
            <?php if ($msg): ?>
                <div class="alert alert-success shadow-sm auto-close-alert d-inline-block px-5"><?= htmlspecialchars($msg); ?></div>
            <?php endif; ?>
            <?php if ($err): ?>
                <div class="alert alert-danger shadow-sm auto-close-alert d-inline-block px-5"><?= htmlspecialchars($err); ?></div>
            <?php endif; ?>
        </div>

        <h2 class="mb-4">শিক্ষক পরিচালনা (Manage Teachers)</h2>

        <div class="card p-4 mb-5 shadow-sm text-start">
            <h4><?= $edit_teacher ? 'শিক্ষক আপডেট করুন' : 'নতুন শিক্ষক যুক্ত করুন'; ?></h4>
            <form method="post" class="row g-3">
                <?php if ($edit_teacher): ?>
                    <input type="hidden" name="id" value="<?= $edit_teacher['id']; ?>">
                <?php endif; ?>
                <div class="col-md-4">
                    <label class="form-label">ইউজারনেম</label>
                    <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($edit_teacher['username'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">পাসওয়ার্ড</label>
                    <input type="password" name="password" class="form-control" <?= $edit_teacher ? '' : 'required'; ?>>
                </div>
                <div class="col-md-4">
                    <label class="form-label">ফোন (SMS এর জন্য)</label>
                    <input type="text" name="phone" class="form-control" placeholder="88017...">
                </div>
                <div class="col-12 mt-3">
                    <button type="submit" class="btn btn-primary px-4" name="submit_teacher">
                        <?= $edit_teacher ? 'আপডেট করুন' : 'সেভ করুন'; ?>
                    </button>
                    <?php if ($edit_teacher): ?>
                        <a href="manage_teachers.php" class="btn btn-secondary">বাতিল</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-responsive shadow-sm">
            <table class="table table-bordered bg-white mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>ইউজারনেম</th>
                        <th class="text-center">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teachers as $t): ?>
                    <tr>
                        <td class="align-middle"><?= htmlspecialchars($t['username']); ?></td>
                        <td class="text-center">
                            <a href="?action=edit&id=<?= $t['id']; ?>" class="btn btn-sm btn-warning px-3">এডিট</a>
                            <a href="?action=delete&id=<?= $t['id']; ?>" class="btn btn-sm btn-danger px-3" onclick="return confirm('মুছে ফেলবেন?');">ডিলিট</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        </div>
</div>

<script>
    // ৩ সেকেন্ড পর মেসেজ উপরে উঠে উধাও হয়ে যাবে
    document.addEventListener("DOMContentLoaded", function() {
        const alerts = document.querySelectorAll('.auto-close-alert');
        alerts.forEach(function(alert) {
            setTimeout(function() {
                alert.style.transition = "all 0.8s ease";
                alert.style.opacity = "0";
                alert.style.transform = "translateY(-40px)"; // উপরে উঠে যাবে
                setTimeout(function() {
                    alert.remove();
                }, 800);
            }, 3000); // ৩ সেকেন্ড পর অ্যাকশন শুরু হবে
        });
    });
</script>

<?php require 'footer_admin.php'; ?>