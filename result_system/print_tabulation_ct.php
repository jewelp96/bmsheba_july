<?php
// File: result_system/print_tabulation_ct.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Production server-এ PHP error browser-এ দেখাবে না।
error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';

$my_id   = (int) $_SESSION['user_id'];
$my_name = (string) ($_SESSION['username'] ?? '');

$assigned_class   = '';
$assigned_section = '';
$assigned_group   = 'Common';
$exams            = [];
$page_error       = '';
$found            = false;

function tabulationE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {
    /*
     * Hardcoded school_result_db ব্যবহার করা হয়নি।
     * $pdo_result ইতিমধ্যে db_config.php থেকে সঠিক
     * XAMPP/cPanel result database-এর সঙ্গে connected।
     */
    $assignmentStmt = $pdo_result->prepare(
        "SELECT
            class_name,
            section_name,
            COALESCE(group_name, 'Common') AS group_name
         FROM class_teachers
         WHERE teacher_id = ?
         ORDER BY id DESC
         LIMIT 1"
    );

    $assignmentStmt->execute([$my_id]);
    $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);

    /*
     * পুরোনো data-তে teacher_id হিসেবে username save থাকলে
     * fallback query চালাবে।
     */
    if (!$assignment && $my_name !== '') {
        $legacyStmt = $pdo_result->prepare(
            "SELECT
                class_name,
                section_name,
                COALESCE(group_name, 'Common') AS group_name
             FROM class_teachers
             WHERE CAST(teacher_id AS CHAR) = ?
             ORDER BY id DESC
             LIMIT 1"
        );

        $legacyStmt->execute([$my_name]);
        $assignment = $legacyStmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($assignment) {
        $assigned_class   = trim((string) $assignment['class_name']);
        $assigned_section = trim((string) $assignment['section_name']);
        $assigned_group   = trim((string) ($assignment['group_name'] ?? 'Common'));
        $found            = true;
    }

    // Current Result DB থেকে exam list load হবে।
    $examStmt = $pdo_result->query(
        "SELECT id, exam_name
         FROM exams
         ORDER BY id DESC"
    );

    $exams = $examStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('print_tabulation_ct.php: ' . $e->getMessage());

    $page_error =
        'Tabulation panel load করা যায়নি। '
        . 'Database connection এবং class_teachers/exams table পরীক্ষা করুন।';
}

include __DIR__ . '/header_teacher.php';
?>

<div class="container mt-5 mb-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="card shadow border-0">
                <div class="card-header bg-success text-white text-center py-3">
                    <h4 class="m-0">
                        <i class="fas fa-table"></i>
                        ট্যাবুলেশন শিট প্রিন্ট
                    </h4>
                    <small>শ্রেণি শিক্ষকের প্যানেল</small>
                </div>

                <div class="card-body p-4">
                    <?php if ($page_error !== ''): ?>
                        <div class="alert alert-danger text-center shadow-sm">
                            <h5 class="fw-bold">
                                <i class="fas fa-exclamation-triangle"></i>
                                সমস্যা হয়েছে
                            </h5>
                            <p class="mb-0"><?= tabulationE($page_error) ?></p>
                        </div>

                    <?php elseif (!$found): ?>
                        <div class="alert alert-danger text-center shadow-sm">
                            <h4>
                                <i class="fas fa-exclamation-circle"></i>
                                অ্যাক্সেস ডিনাইড
                            </h4>
                            <p class="mb-0">
                                আপনি কোনো ক্লাসের শ্রেণি শিক্ষক হিসেবে নিযুক্ত নন।
                            </p>
                        </div>

                    <?php elseif (!$exams): ?>
                        <div class="alert alert-warning text-center shadow-sm">
                            <h5 class="fw-bold">কোনো পরীক্ষা পাওয়া যায়নি</h5>
                            <p class="mb-0">
                                Admin panel থেকে আগে Exam তৈরি করুন।
                            </p>
                        </div>

                    <?php else: ?>
                        <div class="text-center mb-4">
                            <h5 class="text-dark fw-bold">
                                স্বাগতম, <?= tabulationE($my_name) ?>!
                            </h5>

                            <div class="badge bg-primary text-white fs-6 p-2">
                                আপনার ক্লাস:
                                <?= tabulationE($assigned_class) ?>

                                | সেকশন:
                                <?= tabulationE($assigned_section) ?>

                                <?php if (
                                    $assigned_group !== ''
                                    && strcasecmp($assigned_group, 'Common') !== 0
                                ): ?>
                                    | গ্রুপ:
                                    <?= tabulationE($assigned_group) ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <form
                            action="view_result.php"
                            method="POST"
                            target="_blank"
                        >
                            <input
                                type="hidden"
                                name="class_name"
                                value="<?= tabulationE($assigned_class) ?>"
                            >

                            <input
                                type="hidden"
                                name="section_name"
                                value="<?= tabulationE($assigned_section) ?>"
                            >

                            <div class="mb-3">
                                <label class="form-label fw-bold">
                                    রেজাল্ট টাইপ
                                </label>

                                <select
                                    name="result_type"
                                    id="res_type"
                                    class="form-control form-select"
                                    onchange="togglePreviousExam()"
                                    required
                                >
                                    <option value="single">
                                        Single Exam
                                    </option>

                                    <option value="grand_final">
                                        Grand Final (Average)
                                    </option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold">
                                    বর্তমান পরীক্ষা
                                </label>

                                <select
                                    name="exam_id"
                                    class="form-control form-select"
                                    required
                                >
                                    <option value="">
                                        Select Exam
                                    </option>

                                    <?php foreach ($exams as $exam): ?>
                                        <option value="<?= tabulationE($exam['id']) ?>">
                                            <?= tabulationE($exam['exam_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div
                                class="mb-4"
                                id="prev_exam_div"
                                style="display:none;"
                            >
                                <label class="form-label fw-bold text-danger">
                                    পূর্বের পরীক্ষা (For Average)
                                </label>

                                <select
                                    name="prev_exam_id"
                                    id="prev_exam_id"
                                    class="form-control form-select"
                                >
                                    <option value="">
                                        Select Previous Exam
                                    </option>

                                    <?php foreach ($exams as $exam): ?>
                                        <option value="<?= tabulationE($exam['id']) ?>">
                                            <?= tabulationE($exam['exam_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="d-grid">
                                <button
                                    type="submit"
                                    name="search"
                                    class="btn btn-success fw-bold py-2"
                                >
                                    <i class="fas fa-file-alt"></i>
                                    ট্যাবুলেশন শিট দেখুন
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function togglePreviousExam() {
    const typeSelect = document.getElementById('res_type');
    const previousDiv = document.getElementById('prev_exam_div');
    const previousSelect = document.getElementById('prev_exam_id');

    if (!typeSelect || !previousDiv || !previousSelect) {
        return;
    }

    if (typeSelect.value === 'grand_final') {
        previousDiv.style.display = 'block';
        previousSelect.required = true;
    } else {
        previousDiv.style.display = 'none';
        previousSelect.required = false;
        previousSelect.value = '';
    }
}

document.addEventListener('DOMContentLoaded', togglePreviousExam);
</script>

<?php include __DIR__ . '/footer_teacher.php'; ?>