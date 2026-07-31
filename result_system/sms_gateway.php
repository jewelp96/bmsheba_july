<?php
// File: result_system/sms_gateway.php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !isset($_SESSION['user_id']) ||
    strtolower(
        (string)($_SESSION['user_type'] ?? '')
    ) !== 'admin'
) {
    header('Location: login.php');
    exit;
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/sms_gateway_helper.php';

if (empty($_SESSION['sms_gateway_csrf'])) {
    $_SESSION['sms_gateway_csrf'] =
        bin2hex(random_bytes(32));
}

$csrfToken =
    (string)$_SESSION['sms_gateway_csrf'];

$pageMessage = '';
$tableReady = smsGatewayEnsureTables(
    $pdo_result
);

function smsGatewayVerifyCsrf(): void
{
    $posted = (string)(
        $_POST['csrf_token'] ?? ''
    );

    $session = (string)(
        $_SESSION['sms_gateway_csrf'] ?? ''
    );

    if (
        $session === '' ||
        !hash_equals($session, $posted)
    ) {
        throw new RuntimeException(
            'Security token invalid। Page refresh করে আবার চেষ্টা করুন।'
        );
    }
}

if (
    $tableReady &&
    isset($_POST['save_gateway'])
) {
    try {
        smsGatewayVerifyCsrf();

        $apiUrl = trim(
            (string)($_POST['api_url'] ?? '')
        );

        $senderId = trim(
            (string)($_POST['sender_id'] ?? '')
        );

        $apiKey = trim(
            (string)($_POST['api_key'] ?? '')
        );

        $isActive = isset($_POST['is_active'])
            ? 1
            : 0;

        if (
            stripos(
                $apiUrl,
                'https://api.automas.com.bd/'
            ) !== 0
        ) {
            throw new RuntimeException(
                'সঠিক Automas HTTPS API URL দিন।'
            );
        }

        if ($senderId === '') {
            throw new RuntimeException(
                'Approved Sender ID লিখুন।'
            );
        }

        $current = smsGatewayLoadSettings(
            $pdo_result,
            false
        );

        $encryptedKey = (string)(
            $current['api_key_encrypted'] ?? ''
        );

        if ($apiKey !== '') {
            $encryptedKey =
                smsGatewayEncrypt($apiKey);
        }

        if ($encryptedKey === '') {
            throw new RuntimeException(
                'API Key লিখুন।'
            );
        }

        $stmt = $pdo_result->prepare(
            "UPDATE sms_gateway_settings
             SET
                provider_name = 'Automas',
                api_url = ?,
                api_key_encrypted = ?,
                sender_id = ?,
                is_active = ?,
                updated_by = ?
             WHERE id = 1"
        );

        $stmt->execute([
            $apiUrl,
            $encryptedKey,
            $senderId,
            $isActive,
            (int)$_SESSION['user_id'],
        ]);

        $pageMessage =
            "<div class='alert alert-success shadow-sm'>
                SMS Gateway settings save হয়েছে।
            </div>";
    } catch (Throwable $e) {
        $pageMessage =
            "<div class='alert alert-danger shadow-sm'>"
            . smsGatewayEscape($e->getMessage())
            . "</div>";
    }
}

if (
    $tableReady &&
    isset($_POST['send_test_sms'])
) {
    try {
        smsGatewayVerifyCsrf();

        $contacts = trim(
            (string)($_POST['test_contacts'] ?? '')
        );

        $message = trim(
            (string)($_POST['test_message'] ?? '')
        );

        $sendResult = automasSendSms(
            $pdo_result,
            $contacts,
            $message,
            'admin_test'
        );

        $alertClass = !empty(
            $sendResult['success']
        ) ? 'success' : 'danger';

        $extra = '';

        if (
            isset($sendResult['status']) &&
            $sendResult['status'] !== null
        ) {
            $extra .=
                '<br>Status: <strong>'
                . (int)$sendResult['status']
                . ' - '
                . smsGatewayEscape(
                    smsGatewayStatusMessage(
                        (int)$sendResult['status']
                    )
                )
                . '</strong>';
        }

        if (!empty($sendResult['sms_id'])) {
            $extra .=
                '<br>SMS ID: <strong>'
                . smsGatewayEscape(
                    $sendResult['sms_id']
                )
                . '</strong>';
        }

        $pageMessage =
            "<div class='alert alert-{$alertClass} shadow-sm'>"
            . smsGatewayEscape(
                $sendResult['message']
            )
            . $extra
            . "</div>";
    } catch (Throwable $e) {
        $pageMessage =
            "<div class='alert alert-danger shadow-sm'>"
            . smsGatewayEscape($e->getMessage())
            . "</div>";
    }
}

$settings = smsGatewayLoadSettings(
    $pdo_result,
    true
);

$apiKeyMasked = '';

if ((string)$settings['api_key'] !== '') {
    $apiKey = (string)$settings['api_key'];

    $apiKeyMasked =
        str_repeat(
            '•',
            max(8, strlen($apiKey) - 4)
        )
        . substr($apiKey, -4);
}

try {
    $logs = $pdo_result->query(
        "SELECT *
         FROM sms_gateway_logs
         ORDER BY id DESC
         LIMIT 50"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $logs = [];
}

include __DIR__ . '/header.php';
?>

<style>
.sms-gateway-card {
    border: 0;
    border-radius: 14px;
    overflow: hidden;
}

.sms-api-key-note {
    font-family: Consolas, monospace;
}

.sms-log-message {
    max-width: 260px;
    white-space: normal;
    word-break: break-word;
}
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    <?= $pageMessage ?>

    <?php if (!$tableReady): ?>
        <div class="alert alert-danger">
            SMS Gateway table পাওয়া যায়নি।
            প্রথমে <b>add_automas_sms_gateway.sql</b>
            phpMyAdmin-এ import করুন।
        </div>
    <?php endif; ?>

    <div
        class="d-flex flex-column flex-md-row
               justify-content-between
               align-items-md-center gap-3 mb-4"
    >
        <div>
            <h3 class="fw-bold text-primary mb-1">
                <i class="fas fa-sms"></i>
                Automas SMS Gateway
            </h3>

            <p class="text-muted mb-0">
                API configuration, Test SMS এবং OTP delivery control
            </p>
        </div>

        <a
            href="admin_dashboard.php"
            class="btn btn-dark"
        >
            <i class="fas fa-arrow-left"></i>
            Dashboard
        </a>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow sms-gateway-card h-100">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="m-0 fw-bold">
                        <i class="fas fa-cogs"></i>
                        Gateway Settings
                    </h5>
                </div>

                <div class="card-body p-4">
                    <form method="POST">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= smsGatewayEscape(
                                $csrfToken
                            ) ?>"
                        >

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                API URL
                            </label>

                            <input
                                type="url"
                                name="api_url"
                                class="form-control"
                                value="<?= smsGatewayEscape(
                                    $settings['api_url']
                                ) ?>"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                Approved Sender ID
                            </label>

                            <input
                                type="text"
                                name="sender_id"
                                class="form-control"
                                value="<?= smsGatewayEscape(
                                    $settings['sender_id']
                                ) ?>"
                                placeholder="Example: 8809617630000"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                API Key
                            </label>

                            <input
                                type="password"
                                name="api_key"
                                class="form-control"
                                autocomplete="new-password"
                                placeholder="<?= $apiKeyMasked !== ''
                                    ? 'নতুন key না দিলে পুরোনো key থাকবে'
                                    : 'Generate করা API key দিন' ?>"
                            >

                            <?php if ($apiKeyMasked !== ''): ?>
                                <small
                                    class="text-success
                                           sms-api-key-note"
                                >
                                    Saved:
                                    <?= smsGatewayEscape(
                                        $apiKeyMasked
                                    ) ?>
                                </small>
                            <?php endif; ?>
                        </div>

                        <div
                            class="form-check form-switch mb-4"
                        >
                            <input
                                type="checkbox"
                                name="is_active"
                                value="1"
                                class="form-check-input"
                                id="smsGatewayActive"
                                <?= (int)$settings['is_active'] === 1
                                    ? 'checked'
                                    : '' ?>
                            >

                            <label
                                class="form-check-label fw-bold"
                                for="smsGatewayActive"
                            >
                                SMS Gateway Active
                            </label>
                        </div>

                        <button
                            type="submit"
                            name="save_gateway"
                            class="btn btn-primary w-100 fw-bold"
                            <?= !$tableReady
                                ? 'disabled'
                                : '' ?>
                        >
                            <i class="fas fa-save"></i>
                            Settings Save করুন
                        </button>
                    </form>

                    <div class="alert alert-warning mt-4 mb-0">
                        <b>Security:</b>
                        API Key database-এ encrypted অবস্থায় save হয়।
                        <code>sms_gateway_secret.php</code>
                        file অবশ্যই backup রাখবে।
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow sms-gateway-card h-100">
                <div class="card-header bg-success text-white py-3">
                    <h5 class="m-0 fw-bold">
                        <i class="fas fa-paper-plane"></i>
                        Test SMS পাঠান
                    </h5>
                </div>

                <div class="card-body p-4">
                    <form
                        method="POST"
                        id="testSmsForm"
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= smsGatewayEscape(
                                $csrfToken
                            ) ?>"
                        >

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                Mobile Number
                            </label>

                            <textarea
                                name="test_contacts"
                                class="form-control"
                                rows="2"
                                placeholder="017XXXXXXXX অথবা একাধিক হলে comma দিয়ে"
                                required
                            ><?= smsGatewayEscape(
                                $_POST['test_contacts']
                                ?? ''
                            ) ?></textarea>

                            <small class="text-muted">
                                Single অথবা comma-separated bulk number support করে।
                            </small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                Message
                            </label>

                            <textarea
                                name="test_message"
                                id="testSmsMessage"
                                class="form-control"
                                rows="5"
                                required
                            ><?= smsGatewayEscape(
                                $_POST['test_message']
                                ?? 'BMUSC SMS Gateway test message.'
                            ) ?></textarea>

                            <div
                                class="d-flex justify-content-between
                                       mt-1 small text-muted"
                            >
                                <span id="smsMessageType">
                                    ASCII
                                </span>

                                <span>
                                    Length:
                                    <b id="smsMessageLength">0</b>
                                </span>
                            </div>
                        </div>

                        <button
                            type="submit"
                            name="send_test_sms"
                            class="btn btn-success w-100 fw-bold"
                            <?= !$tableReady
                                ? 'disabled'
                                : '' ?>
                        >
                            <i class="fas fa-paper-plane"></i>
                            Test SMS পাঠান
                        </button>
                    </form>

                    <div class="alert alert-info mt-4 mb-0">
                        Bangla/Unicode হলে
                        <code>smsformat=8</code>
                        এবং single limit ছাড়ালে
                        <code>type=long</code>
                        automatic পাঠানো হবে।
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow sms-gateway-card mt-4">
        <div class="card-header bg-dark text-white py-3">
            <h5 class="m-0 fw-bold">
                <i class="fas fa-history"></i>
                Recent SMS Logs
            </h5>
        </div>

        <div class="card-body p-0 table-responsive">
            <table
                class="table table-bordered table-striped
                       align-middle mb-0 text-center"
            >
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Purpose</th>
                        <th>Recipient</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>SMS ID</th>
                        <th>Details</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($logs): ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="small">
                                    <?= smsGatewayEscape(
                                        date(
                                            'd-M-Y h:i A',
                                            strtotime(
                                                $log['created_at']
                                            )
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <?= smsGatewayEscape(
                                        $log['purpose']
                                    ) ?>
                                </td>

                                <td>
                                    <?= smsGatewayEscape(
                                        $log['recipient_masked']
                                    ) ?>
                                </td>

                                <td>
                                    <span
                                        class="badge
                                        <?= $log['message_type']
                                            === 'unicode'
                                            ? 'bg-info text-dark'
                                            : 'bg-secondary' ?>"
                                    >
                                        <?= smsGatewayEscape(
                                            strtoupper(
                                                $log['message_type']
                                            )
                                        ) ?>

                                        <?= (int)$log['is_long'] === 1
                                            ? ' / LONG'
                                            : '' ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if (
                                        (int)$log['success'] === 1
                                    ): ?>
                                        <span class="badge bg-success">
                                            Success
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">
                                            Failed
                                        </span>
                                    <?php endif; ?>

                                    <?php if (
                                        $log['provider_status']
                                        !== null
                                    ): ?>
                                        <div class="small mt-1">
                                            Code:
                                            <?= (int)$log[
                                                'provider_status'
                                            ] ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= smsGatewayEscape(
                                        $log['provider_sms_id']
                                        ?? '-'
                                    ) ?>
                                </td>

                                <td class="sms-log-message">
                                    <?= smsGatewayEscape(
                                        $log['provider_message']
                                        ?? '-'
                                    ) ?>

                                    <?php if (
                                        $log['http_code'] !== null
                                    ): ?>
                                        <div class="small text-muted">
                                            HTTP:
                                            <?= (int)$log['http_code'] ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td
                                colspan="7"
                                class="p-4 text-muted"
                            >
                                কোনো SMS log নেই।
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card shadow sms-gateway-card mt-4">
        <div class="card-header bg-warning text-dark py-3">
            <h5 class="m-0 fw-bold">
                Automas Status Code
            </h5>
        </div>

        <div class="card-body">
            <div class="row g-2 small">
                <?php
                $statusCodes = [
                    0 => 'Success',
                    101 => 'Invalid Message Length',
                    102 => 'Sender Not Valid',
                    103 => 'Authentication Failed',
                    104 => 'Invalid User',
                    105 => 'Invalid MSISDN',
                    106 => 'Incorrect API Key',
                    107 => 'Account Suspended',
                    108 => 'IP Not Allowed',
                    109 => 'API Access Not Allowed',
                    110 => 'DND',
                    111 => 'Spam Word',
                    1000 => 'Insufficient Balance',
                    2300 => 'Route Issue',
                    2400 => 'Route Not Permitted',
                    3300 => 'System Error',
                    2000 => 'Provider Unavailable',
                    3000 => 'Provider Unavailable',
                    4000 => 'Provider Unavailable',
                ];
                ?>

                <?php foreach (
                    $statusCodes
                    as $code => $meaning
                ): ?>
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100">
                            <b><?= (int)$code ?></b>
                            —
                            <?= smsGatewayEscape($meaning) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
const smsMessage =
    document.getElementById('testSmsMessage');

const smsMessageLength =
    document.getElementById('smsMessageLength');

const smsMessageType =
    document.getElementById('smsMessageType');

function updateSmsMessageInfo() {
    const text = smsMessage
        ? smsMessage.value
        : '';

    const isUnicode =
        /[^\x00-\x7F]/.test(text);

    if (smsMessageLength) {
        smsMessageLength.textContent =
            String(Array.from(text).length);
    }

    if (smsMessageType) {
        const limit = isUnicode ? 70 : 160;
        const isLong =
            Array.from(text).length > limit;

        smsMessageType.textContent =
            (isUnicode ? 'Unicode' : 'ASCII') +
            (isLong ? ' / Long SMS' : ' / Single SMS');
    }
}

if (smsMessage) {
    smsMessage.addEventListener(
        'input',
        updateSmsMessageInfo
    );

    updateSmsMessageInfo();
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
