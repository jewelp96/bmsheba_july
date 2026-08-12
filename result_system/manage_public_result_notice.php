<?php
// result_system/manage_public_result_notice.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';

$role = strtolower(trim((string)($_SESSION['user_type'] ?? $_SESSION['role'] ?? '')));
if (!in_array($role, ['admin', 'administrator'], true)) {
    http_response_code(403);
    die('Access Denied');
}

if (empty($_SESSION['public_result_notice_csrf'])) {
    $_SESSION['public_result_notice_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['public_result_notice_csrf'];

function resultNoticeE($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function resultNoticeVerifyCsrf(): void
{
    $saved = (string)($_SESSION['public_result_notice_csrf'] ?? '');
    $posted = (string)($_POST['csrf_token'] ?? '');
    if ($saved === '' || $posted === '' || !hash_equals($saved, $posted)) {
        throw new RuntimeException('Invalid security token. Refresh the page and try again.');
    }
}

$message = '';
$messageType = 'success';
$editNotice = null;
$notices = [];

try {
    // Uses the existing result_notices table; this only protects a fresh database.
    $pdo_result->exec(
        "CREATE TABLE IF NOT EXISTS result_notices (
            id INT(11) NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            notice_text TEXT NOT NULL,
            publish_date DATETIME DEFAULT CURRENT_TIMESTAMP,
            status VARCHAR(20) DEFAULT 'active',
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        resultNoticeVerifyCsrf();
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $noticeText = trim((string)($_POST['notice_text'] ?? ''));
            $status = ((string)($_POST['status'] ?? 'active') === 'inactive') ? 'inactive' : 'active';

            if ($title === '' && $noticeText === '') {
                throw new RuntimeException('Please write a title or notice message.');
            }

            if ($id > 0) {
                $stmt = $pdo_result->prepare(
                    "UPDATE result_notices
                     SET title = ?, notice_text = ?, status = ?
                     WHERE id = ?"
                );
                $stmt->execute([$title, $noticeText, $status, $id]);
                $message = 'Notice updated successfully.';
            } else {
                $stmt = $pdo_result->prepare(
                    "INSERT INTO result_notices (title, notice_text, publish_date, status)
                     VALUES (?, ?, NOW(), ?)"
                );
                $stmt->execute([$title, $noticeText, $status]);
                $message = 'Notice published successfully.';
            }
        }

        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo_result->prepare(
                "UPDATE result_notices
                 SET status = IF(status='active','inactive','active')
                 WHERE id = ?"
            );
            $stmt->execute([$id]);
            $message = 'Notice status changed.';
        }

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo_result->prepare("DELETE FROM result_notices WHERE id = ?");
            $stmt->execute([$id]);
            $message = 'Notice deleted successfully.';
        }
    }

    if (isset($_GET['edit'])) {
        $stmt = $pdo_result->prepare("SELECT * FROM result_notices WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$_GET['edit']]);
        $editNotice = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $notices = $pdo_result->query(
        "SELECT * FROM result_notices ORDER BY publish_date DESC, id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $message = $e->getMessage();
    $messageType = 'danger';
    error_log('Result Notice Admin Error: ' . $e->getMessage());
}

include __DIR__ . '/header.php';
?>

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h3 class="mb-1"><i class="fas fa-bullhorn text-danger"></i> Public Result Notice Board</h3>
            <div class="text-muted">Manage notices shown above the public result search form.</div>
        </div>
        <a href="admin_dashboard.php" class="btn btn-dark"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= resultNoticeE($messageType) ?>"><?= resultNoticeE($message) ?></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-bold">
                    <i class="fas fa-pen"></i> <?= $editNotice ? 'Edit Notice' : 'Publish New Notice' ?>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= resultNoticeE($csrf) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?= (int)($editNotice['id'] ?? 0) ?>">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Title</label>
                            <input type="text" name="title" class="form-control" maxlength="255"
                                   value="<?= resultNoticeE($editNotice['title'] ?? '') ?>"
                                   placeholder="Example: Annual Result Notice">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Notice Message</label>
                            <textarea name="notice_text" class="form-control" rows="5"
                                      placeholder="Write the notice here..."><?= resultNoticeE($editNotice['notice_text'] ?? '') ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Status</label>
                            <select name="status" class="form-select">
                                <option value="active" <?= (($editNotice['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active - Show Publicly</option>
                                <option value="inactive" <?= (($editNotice['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive - Hide</option>
                            </select>
                        </div>

                        <button class="btn btn-primary w-100 fw-bold">
                            <i class="fas fa-save"></i> <?= $editNotice ? 'Update Notice' : 'Publish Notice' ?>
                        </button>

                        <?php if ($editNotice): ?>
                            <a href="manage_public_result_notice.php" class="btn btn-outline-secondary w-100 mt-2">Cancel Edit</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white fw-bold"><i class="fas fa-list"></i> Published Notices</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>ID</th><th>Notice</th><th>Status</th><th>Action</th></tr>
                            </thead>
                            <tbody>
                            <?php if (!$notices): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">No notice found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($notices as $notice): ?>
                                    <tr>
                                        <td><?= (int)$notice['id'] ?></td>
                                        <td>
                                            <div class="fw-bold"><?= resultNoticeE($notice['title']) ?></div>
                                            <div class="small text-muted"><?= nl2br(resultNoticeE($notice['notice_text'])) ?></div>
                                            <div class="small text-secondary mt-1"><?= resultNoticeE($notice['publish_date']) ?></div>
                                        </td>
                                        <td>
                                            <span class="badge <?= $notice['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>">
                                                <?= resultNoticeE(ucfirst($notice['status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-1">
                                                <a href="?edit=<?= (int)$notice['id'] ?>" class="btn btn-sm btn-warning">Edit</a>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= resultNoticeE($csrf) ?>">
                                                    <input type="hidden" name="action" value="toggle">
                                                    <input type="hidden" name="id" value="<?= (int)$notice['id'] ?>">
                                                    <button class="btn btn-sm btn-info"><?= $notice['status'] === 'active' ? 'Hide' : 'Show' ?></button>
                                                </form>
                                                <form method="POST" onsubmit="return confirm('Delete this notice?');">
                                                    <input type="hidden" name="csrf_token" value="<?= resultNoticeE($csrf) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int)$notice['id'] ?>">
                                                    <button class="btn btn-sm btn-danger">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>