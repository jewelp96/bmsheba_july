<?php
session_start();
require_once __DIR__ . "/../config/database.php";

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = trim($_POST['phone'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($phone === '' || $password === '') {
        $error = "Phone & Password are required.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE phone = ? AND role='User'");
        $stmt->execute([$phone]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_logged_in'] = true;
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_phone'] = $user['phone'];

            $stmt2 = $pdo->prepare("SELECT * FROM students WHERE guardian_mobile = ?");
            $stmt2->execute([$user['phone']]);
            $student = $stmt2->fetch(PDO::FETCH_ASSOC);

            $_SESSION['student_id'] = $student['id'] ?? null;
            $_SESSION['student_name'] = $student['student_name_en'] ?? null;

            header("Location: dashboard.php");
            exit;
        } else {
            $error = "Invalid phone or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Login</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body {
    background: linear-gradient(to right, #6a11cb, #2575fc);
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
    box-shadow: 0 8px 20px rgba(0,0,0,0.2);
}
.card-login h3 {
    margin-bottom: 25px;
    text-align: center;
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
    <h3>User Login</h3>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="mb-3">
            <label class="form-label">Mobile Number</label>
            <input type="text" name="phone" class="form-control" placeholder="Enter your mobile" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" placeholder="Enter your password" required>
        </div>
        <button type="submit" class="btn btn-gradient w-100">Login</button>
    </form>

    <p class="mt-3 text-center text-muted" style="font-size:0.9rem;">&copy; <?= date('Y') ?> BM UNION SCHOOL & COLLEGE</p>
</div>

</body>
</html>
