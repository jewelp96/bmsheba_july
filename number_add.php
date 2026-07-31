<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>ড্যাশবোর্ড</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5 text-center">
    <h2 class="mb-4">🎓 স্টুডেন্ট ম্যানেজমেন্ট ড্যাশবোর্ড</h2>

    <div class="d-grid gap-3 col-6 mx-auto">
        <a href="manual_add.php" class="btn btn-success btn-lg">📝 ম্যানুয়ালি শিক্ষার্থী যোগ করুন</a>
        <a href="upload_excel.php" class="btn btn-primary btn-lg">📥 Excel থেকে শিক্ষার্থী আপলোড করুন</a>
    </div>
</div>

</body>
</html>
