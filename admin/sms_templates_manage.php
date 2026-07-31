<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$page_title = "SMS Templates";

$message = '';
$message_type = 'success';

// Create table if not exists
try {
    $pdo->query("CREATE TABLE IF NOT EXISTS sms_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        body TEXT NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {
    $message_type = 'danger';
    $message = "❌ Table create error: " . $e->getMessage();
}

/* -----------------------------
   ADD TEMPLATE
------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_template'])) {

    $title = trim($_POST['title'] ?? '');
    $body  = trim($_POST['body'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($title === '' || $body === '') {
        $message_type = 'danger';
        $message = "❌ Title এবং Body দিতে হবে!";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO sms_templates (title, body, is_active) VALUES (?, ?, ?)");
            $stmt->execute([$title, $body, $is_active]);

            $message_type = 'success';
            $message = "✅ Template Added Successfully!";
        } catch (Exception $e) {
            $message_type = 'danger';
            $message = "❌ Insert Error: " . $e->getMessage();
        }
    }
}

/* -----------------------------
   UPDATE TEMPLATE
------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_template'])) {

    $id = (int)($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $body  = trim($_POST['body'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || $title === '' || $body === '') {
        $message_type = 'danger';
        $message = "❌ Invalid update data!";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE sms_templates SET title=?, body=?, is_active=? WHERE id=?");
            $stmt->execute([$title, $body, $is_active, $id]);

            $message_type = 'success';
            $message = "✅ Template Updated Successfully!";
        } catch (Exception $e) {
            $message_type = 'danger';
            $message = "❌ Update Error: " . $e->getMessage();
        }
    }
}

/* -----------------------------
   DELETE TEMPLATE
------------------------------*/
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    if ($id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM sms_templates WHERE id=?");
            $stmt->execute([$id]);

            $message_type = 'success';
            $message = "✅ Template Deleted!";
        } catch (Exception $e) {
            $message_type = 'danger';
            $message = "❌ Delete Error: " . $e->getMessage();
        }
    }
}

/* -----------------------------
   LOAD EDIT DATA
------------------------------*/
$edit_row = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    if ($eid > 0) {
        $stmt = $pdo->prepare("SELECT * FROM sms_templates WHERE id=? LIMIT 1");
        $stmt->execute([$eid]);
        $edit_row = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

/* -----------------------------
   LOAD LIST
------------------------------*/
$list = [];
$stmt = $pdo->query("SELECT * FROM sms_templates ORDER BY id DESC");
$list = $stmt->fetchAll(PDO::FETCH_ASSOC);

require 'header_admin.php';
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="text-primary mb-0">📩 SMS Templates</h3>
        <a href="bulk_sms.php" class="btn btn-outline-dark">⬅ Back</a>
    </div>

    <?php if($message): ?>
        <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <!-- Add/Edit Form -->
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <?= $edit_row ? "Edit Template" : "Add New Template" ?>
                </div>
                <div class="card-body">
                    <form method="post">

                        <?php if($edit_row): ?>
                            <input type="hidden" name="id" value="<?= (int)$edit_row['id'] ?>">
                        <?php endif; ?>

                        <div class="mb-2">
                            <label class="fw-bold small">Title</label>
                            <input type="text" name="title" class="form-control"
                                   value="<?= htmlspecialchars($edit_row['title'] ?? '') ?>" required>
                        </div>

                        <div class="mb-2">
                            <label class="fw-bold small">Message Body</label>
                            <textarea name="body" class="form-control" rows="6" required><?= htmlspecialchars($edit_row['body'] ?? '') ?></textarea>
                        </div>

                        <div class="form-check mb-3">
                            <input type="checkbox" class="form-check-input" name="is_active" id="active"
                                <?= (!isset($edit_row) || (int)($edit_row['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="active">Active</label>
                        </div>

                        <?php if($edit_row): ?>
                            <button type="submit" name="update_template" class="btn btn-primary w-100 fw-bold">
                                Update Template
                            </button>
                            <a href="sms_templates_manage.php" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
                        <?php else: ?>
                            <button type="submit" name="add_template" class="btn btn-success w-100 fw-bold">
                                Add Template
                            </button>
                        <?php endif; ?>

                    </form>
                </div>
            </div>
        </div>

        <!-- Template List -->
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-secondary text-white">
                    Template List (<?= count($list) ?>)
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-light text-center">
                            <tr>
                                <th>ID</th>
                                <th class="text-start">Title</th>
                                <th>Status</th>
                                <th style="width:170px;">Action</th>
                            </tr>
                        </thead>
                        <tbody class="text-center">
                            <?php if($list): foreach($list as $t): ?>
                                <tr>
                                    <td><?= (int)$t['id'] ?></td>
                                    <td class="text-start">
                                        <div class="fw-bold"><?= htmlspecialchars($t['title']) ?></div>
                                        <div class="small text-muted"><?= htmlspecialchars(mb_strimwidth($t['body'], 0, 70, "...")) ?></div>
                                    </td>
                                    <td>
                                        <?= ((int)$t['is_active']===1)
                                            ? "<span class='badge bg-success'>Active</span>"
                                            : "<span class='badge bg-secondary'>Inactive</span>"; ?>
                                    </td>
                                    <td>
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="sms_templates_manage.php?edit=<?= (int)$t['id'] ?>">Edit</a>

                                        <a class="btn btn-sm btn-outline-danger"
                                           href="sms_templates_manage.php?delete=<?= (int)$t['id'] ?>"
                                           onclick="return confirm('Delete this template?')">Delete</a>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4" class="py-4 text-muted">No templates found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>
