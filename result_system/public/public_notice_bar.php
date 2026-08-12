<?php
// result_system/public/public_notice_bar.php
$public_result_notices = [];

try {
    if (!isset($pdo_result) || !($pdo_result instanceof PDO)) {
        require_once __DIR__ . '/../db_config.php';
    }

    $stmt = $pdo_result->query(
        "SELECT id, title, notice_text, publish_date
         FROM result_notices
         WHERE status = 'active'
         ORDER BY publish_date DESC, id DESC
         LIMIT 10"
    );
    $public_result_notices = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Public Result Notice Error: ' . $e->getMessage());
    $public_result_notices = [];
}

if (!function_exists('publicResultNoticeE')) {
    function publicResultNoticeE($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
?>

<?php if (!empty($public_result_notices)): ?>
<style>
.public-result-notice {
    width: min(1160px, calc(100% - 30px));
    margin: 18px auto 12px;
    display: flex;
    align-items: stretch;
    overflow: hidden;
    border: 1px solid #f0c36d;
    border-radius: 8px;
    background: #fff8df;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}
.public-result-notice-label {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 10px 15px;
    background: #dc3545;
    color: #fff;
    font-weight: 700;
    white-space: nowrap;
    z-index: 2;
}
.public-result-notice-window {
    flex: 1 1 auto;
    overflow: hidden;
    display: flex;
    align-items: center;
    min-height: 44px;
}
.public-result-notice-track {
    display: inline-flex;
    align-items: center;
    gap: 36px;
    min-width: max-content;
    white-space: nowrap;
    padding-left: 100%;
    animation: publicResultNoticeMove 28s linear infinite;
}
.public-result-notice:hover .public-result-notice-track {
    animation-play-state: paused;
}
.public-result-notice-item {
    color: #222;
    font-size: 15px;
    font-weight: 600;
}
.public-result-notice-item strong {
    color: #b02a37;
}
.public-result-notice-dot {
    color: #d39e00;
    font-weight: 900;
}
@keyframes publicResultNoticeMove {
    from { transform: translateX(0); }
    to { transform: translateX(-100%); }
}
@media (max-width: 576px) {
    .public-result-notice {
        width: calc(100% - 20px);
        margin-top: 12px;
    }
    .public-result-notice-label {
        padding: 9px 10px;
        font-size: 13px;
    }
    .public-result-notice-item {
        font-size: 13px;
    }
    .public-result-notice-track {
        animation-duration: 22s;
    }
}
</style>

<div class="public-result-notice" role="region" aria-label="Result Notice Board">
    <div class="public-result-notice-label">📢 Notice</div>
    <div class="public-result-notice-window">
        <div class="public-result-notice-track">
            <?php foreach ($public_result_notices as $i => $notice): ?>
                <span class="public-result-notice-item">
                    <?php if (trim((string)$notice['title']) !== ''): ?>
                        <strong><?= publicResultNoticeE($notice['title']) ?></strong>
                    <?php endif; ?>
                    <?php if (trim((string)$notice['notice_text']) !== ''): ?>
                        <?php if (trim((string)$notice['title']) !== ''): ?> — <?php endif; ?>
                        <?= publicResultNoticeE($notice['notice_text']) ?>
                    <?php endif; ?>
                </span>
                <?php if ($i < count($public_result_notices) - 1): ?>
                    <span class="public-result-notice-dot">●</span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>
