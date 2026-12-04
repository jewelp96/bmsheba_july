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
    <title>Login - BM Union School &amp; College</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        :root { --green:#287600; --dark:#153c24; --maroon:#8b142b; --muted:#526159; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; background:#f7f8f7; color:#192b21;
            font-family:'Segoe UI', Tahoma, sans-serif; position:relative; isolation:isolate; }
        .wave-bg { position:absolute; inset:auto 0 0; height:36%; z-index:-1; pointer-events:none; }
        .wave-bg svg { width:100%; height:100%; display:block; }
        .page-wrapper { width:min(1440px,100%); margin:auto; min-height:100vh;
            display:grid; grid-template-columns:minmax(0,1fr) minmax(320px,405px);
            align-items:center; gap:clamp(36px,8vw,140px); padding:64px clamp(24px,7vw,115px) 100px; }
        .welcome-panel { padding-bottom:36px; }
        .welcome-small { color:#208143; font-size:clamp(24px,3vw,43px); font-weight:400; margin:0 0 8px; }
        .brand-title { color:var(--maroon); font-size:clamp(35px,4.5vw,68px); line-height:1.1;
            font-weight:800; font-style:italic; letter-spacing:-1px; margin:0 0 16px; }
        .brand-subtitle { color:#176b36; font-size:clamp(17px,1.8vw,25px); margin:0 0 8px; font-weight:600; }
        .school-location { color:var(--muted); margin:0; font-size:16px; }
        .help-box { display:flex; align-items:center; gap:20px; margin-top:34px; width:fit-content;
            border-top:1px solid #d4dfd5; padding-top:22px; }
        .help-icon { width:74px; height:74px; flex:none; border-radius:22px; display:grid;
            place-items:center; background:#e6f2e8; color:#226c38; font-size:32px; }
        .help-title { font-size:14px; font-weight:700; color:var(--dark); margin:0 0 6px; }
        .help-number { display:block; color:#14692f; font-size:clamp(20px,2.4vw,30px);
            line-height:1.3; font-weight:750; text-decoration:none; letter-spacing:.3px; }
        .help-number:hover { color:#0e4d23; text-decoration:underline; }
        .login-card { width:100%; border:1px solid #e1e7df; background:#fff; border-radius:32px;
            box-shadow:0 20px 55px #163a2530,0 4px 18px #163a2510; overflow:hidden; }
        .login-header { text-align:center; padding:32px 24px 4px; }
        .school-logo,.logo-fallback { width:82px; height:82px; margin:0 auto 12px; object-fit:contain; }
        .logo-fallback { display:grid; place-items:center; border:1px solid #d1e5cf; background:#eff7eb;
            border-radius:50%; font-size:37px; color:#287600; }
        .school-name { color:#235d30; font-size:14px; font-weight:800; line-height:1.4; margin:0 0 16px; }
        .login-header h4 { font-size:25px; font-weight:700; margin:0 0 5px; color:#202c24; }
        .login-header small { color:var(--muted); }
        .login-card .card-body { padding:24px 32px 18px !important; }
        .form-label { font-size:14px; }
        .input-group { border:1px solid #dfe6df; border-radius:28px; overflow:hidden;
            box-shadow:0 5px 16px #1b45250a; background:#fff; }
        .input-group:focus-within { border-color:#397c18; box-shadow:0 0 0 3px #397c1825; }
        .input-group .input-group-text { border:0; background:#fff !important; color:#5c6a60; padding:12px 15px; }
        .input-group .form-control { min-width:0; border:0; padding:12px 10px; font-size:15px; box-shadow:none; }
        .input-group .form-control:focus { box-shadow:none; }
        .password-toggle { cursor:pointer; }
        .password-toggle:hover,.password-toggle:focus-visible { color:var(--green); background:#eff7eb !important; }
        .btn-primary { --bs-btn-bg:#287600; --bs-btn-border-color:#287600;
            --bs-btn-hover-bg:#205d00; --bs-btn-hover-border-color:#205d00;
            --bs-btn-active-bg:#194d00; --bs-btn-active-border-color:#194d00;
            border-radius:28px; padding:12px 20px; font-size:16px; }
        .forgot-link { color:#276622; font-size:14px; font-weight:600; text-decoration:none; }
        .forgot-link:hover { color:#184b19; text-decoration:underline; }
        .card-footer { padding:8px 20px 28px !important; }
        .alert { font-size:14px; border-radius:12px; overflow-wrap:anywhere; }
        .page-footer { position:absolute; inset:auto 20px 20px; text-align:right; color:#26351b; font-size:12px; }
        @media(max-width:820px) {
            .page-wrapper { grid-template-columns:minmax(0,1fr); gap:30px; padding:36px 20px 70px; max-width:520px; }
            .welcome-panel { text-align:center; padding:0; }
            .help-box { margin:20px auto 0; text-align:left; gap:12px; padding-top:15px; }
            .help-icon { width:52px; height:52px; font-size:24px; border-radius:14px; }
            .wave-bg { height:28%; }
            .page-footer { text-align:center; }
        }
        @media(max-width:380px) { .login-card .card-body { padding:20px !important; } .brand-title { font-size:32px; } }
    </style>
</head>
<body>
    <div class="wave-bg" aria-hidden="true">
        <svg viewBox="0 0 1440 320" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
            <defs><linearGradient id="wave" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#438d00"/><stop offset="100%" stop-color="#e8bd16"/>
            </linearGradient></defs>
            <path fill="url(#wave)" d="M0 320 C230 282 390 155 575 70 S1030 -30 1440 112 V320 Z"/>
        </svg>
    </div>
    <main class="page-wrapper">
        <section class="welcome-panel" aria-label="School information">
            <p class="welcome-small">Welcome to</p>
            <h1 class="brand-title">BM Union School<br>&amp; College!</h1>
            <p class="brand-subtitle">Result Management System</p>
            <p class="school-location">Bandar, Narayanganj</p>
            <div class="help-box">
                <div class="help-icon" aria-hidden="true"><i class="fas fa-headset"></i></div>
                <div>
                    <p class="help-title">Help Line / হেল্পলাইন</p>
                    <a class="help-number" href="tel:01940642344">01940642344</a>
                    <a class="help-number" href="tel:01771604301">01771604301</a>
                </div>
            </div>
        </section>
        <section class="card login-card" aria-labelledby="login-title">
            <div class="login-header">
                <?php if (is_file(__DIR__ . '/school_monogram.png')): ?>
                    <img class="school-logo" src="school_monogram.png" alt="BM Union School &amp; College monogram">
                <?php else: ?>
                    <div class="logo-fallback" aria-hidden="true"><i class="fas fa-school"></i></div>
                <?php endif; ?>
                <p class="school-name">BM UNION SCHOOL &amp; COLLEGE</p>
                <h4 id="login-title">লগইন প্যানেল</h4>
                <small>রেজাল্ট ম্যানেজমেন্ট সিস্টেম</small>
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

                <label for="loginUsername" class="form-label fw-bold text-secondary">

                    Login ID / Username

                </label>

                <div class="input-group">

                    <span class="input-group-text bg-light border-end-0">

                        <i class="fas fa-user text-muted"></i>

                    </span>

                    <input

                        type="text"

                        name="username"
                        id="loginUsername"

                        class="form-control border-start-0 ps-0"

                        placeholder="Enter Login ID"

                        required

                        autocomplete="username"

                        value="<?php echo authEscape($_POST['username'] ?? ''); ?>"

                    >

                </div>

            </div>

            <div class="mb-2">

                <label for="loginPassword" class="form-label fw-bold text-secondary">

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

            <div class="card-footer text-center bg-white border-0">
                <small class="text-muted fw-semibold">Developed by Yusuf Abdullah Harun</small>
            </div>
        </section>
    </main>
    <footer class="page-footer">BM Union School &amp; College © 2026</footer>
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
