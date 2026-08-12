<?php
// File: result_system/subject_mark_submission_monitor.php
// Admin Subject Mark Submission Overview
// Scope:
// Class 6, 7, 8 -> all assigned sections
// Class 9, 10   -> SC-A1, SC-A2, B.S-A, B.S-B, Hum-A

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';

$role = strtolower(trim((string)(
    $_SESSION['user_type']
    ?? $_SESSION['role']
    ?? ''
)));

if (!in_array($role, ['admin', 'administrator'], true)) {
    http_response_code(403);
    die('Access Denied');
}

function msmE($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function msmClassNo(string $className): int
{
    return preg_match('/\d+/', $className, $match)
        ? (int)$match[0]
        : 0;
}

function msmSectionKey(string $section): string
{
    return strtoupper((string)preg_replace(
        '/[^A-Z0-9]/i',
        '',
        trim($section)
    ));
}

function msmAllowedScope(
    string $className,
    string $sectionName
): bool {
    $classNo = msmClassNo($className);

    // Class 6-8: সব assigned section
    if (in_array($classNo, [6, 7, 8], true)) {
        return true;
    }

    // Class 9-10: নির্দিষ্ট section only
    if (in_array($classNo, [9, 10], true)) {
        $sectionKey = msmSectionKey($sectionName);

        $allowed = [
            'SCA1',
            'SCA2',
            'BSA',
            'BSB',
            'HUMA',
            'HUMANITIESA',
            'ARTSA',
        ];

        return in_array($sectionKey, $allowed, true);
    }

    return false;
}

function msmIsAgriculture(string $subjectName): bool
{
    $name = strtolower(trim($subjectName));

    return (
        strpos($name, 'agri') !== false
        || strpos($name, 'agriculture') !== false
    );
}

function msmScienceSection(string $sectionName): bool
{
    $key = msmSectionKey($sectionName);

    return (
        str_starts_with($key, 'SC')
        || strpos($key, 'SCIENCE') !== false
    );
}

function msmExpectedStudentIds(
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
        $sectionName,
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$students) {
        return [];
    }

    /*
     * Class 9-10 Commerce/Arts Agriculture:
     * optional_subject_id match পাওয়া গেলে শুধু সেই student-দের
     * expected ধরা হবে।
     */
    if (
        in_array(msmClassNo($className), [9, 10], true)
        && msmIsAgriculture($subjectName)
        && !msmScienceSection($sectionName)
    ) {
        $optionalStudents = array_filter(
            $students,
            static function (array $student) use ($subjectId): bool {
                return (int)($student['optional_subject_id'] ?? 0)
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

function msmSubmittedCount(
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
     * marks table-এ zero-placeholder row থাকতে পারে।
     * তাই all-zero row Submitted নয়।
     *
     * Any non-zero mark, including -1 (Absent), = Submitted.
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

function msmStatus(
    int $submitted,
    int $expected
): array {
    if ($expected <= 0) {
        return [
            'key' => 'no_students',
            'label' => 'No Students',
            'class' => 'secondary',
            'icon' => 'fa-user-slash',
        ];
    }

    if ($submitted <= 0) {
        return [
            'key' => 'pending',
            'label' => 'Pending',
            'class' => 'danger',
            'icon' => 'fa-clock',
        ];
    }

    if ($submitted >= $expected) {
        return [
            'key' => 'done',
            'label' => 'Done',
            'class' => 'success',
            'icon' => 'fa-check-circle',
        ];
    }

    return [
        'key' => 'partial',
        'label' => 'Partial',
        'class' => 'warning',
        'icon' => 'fa-hourglass-half',
    ];
}

$exams = [];
$rows = [];
$scopeSummary = [];
$pageError = '';

$examId = isset($_GET['exam_id'])
    ? (int)$_GET['exam_id']
    : 0;

try {
    $examStmt = $pdo_result->query(
        "SELECT id, exam_name, session_year
         FROM exams
         ORDER BY id DESC"
    );

    $exams = $examStmt->fetchAll(PDO::FETCH_ASSOC);

    if ($examId <= 0 && $exams) {
        $examId = (int)$exams[0]['id'];
    }

    /*
     * subject_teachers = actual teacher assignment source.
     */
    $assignmentStmt = $pdo_result->query(
        "SELECT
            st.id AS assignment_id,
            st.teacher_id,
            st.class_name,
            st.section_name,
            st.subject_id,
            s.subject_name,
            COALESCE(
                NULLIF(TRIM(u.full_name), ''),
                NULLIF(TRIM(u.username), ''),
                CONCAT('Teacher #', st.teacher_id)
            ) AS teacher_name,
            COALESCE(u.username, '') AS username
         FROM subject_teachers st
         INNER JOIN subjects s
            ON s.id = st.subject_id
         LEFT JOIN users u
            ON u.id = st.teacher_id
         ORDER BY
            CAST(st.class_name AS UNSIGNED) ASC,
            st.section_name ASC,
            s.subject_name ASC,
            teacher_name ASC"
    );

    $assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($assignments as $assignment) {
        $className = trim((string)$assignment['class_name']);
        $sectionName = trim((string)$assignment['section_name']);

        if (!msmAllowedScope($className, $sectionName)) {
            continue;
        }

        $studentIds = msmExpectedStudentIds(
            $pdo_att,
            $className,
            $sectionName,
            (int)$assignment['subject_id'],
            (string)$assignment['subject_name']
        );

        $expected = count($studentIds);

        $submitted = $examId > 0
            ? msmSubmittedCount(
                $pdo_result,
                $examId,
                (int)$assignment['subject_id'],
                $studentIds
            )
            : 0;

        $pendingStudents = max(
            0,
            $expected - $submitted
        );

        $status = msmStatus(
            $submitted,
            $expected
        );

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
        $assignment['pending_students'] = $pendingStudents;
        $assignment['status'] = $status;
        $assignment['percent'] = $percent;

        $rows[] = $assignment;

        /*
         * Class/Section summary
         */
        $summaryKey = $className . '||' . $sectionName;

        if (!isset($scopeSummary[$summaryKey])) {
            $scopeSummary[$summaryKey] = [
                'class_name' => $className,
                'section_name' => $sectionName,
                'total' => 0,
                'done' => 0,
                'partial' => 0,
                'pending' => 0,
                'no_students' => 0,
            ];
        }

        $scopeSummary[$summaryKey]['total']++;

        $statusKey = $status['key'];

        if (isset($scopeSummary[$summaryKey][$statusKey])) {
            $scopeSummary[$summaryKey][$statusKey]++;
        }
    }

    uasort(
        $scopeSummary,
        static function (array $a, array $b): int {
            $classCompare =
                msmClassNo((string)$a['class_name'])
                <=>
                msmClassNo((string)$b['class_name']);

            if ($classCompare !== 0) {
                return $classCompare;
            }

            return strnatcasecmp(
                (string)$a['section_name'],
                (string)$b['section_name']
            );
        }
    );

} catch (Throwable $e) {
    $pageError = $e->getMessage();

    error_log(
        'subject_mark_submission_monitor.php: '
        . $e->getMessage()
    );
}

$summary = [
    'total' => count($rows),
    'done' => 0,
    'partial' => 0,
    'pending' => 0,
    'no_students' => 0,
];

foreach ($rows as $row) {
    $key = $row['status']['key'];

    if (isset($summary[$key])) {
        $summary[$key]++;
    }
}

$examName = '';

foreach ($exams as $exam) {
    if ((int)$exam['id'] === $examId) {
        $examName =
            (string)$exam['exam_name']
            . (
                !empty($exam['session_year'])
                    ? ' - ' . $exam['session_year']
                    : ''
            );

        break;
    }
}

$classOptions = [];
$sectionOptions = [];

foreach ($rows as $row) {
    $classOptions[(string)$row['class_name']] = true;
    $sectionOptions[(string)$row['section_name']] = true;
}

uksort(
    $classOptions,
    static fn($a, $b) => msmClassNo($a) <=> msmClassNo($b)
);

uksort(
    $sectionOptions,
    'strnatcasecmp'
);

include __DIR__ . '/header.php';
?>

<style>
.msm-page-title {
    font-weight: 800;
}

.msm-filter-card,
.msm-overview-card,
.msm-detail-card {
    border: 0;
    border-radius: 16px;
}

.msm-summary-card {
    border: 0;
    border-radius: 15px;
    transition:
        transform .25s ease,
        box-shadow .25s ease;
}

.msm-summary-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 26px rgba(0,0,0,.14);
}

.msm-scope-table,
.msm-detail-table {
    min-width: 980px;
}

.msm-progress {
    height: 9px;
    border-radius: 999px;
    overflow: hidden;
    background: #e9ecef;
}

.msm-status-badge {
    min-width: 98px;
    padding: 7px 10px;
    border-radius: 999px;
    font-size: 12px;
}

.msm-teacher-name {
    font-weight: 800;
    color: #1f2937;
}

.msm-subject-name {
    color: #0d6efd;
    font-weight: 800;
}

.msm-overview-section {
    scroll-margin-top: 90px;
}

.msm-filter-label {
    font-size: 13px;
    font-weight: 700;
}

.msm-hidden {
    display: none !important;
}

.msm-class-section-title {
    font-weight: 800;
    white-space: nowrap;
}

.msm-mobile-hint {
    display: none;
}

@media (max-width: 767.98px) {
    .msm-mobile-hint {
        display: block;
    }

    .msm-page-title {
        font-size: 23px;
    }

    .msm-filter-card .card-body {
        padding: 15px;
    }
}
</style>

<div class="container-fluid px-3 px-lg-4 mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h3 class="msm-page-title mb-1">
                <i class="fas fa-clipboard-list text-primary"></i>
                Subject Mark Submission Overview
            </h3>

            <div class="text-muted">
                Class 6–8 সব Section এবং Class 9–10-এর নির্ধারিত Section-এর
                Subject Teacher marks status
            </div>
        </div>

        <a
            href="admin_dashboard.php"
            class="btn btn-dark"
        >
            <i class="fas fa-arrow-left"></i>
            Dashboard
        </a>
    </div>

    <?php if ($pageError !== ''): ?>

        <div class="alert alert-danger">
            <strong>Error:</strong>
            <?= msmE($pageError) ?>
        </div>

    <?php else: ?>

        <!-- Exam + filters -->
        <div class="card shadow-sm msm-filter-card mb-4">
            <div class="card-body">

                <form
                    method="GET"
                    class="row g-3 align-items-end mb-3"
                >
                    <div class="col-md-5 col-lg-4">
                        <label class="form-label msm-filter-label">
                            Exam
                        </label>

                        <select
                            name="exam_id"
                            class="form-select"
                            onchange="this.form.submit()"
                        >
                            <?php foreach ($exams as $exam): ?>
                                <option
                                    value="<?= (int)$exam['id'] ?>"
                                    <?= (int)$exam['id'] === $examId
                                        ? 'selected'
                                        : ''
                                    ?>
                                >
                                    <?= msmE($exam['exam_name']) ?>

                                    <?php if (!empty($exam['session_year'])): ?>
                                        - <?= msmE($exam['session_year']) ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-7 col-lg-8">
                        <div class="alert alert-info mb-0 py-2">
                            <strong>Selected:</strong>
                            <?= msmE($examName) ?>

                            <span class="d-block d-lg-inline mt-1 mt-lg-0 ms-lg-2">
                                <span class="text-success fw-bold">Done</span>
                                = complete,
                                <span class="text-warning fw-bold">Partial</span>
                                = কিছু বাকি,
                                <span class="text-danger fw-bold">Pending</span>
                                = শুরু হয়নি
                            </span>
                        </div>
                    </div>
                </form>

                <div class="row g-2">

                    <div class="col-6 col-md-3">
                        <label class="form-label msm-filter-label">
                            Class
                        </label>

                        <select
                            id="msmClassFilter"
                            class="form-select"
                        >
                            <option value="">All Classes</option>

                            <?php foreach (array_keys($classOptions) as $class): ?>
                                <option value="<?= msmE(strtolower($class)) ?>">
                                    Class <?= msmE($class) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-md-3">
                        <label class="form-label msm-filter-label">
                            Section
                        </label>

                        <select
                            id="msmSectionFilter"
                            class="form-select"
                        >
                            <option value="">All Sections</option>

                            <?php foreach (array_keys($sectionOptions) as $section): ?>
                                <option value="<?= msmE(strtolower($section)) ?>">
                                    <?= msmE($section) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-md-3">
                        <label class="form-label msm-filter-label">
                            Status
                        </label>

                        <select
                            id="msmStatusFilter"
                            class="form-select"
                        >
                            <option value="">All Status</option>
                            <option value="pending">Pending Only</option>
                            <option value="partial">Partial Only</option>
                            <option value="done">Done Only</option>
                        </select>
                    </div>

                    <div class="col-6 col-md-3">
                        <label class="form-label msm-filter-label">
                            Search
                        </label>

                        <input
                            type="text"
                            id="msmSearch"
                            class="form-control"
                            placeholder="Teacher / Subject"
                        >
                    </div>

                    <div class="col-12">
                        <button
                            type="button"
                            id="msmPendingButton"
                            class="btn btn-outline-danger btn-sm me-1"
                        >
                            <i class="fas fa-clock"></i>
                            Show Pending + Partial
                        </button>

                        <button
                            type="button"
                            id="msmResetButton"
                            class="btn btn-outline-secondary btn-sm"
                        >
                            <i class="fas fa-undo"></i>
                            Reset Filter
                        </button>

                        <span
                            id="msmVisibleCount"
                            class="badge bg-dark ms-2"
                        ></span>
                    </div>

                </div>
            </div>
        </div>

        <!-- Summary cards -->
        <div class="row g-3 mb-4">

            <div class="col-6 col-lg-3">
                <div class="card msm-summary-card bg-dark text-white h-100">
                    <div class="card-body text-center">
                        <div class="fs-2 fw-bold">
                            <?= (int)$summary['total'] ?>
                        </div>
                        <div>Total Assignment</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="card msm-summary-card bg-success text-white h-100">
                    <div class="card-body text-center">
                        <div class="fs-2 fw-bold">
                            <?= (int)$summary['done'] ?>
                        </div>
                        <div>Done</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="card msm-summary-card bg-warning h-100">
                    <div class="card-body text-center">
                        <div class="fs-2 fw-bold">
                            <?= (int)$summary['partial'] ?>
                        </div>
                        <div>Partial</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="card msm-summary-card bg-danger text-white h-100">
                    <div class="card-body text-center">
                        <div class="fs-2 fw-bold">
                            <?= (int)$summary['pending'] ?>
                        </div>
                        <div>Pending</div>
                    </div>
                </div>
            </div>

        </div>

        <!-- Class/Section one-glance overview -->
        <div class="card shadow-sm msm-overview-card mb-4 msm-overview-section">

            <div class="card-header bg-dark text-white py-3">
                <h5 class="mb-0 fw-bold">
                    <i class="fas fa-school"></i>
                    Class / Section Pending Overview
                </h5>
            </div>

            <div class="card-body p-0">

                <div class="alert alert-light border-0 rounded-0 mb-0 msm-mobile-hint">
                    <i class="fas fa-arrows-alt-h"></i>
                    Mobile-এ table ডানে-বামে scroll করুন।
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0 msm-scope-table">
                        <thead class="table-light">
                            <tr>
                                <th>Class</th>
                                <th>Section</th>
                                <th class="text-center">Subjects Assigned</th>
                                <th class="text-center">Done</th>
                                <th class="text-center">Partial</th>
                                <th class="text-center">Pending</th>
                                <th class="text-center">Overall</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (!$scopeSummary): ?>
                            <tr>
                                <td
                                    colspan="7"
                                    class="text-center py-4 text-muted"
                                >
                                    কোনো assignment পাওয়া যায়নি।
                                </td>
                            </tr>
                        <?php else: ?>

                            <?php foreach ($scopeSummary as $scope): ?>
                                <?php
                                $hasProblem =
                                    (int)$scope['pending'] > 0
                                    || (int)$scope['partial'] > 0;

                                $overallClass = $hasProblem
                                    ? 'danger'
                                    : 'success';

                                $overallText = $hasProblem
                                    ? 'Marks Pending'
                                    : 'All Done';
                                ?>

                                <tr
                                    class="msm-scope-row"
                                    data-class="<?= msmE(strtolower($scope['class_name'])) ?>"
                                    data-section="<?= msmE(strtolower($scope['section_name'])) ?>"
                                    data-status="<?= $hasProblem ? 'pending partial' : 'done' ?>"
                                >
                                    <td class="fw-bold">
                                        Class <?= msmE($scope['class_name']) ?>
                                    </td>

                                    <td class="msm-class-section-title">
                                        <?= msmE($scope['section_name']) ?>
                                    </td>

                                    <td class="text-center">
                                        <?= (int)$scope['total'] ?>
                                    </td>

                                    <td class="text-center text-success fw-bold">
                                        <?= (int)$scope['done'] ?>
                                    </td>

                                    <td class="text-center text-warning fw-bold">
                                        <?= (int)$scope['partial'] ?>
                                    </td>

                                    <td class="text-center text-danger fw-bold">
                                        <?= (int)$scope['pending'] ?>
                                    </td>

                                    <td class="text-center">
                                        <span class="badge bg-<?= $overallClass ?> msm-status-badge">
                                            <?= msmE($overallText) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

        <!-- Detailed teacher/subject list -->
        <div class="card shadow-sm msm-detail-card">

            <div class="card-header bg-primary text-white py-3">
                <h5 class="mb-0 fw-bold">
                    <i class="fas fa-chalkboard-teacher"></i>
                    Teacher / Subject Detailed Status
                </h5>
            </div>

            <div class="card-body p-0">

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0 msm-detail-table">

                        <thead class="table-light">
                            <tr>
                                <th>Teacher</th>
                                <th>Class</th>
                                <th>Section</th>
                                <th>Subject</th>
                                <th class="text-center">Students</th>
                                <th class="text-center">Submitted</th>
                                <th class="text-center">Remaining</th>
                                <th style="width:190px">Progress</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>

                        <tbody id="msmDetailBody">

                        <?php if (!$rows): ?>

                            <tr>
                                <td
                                    colspan="9"
                                    class="text-center py-4 text-muted"
                                >
                                    কোনো Subject Teacher assignment পাওয়া যায়নি।
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($rows as $row): ?>
                                <?php
                                $status = $row['status'];

                                $barClass = match ($status['key']) {
                                    'done' => 'bg-success',
                                    'partial' => 'bg-warning',
                                    'pending' => 'bg-danger',
                                    default => 'bg-secondary',
                                };

                                $searchText = strtolower(
                                    (string)$row['teacher_name']
                                    . ' '
                                    . (string)$row['username']
                                    . ' '
                                    . (string)$row['class_name']
                                    . ' '
                                    . (string)$row['section_name']
                                    . ' '
                                    . (string)$row['subject_name']
                                );
                                ?>

                                <tr
                                    class="msm-detail-row"
                                    data-class="<?= msmE(strtolower($row['class_name'])) ?>"
                                    data-section="<?= msmE(strtolower($row['section_name'])) ?>"
                                    data-status="<?= msmE($status['key']) ?>"
                                    data-search="<?= msmE($searchText) ?>"
                                >
                                    <td>
                                        <div class="msm-teacher-name">
                                            <i class="fas fa-user-tie text-primary"></i>
                                            <?= msmE($row['teacher_name']) ?>
                                        </div>

                                        <?php if ((string)$row['username'] !== ''): ?>
                                            <small class="text-muted">
                                                Login:
                                                <?= msmE($row['username']) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td class="fw-bold">
                                        <?= msmE($row['class_name']) ?>
                                    </td>

                                    <td>
                                        <?= msmE($row['section_name']) ?>
                                    </td>

                                    <td class="msm-subject-name">
                                        <?= msmE($row['subject_name']) ?>
                                    </td>

                                    <td class="text-center">
                                        <?= (int)$row['expected'] ?>
                                    </td>

                                    <td class="text-center text-success fw-bold">
                                        <?= (int)$row['submitted'] ?>
                                    </td>

                                    <td class="text-center <?= (int)$row['pending_students'] > 0 ? 'text-danger' : 'text-success' ?> fw-bold">
                                        <?= (int)$row['pending_students'] ?>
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

                                        <div class="progress msm-progress">
                                            <div
                                                class="progress-bar <?= $barClass ?>"
                                                style="width:<?= (int)$row['percent'] ?>%"
                                            ></div>
                                        </div>
                                    </td>

                                    <td class="text-center">
                                        <span class="badge bg-<?= msmE($status['class']) ?> msm-status-badge">
                                            <i class="fas <?= msmE($status['icon']) ?>"></i>
                                            <?= msmE($status['label']) ?>
                                        </span>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card-footer bg-white small text-muted">
                Scope:
                <strong>Class 6–8 = all assigned sections</strong>,
                <strong>
                    Class 9–10 = SC-A1, SC-A2, B.S-A, B.S-B, Hum-A
                </strong>.
            </div>

        </div>

    <?php endif; ?>

</div>

<script>
(function () {
    const classFilter = document.getElementById('msmClassFilter');
    const sectionFilter = document.getElementById('msmSectionFilter');
    const statusFilter = document.getElementById('msmStatusFilter');
    const searchInput = document.getElementById('msmSearch');
    const pendingButton = document.getElementById('msmPendingButton');
    const resetButton = document.getElementById('msmResetButton');
    const visibleCount = document.getElementById('msmVisibleCount');

    const detailRows = Array.from(
        document.querySelectorAll('.msm-detail-row')
    );

    const scopeRows = Array.from(
        document.querySelectorAll('.msm-scope-row')
    );

    function normalize(value) {
        return (value || '').toLowerCase().trim();
    }

    function filterRows() {
        const classValue = normalize(classFilter?.value);
        const sectionValue = normalize(sectionFilter?.value);
        const statusValue = normalize(statusFilter?.value);
        const searchValue = normalize(searchInput?.value);

        let count = 0;

        detailRows.forEach(function (row) {
            const rowClass = normalize(row.dataset.class);
            const rowSection = normalize(row.dataset.section);
            const rowStatus = normalize(row.dataset.status);
            const rowSearch = normalize(row.dataset.search);

            let show = true;

            if (classValue && rowClass !== classValue) {
                show = false;
            }

            if (sectionValue && rowSection !== sectionValue) {
                show = false;
            }

            if (statusValue && rowStatus !== statusValue) {
                show = false;
            }

            if (searchValue && !rowSearch.includes(searchValue)) {
                show = false;
            }

            row.classList.toggle('msm-hidden', !show);

            if (show) {
                count++;
            }
        });

        scopeRows.forEach(function (row) {
            const rowClass = normalize(row.dataset.class);
            const rowSection = normalize(row.dataset.section);
            const rowStatus = normalize(row.dataset.status);

            let show = true;

            if (classValue && rowClass !== classValue) {
                show = false;
            }

            if (sectionValue && rowSection !== sectionValue) {
                show = false;
            }

            if (
                statusValue
                && !rowStatus.split(' ').includes(statusValue)
            ) {
                show = false;
            }

            row.classList.toggle('msm-hidden', !show);
        });

        if (visibleCount) {
            visibleCount.textContent =
                'Showing ' + count + ' assignment(s)';
        }
    }

    [
        classFilter,
        sectionFilter,
        statusFilter,
        searchInput
    ].forEach(function (element) {
        if (!element) {
            return;
        }

        const eventName =
            element.tagName === 'INPUT'
                ? 'input'
                : 'change';

        element.addEventListener(
            eventName,
            filterRows
        );
    });

    if (pendingButton) {
        pendingButton.addEventListener(
            'click',
            function () {
                if (statusFilter) {
                    statusFilter.value = '';
                }

                const classValue = normalize(classFilter?.value);
                const sectionValue = normalize(sectionFilter?.value);
                const searchValue = normalize(searchInput?.value);

                let count = 0;

                detailRows.forEach(function (row) {
                    const rowClass = normalize(row.dataset.class);
                    const rowSection = normalize(row.dataset.section);
                    const rowStatus = normalize(row.dataset.status);
                    const rowSearch = normalize(row.dataset.search);

                    let show = (
                        rowStatus === 'pending'
                        || rowStatus === 'partial'
                    );

                    if (
                        classValue
                        && rowClass !== classValue
                    ) {
                        show = false;
                    }

                    if (
                        sectionValue
                        && rowSection !== sectionValue
                    ) {
                        show = false;
                    }

                    if (
                        searchValue
                        && !rowSearch.includes(searchValue)
                    ) {
                        show = false;
                    }

                    row.classList.toggle(
                        'msm-hidden',
                        !show
                    );

                    if (show) {
                        count++;
                    }
                });

                scopeRows.forEach(function (row) {
                    const rowClass = normalize(row.dataset.class);
                    const rowSection = normalize(row.dataset.section);
                    const rowStatus = normalize(row.dataset.status);

                    let show = (
                        rowStatus.includes('pending')
                        || rowStatus.includes('partial')
                    );

                    if (
                        classValue
                        && rowClass !== classValue
                    ) {
                        show = false;
                    }

                    if (
                        sectionValue
                        && rowSection !== sectionValue
                    ) {
                        show = false;
                    }

                    row.classList.toggle(
                        'msm-hidden',
                        !show
                    );
                });

                if (visibleCount) {
                    visibleCount.textContent =
                        'Pending/Partial: '
                        + count
                        + ' assignment(s)';
                }
            }
        );
    }

    if (resetButton) {
        resetButton.addEventListener(
            'click',
            function () {
                if (classFilter) {
                    classFilter.value = '';
                }

                if (sectionFilter) {
                    sectionFilter.value = '';
                }

                if (statusFilter) {
                    statusFilter.value = '';
                }

                if (searchInput) {
                    searchInput.value = '';
                }

                filterRows();
            }
        );
    }

    filterRows();
})();
</script>

<?php include __DIR__ . '/footer.php'; ?>