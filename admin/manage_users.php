<?php
session_start();
require '../config.php';

// ✅ ১. এডমিন চেক (লগইন ছাড়া ঢুকতে পারবে না)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$message = '';
$error = '';
$edit_user = null;

/* ------------------ ফরম হ্যান্ডলিং ------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ➕ নতুন ইউজার যোগ করা
    if (isset($_POST['add_user'])) {
        $username = trim($_POST['username']);
        $password = trim($_POST['password']);
        $role     = $_POST['role'];

        if ($username && $password) {
            // নাম ডুপ্লিকেট হচ্ছে কি না চেক করা
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetchColumn() > 0) {
                $error = "❌ এই ইউজারনেমটি ইতিমধ্যে ব্যবহৃত হচ্ছে!";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
                if ($stmt->execute([$username, $hash, $role])) {
                    $message = "✅ নতুন ইউজার সফলভাবে যোগ করা হয়েছে";
                } else {
                    $error = "❌ ইউজার যোগ করতে সমস্যা হয়েছে";
                }
            }
        } else {
            $error = "❌ ইউজারনেম এবং পাসওয়ার্ড আবশ্যক";
        }
    }

    // ✏️ ইউজার এডিট (নাম পরিবর্তন ফিক্স)
    if (isset($_POST['edit_user'])) {
        $user_id = $_POST['user_id'];
        $username = trim($_POST['username']);
        $role = $_POST['role'];

        if ($username) {
            // ১. অন্য কেউ এই নাম ব্যবহার করছে কি না চেক করা
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$username, $user_id]);
            
            if ($stmt->fetchColumn() > 0) {
                $error = "❌ এই ইউজারনেমটি অন্য একজন ব্যবহার করছেন!";
            } else {
                // ২. ডাটাবেস আপডেট কুয়েরি
                $stmt = $pdo->prepare("UPDATE users SET username=?, role=? WHERE id=?");
                
                if ($stmt->execute([$username, $role, $user_id])) {
                    
                    // ✅ ৩. ফিক্স: যদি এডমিন নিজের নাম পরিবর্তন করে, তবে সেশনও আপডেট হবে
                    if ($user_id == $_SESSION['user_id']) {
                        $_SESSION['username'] = $username;
                    }

                    // ৪. জাভাস্ক্রিপ্ট দিয়ে রিফ্রেশ (যাতে পরিবর্তন সাথে সাথে দেখা যায়)
                    echo "<script>
                            alert('✅ ইউজার আপডেট সফল হয়েছে! নতুন নাম: " . htmlspecialchars($username) . "');
                            window.location.href='manage_users.php';
                          </script>";
                    exit;

                } else {
                    $error = "❌ ডাটাবেস আপডেট ব্যর্থ হয়েছে";
                }
            }
        } else {
            $error = "❌ ইউজারনেম খালি রাখা যাবে না";
        }
    }

    // 🔑 পাসওয়ার্ড রিসেট
    if (isset($_POST['reset_password'])) {
        if (!empty($_POST['new_password'])) {
            $hash = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
            if ($stmt->execute([$hash, $_POST['user_id']])) {
                echo "<script>
                        alert('✅ পাসওয়ার্ড সফলভাবে রিসেট হয়েছে!');
                        window.location.href='manage_users.php';
                      </script>";
                exit;
            } else {
                $error = "❌ পাসওয়ার্ড রিসেট ব্যর্থ হয়েছে";
            }
        } else {
            $error = "❌ পাসওয়ার্ড খালি রাখা যাবে না";
        }
    }

    // ❌ ইউজার ডিলিট
    if (isset($_POST['delete_user'])) {
        // নিজেকে ডিলিট করা আটকানো
        if ($_POST['user_id'] == $_SESSION['user_id']) {
            $error = "❌ আপনি নিজেকে ডিলিট করতে পারবেন না!";
        } else {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id=?");
            if ($stmt->execute([$_POST['user_id']])) {
                $message = "🗑️ ইউজার ডিলিট করা হয়েছে";
            } else {
                $error = "❌ ডিলিট ব্যর্থ হয়েছে";
            }
        }
    }
}

/* ------------------ এডিট ডাটা লোড ------------------ */
if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$_GET['id']]);
    $edit_user = $stmt->fetch(PDO::FETCH_ASSOC);
}

/* ------------------ ইউজার লিস্ট ------------------ */
$users = $pdo->query("SELECT * FROM users ORDER BY role, username")->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   🔽 এডমিন হেডার
================================ */
require 'header_admin.php';
?>

<div class="container my-4">

    <h3 class="mb-3 text-primary"><i class="fas fa-users-cog"></i> ইউজার ম্যানেজমেন্ট</h3>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="card mb-4 shadow-sm border-primary">
        <div class="card-header bg-primary text-white">
            <?= $edit_user ? '✏️ ইউজার এডিট করুন' : '➕ নতুন ইউজার যোগ করুন'; ?>
        </div>
        <div class="card-body">
            <form method="POST" action="manage_users.php">
                <input type="hidden" name="<?= $edit_user ? 'edit_user' : 'add_user'; ?>" value="1">

                <?php if ($edit_user): ?>
                    <input type="hidden" name="user_id" value="<?= $edit_user['id']; ?>">
                <?php endif; ?>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">ইউজারনেম</label>
                        <input type="text" name="username" class="form-control"
                               value="<?= htmlspecialchars($edit_user['username'] ?? ''); ?>" required>
                    </div>

                    <?php if (!$edit_user): ?>
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">পাসওয়ার্ড</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <?php endif; ?>

                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">রোল (Role)</label>
                        <select name="role" class="form-select">
                            <option value="teacher" <?= ($edit_user['role'] ?? '') === 'teacher' ? 'selected' : ''; ?>>Teacher</option>
                            <option value="admin" <?= ($edit_user['role'] ?? '') === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        </select>
                    </div>
                </div>

                <div class="mt-2">
                    <button class="btn btn-success fw-bold">
                        <?= $edit_user ? '💾 আপডেট করুন' : '💾 সেভ করুন'; ?>
                    </button>

                    <?php if ($edit_user): ?>
                        <a href="manage_users.php" class="btn btn-secondary ms-2">বাতিল</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php if ($edit_user): ?>
    <div class="card mb-4 shadow-sm border-warning">
        <div class="card-header bg-warning text-dark fw-bold">🔑 পাসওয়ার্ড পরিবর্তন করুন (ঐচ্ছিক)</div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="reset_password" value="1">
                <input type="hidden" name="user_id" value="<?= $edit_user['id']; ?>">
                
                <div class="input-group">
                    <input type="password" name="new_password" class="form-control" placeholder="নতুন পাসওয়ার্ড লিখুন" required>
                    <button class="btn btn-dark fw-bold">পাসওয়ার্ড রিসেট</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">📋 বর্তমান ইউজার তালিকা</div>
        <div class="card-body table-responsive p-0">
            <table class="table table-bordered table-striped table-hover mb-0">
                <thead class="table-secondary">
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th width="180" class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= $u['id']; ?></td>
                        <td><?= htmlspecialchars($u['username']); ?></td>
                        <td>
                            <span class="badge <?= $u['role'] === 'admin' ? 'bg-danger' : 'bg-success'; ?>">
                                <?= ucfirst($u['role']); ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="?action=edit&id=<?= $u['id']; ?>" class="btn btn-sm btn-primary">
                                <i class="fas fa-edit"></i> Edit
                            </a>

                            <?php if ($u['id'] != $_SESSION['user_id']): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="delete_user" value="1">
                                <input type="hidden" name="user_id" value="<?= $u['id']; ?>">
                                <button onclick="return confirm('আপনি কি নিশ্চিত যে এই ইউজারকে ডিলিট করতে চান?')"
                                        class="btn btn-sm btn-danger">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </form>
                            <?php else: ?>
                                <button class="btn btn-sm btn-secondary" disabled>Delete</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php require 'footer_admin.php'; ?>