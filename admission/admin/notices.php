<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// ✅ Admin login check
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['user']['role'] !== 'Admin') {
    // লগিন পেজের পাথ ঠিক করা হলো
    header("Location: login.php");
    exit;
}

// ===================== Handle Form Submission =====================
$errors = [];
$success = "";

// Add Notice
if (isset($_POST['add_notice'])) {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);

    if (empty($title)) $errors[] = "Title is required.";
    if (empty($description)) $errors[] = "Description is required.";

    if (empty($errors)) {
        $stmt = $pdo->prepare("INSERT INTO notices (title, description) VALUES (?, ?)");
        if ($stmt->execute([$title, $description])) {
            $success = "Notice added successfully!";
        } else {
            $errors[] = "Failed to add notice.";
        }
    }
}

// Update Notice
if (isset($_POST['update_notice'])) {
    $notice_id = (int)$_POST['notice_id'];
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);

    if (empty($title)) $errors[] = "Title is required.";
    if (empty($description)) $errors[] = "Description is required.";

    if (empty($errors)) {
        $stmt = $pdo->prepare("UPDATE notices SET title=?, description=? WHERE id=?");
        if ($stmt->execute([$title, $description, $notice_id])) {
            $success = "Notice updated successfully!";
        } else {
            $errors[] = "Failed to update notice.";
        }
    }
}

// Delete Notice
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    $stmt = $pdo->prepare("DELETE FROM notices WHERE id=?");
    $stmt->execute([$delete_id]);
    header("Location: notices.php");
    exit;
}

// Fetch Notices
$stmt = $pdo->query("SELECT * FROM notices ORDER BY created_at DESC");
$notices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Logged-in admin info
$userName = $_SESSION['user']['name'] ?? 'Admin';
$userRole = $_SESSION['user']['role'] ?? 'Administrator';

// ১. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container mt-5">
    <h2 class="mb-4 text-primary"><i class="fas fa-bullhorn"></i> Manage Notices</h2>
    <p class="text-muted">Welcome, <strong><?= htmlspecialchars($userName) ?></strong> (<?= htmlspecialchars($userRole) ?>)</p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0"><?php foreach($errors as $err) echo "<li>$err</li>"; ?></ul>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $success ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow mb-5">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-plus-circle"></i> Add New Notice</h5>
        </div>
        <div class="card-body">
            <form method="post">
                <div class="mb-3">
                    <label class="form-label fw-bold">Title</label>
                    <input type="text" name="title" class="form-control" placeholder="Enter notice title..." required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Description</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Enter notice details..." required></textarea>
                </div>
                <button type="submit" name="add_notice" class="btn btn-success">
                    <i class="fas fa-save"></i> Publish Notice
                </button>
            </form>
        </div>
    </div>

    <h3 class="mb-3"><i class="fas fa-list-alt"></i> Notice Board</h3>
    <div class="card shadow">
        <div class="card-body p-0">
            <div class="table-responsive">
                <?php if ($notices): ?>
                    <table class="table table-striped table-hover mb-0 align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Title</th>
                                <th>Description</th>
                                <th>Date</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($notices as $notice): ?>
                                <tr>
                                    <td><?= $notice['id'] ?></td>
                                    <td class="fw-bold text-primary"><?= htmlspecialchars($notice['title']) ?></td>
                                    <td><?= htmlspecialchars($notice['description']) ?></td>
                                    <td><small class="text-muted"><?= date('d M Y', strtotime($notice['created_at'])) ?></small></td>
                                    <td class="text-center">
                                        <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#updateModal<?= $notice['id'] ?>">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <a href="notices.php?delete_id=<?= $notice['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this notice?')">
                                            <i class="fas fa-trash-alt"></i> Delete
                                        </a>
                                    </td>
                                </tr>

                                <div class="modal fade" id="updateModal<?= $notice['id'] ?>" tabindex="-1" aria-hidden="true">
                                  <div class="modal-dialog">
                                    <div class="modal-content">
                                      <form method="post">
                                        <div class="modal-header bg-warning">
                                          <h5 class="modal-title text-dark">Update Notice</h5>
                                          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                          <input type="hidden" name="notice_id" value="<?= $notice['id'] ?>">
                                          <div class="mb-3">
                                            <label class="form-label">Title</label>
                                            <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($notice['title']) ?>" required>
                                          </div>
                                          <div class="mb-3">
                                            <label class="form-label">Description</label>
                                            <textarea name="description" class="form-control" rows="3" required><?= htmlspecialchars($notice['description']) ?></textarea>
                                          </div>
                                        </div>
                                        <div class="modal-footer">
                                          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                          <button type="submit" name="update_notice" class="btn btn-primary">Update Notice</button>
                                        </div>
                                      </form>
                                    </div>
                                  </div>
                                </div>

                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="p-4 text-center text-muted">
                        <h5>No notices found.</h5>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php 
// ২. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>