<?php
// File: result_system/forgot_password.php

declare(strict_types=1);

require_once __DIR__ . '/auth_helper.php';
authStartSession();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/password_reset_sender.php';

$message = '';
$debugCode = null;

// পুরোনো reset code পরিষ্কার।
try {
    $pdo_result->exec(
        "DELETE FROM password_reset_codes
         WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)
            OR used_at IS NOT NULL"
    );
} catch (Throwable $e) {
    // মূল কাজ বন্ধ হবে না।
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $channel = (string) ($_POST['channel'] ?? 'email');

    try {
        if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Security token invalid। Page reload করে আবার চেষ্টা করুন।');
        }

        if ($identifier === '') {
            throw new RuntimeException('Login ID, Email অথবা Mobile লিখুন।');
        }

        if (!in_array($channel, ['email', 'mobile'], true)) {
            throw new RuntimeException('সঠিক delivery method নির্বাচন করুন।');
        }

        $lastRequest = (int) ($_SESSION['forgot_last_request'] ?? 0);
        if ($lastRequest > 0 && (time() - $lastRequest) < 60) {
            throw new RuntimeException('নতুন code নেওয়ার আগে ৬০ সেকেন্ড অপেক্ষা করুন।');
        }

        $ip = authClientIp();
        $rate = $pdo_result->prepare(
            "SELECT COUNT(*)
             FROM password_reset_codes
             WHERE request_ip = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $rate->execute([$ip]);
        if ((int) $rate->fetchColumn() >= 5) {
            throw new RuntimeException('অনেকবার চেষ্টা করা হয়েছে। ১৫ মিনিট পরে আবার চেষ্টা করুন।');
        }

        $normalizedMobile = authNormalizeMobile($identifier);
        $stmt = $pdo_result->prepare(
            "SELECT id, full_name, username, email, mobile, status
             FROM users
             WHERE username = ?
                OR LOWER(email) = LOWER(?)
                OR mobile = ?
             LIMIT 2"
        );
        $stmt->execute([$identifier, $identifier, $normalizedMobile]);
        $matches = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($matches) !== 1 || (int) $matches[0]['status'] !== 1) {
            throw new RuntimeException('সক্রিয় account পাওয়া যায়নি অথবা তথ্যটি একাধিক account-এ আছে।');
        }

        $user = $matches[0];
        $destination = '';

        if ($channel === 'email') {
            $destination = trim((string) ($user['email'] ?? ''));
            if ($destination === '' || !filter_var($destination, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('এই account-এ valid email save করা নেই। Mobile ব্যবহার করুন অথবা admin-এর সাথে যোগাযোগ করুন।');
            }
        } else {
            $destination = authNormalizeMobile((string) ($user['mobile'] ?? ''));
            if ($destination === '' || !authValidMobile($destination)) {
                throw new RuntimeException('এই account-এ valid mobile save করা নেই। Email ব্যবহার করুন অথবা admin-এর সাথে যোগাযোগ করুন।');
            }
        }

        $code = (string) random_int(100000, 999999);
        $codeHash = password_hash($code, PASSWORD_DEFAULT);

        $pdo_result->beginTransaction();

        $pdo_result->prepare(
            'UPDATE password_reset_codes
             SET used_at = NOW()
             WHERE user_id = ? AND used_at IS NULL'
        )->execute([(int) $user['id']]);

        $insert = $pdo_result->prepare(
            "INSERT INTO password_reset_codes
             (user_id, code_hash, channel, destination, expires_at, request_ip)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), ?)"
        );
        $insert->execute([
            (int) $user['id'],
            $codeHash,
            $channel,
            $destination,
            $ip,
        ]);

        $resetId = (int) $pdo_result->lastInsertId();
        $pdo_result->commit();

        $sendResult = sendPasswordResetCode(
            $channel,
            $destination,
            (string) $user['username'],
            $code
        );

        if (empty($sendResult['success'])) {
            $pdo_result->prepare(
                'UPDATE password_reset_codes SET used_at = NOW() WHERE id = ?'
            )->execute([$resetId]);
            throw new RuntimeException((string) ($sendResult['message'] ?? 'Code পাঠানো যায়নি।'));
        }

        $_SESSION['forgot_last_request'] = time();
        $_SESSION['password_reset_user_id'] = (int) $user['id'];
        $_SESSION['password_reset_channel'] = $channel;
        $_SESSION['password_reset_destination'] = $destination;
        $_SESSION['password_reset_username'] = (string) $user['username'];

        $maskedDestination = $channel === 'email'
            ? authMaskEmail($destination)
            : authMaskMobile($destination);

        $message = '<div class="alert alert-success">Reset code পাঠানো হয়েছে: <strong>'
            . authEscape($maskedDestination)
            . '</strong><br>Code ১০ মিনিট valid থাকবে।</div>';

        if (!empty($sendResult['debug_code'])) {
            $debugCode = (string) $sendResult['debug_code'];
        }
    } catch (Throwable $e) {
        if ($pdo_result->inTransaction()) {
            $pdo_result->rollBack();
        }
        $message = '<div class="alert alert-danger">' . authEscape($e->getMessage()) . '</div>';
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Result System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #f0f2f5;
            font-family: 'Segoe UI', sans-serif;
            padding: 20px;
        }
        .reset-card { width: 100%; max-width: 470px; border: 0; border-radius: 16px; overflow: hidden; }
        .reset-header { background: linear-gradient(135deg, #4e73df, #1a73e8); color: #fff; padding: 28px; text-align: center; }
    </style>
</head>
<body>
<div class="card shadow-lg reset-card">
    <div class="reset-header">
        <h4 class="fw-bold mb-1"><i class="fas fa-unlock-alt me-2"></i>Forgot Password</h4>
        <small>Login ID, Email অথবা Mobile ব্যবহার করুন</small>
    </div>
    <div class="card-body p-4">
        <?php echo $message; ?>

        <?php if ($debugCode !== null): ?>
            <div class="alert alert-warning">
                <strong>Local Test Code:</strong> <?php echo authEscape($debugCode); ?><br>
                <small>এই code শুধু XAMPP/localhost testing-এ দেখা যায়।</small>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">

            <div class="mb-3">
                <label class="form-label fw-bold">Login ID / Email / Mobile</label>
                <input type="text" name="identifier" class="form-control" required
                       value="<?php echo authEscape($_POST['identifier'] ?? ''); ?>"
                       placeholder="যেমন: yah অথবা teacher@example.com">
            </div>

            <div class="mb-3">
                <label class="form-label fw-bold">Code কোথায় পাঠাবেন?</label>
                <select name="channel" class="form-select" required>
                    <option value="email" <?php echo (($_POST['channel'] ?? '') === 'email') ? 'selected' : ''; ?>>Email</option>
                    <option value="mobile" <?php echo (($_POST['channel'] ?? '') === 'mobile') ? 'selected' : ''; ?>>Mobile / SMS</option>
                </select>
                <small class="text-muted">Mobile option চালাতে SMS API configure করতে হবে।</small>
            </div>

            <button type="submit" class="btn btn-primary w-100 fw-bold">
                <i class="fas fa-paper-plane me-1"></i> Reset Code পাঠান
            </button>
        </form>

        <?php if (!empty($_SESSION['password_reset_user_id'])): ?>
            <a href="reset_password.php" class="btn btn-outline-success w-100 mt-3 fw-bold">
                আমার Reset Code আছে
            </a>
        <?php endif; ?>

        <div class="text-center mt-4">
            <a href="login.php" class="text-decoration-none"><i class="fas fa-arrow-left me-1"></i>Login page-এ ফিরুন</a>
        </div>
    </div>
</div>
</body>
</html>
