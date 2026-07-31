<?php
// File: result_system/teacher_notice_bar.php
// এই file teacher_dashboard.php থেকে include হবে।

if (!isset($pdo_result) || !($pdo_result instanceof PDO)) {
    return;
}

$dashboard_notices = [];

try {
    $notice_stmt = $pdo_result->query(
        "SELECT id, title, message
         FROM dashboard_notices
         WHERE status = 'active'
           AND (start_at IS NULL OR start_at <= NOW())
           AND (end_at IS NULL OR end_at >= NOW())
         ORDER BY priority DESC, id DESC"
    );

    $dashboard_notices = $notice_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // SQL import না করা থাকলে dashboard crash করবে না।
    error_log('Teacher notice bar: ' . $e->getMessage());
    $dashboard_notices = [];
}

if (!$dashboard_notices) {
    return;
}

$notice_text_length = 0;

foreach ($dashboard_notices as $dashboard_notice) {
    $notice_text_length += mb_strlen(
        (string)$dashboard_notice['title']
        . ' '
        . (string)$dashboard_notice['message'],
        'UTF-8'
    );
}

$notice_duration = max(
    22,
    min(95, (int)ceil($notice_text_length / 7))
);

function teacherNoticeEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<style>
.teacher-notice-board {
    display: flex;
    align-items: stretch;
    overflow: hidden;
    min-height: 54px;
    margin-bottom: 22px;
    border: 1px solid #f0b429;
    border-radius: 10px;
    background: #fff8df;
    box-shadow: 0 5px 16px rgba(0, 0, 0, 0.10);
}

.teacher-notice-label {
    position: relative;
    z-index: 3;
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 8px;
    padding: 0 18px;
    color: #fff;
    background: linear-gradient(135deg, #d62828, #ef476f);
    font-size: 17px;
    font-weight: 800;
    white-space: nowrap;
}

.teacher-notice-window {
    position: relative;
    display: flex;
    flex: 1 1 auto;
    align-items: center;
    overflow: hidden;
    min-width: 0;
}

.teacher-notice-track {
    display: inline-flex;
    align-items: center;
    width: max-content;
    min-width: max-content;
    padding-left: 100%;
    white-space: nowrap;
    animation:
        teacherNoticeMove
        <?= (int)$notice_duration ?>s
        linear
        infinite;
    will-change: transform;
}

.teacher-notice-board:hover .teacher-notice-track {
    animation-play-state: paused;
}

.teacher-notice-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 0 14px;
    color: #2d3436;
    font-size: 16px;
    font-weight: 600;
}

.teacher-notice-title {
    color: #b42318;
    font-weight: 900;
}

.teacher-notice-separator {
    color: #e09f3e;
    font-size: 18px;
}

@keyframes teacherNoticeMove {
    from {
        transform: translateX(0);
    }

    to {
        transform: translateX(-100%);
    }
}

@media (max-width: 767.98px) {
    .teacher-notice-board {
        min-height: 48px;
    }

    .teacher-notice-label {
        padding: 0 10px;
        font-size: 14px;
    }

    .teacher-notice-item {
        font-size: 14px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .teacher-notice-track {
        animation: none;
        padding-left: 12px;
        overflow-x: auto;
    }
}
</style>

<div
    class="teacher-notice-board no-print"
    role="region"
    aria-label="Teacher notices"
>
    <div class="teacher-notice-label">
        <i class="fas fa-bullhorn"></i>
        নোটিশ
    </div>

    <div class="teacher-notice-window">
        <div class="teacher-notice-track">
            <?php foreach ($dashboard_notices as $notice_index => $dashboard_notice): ?>
                <span class="teacher-notice-item">
                    <span class="teacher-notice-title">
                        <?= teacherNoticeEscape($dashboard_notice['title']) ?>:
                    </span>

                    <span>
                        <?= teacherNoticeEscape($dashboard_notice['message']) ?>
                    </span>
                </span>

                <?php if ($notice_index < count($dashboard_notices) - 1): ?>
                    <span class="teacher-notice-separator">
                        ◆
                    </span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>