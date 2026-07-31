<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fc; height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card { width: 380px; border: none; border-radius: 15px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <div class="card p-4">
        <h3 class="text-center fw-bold text-primary mb-4">অ্যাডমিন লগইন</h3>
        <form action="process_login.php" method="POST">
            <div class="mb-3">
                <input type="text" name="username" class="form-control" placeholder="ইউজারনেম" required>
            </div>
            <div class="mb-3">
                <input type="password" name="password" class="form-control" placeholder="পাসওয়ার্ড" required>
            </div>
            <button type="submit" class="btn btn-primary w-100 fw-bold py-2">প্রবেশ করুন</button>
        </form>
        <?php if(isset($_GET['error'])) echo '<p class="text-danger mt-3 text-center small">ভুল ইউজার বা পাসওয়ার্ড!</p>'; ?>
    </div>
</body>
</html>