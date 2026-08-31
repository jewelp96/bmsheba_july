<?php
// File: result_system/teacher_live_status.php

session_start();

if (
    empty($_SESSION['user_id'])
    || (string)($_SESSION['user_type'] ?? '') !== 'admin'
) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';
require __DIR__ . '/header.php';

function tlsEsc($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$pdo_result->exec(
    "CREATE TABLE IF NOT EXISTS teacher_presence (
        user_id INT NOT NULL,
        username VARCHAR(100) DEFAULT NULL,
        full_name VARCHAR(190) DEFAULT NULL,
        current_page VARCHAR(190) DEFAULT NULL,
        page_label VARCHAR(190) DEFAULT NULL,
        exam_name VARCHAR(190) DEFAULT NULL,
        class_name VARCHAR(100) DEFAULT NULL,
        section_name VARCHAR(100) DEFAULT NULL,
        subject_name VARCHAR(190) DEFAULT NULL,
        ip_address VARCHAR(64) DEFAULT NULL,
        last_seen DATETIME NOT NULL,
        first_seen DATETIME NOT NULL,
        PRIMARY KEY (user_id),
        KEY idx_teacher_presence_last_seen (last_seen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$sql = "SELECT
            u.id, u.username, u.full_name,
            p.current_page, p.page_label, p.exam_name,
            p.class_name, p.section_name, p.subject_name,
            p.ip_address, p.last_seen,
            CASE
                WHEN p.last_seen IS NOT NULL
                 AND p.last_seen >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                THEN 1 ELSE 0
            END AS is_online
        FROM users u
        LEFT JOIN teacher_presence p
            ON p.user_id = u.id
        WHERE u.role = 'teacher'
        ORDER BY
            is_online DESC,
            p.last_seen DESC,
            u.full_name ASC,
            u.username ASC";

$teachers =
    $pdo_result->query($sql)
        ->fetchAll(PDO::FETCH_ASSOC);

$total = count($teachers);
$online = 0;
$markEntry = 0;

foreach ($teachers as $t) {
    if ((int)$t['is_online'] === 1) {
        $online++;

        if (
            in_array(
                strtolower(
                    (string)$t['current_page']
                ),
                [
                    'mark_entry.php',
                    'mark_entry_subject.php',
                    'mark_entry_class_teacher.php'
                ],
                true
            )
        ) {
            $markEntry++;
        }
    }
}

$offline = $total - $online;
?>

<style>
.live-card{border:0;border-radius:16px}
.live-num{font-size:30px;font-weight:800}
.live-dot{display:inline-block;width:11px;height:11px;border-radius:50%;margin-right:6px}
.dot-on{background:#1cc88a;box-shadow:0 0 0 4px rgba(28,200,138,.15)}
.dot-off{background:#858796}
.live-table thead th{background:#263746;color:#fff;text-align:center;vertical-align:middle;white-space:nowrap}
.live-table td{vertical-align:middle}
.teacher-name{font-weight:800}
.context-box{background:#f8f9fc;border:1px solid #e3e6f0;border-radius:8px;padding:7px 9px}
</style>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="fas fa-signal text-success me-2"></i>
                Live Teacher Monitor
            </h3>

            <div class="text-muted">
                কোন Teacher এখন system-এ Online এবং Mark Entry করছে
            </div>
        </div>

        <span class="badge bg-success px-3 py-2">
            Auto Refresh: 10 sec
        </span>
    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-lg-3">
            <div class="card live-card shadow-sm">
                <div class="card-body">
                    <div class="text-muted fw-bold">
                        Total Teacher
                    </div>
                    <div class="live-num">
                        <?php echo $total; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card live-card shadow-sm">
                <div class="card-body">
                    <div class="text-success fw-bold">
                        <span class="live-dot dot-on"></span>
                        Online Now
                    </div>
                    <div class="live-num text-success">
                        <?php echo $online; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card live-card shadow-sm">
                <div class="card-body">
                    <div class="text-primary fw-bold">
                        Mark Entry Now
                    </div>
                    <div class="live-num text-primary">
                        <?php echo $markEntry; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card live-card shadow-sm">
                <div class="card-body">
                    <div class="text-muted fw-bold">
                        <span class="live-dot dot-off"></span>
                        Offline
                    </div>
                    <div class="live-num text-secondary">
                        <?php echo $offline; ?>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <div class="card shadow border-0">

        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0">
                Teacher Live Status
            </h5>
        </div>

        <div class="table-responsive">

            <table class="table table-bordered table-hover mb-0 live-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Teacher</th>
                        <th>Status</th>
                        <th>Current Page</th>
                        <th>Current Work</th>
                        <th>Last Seen</th>
                        <th>IP</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($teachers as $t): ?>
                        <?php
                        $isOnline =
                            (int)$t['is_online'] === 1;

                        $currentPage =
                            strtolower(
                                (string)$t['current_page']
                            );

                        $isMark =
                            $isOnline
                            &&
                            in_array(
                                $currentPage,
                                [
                                    'mark_entry.php',
                                    'mark_entry_subject.php',
                                    'mark_entry_class_teacher.php'
                                ],
                                true
                            );
                        ?>

                        <tr>

                            <td class="text-center fw-bold">
                                <?php echo (int)$t['id']; ?>
                            </td>

                            <td>
                                <div class="teacher-name">
                                    <?php
                                    echo tlsEsc(
                                        $t['full_name']
                                        ?: $t['username']
                                    );
                                    ?>
                                </div>

                                <small class="text-primary">
                                    @<?php echo tlsEsc($t['username']); ?>
                                </small>
                            </td>

                            <td class="text-center">

                                <?php if ($isOnline): ?>

                                    <span class="badge bg-success px-2 py-2">
                                        <span class="live-dot dot-on"></span>
                                        ONLINE
                                    </span>

                                <?php else: ?>

                                    <span class="badge bg-secondary px-2 py-2">
                                        <span class="live-dot dot-off"></span>
                                        OFFLINE
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td class="text-center">

                                <?php if ($isOnline): ?>

                                    <span class="badge <?php echo $isMark ? 'bg-primary' : 'bg-info text-dark'; ?>">
                                        <?php
                                        if (
                                            $currentPage
                                            === 'mark_entry_subject.php'
                                        ) {
                                            $displayPage =
                                                'Subject Teacher Mark Entry';

                                        } elseif (
                                            $currentPage
                                            === 'mark_entry_class_teacher.php'
                                        ) {
                                            $displayPage =
                                                'Class Teacher Mark Entry';

                                        } elseif (
                                            $currentPage
                                            === 'mark_entry.php'
                                        ) {
                                            $displayPage =
                                                'Mark Entry';

                                        } else {
                                            $displayPage =
                                                $t['page_label']
                                                ?: $t['current_page']
                                                ?: 'System';
                                        }

                                        echo tlsEsc(
                                            $displayPage
                                        );
                                        ?>
                                    </span>

                                <?php else: ?>

                                    —

                                <?php endif; ?>

                            </td>

                            <td>

                                <?php if ($isOnline): ?>

                                    <div class="context-box">

                                        <div class="fw-bold mb-1 <?php echo $isMark ? 'text-success' : 'text-primary'; ?>">
                                            <?php
                                            echo $isMark
                                                ? 'Number Input করছে'
                                                : 'System ব্যবহার করছে';
                                            ?>
                                        </div>

                                        <?php if (!empty($t['exam_name'])): ?>
                                            <span class="badge bg-light text-dark border me-1">
                                                Exam:
                                                <?php echo tlsEsc($t['exam_name']); ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($t['class_name'])): ?>
                                            <span class="badge bg-light text-dark border me-1">
                                                Class:
                                                <?php echo tlsEsc($t['class_name']); ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($t['section_name'])): ?>
                                            <span class="badge bg-light text-dark border me-1">
                                                Section:
                                                <?php echo tlsEsc($t['section_name']); ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($t['subject_name'])): ?>
                                            <span class="badge bg-light text-dark border me-1">
                                                Subject:
                                                <?php echo tlsEsc($t['subject_name']); ?>
                                            </span>
                                        <?php endif; ?>

                                    </div>

                                <?php else: ?>

                                    <span class="text-muted">
                                        এখন system-এ নেই
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td class="text-center">
                                <?php
                                if ($t['last_seen']) {
                                    echo tlsEsc(
                                        date(
                                            'd-M-y h:i A',
                                            strtotime(
                                                (string)$t['last_seen']
                                            )
                                        )
                                    );
                                } else {
                                    echo '<span class="text-muted">No activity</span>';
                                }
                                ?>
                            </td>

                            <td class="text-center small text-muted">
                                <?php
                                echo $isOnline
                                    ? tlsEsc($t['ip_address'] ?? '')
                                    : '—';
                                ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($teachers)): ?>
                        <tr>
                            <td
                                colspan="7"
                                class="text-center py-4 text-muted"
                            >
                                কোনো Teacher account পাওয়া যায়নি।
                            </td>
                        </tr>
                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script>
setTimeout(function () {
    window.location.reload();
}, 10000);
</script>

<?php require __DIR__ . '/footer.php'; ?>