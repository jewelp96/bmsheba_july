<?php
// File: result_system/marksheet_present_adjustment.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userType = strtolower((string)($_SESSION['user_type'] ?? $_SESSION['role'] ?? 'teacher'));

if (
    $userType === 'admin'
    || $userType === 'administrator'
    || $userType === 'superadmin'
    || $userType === 'super_admin'
) {
    header('Location: admin_dashboard.php');
    exit;
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/marksheet_present_helper.php';

$teacherId = (int)$_SESSION['user_id'];
$username = trim((string)($_SESSION['username'] ?? ''));

$className = '';
$sectionName = '';
$groupName = 'Common';
$isClassTeacher = false;
$message = '';
$messageType = 'success';

try {
    $stmt = $pdo_result->prepare(
        "SELECT class_name, section_name, COALESCE(group_name, 'Common') AS group_name
         FROM class_teachers
         WHERE teacher_id = ?
         ORDER BY id DESC
         LIMIT 1"
    );
    $stmt->execute([$teacherId]);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$assignment && $username !== '') {
        $stmt = $pdo_result->prepare(
            "SELECT class_name, section_name, COALESCE(group_name, 'Common') AS group_name
             FROM class_teachers
             WHERE CAST(teacher_id AS CHAR) = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([$username]);
        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($assignment) {
        $className = trim((string)$assignment['class_name']);
        $sectionName = trim((string)$assignment['section_name']);
        $groupName = trim((string)$assignment['group_name']);
        $isClassTeacher = true;
    }
} catch (Throwable $e) {
    error_log('Present adjustment class teacher load: ' . $e->getMessage());
}

if (!$isClassTeacher) {
    http_response_code(403);
    die("<div style='max-width:700px;margin:70px auto;padding:30px;border:1px solid #ddd;border-left:6px solid #dc3545;font-family:Arial,sans-serif;'>
        <h3 style='color:#dc3545;'>Access Denied</h3>
        <p>এই page শুধুমাত্র assigned Class Teacher ব্যবহার করতে পারবেন।</p>
        <a href='teacher_dashboard.php'>Teacher Dashboard</a>
    </div>");
}

try {
    ensureMarksheetPresentAdjustmentTable($pdo_result);
} catch (Throwable $e) {
    die("<div style='max-width:760px;margin:70px auto;padding:30px;border:1px solid #ddd;border-left:6px solid #dc3545;font-family:Arial,sans-serif;'>
        <h3 style='color:#dc3545;'>Database Table Check Failed</h3>
        <p>marksheet_present_adjustments table পাওয়া বা verify করা যায়নি।</p>
    </div>");
}

if (empty($_SESSION['present_adjustment_csrf'])) {
    $_SESSION['present_adjustment_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = (string)$_SESSION['present_adjustment_csrf'];

$exams = [];
try {
    $examStmt = $pdo_result->query(
        "SELECT id, exam_name, session_year
         FROM exams
         ORDER BY session_year DESC, id DESC"
    );
    $exams = $examStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Present adjustment exams: ' . $e->getMessage());
}

$selectedExamId = (int)($_POST['exam_id'] ?? $_GET['exam_id'] ?? 0);
$isEditRequest = isset($_GET['edit']) && $_GET['edit'] === '1';
$extraDaysInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        $message = 'Security token invalid. Page reload করে আবার চেষ্টা করুন।';
        $messageType = 'danger';
    } elseif ($selectedExamId <= 0) {
        $message = 'একটি Exam নির্বাচন করুন।';
        $messageType = 'danger';
    } else {
        $rawExtraDays = trim((string)($_POST['extra_days'] ?? '0'));

        if ($rawExtraDays === '' || !preg_match('/^\d+$/', $rawExtraDays)) {
            $message = 'Extra Present Days অবশ্যই 0 বা positive পূর্ণসংখ্যা হতে হবে।';
            $messageType = 'danger';
        } else {
            $extraDays = (int)$rawExtraDays;

            if ($extraDays > 100) {
                $message = 'Extra Present Days 100-এর বেশি দেওয়া যাবে না।';
                $messageType = 'danger';
            } else {
                try {
                    $examCheck = $pdo_result->prepare(
                        "SELECT COUNT(*) FROM exams WHERE id = ?"
                    );
                    $examCheck->execute([$selectedExamId]);

                    if ((int)$examCheck->fetchColumn() === 0) {
                        throw new RuntimeException('Invalid exam selected.');
                    }

                    saveMarksheetExtraPresentDays(
                        $pdo_result,
                        $selectedExamId,
                        $className,
                        $sectionName,
                        $extraDays,
                        $teacherId
                    );

                    $message = 'Extra Present Days সফলভাবে save/update হয়েছে। Marksheet-এর Present সংখ্যার সঙ্গে এটি automatically যোগ হবে।';
                    $messageType = 'success';
                    $extraDaysInput = (string)$extraDays;
                } catch (Throwable $e) {
                    error_log('Present adjustment save: ' . $e->getMessage());
                    $isLocalDebug = in_array(($_SERVER['HTTP_HOST'] ?? ''), ['localhost', '127.0.0.1'], true);
                    $message = $isLocalDebug
                        ? 'Data save করা যায়নি: ' . $e->getMessage()
                        : 'Data save করা যায়নি। আবার চেষ্টা করুন।';
                    $messageType = 'danger';
                }
            }
        }
    }
}

if ($selectedExamId > 0 && $extraDaysInput === '') {
    $extraDaysInput = (string)getMarksheetExtraPresentDays(
        $pdo_result,
        $selectedExamId,
        $className,
        $sectionName
    );
}

$currentRows = [];
try {
    $extraColumn = markSheetPresentAdjustmentColumn($pdo_result);

    $historyStmt = $pdo_result->prepare(
        "SELECT
            mpa.exam_id,
            mpa.{$extraColumn} AS extra_days,
            mpa.updated_at,
            e.exam_name,
            e.session_year
         FROM marksheet_present_adjustments mpa
         INNER JOIN exams e ON e.id = mpa.exam_id
         WHERE TRIM(mpa.class_name) = TRIM(?)
           AND TRIM(mpa.section_name) = TRIM(?)
         ORDER BY e.session_year DESC, mpa.exam_id DESC"
    );
    $historyStmt->execute([$className, $sectionName]);
    $currentRows = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Present adjustment history: ' . $e->getMessage());
}

$selectedExamAlreadySaved = false;
if ($selectedExamId > 0) {
    foreach ($currentRows as $row) {
        if ((int)$row['exam_id'] === $selectedExamId) {
            $selectedExamAlreadySaved = true;
            break;
        }
    }
}

include __DIR__ . '/header_teacher.php';
?>

<div class="container mt-4 mb-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="fas fa-calendar-plus text-primary"></i>
                Marksheet Extra Present Days
            </h3>
            <p class="text-muted mb-0">
                Attendance Present-এর সঙ্গে exam/extra days যোগ করুন।
            </p>
        </div>

        <a href="teacher_dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Dashboard
        </a>
    </div>

    <div class="alert alert-info shadow-sm">
        <strong>Assigned Class:</strong>
        <?= htmlspecialchars($className, ENT_QUOTES, 'UTF-8') ?>
        &nbsp; | &nbsp;
        <strong>Section:</strong>
        <?= htmlspecialchars($sectionName, ENT_QUOTES, 'UTF-8') ?>
        <?php if ($groupName !== '' && strcasecmp($groupName, 'Common') !== 0): ?>
            &nbsp; | &nbsp;
            <strong>Group:</strong>
            <?= htmlspecialchars($groupName, ENT_QUOTES, 'UTF-8') ?>
        <?php endif; ?>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8') ?> shadow-sm">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 mb-4" id="edit-form">
        <div class="card-header bg-primary text-white fw-bold d-flex justify-content-between align-items-center">
            <span><?= $selectedExamAlreadySaved ? 'Edit Extra Present Days' : 'Set Extra Present Days' ?></span>
            <?php if ($selectedExamAlreadySaved): ?>
                <span class="badge bg-warning text-dark">EDIT MODE</span>
            <?php endif; ?>
        </div>
        <div class="card-body p-4">
            <form method="post" action="marksheet_present_adjustment.php#edit-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="row g-3 align-items-end">
                    <div class="col-md-7">
                        <label class="form-label fw-bold">Exam</label>
                        <select
                            name="exam_id"
                            class="form-select"
                            required
                            onchange="window.location='marksheet_present_adjustment.php?exam_id='+encodeURIComponent(this.value)+'#edit-form'"
                        >
                            <option value="">Select Exam</option>
                            <?php foreach ($exams as $exam): ?>
                                <?php $eid = (int)$exam['id']; ?>
                                <option value="<?= $eid ?>" <?= $selectedExamId === $eid ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$exam['exam_name'], ENT_QUOTES, 'UTF-8') ?>
                                    (<?= htmlspecialchars((string)$exam['session_year'], ENT_QUOTES, 'UTF-8') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold">Extra Present Days</label>
                        <input
                            type="number"
                            id="extra_days"
                            name="extra_days"
                            class="form-control"
                            min="0"
                            max="100"
                            step="1"
                            value="<?= htmlspecialchars($extraDaysInput !== '' ? $extraDaysInput : '0', ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>

                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn <?= $selectedExamAlreadySaved ? 'btn-warning' : 'btn-success' ?>">
                            <i class="fas fa-save"></i>
                            <?= $selectedExamAlreadySaved ? 'Update' : 'Save' ?>
                        </button>
                    </div>
                </div>
            </form>

            <div class="mt-3 small text-muted">
                উদাহরণ: Attendance DB-তে Present 22 এবং Extra Present Days 20 হলে Marksheet-এ Present দেখাবে 42।
                Working Days পরিবর্তন হবে না।
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white fw-bold">
            Saved Exam-wise Extra Days
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Exam</th>
                        <th width="180">Extra Days</th>
                        <th width="220">Last Update</th>
                        <th width="100">Edit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($currentRows)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">
                                এখনো কোনো Extra Present Days save করা হয়নি।
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($currentRows as $row): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars((string)$row['exam_name'], ENT_QUOTES, 'UTF-8') ?>
                                    (<?= htmlspecialchars((string)$row['session_year'], ENT_QUOTES, 'UTF-8') ?>)
                                </td>
                                <td class="fw-bold text-primary">
                                    <?= (int)$row['extra_days'] ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars((string)$row['updated_at'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td>
                                    <a
                                        href="marksheet_present_adjustment.php?exam_id=<?= (int)$row['exam_id'] ?>&edit=1#edit-form"
                                        class="btn btn-sm btn-outline-primary"
                                    >
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($isEditRequest && $selectedExamId > 0): ?>
<script>
window.addEventListener('load', function () {
    var form = document.getElementById('edit-form');
    var input = document.getElementById('extra_days');
    if (form) {
        form.scrollIntoView({behavior: 'smooth', block: 'center'});
    }
    if (input) {
        setTimeout(function () {
            input.focus();
            input.select();
        }, 350);
    }
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/footer_teacher.php'; ?>
