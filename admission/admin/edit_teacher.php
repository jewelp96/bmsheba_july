<?php
session_start();
require_once __DIR__ . '/../config/database.php';
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../login.php");
    exit;
}

$id = $_GET['id'] ?? null;
if(!$id) { header("Location: teachers_list.php"); exit; }

// Fetch teacher
$stmt = $pdo->prepare("SELECT * FROM teachers WHERE id=?");
$stmt->execute([$id]);
$teacher = $stmt->fetch();
if(!$teacher){ header("Location: teachers_list.php"); exit; }

// Handle update
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'];
    $username = $_POST['username'];
    $password = $_POST['password'] ? password_hash($_POST['password'], PASSWORD_DEFAULT) : $teacher['password'];

    $stmt = $pdo->prepare("UPDATE teachers SET name=?, username=?, password=? WHERE id=?");
    if($stmt->execute([$name, $username, $password, $id])){
        $message = "Teacher updated successfully!";
        $teacher['name']=$name; $teacher['username']=$username;
    } else { $message="Update failed!"; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Teacher</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background-color:#f8f9fa; }
.sidebar {height:100vh; position:fixed; left:0; top:0; width:240px; background:#343a40; color:#fff; padding-top:20px;}
.sidebar a {color:#ddd; text-decoration:none; display:block; padding:10px 20px;}
.sidebar a:hover { background:#495057; color:#fff; }
.content { margin-left:250px; padding:20px; }
footer { background:#343a40; color:#fff; text-align:center; padding:10px; margin-top:30px;}
@media(max-width:768px){ .sidebar { position:relative; height:auto; width:100%; } .content { margin-left:0; } }
</style>
</head>
<body>
<div class="sidebar">
<h4 class="text-center">Admin Panel</h4>
<a href="dashboard.php">🏠 Dashboard</a>
<a href="add_teacher.php">Add Teacher</a>
<a href="teachers_list.php">Teacher List</a>
<a href="../logout.php">🚪 Logout</a>
</div>

<div class="content">
<h2>Edit Teacher</h2>
<?php if($message): ?><div class="alert alert-info"><?= $message ?></div><?php endif; ?>
<div class="card shadow">
<div class="card-body">
<form method="POST">
<div class="mb-3">
<label>Name</label>
<input type="text" name="name" class="form-control" value="<?= htmlspecialchars($teacher['name']) ?>" required>
</div>
<div class="mb-3">
<label>Username</label>
<input type="text" name="username" class="form-control" value="<?= htmlspecialchars($teacher['username']) ?>" required>
</div>
<div class="mb-3">
<label>Password (leave blank to keep current)</label>
<input type="password" name="password" class="form-control">
</div>
<button type="submit" class="btn btn-primary">Update Teacher</button>
<a href="add_teacher.php" class="btn btn-secondary">Back</a>
</form
