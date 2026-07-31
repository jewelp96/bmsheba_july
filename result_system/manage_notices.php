<?php
// File: result_system/manage_notices.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !isset($_SESSION['user_id']) ||
    strtolower((string)($_SESSION['user_type'] ?? '')) !== 'admin'
) {
    header('Location: index.php');
    exit;
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';

if (empty($_SESSION['notice_csrf_token'])) {
    $_SESSION['notice_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['notice_csrf_token'];
$page_message = '';
$edit_notice = null;

function noticeEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function noticeDateForInput($value): string
{
    if (!$value) {
        return '';
    }

    $timestamp = strtotime((string)$value);

    return $timestamp
        ? date('Y-m-d\TH:i', $timestamp)
        : '';
}

function verifyNoticeCsrf(): void
{
    $token = (string)($_POST['csrf_token'] ?? '');

    if (
        empty($_SESSION['notice_csrf_token']) ||
        !hash_equals($_SESSION['notice_csrf_token'], $token)
    ) {
        throw new RuntimeException(
            'Security token invalid. Page refresh করে আবার চেষ্টা করুন।'
        );
    }
}

/*
|--------------------------------------------------------------------------
| Table auto-create
|--------------------------------------------------------------------------
*/
try {
    $pdo_result->exec(
        "CREATE TABLE IF NOT EXISTS dashboard_notices (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            start_at DATETIME NULL,
            end_at DATETIME NULL,
            status ENUM('active','inactive')
                NOT NULL DEFAULT 'active',
            priority TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_by BIGINT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_dashboard_notices_active
                (status, start_at, end_at, priority)
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci"
    );
} catch (Throwable $e) {
    error_log('Notice table: ' . $e->getMessage());

    $page_message =
        "<div class='alert alert-danger'>
            Notice table পাওয়া যায়নি।
            প্রথমে <b>add_dashboard_notices.sql</b> import করুন।
        </div>";
}

/*
|--------------------------------------------------------------------------
| Add / Update
|--------------------------------------------------------------------------
*/
if (isset($_POST['save_notice'])) {
    try {
        verifyNoticeCsrf();

        $notice_id = (int)($_POST['notice_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));
        $status = ($_POST['status'] ?? 'active') === 'inactive'
            ? 'inactive'
            : 'active';

        $priority = max(
            0,
            min(100, (int)($_POST['priority'] ?? 0))
        );

        $start_at_raw = trim((string)($_POST['start_at'] ?? ''));
        $end_at_raw = trim((string)($_POST['end_at'] ?? ''));

        $start_at = $start_at_raw !== ''
            ? date('Y-m-d H:i:s', strtotime($start_at_raw))
            : null;

        $end_at = $end_at_raw !== ''
            ? date('Y-m-d H:i:s', strtotime($end_at_raw))
            : null;

        if ($title === '' || $message === '') {
            throw new RuntimeException(
                'Title এবং Notice message অবশ্যই দিতে হবে।'
            );
        }

        if (mb_strlen($title, 'UTF-8') > 255) {
            throw new RuntimeException(
                'Title সর্বোচ্চ 255 character হতে পারবে।'
            );
        }

        if (
            $start_at !== null &&
            $end_at !== null &&
            strtotime($end_at) < strtotime($start_at)
        ) {
            throw new RuntimeException(
                'End date অবশ্যই Start date-এর পরে হতে হবে।'
            );
        }

        if ($notice_id > 0) {
            $stmt = $pdo_result->prepare(
                "UPDATE dashboard_notices
                 SET
                    title = ?,
                    message = ?,
                    start_at = ?,
                    end_at = ?,
                    status = ?,
                    priority = ?
                 WHERE id = ?"
            );

            $stmt->execute([
                $title,
                $message,
                $start_at,
                $end_at,
                $status,
                $priority,
                $notice_id,
            ]);

            $page_message =
                "<div class='alert alert-success'>
                    Notice update হয়েছে।
                </div>";
        } else {
            $stmt = $pdo_result->prepare(
                "INSERT INTO dashboard_notices
                    (
                        title,
                        message,
                        start_at,
                        end_at,
                        status,
                        priority,
                        created_by
                    )
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $title,
                $message,
                $start_at,
                $end_at,
                $status,
                $priority,
                (int)$_SESSION['user_id'],
            ]);

            $page_message =
                "<div class='alert alert-success'>
                    নতুন Notice প্রকাশিত হয়েছে।
                </div>";
        }

        $edit_notice = null;
    } catch (Throwable $e) {
        $page_message =
            "<div class='alert alert-danger'>"
            . noticeEscape($e->getMessage())
            . "</div>";
    }
}

/*
|--------------------------------------------------------------------------
| Toggle
|--------------------------------------------------------------------------
*/
if (isset($_POST['toggle_notice'])) {
    try {
        verifyNoticeCsrf();

        $notice_id = (int)($_POST['notice_id'] ?? 0);

        $stmt = $pdo_result->prepare(
            "UPDATE dashboard_notices
             SET status = IF(status = 'active', 'inactive', 'active')
             WHERE id = ?"
        );

        $stmt->execute([$notice_id]);

        $page_message =
            "<div class='alert alert-info'>
                Notice status পরিবর্তন হয়েছে।
            </div>";
    } catch (Throwable $e) {
        $page_message =
            "<div class='alert alert-danger'>"
            . noticeEscape($e->getMessage())
            . "</div>";
    }
}

/*
|--------------------------------------------------------------------------
| Delete
|--------------------------------------------------------------------------
*/
if (isset($_POST['delete_notice'])) {
    try {
        verifyNoticeCsrf();

        $notice_id = (int)($_POST['notice_id'] ?? 0);

        $stmt = $pdo_result->prepare(
            "DELETE FROM dashboard_notices WHERE id = ?"
        );

        $stmt->execute([$notice_id]);

        $page_message =
            "<div class='alert alert-danger'>
                Notice delete হয়েছে।
            </div>";
    } catch (Throwable $e) {
        $page_message =
            "<div class='alert alert-danger'>"
            . noticeEscape($e->getMessage())
            . "</div>";
    }
}

/*
|--------------------------------------------------------------------------
| Edit load
|--------------------------------------------------------------------------
*/
if (isset($_GET['edit_id'])) {
    try {
        $edit_id = (int)$_GET['edit_id'];

        $stmt = $pdo_result->prepare(
            "SELECT *
             FROM dashboard_notices
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([$edit_id]);
        $edit_notice = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $edit_notice = null;
    }
}

try {
    $notices = $pdo_result->query(
        "SELECT *
         FROM dashboard_notices
         ORDER BY priority DESC, id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $notices = [];
}

include __DIR__ . '/header.php';
?>

<style>
.notice-message-preview {
    max-width: 420px;
    white-space: normal;
    word-break: break-word;
}

.notice-form-card {
    position: sticky;
    top: 90px;
}
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    <?= $page_message ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold text-primary mb-1">
                <i class="fas fa-bullhorn"></i>
                Teacher Notice Management
            </h3>

            <p class="text-muted mb-0">
                সব Class Teacher ও Subject Teacher dashboard-এর
                scrolling notice নিয়ন্ত্রণ করুন।
            </p>
        </div>

        <a
            href="admin_dashboard.php"
            class="btn btn-dark"
        >
            <i class="fas fa-arrow-left"></i>
            Dashboard
        </a>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow border-0 notice-form-card">
                <div class="card-header bg-primary text-white">
                    <h5 class="m-0">
                        <i class="fas fa-edit"></i>
                        <?= $edit_notice
                            ? 'Notice Edit করুন'
                            : 'নতুন Notice তৈরি করুন' ?>
                    </h5>
                </div>

                <div class="card-body">
                    <form method="POST">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= noticeEscape($csrf_token) ?>"
                        >

                        <input
                            type="hidden"
                            name="notice_id"
                            value="<?= noticeEscape(
                                $edit_notice['id'] ?? ''
                            ) ?>"
                        >

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                Notice Title
                            </label>

                            <input
                                type="text"
                                name="title"
                                class="form-control"
                                maxlength="255"
                                value="<?= noticeEscape(
                                    $edit_notice['title'] ?? ''
                                ) ?>"
                                placeholder="জরুরি নোটিশ"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                Notice Message
                            </label>

                            <textarea
                                name="message"
                                class="form-control"
                                rows="5"
                                placeholder="Teacher dashboard-এ যে message চলবে..."
                                required
                            ><?= noticeEscape(
                                $edit_notice['message'] ?? ''
                            ) ?></textarea>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">
                                    Start Date
                                </label>

                                <input
                                    type="datetime-local"
                                    name="start_at"
                                    class="form-control"
                                    value="<?= noticeEscape(
                                        noticeDateForInput(
                                            $edit_notice['start_at'] ?? ''
                                        )
                                    ) ?>"
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">
                                    End Date
                                </label>

                                <input
                                    type="datetime-local"
                                    name="end_at"
                                    class="form-control"
                                    value="<?= noticeEscape(
                                        noticeDateForInput(
                                            $edit_notice['end_at'] ?? ''
                                        )
                                    ) ?>"
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">
                                    Status
                                </label>

                                <select
                                    name="status"
                                    class="form-select"
                                >
                                    <option
                                        value="active"
                                        <?= (
                                            ($edit_notice['status'] ?? 'active')
                                            === 'active'
                                        ) ? 'selected' : '' ?>
                                    >
                                        Active
                                    </option>

                                    <option
                                        value="inactive"
                                        <?= (
                                            ($edit_notice['status'] ?? '')
                                            === 'inactive'
                                        ) ? 'selected' : '' ?>
                                    >
                                        Inactive
                                    </option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">
                                    Priority
                                </label>

                                <input
                                    type="number"
                                    name="priority"
                                    class="form-control"
                                    min="0"
                                    max="100"
                                    value="<?= noticeEscape(
                                        $edit_notice['priority'] ?? 0
                                    ) ?>"
                                >

                                <small class="text-muted">
                                    বড় number আগে দেখাবে।
                                </small>
                            </div>
                        </div>

                        <div class="d-grid gap-2 mt-4">
                            <button
                                type="submit"
                                name="save_notice"
                                class="btn btn-success fw-bold"
                            >
                                <i class="fas fa-save"></i>
                                <?= $edit_notice
                                    ? 'Update Notice'
                                    : 'Publish Notice' ?>
                            </button>

                            <?php if ($edit_notice): ?>
                                <a
                                    href="manage_notices.php"
                                    class="btn btn-secondary"
                                >
                                    Cancel Edit
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow border-0">
                <div class="card-header bg-dark text-white">
                    <h5 class="m-0">
                        <i class="fas fa-list"></i>
                        Notice List
                    </h5>
                </div>

                <div class="card-body p-0 table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Notice</th>
                                <th>Status</th>
                                <th>Schedule</th>
                                <th width="170">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if ($notices): ?>
                                <?php foreach ($notices as $notice): ?>
                                    <tr>
                                        <td class="notice-message-preview">
                                            <div class="fw-bold text-primary">
                                                <?= noticeEscape($notice['title']) ?>
                                            </div>

                                            <div class="small">
                                                <?= nl2br(
                                                    noticeEscape($notice['message'])
                                                ) ?>
                                            </div>

                                            <span class="badge bg-secondary mt-2">
                                                Priority:
                                                <?= noticeEscape($notice['priority']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if ($notice['status'] === 'active'): ?>
                                                <span class="badge bg-success">
                                                    Active
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">
                                                    Inactive
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="small">
                                            <div>
                                                <b>Start:</b>
                                                <?= $notice['start_at']
                                                    ? noticeEscape(
                                                        date(
                                                            'd-M-Y h:i A',
                                                            strtotime($notice['start_at'])
                                                        )
                                                    )
                                                    : 'Now' ?>
                                            </div>

                                            <div>
                                                <b>End:</b>
                                                <?= $notice['end_at']
                                                    ? noticeEscape(
                                                        date(
                                                            'd-M-Y h:i A',
                                                            strtotime($notice['end_at'])
                                                        )
                                                    )
                                                    : 'No expiry' ?>
                                            </div>
                                        </td>

                                        <td>
                                            <a
                                                href="manage_notices.php?edit_id=<?= noticeEscape(
                                                    $notice['id']
                                                ) ?>"
                                                class="btn btn-warning btn-sm mb-1"
                                            >
                                                <i class="fas fa-edit"></i>
                                                Edit
                                            </a>

                                            <form
                                                method="POST"
                                                class="d-inline"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= noticeEscape(
                                                        $csrf_token
                                                    ) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="notice_id"
                                                    value="<?= noticeEscape(
                                                        $notice['id']
                                                    ) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="toggle_notice"
                                                    class="btn btn-info btn-sm mb-1"
                                                >
                                                    <i class="fas fa-power-off"></i>
                                                </button>
                                            </form>

                                            <form
                                                method="POST"
                                                class="d-inline"
                                                onsubmit="return confirm(
                                                    'এই Notice delete করবেন?'
                                                )"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= noticeEscape(
                                                        $csrf_token
                                                    ) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="notice_id"
                                                    value="<?= noticeEscape(
                                                        $notice['id']
                                                    ) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="delete_notice"
                                                    class="btn btn-danger btn-sm mb-1"
                                                >
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td
                                        colspan="4"
                                        class="text-center text-muted p-5"
                                    >
                                        কোনো Notice তৈরি করা হয়নি।
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>