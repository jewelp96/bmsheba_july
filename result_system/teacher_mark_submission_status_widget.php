teacher_mark_submission_status_widget.php


<?php
// File: result_system/teacher_mark_submission_status_widget.php
// Responsive Teacher Mark Submission Status
// Works both as dashboard include and as direct page.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
        header('Location: login.php');
        exit;
    }

    return;
}

if (!isset($pdo_result) || !($pdo_result instanceof PDO)
    || !isset($pdo_att) || !($pdo_att instanceof PDO)) {
    require_once __DIR__ . '/db_config.php';
}

$tmwTeacherId = (int)($_SESSION['user_id'] ?? 0);
$tmwExamId = isset($_GET['mark_status_exam'])
    ? (int)$_GET['mark_status_exam']
    : 0;

$tmwExams = [];
$tmwRows = [];
$tmwError = '';

/*
|--------------------------------------------------------------------------
| Detect whether this file is opened directly or included in dashboard
|--------------------------------------------------------------------------
*/
$tmwDirectPage = (
    basename($_SERVER['SCRIPT_FILENAME'] ?? '')
    === basename(__FILE__)
);

if ($tmwDirectPage) {
    include __DIR__ . '/header_teacher.php';
}

function tmwE($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function tmwClassNo(string $className): int
{
    return preg_match('/\d+/', $className, $m)
        ? (int)$m[0]
        : 0;
}

function tmwIsAgriculture(string $subjectName): bool
{
    $name = strtolower(trim($subjectName));

    return strpos($name, 'agri') !== false
        || strpos($name, 'agriculture') !== false;
}

function tmwExpectedStudentIds(
    PDO $pdoAtt,
    string $className,
    string $sectionName,
    int $subjectId,
    string $subjectName
): array {
    $stmt = $pdoAtt->prepare(
        "SELECT id, optional_subject_id
         FROM students
         WHERE class = ? AND section = ?
         ORDER BY CAST(roll_number AS UNSIGNED), roll_number"
    );

    $stmt->execute([
        $className,
        $sectionName
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$students) {
        return [];
    }

    if (
        in_array(tmwClassNo($className), [9, 10], true)
        && tmwIsAgriculture($subjectName)
    ) {
        $optionalStudents = array_filter(
            $students,
            static function (array $row) use ($subjectId): bool {
                return (int)($row['optional_subject_id'] ?? 0)
                    === $subjectId;
            }
        );

        if ($optionalStudents) {
            return array_map(
                'intval',
                array_column(
                    array_values($optionalStudents),
                    'id'
                )
            );
        }
    }

    return array_map(
        'intval',
        array_column($students, 'id')
    );
}

function tmwSubmittedCount(
    PDO $pdoResult,
    int $examId,
    int $subjectId,
    array $studentIds
): int {
    if (!$studentIds) {
        return 0;
    }

    $studentIds = array_values(
        array_unique(
            array_map('intval', $studentIds)
        )
    );

    $placeholders = implode(
        ',',
        array_fill(0, count($studentIds), '?')
    );

    /*
     * Important:
     * all-zero placeholder marks rows are NOT submitted.
     * Any non-zero mark or Absent (-1) counts as submitted.
     */
    $sql = "SELECT COUNT(DISTINCT student_id)
            FROM marks
            WHERE exam_id = ?
              AND subject_id = ?
              AND student_id IN ($placeholders)
              AND (
                    mcq_mark <> 0
                 OR written_mark <> 0
                 OR practical_mark <> 0
                 OR total_mark <> 0
              )";

    $stmt = $pdoResult->prepare($sql);

    $stmt->execute(
        array_merge(
            [$examId, $subjectId],
            $studentIds
        )
    );

    return (int)$stmt->fetchColumn();
}

try {
    $examStmt = $pdo_result->query(
        "SELECT id, exam_name, session_year
         FROM exams
         ORDER BY id DESC"
    );

    $tmwExams = $examStmt->fetchAll(PDO::FETCH_ASSOC);

    if ($tmwExamId <= 0 && $tmwExams) {
        $tmwExamId = (int)$tmwExams[0]['id'];
    }

    $assignStmt = $pdo_result->prepare(
        "SELECT
            st.class_name,
            st.section_name,
            st.subject_id,
            s.subject_name
         FROM subject_teachers st
         INNER JOIN subjects s
            ON s.id = st.subject_id
         WHERE st.teacher_id = ?
         ORDER BY
            CAST(st.class_name AS UNSIGNED),
            st.section_name,
            s.subject_name"
    );

    $assignStmt->execute([$tmwTeacherId]);

    foreach (
        $assignStmt->fetchAll(PDO::FETCH_ASSOC)
        as $assignment
    ) {
        $studentIds = tmwExpectedStudentIds(
            $pdo_att,
            (string)$assignment['class_name'],
            (string)$assignment['section_name'],
            (int)$assignment['subject_id'],
            (string)$assignment['subject_name']
        );

        $expected = count($studentIds);

        $submitted = $tmwExamId > 0
            ? tmwSubmittedCount(
                $pdo_result,
                $tmwExamId,
                (int)$assignment['subject_id'],
                $studentIds
            )
            : 0;

        $pending = max(
            0,
            $expected - $submitted
        );

        if ($expected <= 0) {
            $status = 'No Students';
            $statusClass = 'secondary';
            $barClass = 'bg-secondary';
            $icon = 'fa-user-slash';
        } elseif ($submitted <= 0) {
            $status = 'Pending';
            $statusClass = 'danger';
            $barClass = 'bg-danger';
            $icon = 'fa-clock';
        } elseif ($submitted >= $expected) {
            $status = 'Done';
            $statusClass = 'success';
            $barClass = 'bg-success';
            $icon = 'fa-check-circle';
        } else {
            $status = 'Partial';
            $statusClass = 'warning';
            $barClass = 'bg-warning';
            $icon = 'fa-hourglass-half';
        }

        $percent = $expected > 0
            ? min(
                100,
                (int)round(
                    ($submitted / $expected) * 100
                )
            )
            : 0;

        $assignment['expected'] = $expected;
        $assignment['submitted'] = $submitted;
        $assignment['pending'] = $pending;
        $assignment['status'] = $status;
        $assignment['status_class'] = $statusClass;
        $assignment['bar_class'] = $barClass;
        $assignment['percent'] = $percent;
        $assignment['icon'] = $icon;

        $tmwRows[] = $assignment;
    }
} catch (Throwable $e) {
    $tmwError = $e->getMessage();

    error_log(
        'Teacher Mark Status Widget: '
        . $e->getMessage()
    );
}

$tmwDone = 0;
$tmwPartial = 0;
$tmwPending = 0;

foreach ($tmwRows as $row) {
    if ($row['status'] === 'Done') {
        $tmwDone++;
    } elseif ($row['status'] === 'Partial') {
        $tmwPartial++;
    } elseif ($row['status'] === 'Pending') {
        $tmwPending++;
    }
}
?>

<style>
.teacher-mark-status-wrapper {
    max-width: 1200px;
    margin-left: auto;
    margin-right: auto;
}

.teacher-mark-status-card {
    border: 0;
    border-radius: 16px;
    overflow: hidden;
    background: #fff;
}

.teacher-mark-status-header {
    background: linear-gradient(135deg, #0d6efd, #4f46e5);
    color: #fff;
    padding: 18px 20px;
}

.teacher-mark-status-title {
    font-size: 20px;
    font-weight: 800;
    margin: 0;
}

.teacher-mark-status-subtitle {
    opacity: .9;
    font-size: 13px;
}

.teacher-mark-exam-select {
    min-width: 230px;
}

.teacher-mark-summary-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 7px 10px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 12px;
}

.teacher-mark-status-table {
    min-width: 820px;
}

.teacher-mark-status-table th {
    white-space: nowrap;
    font-size: 13px;
    background: #f8fafc;
}

.teacher-mark-status-table td {
    vertical-align: middle;
}

.teacher-mark-status-progress {
    height: 9px;
    border-radius: 999px;
    overflow: hidden;
    background: #e9ecef;
}

.teacher-mark-status-pill {
    min-width: 92px;
    padding: 7px 10px;
    border-radius: 999px;
    font-size: 12px;
}

.teacher-mark-mobile-list {
    display: none;
}

.teacher-mark-mobile-item {
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    background: #fff;
    padding: 14px;
    margin-bottom: 12px;
}

.teacher-mark-mobile-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 12px;
}

.teacher-mark-mobile-subject {
    font-weight: 800;
    color: #0d6efd;
    font-size: 16px;
}

.teacher-mark-mobile-meta {
    color: #6b7280;
    font-size: 13px;
    margin-top: 2px;
}

.teacher-mark-mobile-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
    margin-bottom: 12px;
}

.teacher-mark-mobile-stat {
    text-align: center;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #edf0f3;
    padding: 9px 5px;
}

.teacher-mark-mobile-stat strong {
    display: block;
    font-size: 17px;
}

.teacher-mark-mobile-stat span {
    display: block;
    font-size: 10px;
    color: #6b7280;
    text-transform: uppercase;
    margin-top: 2px;
}

.teacher-mark-status-note {
    background: #f8fafc;
    border-top: 1px solid #e5e7eb;
    font-size: 12px;
    color: #6b7280;
    padding: 12px 16px;
}

@media (max-width: 767.98px) {
    .teacher-mark-status-wrapper {
        padding-left: 10px;
        padding-right: 10px;
    }

    .teacher-mark-status-header {
        padding: 15px;
    }

    .teacher-mark-status-title {
        font-size: 18px;
    }

    .teacher-mark-status-header-row {
        display: block !important;
    }

    .teacher-mark-exam-form {
        width: 100%;
        margin-top: 12px;
    }

    .teacher-mark-exam-select {
        width: 100%;
        min-width: 0;
    }

    .teacher-mark-desktop-table {
        display: none;
    }

    .teacher-mark-mobile-list {
        display: block;
        padding: 12px;
        background: #f8fafc;
    }

    .teacher-mark-summary-row {
        margin-top: 10px;
    }
}

@media (max-width: 390px) {
    .teacher-mark-mobile-stats {
        gap: 5px;
    }

    .teacher-mark-mobile-stat {
        padding: 8px 3px;
    }

    .teacher-mark-mobile-stat strong {
        font-size: 15px;
    }

    .teacher-mark-status-pill {
        min-width: auto;
    }
}
</style>

<div class="<?= $tmwDirectPage ? 'container mt-4 mb-5' : '' ?>">
    <div class="teacher-mark-status-wrapper">

        <div class="card shadow-sm teacher-mark-status-card mt-3 mb-4">

            <div class="teacher-mark-status-header">

                <div class="d-flex justify-content-between align-items-center gap-3 teacher-mark-status-header-row">

                    <div>
                        <h5 class="teacher-mark-status-title">
                            <i class="fas fa-clipboard-check me-1"></i>
                            My Mark Submission Status
                        </h5>

                        <div class="teacher-mark-status-subtitle">
                            আপনার assigned subject-এর marks entry progress
                        </div>

                        <?php if ($tmwRows): ?>
                            <div class="teacher-mark-summary-row mt-2">
                                <span class="teacher-mark-summary-badge bg-success text-white me-1">
                                    <i class="fas fa-check-circle"></i>
                                    Done <?= (int)$tmwDone ?>
                                </span>

                                <span class="teacher-mark-summary-badge bg-warning text-dark me-1">
                                    <i class="fas fa-hourglass-half"></i>
                                    Partial <?= (int)$tmwPartial ?>
                                </span>

                                <span class="teacher-mark-summary-badge bg-danger text-white">
                                    <i class="fas fa-clock"></i>
                                    Pending <?= (int)$tmwPending ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($tmwExams): ?>
                        <form
                            method="GET"
                            action="<?= $tmwDirectPage
                                ? 'teacher_mark_submission_status_widget.php'
                                : 'teacher_dashboard.php'
                            ?>"
                            class="teacher-mark-exam-form"
                        >
                            <select
                                name="mark_status_exam"
                                class="form-select form-select-sm teacher-mark-exam-select"
                                onchange="this.form.submit()"
                            >
                                <?php foreach ($tmwExams as $exam): ?>
                                    <option
                                        value="<?= (int)$exam['id'] ?>"
                                        <?= (int)$exam['id'] === $tmwExamId
                                            ? 'selected'
                                            : ''
                                        ?>
                                    >
                                        <?= tmwE($exam['exam_name']) ?>

                                        <?php if (!empty($exam['session_year'])): ?>
                                            - <?= tmwE($exam['session_year']) ?>
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    <?php endif; ?>

                </div>
            </div>

            <?php if ($tmwError !== ''): ?>

                <div class="card-body">
                    <div class="alert alert-danger mb-0">
                        <i class="fas fa-exclamation-circle"></i>
                        Status load করা যায়নি।
                    </div>
                </div>

            <?php elseif (!$tmwRows): ?>

                <div class="card-body">
                    <div class="alert alert-info text-center mb-0">
                        <i class="fas fa-info-circle"></i>
                        আপনার নামে কোনো Subject Teacher assignment পাওয়া যায়নি।
                    </div>
                </div>

            <?php else: ?>

                <!-- Desktop / Tablet Table -->
                <div class="table-responsive teacher-mark-desktop-table">
                    <table class="table table-bordered align-middle mb-0 teacher-mark-status-table">
                        <thead>
                            <tr>
                                <th>Class</th>
                                <th>Section</th>
                                <th>Subject</th>
                                <th class="text-center">Student</th>
                                <th class="text-center">Submitted</th>
                                <th class="text-center">Remaining</th>
                                <th style="width:180px;">Progress</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($tmwRows as $row): ?>
                                <tr>
                                    <td class="fw-bold">
                                        <?= tmwE($row['class_name']) ?>
                                    </td>

                                    <td>
                                        <?= tmwE($row['section_name']) ?>
                                    </td>

                                    <td class="fw-bold text-primary">
                                        <?= tmwE($row['subject_name']) ?>
                                    </td>

                                    <td class="text-center">
                                        <?= (int)$row['expected'] ?>
                                    </td>

                                    <td class="text-center fw-bold text-success">
                                        <?= (int)$row['submitted'] ?>
                                    </td>

                                    <td class="text-center fw-bold <?= (int)$row['pending'] > 0
                                        ? 'text-danger'
                                        : 'text-success'
                                    ?>">
                                        <?= (int)$row['pending'] ?>
                                    </td>

                                    <td>
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span>
                                                <?= (int)$row['submitted'] ?>/<?= (int)$row['expected'] ?>
                                            </span>

                                            <span>
                                                <?= (int)$row['percent'] ?>%
                                            </span>
                                        </div>

                                        <div class="progress teacher-mark-status-progress">
                                            <div
                                                class="progress-bar <?= tmwE($row['bar_class']) ?>"
                                                style="width:<?= (int)$row['percent'] ?>%"
                                            ></div>
                                        </div>
                                    </td>

                                    <td class="text-center">
                                        <span class="badge bg-<?= tmwE($row['status_class']) ?> teacher-mark-status-pill">
                                            <i class="fas <?= tmwE($row['icon']) ?>"></i>
                                            <?= tmwE($row['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="teacher-mark-mobile-list">

                    <?php foreach ($tmwRows as $row): ?>
                        <div class="teacher-mark-mobile-item">

                            <div class="teacher-mark-mobile-top">

                                <div>
                                    <div class="teacher-mark-mobile-subject">
                                        <?= tmwE($row['subject_name']) ?>
                                    </div>

                                    <div class="teacher-mark-mobile-meta">
                                        Class <?= tmwE($row['class_name']) ?>
                                        •
                                        Section <?= tmwE($row['section_name']) ?>
                                    </div>
                                </div>

                                <span class="badge bg-<?= tmwE($row['status_class']) ?> teacher-mark-status-pill">
                                    <i class="fas <?= tmwE($row['icon']) ?>"></i>
                                    <?= tmwE($row['status']) ?>
                                </span>
                            </div>

                            <div class="teacher-mark-mobile-stats">

                                <div class="teacher-mark-mobile-stat">
                                    <strong>
                                        <?= (int)$row['expected'] ?>
                                    </strong>
                                    <span>Student</span>
                                </div>

                                <div class="teacher-mark-mobile-stat">
                                    <strong class="text-success">
                                        <?= (int)$row['submitted'] ?>
                                    </strong>
                                    <span>Submitted</span>
                                </div>

                                <div class="teacher-mark-mobile-stat">
                                    <strong class="<?= (int)$row['pending'] > 0
                                        ? 'text-danger'
                                        : 'text-success'
                                    ?>">
                                        <?= (int)$row['pending'] ?>
                                    </strong>
                                    <span>Remaining</span>
                                </div>

                            </div>

                            <div class="d-flex justify-content-between small mb-1">
                                <span>
                                    Progress
                                </span>

                                <strong>
                                    <?= (int)$row['submitted'] ?>/<?= (int)$row['expected'] ?>
                                    —
                                    <?= (int)$row['percent'] ?>%
                                </strong>
                            </div>

                            <div class="progress teacher-mark-status-progress">
                                <div
                                    class="progress-bar <?= tmwE($row['bar_class']) ?>"
                                    style="width:<?= (int)$row['percent'] ?>%"
                                ></div>
                            </div>

                        </div>
                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <div class="teacher-mark-status-note">
                <span class="text-danger fw-bold">Pending</span>
                = actual mark/A input পাওয়া যায়নি,
                <span class="text-warning fw-bold">Partial</span>
                = কিছু student-এর হয়েছে,
                <span class="text-success fw-bold">Done</span>
                = সব expected student-এর marks input হয়েছে।
            </div>

        </div>

    </div>
</div>

<?php
if ($tmwDirectPage) {
    include __DIR__ . '/footer_teacher.php';
}
?>
