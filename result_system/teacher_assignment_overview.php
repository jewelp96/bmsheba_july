<?php
// File: result_system/teacher_assignment_overview.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Admin-only overview page
if (
    empty($_SESSION['user_id'])
    || (string)($_SESSION['user_type'] ?? '') !== 'admin'
) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';

function taoEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function taoClassSortValue(string $className): int
{
    return preg_match('/\d+/', $className, $m)
        ? (int)$m[0]
        : 999;
}

function taoAssignmentSort(array &$rows): void
{
    usort(
        $rows,
        static function (array $a, array $b): int {
            $classA = taoClassSortValue(
                (string)($a['class_name'] ?? '')
            );

            $classB = taoClassSortValue(
                (string)($b['class_name'] ?? '')
            );

            if ($classA !== $classB) {
                return $classA <=> $classB;
            }

            $classTextCompare = strnatcasecmp(
                (string)($a['class_name'] ?? ''),
                (string)($b['class_name'] ?? '')
            );

            if ($classTextCompare !== 0) {
                return $classTextCompare;
            }

            $sectionCompare = strnatcasecmp(
                (string)($a['section_name'] ?? ''),
                (string)($b['section_name'] ?? '')
            );

            if ($sectionCompare !== 0) {
                return $sectionCompare;
            }

            return strnatcasecmp(
                (string)($a['subject_name'] ?? ''),
                (string)($b['subject_name'] ?? '')
            );
        }
    );
}

$loadError = '';

$teachers = [];
$classAssignments = [];
$subjectAssignments = [];

try {
    /*
     * Teacher account list.
     * Account ID = users.id
     * Login ID    = users.username
     * Full Name   = users.full_name
     */
    $teacherStmt = $pdo_result->query(
        "SELECT
            id,
            full_name,
            username,
            email,
            mobile,
            status
         FROM users
         WHERE role = 'teacher'
         ORDER BY
            CASE
                WHEN full_name IS NULL OR TRIM(full_name) = '' THEN 1
                ELSE 0
            END,
            full_name ASC,
            username ASC,
            id ASC"
    );

    $teachers = $teacherStmt->fetchAll(PDO::FETCH_ASSOC);

    /*
     * Class Teacher assignments.
     */
    $classStmt = $pdo_result->query(
        "SELECT
            id,
            teacher_id,
            class_name,
            section_name,
            group_name
         FROM class_teachers
         ORDER BY
            CAST(class_name AS UNSIGNED) ASC,
            class_name ASC,
            section_name ASC,
            id ASC"
    );

    $classRows = $classStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($classRows as $row) {
        $teacherId = (int)($row['teacher_id'] ?? 0);

        if (!isset($classAssignments[$teacherId])) {
            $classAssignments[$teacherId] = [];
        }

        $classAssignments[$teacherId][] = $row;
    }

    /*
     * Subject Teacher assignments.
     * LEFT JOIN রাখা হয়েছে যাতে কোনো old/broken subject_id থাকলেও
     * assignment row overview থেকে হারিয়ে না যায়।
     */
    $subjectStmt = $pdo_result->query(
        "SELECT
            st.id,
            st.teacher_id,
            st.class_name,
            st.section_name,
            st.subject_id,
            s.subject_name
         FROM subject_teachers st
         LEFT JOIN subjects s
            ON s.id = st.subject_id
         ORDER BY
            CAST(st.class_name AS UNSIGNED) ASC,
            st.class_name ASC,
            st.section_name ASC,
            s.subject_name ASC,
            st.id ASC"
    );

    $subjectRows = $subjectStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($subjectRows as $row) {
        $teacherId = (int)($row['teacher_id'] ?? 0);

        if (!isset($subjectAssignments[$teacherId])) {
            $subjectAssignments[$teacherId] = [];
        }

        $subjectAssignments[$teacherId][] = $row;
    }

    foreach ($classAssignments as &$rows) {
        taoAssignmentSort($rows);
    }
    unset($rows);

    foreach ($subjectAssignments as &$rows) {
        taoAssignmentSort($rows);
    }
    unset($rows);

} catch (Throwable $e) {
    $loadError =
        'Teacher assignment data load করতে সমস্যা হয়েছে: '
        . $e->getMessage();
}

/*
|--------------------------------------------------------------------------
| Summary
|--------------------------------------------------------------------------
*/
$totalTeachers = count($teachers);
$activeTeachers = 0;
$classTeacherCount = 0;
$subjectTeacherCount = 0;
$bothCount = 0;
$unassignedCount = 0;

foreach ($teachers as $teacher) {
    $teacherId = (int)$teacher['id'];

    $hasClass =
        !empty($classAssignments[$teacherId]);

    $hasSubject =
        !empty($subjectAssignments[$teacherId]);

    if ((int)$teacher['status'] === 1) {
        $activeTeachers++;
    }

    if ($hasClass) {
        $classTeacherCount++;
    }

    if ($hasSubject) {
        $subjectTeacherCount++;
    }

    if ($hasClass && $hasSubject) {
        $bothCount++;
    }

    if (!$hasClass && !$hasSubject) {
        $unassignedCount++;
    }
}

require __DIR__ . '/header.php';
?>

<style>
    .tao-page-title {
        font-weight: 800;
        color: #2e3440;
    }

    .tao-summary-card {
        border: 0;
        border-radius: 16px;
        overflow: hidden;
        height: 100%;
    }

    .tao-summary-card .card-body {
        padding: 18px;
    }

    .tao-summary-icon {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        display: grid;
        place-items: center;
        font-size: 20px;
    }

    .tao-count {
        font-size: 26px;
        font-weight: 800;
        line-height: 1;
    }

    .tao-table-card {
        border: 0;
        border-radius: 16px;
        overflow: hidden;
    }

    .tao-table thead th {
        background: #263746;
        color: #fff;
        text-align: center;
        vertical-align: middle;
        font-size: 13px;
        white-space: nowrap;
        border-color: #40515f;
    }

    .tao-table td {
        vertical-align: top;
        font-size: 13px;
    }

    .tao-teacher-name {
        font-size: 15px;
        font-weight: 800;
        color: #252b36;
    }

    .tao-login-id {
        font-weight: 700;
        color: #4e73df;
    }

    .tao-assignment-item {
        border: 1px solid #e2e6ec;
        border-radius: 9px;
        padding: 7px 9px;
        margin-bottom: 6px;
        background: #fff;
    }

    .tao-assignment-item:last-child {
        margin-bottom: 0;
    }

    .tao-class-item {
        border-left: 4px solid #1cc88a;
    }

    .tao-subject-item {
        border-left: 4px solid #4e73df;
    }

    .tao-class-section {
        font-weight: 800;
    }

    .tao-subject-name {
        color: #3158c9;
        font-weight: 800;
    }

    .tao-empty {
        color: #8a93a3;
        font-style: italic;
    }

    .tao-search-card {
        border: 0;
        border-radius: 14px;
    }

    .tao-filter-btn.active {
        font-weight: 800;
    }

    .tao-account-id {
        display: inline-block;
        min-width: 36px;
        padding: 5px 8px;
        background: #eef2f7;
        border-radius: 8px;
        font-weight: 800;
        text-align: center;
    }

    @media print {
        .no-print,
        header,
        footer,
        nav,
        .sidebar {
            display: none !important;
        }

        body {
            background: #fff !important;
        }

        .container-fluid {
            padding: 0 !important;
        }

        .tao-summary-card {
            box-shadow: none !important;
            border: 1px solid #ddd;
        }

        .tao-table-card {
            box-shadow: none !important;
        }

        .tao-table {
            font-size: 10px;
        }

        .tao-assignment-item {
            break-inside: avoid;
        }
    }
</style>

<div class="container-fluid px-3 px-lg-4 mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h3 class="tao-page-title mb-1">
                <i class="fas fa-chalkboard-teacher text-primary me-2"></i>
                Teacher Assignment Overview
            </h3>

            <div class="text-muted">
                Class Teacher এবং Subject Teacher — এক নজরে
            </div>
        </div>

        <div class="d-flex gap-2 no-print">
            <a
                href="assign_teacher.php"
                class="btn btn-outline-primary"
            >
                <i class="fas fa-user-plus me-1"></i>
                Teacher Assignment
            </a>

            <button
                type="button"
                class="btn btn-dark"
                onclick="window.print()"
            >
                <i class="fas fa-print me-1"></i>
                Print
            </button>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="alert alert-danger">
            <?php echo taoEscape($loadError); ?>
        </div>
    <?php endif; ?>

    <!-- Summary Cards -->
    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm tao-summary-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="tao-summary-icon bg-primary-subtle text-primary">
                        <i class="fas fa-users"></i>
                    </div>
                    <div>
                        <div class="tao-count"><?php echo $totalTeachers; ?></div>
                        <small class="text-muted fw-bold">Total Teacher</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm tao-summary-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="tao-summary-icon bg-success-subtle text-success">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div>
                        <div class="tao-count"><?php echo $activeTeachers; ?></div>
                        <small class="text-muted fw-bold">Active</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm tao-summary-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="tao-summary-icon bg-success-subtle text-success">
                        <i class="fas fa-school"></i>
                    </div>
                    <div>
                        <div class="tao-count"><?php echo $classTeacherCount; ?></div>
                        <small class="text-muted fw-bold">Class Teacher</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm tao-summary-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="tao-summary-icon bg-primary-subtle text-primary">
                        <i class="fas fa-book-open"></i>
                    </div>
                    <div>
                        <div class="tao-count"><?php echo $subjectTeacherCount; ?></div>
                        <small class="text-muted fw-bold">Subject Teacher</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm tao-summary-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="tao-summary-icon bg-warning-subtle text-warning">
                        <i class="fas fa-layer-group"></i>
                    </div>
                    <div>
                        <div class="tao-count"><?php echo $bothCount; ?></div>
                        <small class="text-muted fw-bold">Both Role</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm tao-summary-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="tao-summary-icon bg-secondary-subtle text-secondary">
                        <i class="fas fa-user-clock"></i>
                    </div>
                    <div>
                        <div class="tao-count"><?php echo $unassignedCount; ?></div>
                        <small class="text-muted fw-bold">Unassigned</small>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- Search / Filter -->
    <div class="card shadow-sm tao-search-card mb-3 no-print">
        <div class="card-body">

            <div class="row g-2 align-items-center">

                <div class="col-lg-6">
                    <div class="input-group">
                        <span class="input-group-text bg-white">
                            <i class="fas fa-search text-muted"></i>
                        </span>

                        <input
                            type="search"
                            id="teacherAssignmentSearch"
                            class="form-control"
                            placeholder="Full Name, Login ID, Class, Section অথবা Subject দিয়ে search করুন..."
                        >
                    </div>
                </div>

                <div class="col-lg-6">
                    <div
                        class="btn-group w-100"
                        role="group"
                        aria-label="Teacher assignment filter"
                    >
                        <button
                            type="button"
                            class="btn btn-outline-secondary tao-filter-btn active"
                            data-filter="all"
                        >
                            All
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-success tao-filter-btn"
                            data-filter="class"
                        >
                            Class Teacher
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-primary tao-filter-btn"
                            data-filter="subject"
                        >
                            Subject Teacher
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-warning tao-filter-btn"
                            data-filter="both"
                        >
                            Both
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-secondary tao-filter-btn"
                            data-filter="unassigned"
                        >
                            Unassigned
                        </button>
                    </div>
                </div>

            </div>

        </div>
    </div>

    <!-- Main Overview Table -->
    <div class="card shadow tao-table-card">

        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">
                <i class="fas fa-list-alt text-primary me-2"></i>
                Teacher Wise Assignment List
            </h5>

            <span class="badge bg-dark" id="visibleTeacherCount">
                <?php echo $totalTeachers; ?> Teacher
            </span>
        </div>

        <div class="table-responsive">
            <table
                class="table table-bordered table-hover mb-0 tao-table"
                id="teacherAssignmentTable"
            >
                <thead>
                    <tr>
                        <th width="6%">ID</th>
                        <th width="13%">Login ID</th>
                        <th width="17%">Full Name</th>
                        <th width="8%">Status</th>
                        <th width="24%">Class Teacher</th>
                        <th width="32%">Subject Teacher</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($teachers as $teacher): ?>
                    <?php
                    $teacherId = (int)$teacher['id'];

                    $teacherClassAssignments =
                        $classAssignments[$teacherId]
                        ?? [];

                    $teacherSubjectAssignments =
                        $subjectAssignments[$teacherId]
                        ?? [];

                    $hasClass =
                        !empty($teacherClassAssignments);

                    $hasSubject =
                        !empty($teacherSubjectAssignments);

                    if ($hasClass && $hasSubject) {
                        $assignmentType = 'both';
                    } elseif ($hasClass) {
                        $assignmentType = 'class';
                    } elseif ($hasSubject) {
                        $assignmentType = 'subject';
                    } else {
                        $assignmentType = 'unassigned';
                    }

                    $searchParts = [
                        $teacher['id'] ?? '',
                        $teacher['username'] ?? '',
                        $teacher['full_name'] ?? '',
                        $teacher['email'] ?? '',
                        $teacher['mobile'] ?? '',
                    ];

                    foreach ($teacherClassAssignments as $assignment) {
                        $searchParts[] =
                            $assignment['class_name']
                            ?? '';

                        $searchParts[] =
                            $assignment['section_name']
                            ?? '';

                        $searchParts[] =
                            $assignment['group_name']
                            ?? '';
                    }

                    foreach ($teacherSubjectAssignments as $assignment) {
                        $searchParts[] =
                            $assignment['class_name']
                            ?? '';

                        $searchParts[] =
                            $assignment['section_name']
                            ?? '';

                        $searchParts[] =
                            $assignment['subject_name']
                            ?? '';

                        $searchParts[] =
                            $assignment['subject_id']
                            ?? '';
                    }

                    $searchText = strtolower(
                        implode(
                            ' ',
                            array_map(
                                static fn($value) => (string)$value,
                                $searchParts
                            )
                        )
                    );
                    ?>

                    <tr
                        class="teacher-assignment-row"
                        data-assignment-type="<?php echo taoEscape($assignmentType); ?>"
                        data-search="<?php echo taoEscape($searchText); ?>"
                    >

                        <td class="text-center">
                            <span class="tao-account-id">
                                <?php echo $teacherId; ?>
                            </span>
                        </td>

                        <td class="text-center">
                            <div class="tao-login-id">
                                <?php echo taoEscape($teacher['username']); ?>
                            </div>

                            <small class="text-muted">
                                Teacher Code
                            </small>
                        </td>

                        <td>
                            <div class="tao-teacher-name">
                                <?php
                                echo taoEscape(
                                    trim((string)$teacher['full_name']) !== ''
                                        ? $teacher['full_name']
                                        : $teacher['username']
                                );
                                ?>
                            </div>

                            <?php if (!empty($teacher['email'])): ?>
                                <small class="text-muted d-block">
                                    <i class="fas fa-envelope me-1"></i>
                                    <?php echo taoEscape($teacher['email']); ?>
                                </small>
                            <?php endif; ?>

                            <?php if (!empty($teacher['mobile'])): ?>
                                <small class="text-muted d-block">
                                    <i class="fas fa-phone me-1"></i>
                                    <?php echo taoEscape($teacher['mobile']); ?>
                                </small>
                            <?php endif; ?>
                        </td>

                        <td class="text-center">
                            <?php if ((int)$teacher['status'] === 1): ?>
                                <span class="badge bg-success">
                                    Active
                                </span>
                            <?php else: ?>
                                <span class="badge bg-danger">
                                    Inactive
                                </span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php if ($hasClass): ?>

                                <?php foreach ($teacherClassAssignments as $assignment): ?>
                                    <div class="tao-assignment-item tao-class-item">
                                        <div class="tao-class-section">
                                            Class
                                            <?php echo taoEscape($assignment['class_name']); ?>
                                            —
                                            Section
                                            <?php echo taoEscape($assignment['section_name']); ?>
                                        </div>

                                        <?php
                                        $groupName =
                                            trim(
                                                (string)(
                                                    $assignment['group_name']
                                                    ?? ''
                                                )
                                            );
                                        ?>

                                        <?php if (
                                            $groupName !== ''
                                            && strcasecmp($groupName, 'Common') !== 0
                                        ): ?>
                                            <small class="text-muted">
                                                Group:
                                                <strong>
                                                    <?php echo taoEscape($groupName); ?>
                                                </strong>
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>

                            <?php else: ?>

                                <span class="tao-empty">
                                    Class Teacher নয়
                                </span>

                            <?php endif; ?>
                        </td>

                        <td>
                            <?php if ($hasSubject): ?>

                                <?php foreach ($teacherSubjectAssignments as $assignment): ?>
                                    <div class="tao-assignment-item tao-subject-item">

                                        <div>
                                            <span class="tao-class-section">
                                                Class
                                                <?php echo taoEscape($assignment['class_name']); ?>
                                                —
                                                <?php echo taoEscape($assignment['section_name']); ?>
                                            </span>
                                        </div>

                                        <div class="tao-subject-name">
                                            <?php if (
                                                trim((string)($assignment['subject_name'] ?? '')) !== ''
                                            ): ?>
                                                <?php echo taoEscape($assignment['subject_name']); ?>
                                            <?php else: ?>
                                                Unknown Subject
                                                (ID:
                                                <?php echo (int)$assignment['subject_id']; ?>)
                                            <?php endif; ?>
                                        </div>

                                    </div>
                                <?php endforeach; ?>

                            <?php else: ?>

                                <span class="tao-empty">
                                    Subject Teacher নয়
                                </span>

                            <?php endif; ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($teachers)): ?>
                    <tr>
                        <td
                            colspan="6"
                            class="text-center text-muted py-5"
                        >
                            কোনো Teacher account পাওয়া যায়নি।
                        </td>
                    </tr>
                <?php endif; ?>

                    <tr
                        id="teacherAssignmentNoResult"
                        style="display:none;"
                    >
                        <td
                            colspan="6"
                            class="text-center py-5 text-muted"
                        >
                            Search/Filter অনুযায়ী কোনো Teacher পাওয়া যায়নি।
                        </td>
                    </tr>

                </tbody>
            </table>
        </div>

    </div>

</div>

<script>
document.addEventListener(
    'DOMContentLoaded',
    function () {

        const searchInput =
            document.getElementById(
                'teacherAssignmentSearch'
            );

        const rows =
            Array.from(
                document.querySelectorAll(
                    '.teacher-assignment-row'
                )
            );

        const filterButtons =
            Array.from(
                document.querySelectorAll(
                    '.tao-filter-btn'
                )
            );

        const noResult =
            document.getElementById(
                'teacherAssignmentNoResult'
            );

        const visibleCount =
            document.getElementById(
                'visibleTeacherCount'
            );

        let activeFilter = 'all';

        function applyFilter() {

            const keyword =
                (
                    searchInput
                        ? searchInput.value
                        : ''
                )
                .trim()
                .toLowerCase();

            let shown = 0;

            rows.forEach(
                function (row) {

                    const assignmentType =
                        row.dataset.assignmentType
                        || '';

                    const searchText =
                        row.dataset.search
                        || '';

                    let filterMatch = false;

                    if (activeFilter === 'all') {

                        filterMatch = true;

                    } else if (
                        activeFilter === 'class'
                    ) {

                        filterMatch =
                            assignmentType === 'class'
                            || assignmentType === 'both';

                    } else if (
                        activeFilter === 'subject'
                    ) {

                        filterMatch =
                            assignmentType === 'subject'
                            || assignmentType === 'both';

                    } else {

                        filterMatch =
                            assignmentType === activeFilter;
                    }

                    const searchMatch =
                        keyword === ''
                        || searchText.includes(
                            keyword
                        );

                    const show =
                        filterMatch
                        && searchMatch;

                    row.style.display =
                        show ? '' : 'none';

                    if (show) {
                        shown++;
                    }
                }
            );

            if (noResult) {
                noResult.style.display =
                    shown === 0
                        ? ''
                        : 'none';
            }

            if (visibleCount) {
                visibleCount.textContent =
                    shown + ' Teacher';
            }
        }

        if (searchInput) {
            searchInput.addEventListener(
                'input',
                applyFilter
            );
        }

        filterButtons.forEach(
            function (button) {

                button.addEventListener(
                    'click',
                    function () {

                        activeFilter =
                            this.dataset.filter
                            || 'all';

                        filterButtons.forEach(
                            function (item) {
                                item.classList.remove(
                                    'active'
                                );
                            }
                        );

                        this.classList.add(
                            'active'
                        );

                        applyFilter();
                    }
                );
            }
        );

        applyFilter();
    }
);
</script>

<?php require __DIR__ . '/footer.php'; ?>
