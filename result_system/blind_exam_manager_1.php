<?php
// File: result_system/blind_exam_manager.php
// TEMP DEBUG VERSION - shows exact error instead of white page.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userType = strtolower(
    trim((string)(
        $_SESSION['user_type']
        ?? $_SESSION['role']
        ?? ''
    ))
);

if (!in_array($userType, ['admin', 'administrator'], true)) {
    http_response_code(403);
    die('Access Denied: Admin only.');
}

try {

    $dbConfig = __DIR__ . '/db_config.php';
    $helperFile = __DIR__ . '/blind_exam_helper.php';

    if (!file_exists($dbConfig)) {
        throw new RuntimeException(
            'db_config.php file not found: ' . $dbConfig
        );
    }

    require_once $dbConfig;

    if (!isset($pdo_result) || !($pdo_result instanceof PDO)) {
        throw new RuntimeException(
            '$pdo_result is missing or is not a PDO connection.'
        );
    }

    if (!isset($pdo_att) || !($pdo_att instanceof PDO)) {
        throw new RuntimeException(
            '$pdo_att is missing or is not a PDO connection.'
        );
    }

    if (!file_exists($helperFile)) {
        throw new RuntimeException(
            'blind_exam_helper.php file not found: ' . $helperFile
        );
    }

    require_once $helperFile;

    $requiredFunctions = [
        'blindAllowedSection',
        'blindGetSetting',
        'blindSetEnabled',
        'blindSetLocked',
        'blindGenerateSectionCodes',
        'blindGetAdminMapping',
        'blindSetSectionReveal',
    ];

    foreach ($requiredFunctions as $fn) {
        if (!function_exists($fn)) {
            throw new RuntimeException(
                "Required helper function missing: {$fn}()"
            );
        }
    }

    // Verify tables explicitly.
    $table1 = $pdo_result->query(
        "SHOW TABLES LIKE 'exam_blind_settings'"
    )->fetchColumn();

    $table2 = $pdo_result->query(
        "SHOW TABLES LIKE 'exam_blind_codes'"
    )->fetchColumn();

    if (!$table1) {
        throw new RuntimeException(
            "Table exam_blind_settings not found in the RESULT database used by db_config.php."
        );
    }

    if (!$table2) {
        throw new RuntimeException(
            "Table exam_blind_codes not found in the RESULT database used by db_config.php."
        );
    }

    $message = '';

    $examId = (int)($_REQUEST['exam_id'] ?? 0);
    $className = trim(
        (string)($_REQUEST['class_name'] ?? '10')
    );
    $sectionName = trim(
        (string)($_REQUEST['section_name'] ?? '')
    );

    if (
        isset($_POST['enable_blind'])
        && $examId > 0
    ) {
        blindSetEnabled(
            $pdo_result,
            $examId,
            $className,
            true
        );

        $message =
            "<div class='alert alert-success'>
                Blind Mode enabled.
            </div>";
    }

    if (
        isset($_POST['disable_blind'])
        && $examId > 0
    ) {
        blindSetEnabled(
            $pdo_result,
            $examId,
            $className,
            false
        );

        $message =
            "<div class='alert alert-warning'>
                Blind Mode disabled.
            </div>";
    }

    if (
        isset($_POST['generate_codes'])
        && $examId > 0
        && $sectionName !== ''
    ) {
        $created = blindGenerateSectionCodes(
            $pdo_result,
            $pdo_att,
            $examId,
            $className,
            $sectionName
        );

        $message =
            "<div class='alert alert-success'>
                {$created} new Code Number generated.
            </div>";
    }

    if (
        isset($_POST['lock_marks'])
        && $examId > 0
    ) {
        blindSetLocked(
            $pdo_result,
            $examId,
            $className,
            true
        );

        $message =
            "<div class='alert alert-danger'>
                Mark entry locked.
            </div>";
    }

    if (
        isset($_POST['unlock_marks'])
        && $examId > 0
    ) {
        blindSetLocked(
            $pdo_result,
            $examId,
            $className,
            false
        );

        $message =
            "<div class='alert alert-success'>
                Mark entry unlocked.
            </div>";
    }

    if (
        isset($_POST['reveal_mapping'])
        && $examId > 0
        && $sectionName !== ''
    ) {
        blindSetSectionReveal(
            $pdo_result,
            $examId,
            $className,
            $sectionName,
            true
        );

        $message =
            "<div class='alert alert-info'>
                Mapping revealed.
            </div>";
    }

    if (
        isset($_POST['hide_mapping'])
        && $examId > 0
        && $sectionName !== ''
    ) {
        blindSetSectionReveal(
            $pdo_result,
            $examId,
            $className,
            $sectionName,
            false
        );

        $message =
            "<div class='alert alert-secondary'>
                Mapping hidden.
            </div>";
    }

    $exams = $pdo_result->query(
        "SELECT *
         FROM exams
         ORDER BY id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $sections = [];

    $stmt = $pdo_att->prepare(
        "SELECT DISTINCT section
         FROM students
         WHERE TRIM(class) = ?
         ORDER BY section ASC"
    );

    $stmt->execute([$className]);

    foreach (
        $stmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        if (
            blindAllowedSection(
                $row['section']
            )
        ) {
            $sections[] =
                $row['section'];
        }
    }

    $setting = null;

    if ($examId > 0) {
        $setting = blindGetSetting(
            $pdo_result,
            $examId,
            $className
        );
    }

    $mapping = [];

    if (
        $examId > 0
        && $sectionName !== ''
    ) {
        $mapping = blindGetAdminMapping(
            $pdo_result,
            $pdo_att,
            $examId,
            $className,
            $sectionName
        );
    }

    include __DIR__ . '/header.php';

} catch (Throwable $e) {

    http_response_code(500);

    echo '<!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Blind Manager Error</title>
        <style>
            body{
                font-family:Arial,sans-serif;
                background:#f4f6f9;
                padding:30px;
            }
            .error-box{
                max-width:1000px;
                margin:30px auto;
                background:#fff;
                border-left:6px solid #dc3545;
                padding:25px;
                box-shadow:0 4px 15px rgba(0,0,0,.12);
            }
            pre{
                background:#111;
                color:#fff;
                padding:15px;
                overflow:auto;
                white-space:pre-wrap;
            }
        </style>
    </head>
    <body>
        <div class="error-box">
            <h2 style="color:#dc3545">
                Blind Exam Manager Error
            </h2>

            <p><b>Message:</b></p>

            <pre>'
            . htmlspecialchars(
                $e->getMessage(),
                ENT_QUOTES,
                'UTF-8'
            )
            . '</pre>

            <p><b>File:</b></p>

            <pre>'
            . htmlspecialchars(
                $e->getFile(),
                ENT_QUOTES,
                'UTF-8'
            )
            . '</pre>

            <p><b>Line:</b></p>

            <pre>'
            . (int)$e->getLine()
            . '</pre>
        </div>
    </body>
    </html>';

    exit;
}
?>

<style>
.blind-manager-card {
    border: 0;
    border-radius: 14px;
}

.blind-code {
    font-size: 18px;
    font-weight: 900;
    letter-spacing: 1px;
}

.blind-debug-ok {
    border-left: 5px solid #1cc88a;
}
</style>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="alert alert-success blind-debug-ok shadow-sm">
        <strong>System Check OK:</strong>
        DB connections, helper functions এবং Blind tables successfully loaded.
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="fas fa-user-secret text-primary"></i>
                Blind Test Code Management
            </h3>

            <small class="text-muted">
                Class 10 Blind Test — Anonymous Mark Entry
            </small>
        </div>

        <a
            href="admin_dashboard.php"
            class="btn btn-secondary"
        >
            Dashboard
        </a>

    </div>

    <?= $message ?>

    <div class="card shadow blind-manager-card mb-4">

        <div class="card-body">

            <form method="GET">

                <div class="row g-3">

                    <div class="col-md-5">

                        <label class="fw-bold">
                            Exam
                        </label>

                        <select
                            name="exam_id"
                            class="form-control"
                            required
                        >

                            <option value="">
                                Select Exam
                            </option>

                            <?php foreach ($exams as $exam): ?>

                                <option
                                    value="<?= (int)$exam['id'] ?>"
                                    <?= $examId === (int)$exam['id']
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= htmlspecialchars(
                                        (string)$exam['exam_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                    (<?= htmlspecialchars(
                                        (string)$exam['session_year'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2">

                        <label class="fw-bold">
                            Class
                        </label>

                        <input
                            type="text"
                            name="class_name"
                            value="10"
                            class="form-control"
                            readonly
                        >

                    </div>

                    <div class="col-md-3">

                        <label class="fw-bold">
                            Section
                        </label>

                        <select
                            name="section_name"
                            class="form-control"
                        >

                            <option value="">
                                Select Section
                            </option>

                            <?php foreach ($sections as $section): ?>

                                <option
                                    value="<?= htmlspecialchars(
                                        $section,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                    <?= $sectionName === $section
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= htmlspecialchars(
                                        $section,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2 d-flex align-items-end">

                        <button
                            class="btn btn-primary w-100 fw-bold"
                        >
                            Load
                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <?php if ($examId > 0): ?>

        <div class="card shadow blind-manager-card mb-4">

            <div class="card-body">

                <div class="row g-3 mb-3">

                    <div class="col-md-6">

                        <strong>
                            Blind Mode:
                        </strong>

                        <?php if (!empty($setting['enabled'])): ?>

                            <span class="badge bg-success">
                                ENABLED
                            </span>

                        <?php else: ?>

                            <span class="badge bg-secondary">
                                DISABLED
                            </span>

                        <?php endif; ?>

                    </div>

                    <div class="col-md-6">

                        <strong>
                            Mark Entry:
                        </strong>

                        <?php if (!empty($setting['marks_locked'])): ?>

                            <span class="badge bg-danger">
                                LOCKED
                            </span>

                        <?php else: ?>

                            <span class="badge bg-success">
                                OPEN
                            </span>

                        <?php endif; ?>

                    </div>

                </div>

                <form
                    method="POST"
                    class="d-flex flex-wrap gap-2"
                >

                    <input
                        type="hidden"
                        name="exam_id"
                        value="<?= $examId ?>"
                    >

                    <input
                        type="hidden"
                        name="class_name"
                        value="10"
                    >

                    <input
                        type="hidden"
                        name="section_name"
                        value="<?= htmlspecialchars(
                            $sectionName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >

                    <button
                        name="enable_blind"
                        class="btn btn-success"
                    >
                        Enable Blind Mode
                    </button>

                    <button
                        name="disable_blind"
                        class="btn btn-secondary"
                    >
                        Disable
                    </button>

                    <?php if ($sectionName !== ''): ?>

                        <button
                            name="generate_codes"
                            class="btn btn-primary"
                        >
                            Generate Code Numbers
                        </button>

                        <button
                            name="reveal_mapping"
                            class="btn btn-info"
                        >
                            Reveal Mapping
                        </button>

                        <button
                            name="hide_mapping"
                            class="btn btn-dark"
                        >
                            Hide Mapping
                        </button>

                    <?php endif; ?>

                    <button
                        name="lock_marks"
                        class="btn btn-danger"
                    >
                        Lock Mark Entry
                    </button>

                    <button
                        name="unlock_marks"
                        class="btn btn-warning"
                    >
                        Unlock
                    </button>

                </form>

            </div>

        </div>

    <?php endif; ?>

    <?php if ($sectionName !== ''): ?>

        <div class="card shadow blind-manager-card">

            <div class="card-header bg-dark text-white">

                <strong>
                    Code Mapping — Admin Only
                </strong>

            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-hover mb-0">

                    <thead class="table-light">

                        <tr>
                            <th>Code Number</th>
                            <th>Actual Roll</th>
                            <th>Student Name</th>
                            <th>Student ID</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($mapping)): ?>

                        <tr>

                            <td
                                colspan="4"
                                class="text-center text-muted py-4"
                            >
                                No code generated yet.
                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($mapping as $row): ?>

                            <tr>

                                <td class="blind-code text-primary">

                                    <?= htmlspecialchars(
                                        (string)$row['code_number'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                </td>

                                <?php if (!empty($row['is_revealed'])): ?>

                                    <td>
                                        <?= htmlspecialchars(
                                            (string)$row['roll_number'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            (string)$row['name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= (int)$row['student_id'] ?>
                                    </td>

                                <?php else: ?>

                                    <td
                                        colspan="3"
                                        class="text-muted"
                                    >
                                        Identity Hidden
                                    </td>

                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/footer.php'; ?>
