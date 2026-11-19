<?php
// File: result_system/admin_dashboard.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (
    strtolower((string)($_SESSION['user_type'] ?? ''))
    !== 'admin'
) {
    header('Location: teacher_dashboard.php');
    exit;
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';

$total_exams = 0;
$total_subjects = 0;
$total_marks_entry = 0;
$active_notices = 0;

try {
    $total_exams = (int)$pdo_result->query(
        "SELECT COUNT(*) FROM exams"
    )->fetchColumn();

    $total_subjects = (int)$pdo_result->query(
        "SELECT COUNT(*) FROM subjects"
    )->fetchColumn();

    $total_marks_entry = (int)$pdo_result->query(
        "SELECT COUNT(DISTINCT student_id) FROM marks"
    )->fetchColumn();
} catch (Throwable $e) {
    error_log('Admin dashboard stats: ' . $e->getMessage());
}

try {
    $active_notices = (int)$pdo_result->query(
        "SELECT COUNT(*)
         FROM dashboard_notices
         WHERE status = 'active'
           AND (start_at IS NULL OR start_at <= NOW())
           AND (end_at IS NULL OR end_at >= NOW())"
    )->fetchColumn();
} catch (Throwable $e) {
    $active_notices = 0;
}

include __DIR__ . '/header.php';
?>

<style>
.dashboard-card {
    height: 100%;
    overflow: hidden;
    border: none;
    border-radius: 15px;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.dashboard-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
}

.card-icon {
    margin-bottom: 15px;
    font-size: 2.5rem;
    opacity: 0.85;
}

.stat-card {
    border-left: 5px solid;
}

.bg-gradient-primary-custom {
    color: #fff;
    background: linear-gradient(45deg, #4e73df, #224abe);
}

.bg-gradient-success-custom {
    color: #fff;
    background: linear-gradient(45deg, #1cc88a, #13855c);
}

.bg-gradient-info-custom {
    color: #fff;
    background: linear-gradient(45deg, #36b9cc, #258391);
}

.bg-gradient-warning-custom {
    color: #fff;
    background: linear-gradient(45deg, #f6c23e, #dda20a);
}

.bg-gradient-purple-custom {
    color: #fff;
    background: linear-gradient(45deg, #6f42c1, #5a32a3);
}

.bg-gradient-danger-custom {
    color: #fff;
    background: linear-gradient(45deg, #e74a3b, #c0392b);
}

.bg-gradient-dark-custom {
    color: #fff;
    background: linear-gradient(45deg, #5a5c69, #373840);
}

.bg-gradient-notice-custom {
    color: #fff;
    background: linear-gradient(45deg, #ff6b35, #d62828);
}

.bg-gradient-teacher-check-custom {
    color: #fff;
    background: linear-gradient(45deg, #4e73df, #224abe);
}
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    <div class="d-flex flex-column flex-md-row
                justify-content-between align-items-md-center
                gap-3 mb-4"
    >
        <div>
            <h3 class="fw-bold">
                <i class="fas fa-tachometer-alt text-primary"></i>
                রেজাল্ট ড্যাশবোর্ড
            </h3>

            <p class="text-muted mb-0">
                স্বাগতম,
                <strong><?= htmlspecialchars(
                    (string)($_SESSION['username'] ?? ''),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?></strong>
            </p>
        </div>

        <div>
            <span class="badge bg-secondary p-2 me-2">
                <?= date('d M, Y') ?>
            </span>

            <a
                href="logout.php"
                class="btn btn-danger btn-sm"
            >
                <i class="fas fa-sign-out-alt"></i>
                লগআউট
            </a>
        </div>
    </div>

    <div class="row g-3 mb-5">
        <div class="col-md-3">
            <div
                class="card stat-card shadow h-100 py-2"
                style="border-left-color:#4e73df"
            >
                <div class="card-body">
                    <div class="text-primary text-uppercase fw-bold small">
                        মোট পরীক্ষা
                    </div>

                    <div class="h4 mb-0 fw-bold">
                        <?= $total_exams ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div
                class="card stat-card shadow h-100 py-2"
                style="border-left-color:#1cc88a"
            >
                <div class="card-body">
                    <div class="text-success text-uppercase fw-bold small">
                        মোট বিষয়
                    </div>

                    <div class="h4 mb-0 fw-bold">
                        <?= $total_subjects ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div
                class="card stat-card shadow h-100 py-2"
                style="border-left-color:#36b9cc"
            >
                <div class="card-body">
                    <div class="text-info text-uppercase fw-bold small">
                        মার্ক এন্ট্রি
                    </div>

                    <div class="h4 mb-0 fw-bold">
                        <?= $total_marks_entry ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div
                class="card stat-card shadow h-100 py-2"
                style="border-left-color:#e74a3b"
            >
                <div class="card-body">
                    <div class="text-danger text-uppercase fw-bold small">
                        Active Notice
                    </div>

                    <div class="h4 mb-0 fw-bold">
                        <?= $active_notices ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <h5 class="mb-3 border-bottom pb-2">
        কুইক অ্যাকশন মেনু
    </h5>

    <div class="row g-4">
        <div class="col-6 col-md-4 col-lg-3">
            <a
                href="manage_notices.php"
                class="text-decoration-none"
            >
                <div class="card dashboard-card bg-gradient-notice-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-bullhorn card-icon"></i>

                        <h5 class="fw-bold">
                            Teacher Notice
                        </h5>

                        <small>
                            Add, edit, activate or delete notice
                        </small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="mark_entry.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-primary-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-pen-alt card-icon"></i>
                        <h5 class="fw-bold">Marks Entry</h5>
                        <small>Input marks</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="print_tabulation_admin.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-success-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-table card-icon"></i>
                        <h5 class="fw-bold">Result Sheet</h5>
                        <small>Class tabulation</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="print_marksheet.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-info-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-print card-icon"></i>
                        <h5 class="fw-bold">Marksheet</h5>
                        <small>Individual marksheet</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="class_merit_list.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-danger-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-trophy card-icon"></i>
                        <h5 class="fw-bold">Merit List</h5>
                        <small>Show merit list</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="exam_setup.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-warning-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-edit card-icon"></i>
                        <h5 class="fw-bold">Exam Setup</h5>
                        <small>Create exam</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="subject_setup.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-dark-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-book card-icon"></i>
                        <h5 class="fw-bold">Subject Setup</h5>
                        <small>Add subject</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="grade_setup.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-warning-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-star card-icon"></i>
                        <h5 class="fw-bold">Grade Setup</h5>
                        <small>Set grade point</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="assign_teacher.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-purple-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-chalkboard-teacher card-icon"></i>
                        <h5 class="fw-bold">Assign Teacher</h5>
                        <small>Class and subject assignment</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="manage_teachers.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-primary-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-user-plus card-icon"></i>
                        <h5 class="fw-bold">Manage Teacher</h5>
                        <small>Add or update teacher</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="result_analysis.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-danger-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-chart-line card-icon"></i>
                        <h5 class="fw-bold">Result Analysis</h5>
                        <small>Analysis and report</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="set_optional_subject.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-info-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-plus-circle card-icon"></i>
                        <h5 class="fw-bold">4th Subject</h5>
                        <small>Set optional subject</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="result_control.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-dark-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-lock card-icon"></i>
                        <h5 class="fw-bold">Result Control</h5>
                        <small>Mark entry control</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="admin_activity_logs.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-success-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-history card-icon"></i>
                        <h5 class="fw-bold">Activity Log</h5>
                        <small>View system activity</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
    <a href="manage_public_result_notice.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-warning-custom text-center py-4 notice-card-hover">
            <div class="card-body">
                <i class="fas fa-bullhorn card-icon"></i>
                <h5 class="fw-bold">Public Result Notice</h5>
                <small>Manage public notice board</small>
            </div>
        </div>
    </a>
</div>

 <div class="col-6 col-md-4 col-lg-3">
    <a href="subject_mark_submission_monitor.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-warning-custom text-center py-4 notice-card-hover">
            <div class="card-body">
                <i class="fas fa-bullhorn card-icon"></i>
                <h5 class="fw-bold">Number Input Pending </h5>
                <small>Show your number input info</small>
            </div>
        </div>
    </a>
</div>
<div class="col-6 col-md-4 col-lg-3">
    <a href="result_overview.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-warning-custom text-center py-4 notice-card-hover">
            <div class="card-body">
                <i class="fas fa-chart-pie card-icon"></i>
                <h5 class="fw-bold">Result Overview</h5>
                <small>All class & section result summary</small>
            </div>
        </div>
    </a>
</div>

<div class="col-6 col-md-4 col-lg-3">
    <a href="teacher_assignment_check.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-teacher-check-custom text-center py-4">
            <div class="card-body">
                <i class="fas fa-user-check card-icon"></i>

                <h5 class="fw-bold">
                    Teacher Monitor
                </h5>

                <small>
                    Check teacher assignment & marks
                </small>
            </div>
        </div>
    </a>
</div>

<!-- Teacher Assignment Overview Card -->
<div class="col-6 col-md-4 col-lg-3">
    <a href="teacher_assignment_overview.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-info-custom text-center py-4">
            <div class="card-body">
                <i class="fas fa-chalkboard-teacher card-icon"></i>
                <h5 class="fw-bold">Teacher Overview</h5>
                <small>Class & subject teacher list</small>
            </div>
        </div>
    </a>
</div>

<div class="col-6 col-md-4 col-lg-3">
    <a href="teacher_live_status.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-success-custom text-center py-4">
            <div class="card-body">
                <i class="fas fa-signal card-icon"></i>
                <h5 class="fw-bold">Live Teacher Monitor</h5>
                <small>Online & mark entry status</small>
            </div>
        </div>
    </a>
</div>

<!-- NEW: Blind Test Manager -->
<div class="col-6 col-md-4 col-lg-3">
    <a href="blind_exam_manager.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-purple-custom text-center py-4">
            <div class="card-body">
                <i class="fas fa-user-secret card-icon"></i>
                <h5 class="fw-bold">Blind Test Manager</h5>
                <small>Generate & manage code numbers</small>
            </div>
        </div>
    </a>
</div>

<!-- NEW: Blind Mark Entry -->
<div class="col-6 col-md-4 col-lg-3">
    <a href="blind_mark_entry.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-primary-custom text-center py-4">
            <div class="card-body">
                <i class="fas fa-keyboard card-icon"></i>
                <h5 class="fw-bold">Blind Mark Entry</h5>
                <small>Enter Test marks by code number</small>
            </div>
        </div>
    </a>
</div>


    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>