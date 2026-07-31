<?php
session_start();
require_once __DIR__ . '/../config/database.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role='Admin'");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user'] = [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role']
        ];
        $_SESSION['admin_logged_in'] = true;
        header("Location: ../admin/dashboard.php");
        exit;
    } else {
        $error = "❌ Invalid email or password!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body {
    background: linear-gradient(to right, #6a11cb, #2575fc); /* Purple to Blue */
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
}
.card-login {
    width: 100%;
    max-width: 400px;
    background: #fff;
    border-radius: 12px;
    padding: 30px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.3);
}
.card-login h3 {
    text-align: center;
    margin-bottom: 25px;
    font-weight: 600;
    color: #333;
}
.btn-gradient {
    background: linear-gradient(90deg,#6a11cb,#2575fc);
    border: none;
    color: #fff;
    font-weight: 500;
}
.btn-gradient:hover {
    opacity: 0.9;
}
.form-control:focus {
    box-shadow: none;
    border-color: #6a11cb;
}
.alert {
    font-size: 0.9rem;
}
</style>

</head>
<body>

<div class="card-login">
    <h3>Admin Login</h3>

    <?php if(!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="mb-3">
            <input type="email" name="email" class="form-control" placeholder="Email" required>
        </div>
        <div class="mb-3">
            <input type="password" name="password" class="form-control" placeholder="Password" required>
        </div>
        <button type="submit" class="btn btn-gradient w-100">Login</button>
    </form>

    <p class="mt-3 text-center text-muted" style="font-size:0.9rem;">&copy; <?= date('Y') ?> BM UNION SCHOOL & COLLEGE</p>
</div>

</body>
</html>
