<?php
// File: result_system/reset_password.php

declare(strict_types=1);

require_once __DIR__ . '/auth_helper.php';
authStartSession();
require_once __DIR__ . '/db_config.php';

$userId = (int) ($_SESSION['password_reset_user_id'] ?? 0);
$channel = (string) ($_SESSION['password_reset_channel'] ?? '');
$username = (string) ($_SESSION['password_reset_username'] ?? '');
$destination = (string) ($_SESSION['password_reset_destination'] ?? '');
$message = '';
$success = false;

if ($userId <= 0 || !in_array($channel, ['email', 'mobile'], true)) {
    header('Location: forgot_password.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim((string) ($_POST['code'] ?? ''));
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    try {
        if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Security token invalid। Page reload করে আবার চেষ্টা করুন।');
        }

        if (!preg_match('/^[0-9]{6}$/', $code)) {
            throw new RuntimeException('৬ digit reset code লিখুন।');
        }

        if (strlen($newPassword) < 8) {
            throw new RuntimeException('নতুন password কমপক্ষে ৮ অক্ষরের হতে হবে।');
        }

        if (!preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
            throw new RuntimeException('নতুন password-এ অন্তত একটি letter ও একটি number দিন।');
        }

        if ($newPassword !== $confirmPassword) {
            throw new RuntimeException('Password এবং confirm password মিলছে না।');
        }

        $stmt = $pdo_result->prepare(
            "SELECT id, code_hash, attempts, expires_at
             FROM password_reset_codes
             WHERE user_id = ?
               AND channel = ?
               AND used_at IS NULL
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([$userId, $channel]);
        $resetRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$resetRow) {
            throw new RuntimeException('Active reset request পাওয়া যায়নি। নতুন code নিন।');
        }

        if ((int) $resetRow['attempts'] >= 5) {
            throw new RuntimeException('অনেকবার ভুল code দেওয়া হয়েছে। নতুন reset code নিন।');
        }

        if (strtotime((string) $resetRow['expires_at']) < time()) {
            $pdo_result->prepare(
                'UPDATE password_reset_codes SET used_at = NOW() WHERE id = ?'
            )->execute([(int) $resetRow['id']]);
            throw new RuntimeException('Reset code-এর সময় শেষ। নতুন code নিন।');
        }

        $pdo_result->prepare(
            'UPDATE password_reset_codes SET attempts = attempts + 1 WHERE id = ?'
        )->execute([(int) $resetRow['id']]);

        if (!password_verify($code, (string) $resetRow['code_hash'])) {
            throw new RuntimeException('Reset code সঠিক নয়।');
        }

        $pdo_result->beginTransaction();

        $updateUser = $pdo_result->prepare(
            'UPDATE users
             SET password = ?, password_changed_at = NOW()
             WHERE id = ? AND status = 1'
        );
        $updateUser->execute([authHashPassword($newPassword), $userId]);

        if ($updateUser->rowCount() !== 1) {
            throw new RuntimeException('Account update করা যায়নি। Admin-এর সাথে যোগাযোগ করুন।');
        }

        $pdo_result->prepare(
            'UPDATE password_reset_codes SET used_at = NOW()
             WHERE user_id = ? AND used_at IS NULL'
        )->execute([$userId]);

        $pdo_result->commit();

        unset(
            $_SESSION['password_reset_user_id'],
            $_SESSION['password_reset_channel'],
            $_SESSION['password_reset_destination'],
            $_SESSION['password_reset_username'],
            $_SESSION['forgot_last_request']
        );

        session_regenerate_id(true);
        $success = true;
        $message = '<div class="alert alert-success">Password সফলভাবে reset হয়েছে। আপনার Login ID: <strong>'
            . authEscape($username)
            . '</strong></div>';
    } catch (Throwable $e) {
        if ($pdo_result->inTransaction()) {
            $pdo_result->rollBack();
        }
        $message = '<div class="alert alert-danger">' . authEscape($e->getMessage()) . '</div>';
    }
}

$maskedDestination = $channel === 'email'
    ? authMaskEmail($destination)
    : authMaskMobile($destination);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Result System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { min-height: 100vh; display: grid; place-items: center; background: #f0f2f5; font-family: 'Segoe UI', sans-serif; padding: 20px; }
        .reset-card { width: 100%; max-width: 470px; border: 0; border-radius: 16px; overflow: hidden; }
        .reset-header { background: linear-gradient(135deg, #198754, #20c997); color: #fff; padding: 28px; text-align: center; }
    </style>
</head>
<body>
<div class="card shadow-lg reset-card">
    <div class="reset-header">
        <h4 class="fw-bold mb-1"><i class="fas fa-key me-2"></i>Reset Password</h4>
        <small>Code পাঠানো হয়েছে: <?php echo authEscape($maskedDestination); ?></small>
    </div>
    <div class="card-body p-4">
        <?php echo $message; ?>

        <?php if (!$success): ?>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">

                <div class="mb-3">
                    <label class="form-label fw-bold">৬ Digit Reset Code</label>
                    <input type="text" name="code" class="form-control text-center fs-4" required
                           maxlength="6" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">নতুন Password</label>
                    <input type="password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password">
                    <small class="text-muted">কমপক্ষে ৮ অক্ষর; letter ও number থাকতে হবে।</small>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Confirm Password</label>
                    <input type="password" name="confirm_password" class="form-control" required minlength="8" autocomplete="new-password">
                </div>

                <button type="submit" class="btn btn-success w-100 fw-bold">
                    <i class="fas fa-lock me-1"></i> Password Reset করুন
                </button>
            </form>

            <a href="forgot_password.php" class="btn btn-outline-secondary w-100 mt-3">নতুন Code নিন</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-primary w-100 fw-bold">এখন Login করুন</a>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
