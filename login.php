<?php
session_start();
// ১. common_links.php ইনক্লুড করা (এটি রুটেই আছে)
require_once 'common_links.php'; 
require_once 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['role']      = $user['role'];

        // ✅ লগইন হিস্ট্রি সংরক্ষণ
        $stmtLog = $pdo->prepare("INSERT INTO login_logs (user_id, username) VALUES (?, ?)");
        $stmtLog->execute([$user['id'], $user['username']]);

        // ✅ নতুন ফোল্ডার স্ট্রাকচার অনুযায়ী Redirect
        if ($user['role'] === 'admin') {
            header('Location: ' . ADMIN_URL . 'admin_dashboard.php'); 
        } else {
            header('Location: ' . ATT_URL . 'dashboard.php'); 
        }
        exit;
    } else {
        $error = 'ভুল ইউজারনেম বা পাসওয়ার্ড!';
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>লগইন | BM Union School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
        }
        .login-container {
            width: 100%;
            max-width: 420px;
            padding: 20px;
        }
        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        .card-header {
            background: #fff;
            border: none;
            padding-top: 30px;
            text-align: center;
        }
        .login-icon {
            font-size: 50px;
            color: #764ba2;
            margin-bottom: 10px;
        }
        .form-control {
            border-radius: 10px;
            padding: 12px 15px;
            border: 1px solid #ddd;
            transition: all 0.3s;
        }
        .form-control:focus {
            box-shadow: 0 0 10px rgba(118, 75, 162, 0.2);
            border-color: #764ba2;
        }
        .btn-login {
            background: linear-gradient(to right, #667eea, #764ba2);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: bold;
            letter-spacing: 1px;
            transition: transform 0.2s;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .input-group-text {
            background: transparent;
            border-radius: 10px 0 0 10px;
            border-right: none;
        }
        .form-control-with-icon {
            border-left: none;
            border-radius: 0 10px 10px 0;
        }
        .footer-text {
            color: rgba(255,255,255,0.8);
            font-size: 0.85rem;
            text-align: center;
            margin-top: 20px;
        }
        /* Mobile adjustment */
        @media (max-width: 480px) {
            .card { border-radius: 15px; }
            .card-body { padding: 30px 20px !important; }
        }
    </style>
</head>
<body>

<div class="login-container">
    <div class="card">
        <div class="card-header">
            <div class="login-icon">
                <i class="fas fa-user-circle"></i>
            </div>
            <h3 class="fw-bold text-dark">Digital Login</h3>
            <p class="text-muted small">আপনার একাউন্টে প্রবেশ করুন</p>
        </div>
        
        <div class="card-body p-4 p-md-5 pt-0">
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small text-center" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <div class="mb-3">
                    <label class="form-label small fw-bold">ইউজারনেম</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope text-muted"></i></span>
                        <input type="text" name="username" class="form-control form-control-with-icon" placeholder="ইউজারনেম" required autofocus>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">পাসওয়ার্ড</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock text-muted"></i></span>
                        <input type="password" name="password" id="passwordField" class="form-control form-control-with-icon" placeholder="পাসওয়ার্ড" required>
                        <button class="btn btn-outline-secondary border-start-0" type="button" id="togglePassword" style="border-radius: 0 10px 10px 0; border: 1px solid #ddd; border-left: none;">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-4">
                    <button type="submit" class="btn btn-primary btn-login text-white">
                        লগইন করুন <i class="fas fa-sign-in-alt ms-2"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="footer-text">
        BMUSC © 2026 | Software Developed by <br> 
        <strong>Yusuf Abdullah Harun</strong>
    </div>
</div>

<script>
    // পাসওয়ার্ড হাইড/শো করার স্ক্রিপ্ট
    const togglePassword = document.querySelector('#togglePassword');
    const password = document.querySelector('#passwordField');

    togglePassword.addEventListener('click', function (e) {
        const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
        password.setAttribute('type', type);
        this.querySelector('i').classList.toggle('fa-eye');
        this.querySelector('i').classList.toggle('fa-eye-slash');
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>