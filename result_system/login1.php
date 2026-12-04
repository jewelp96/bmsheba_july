<?php
// File: result_system/login.php

declare(strict_types=1);

require_once __DIR__ . '/auth_helper.php';

authStartSession();

require_once __DIR__ . '/db_config.php';

if (!empty($_SESSION['user_id'])) {

    $target = (($_SESSION['user_type'] ?? '') === 'admin')
        ? 'index.php'
        : 'teacher_dashboard.php';

    header('Location: ' . $target);

    exit;
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {

    $username = trim((string) ($_POST['username'] ?? ''));

    $password = (string) ($_POST['password'] ?? '');

    try {

        if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) {

            throw new RuntimeException('Security token invalid। Page reload করে আবার চেষ্টা করুন।');
        }

        if ($username === '' || $password === '') {

            throw new RuntimeException('Login ID এবং Password লিখুন।');
        }

        $stmt = $pdo_result->prepare(
            'SELECT id, full_name, username, password, role, teacher_id, status
             FROM users WHERE username = ? LIMIT 1'
        );

        $stmt->execute([$username]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !authVerifyPassword($password, (string) $user['password'])) {

            throw new RuntimeException('Login ID অথবা Password সঠিক নয়।');
        }

        if ((int) $user['status'] !== 1) {

            throw new RuntimeException('Account inactive। Admin-এর সাথে যোগাযোগ করুন।');
        }

        authUpgradeLegacyPassword(
            $pdo_result,
            (int) $user['id'],
            $password,
            (string) $user['password']
        );

        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];

        $_SESSION['username'] = (string) $user['username'];

        $_SESSION['full_name'] = (string) ($user['full_name'] ?? '');

        $_SESSION['user_type'] = (string) $user['role'];

        $_SESSION['teacher_id'] = (int) ($user['teacher_id'] ?? 0);

        try {

            $log = $pdo_result->prepare(
                "INSERT INTO activity_logs
                 (user_id, username, role, action, details, ip_address)
                 VALUES (?, ?, ?, 'Login', 'User Logged In Successfully', ?)"
            );

            $log->execute([
                (int) $user['id'],
                (string) $user['username'],
                (string) $user['role'],
                authClientIp(),
            ]);

        } catch (Throwable $e) {

            // Log save না হলেও login বন্ধ হবে না।
        }

        header(
            'Location: ' . (($user['role'] === 'admin') ? 'index.php' : 'teacher_dashboard.php')
        );

        exit;

    } catch (Throwable $e) {

        $message = '<div class="alert alert-danger">' . authEscape($e->getMessage()) . '</div>';
    }
}

?>

<!DOCTYPE html>

<html lang="bn">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - School Result System</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>

        body {

            background-color: #f0f2f5;

            display: flex;

            align-items: center;

            justify-content: center;

            min-height: 100vh;

            padding: 20px;

            font-family: 'Segoe UI', sans-serif;
        }

        .login-card {
            width: 100%;
            max-width: 430px;
            border-radius: 16px;
            border: none;
            overflow: hidden;
        }

        .login-header {
            background: linear-gradient(135deg, #4e73df, #3158c9);
            color: white;
            text-align: center;
            padding: 30px 20px;
        }

        .login-header h4 {
            font-weight: 700;
            margin-bottom: 5px;
        }

        .form-control:focus {
            box-shadow: none;
            border-color: #4e73df;
        }

        .btn-primary {
            background: #4e73df;
            border: none;
            padding: 11px;
            font-size: 16px;
        }

        .btn-primary:hover {
            background: #2e59d9;
        }

        .forgot-link {
            font-weight: 600;
            text-decoration: none;
        }

        .forgot-link:hover {
            text-decoration: underline;
        }

        /* Password Show / Hide Eye Button */
        .password-toggle {
            border-left: 0;
            background: #fff;
            color: #6c757d;
            cursor: pointer;
        }

        .password-toggle:hover,
        .password-toggle:focus {
            background: #fff;
            color: #4e73df;
            box-shadow: none;
            border-color: #dee2e6;
        }

    </style>

</head>

<body>

<div class="card shadow-lg login-card">

    <div class="login-header">

        <h4>
            <i class="fas fa-user-graduate me-2"></i>
            লগইন প্যানেল
        </h4>

        <small class="opacity-75">
            রেজাল্ট ম্যানেজমেন্ট সিস্টেম
        </small>

    </div>

    <div class="card-body p-4">

        <?php echo $message; ?>

        <form method="post" autocomplete="off">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo authEscape(authCsrfToken()); ?>"
            >

            <div class="mb-3">

                <label class="form-label fw-bold text-secondary">
                    Login ID / Username
                </label>

                <div class="input-group">

                    <span class="input-group-text bg-light border-end-0">
                        <i class="fas fa-user text-muted"></i>
                    </span>

                    <input
                        type="text"
                        name="username"
                        class="form-control border-start-0 ps-0"
                        placeholder="Enter Login ID"
                        required
                        autocomplete="username"
                        value="<?php echo authEscape($_POST['username'] ?? ''); ?>"
                    >

                </div>

            </div>

            <div class="mb-2">

                <label class="form-label fw-bold text-secondary">
                    Password
                </label>

                <div class="input-group">

                    <span class="input-group-text bg-light border-end-0">
                        <i class="fas fa-lock text-muted"></i>
                    </span>

                    <input
                        type="password"
                        name="password"
                        id="loginPassword"
                        class="form-control border-start-0 ps-0"
                        placeholder="Enter Password"
                        required
                        autocomplete="current-password"
                    >

                    <button
                        type="button"
                        class="input-group-text password-toggle"
                        id="togglePassword"
                        aria-label="Show password"
                        title="Show Password"
                    >
                        <i
                            class="fas fa-eye"
                            id="togglePasswordIcon"
                        ></i>
                    </button>

                </div>

            </div>

            <div class="text-end mb-4">

                <a
                    href="forgot_password.php"
                    class="forgot-link"
                >
                    <i class="fas fa-question-circle me-1"></i>
                    Password ভুলে গেছেন?
                </a>

            </div>

            <div class="d-grid">

                <button
                    type="submit"
                    name="login"
                    class="btn btn-primary fw-bold shadow-sm"
                >
                    <i class="fas fa-sign-in-alt me-2"></i>
                    লগইন করুন
                </button>

            </div>

        </form>

    </div>

    <div class="card-footer text-center bg-white border-0 pb-4">

        <small class="text-muted fw-semibold">
            Developed by Yusuf Abdullah Harun
        </small>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const passwordInput =
        document.getElementById('loginPassword');

    const toggleButton =
        document.getElementById('togglePassword');

    const toggleIcon =
        document.getElementById('togglePasswordIcon');

    if (
        !passwordInput
        || !toggleButton
        || !toggleIcon
    ) {
        return;
    }

    toggleButton.addEventListener('click', function () {

        const isHidden =
            passwordInput.type === 'password';

        passwordInput.type =
            isHidden ? 'text' : 'password';

        toggleIcon.classList.toggle(
            'fa-eye',
            !isHidden
        );

        toggleIcon.classList.toggle(
            'fa-eye-slash',
            isHidden
        );

        toggleButton.setAttribute(
            'aria-label',
            isHidden
                ? 'Hide password'
                : 'Show password'
        );

        toggleButton.setAttribute(
            'title',
            isHidden
                ? 'Hide Password'
                : 'Show Password'
        );

        passwordInput.focus();
    });

});
</script>

</body>

</html>
