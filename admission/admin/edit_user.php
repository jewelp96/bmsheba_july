<?php
session_start();
require_once __DIR__ . '/../config/database.php';
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../login.php");
    exit;
}

$id = $_GET['id'] ?? null;
if(!$id){ header("Location: add_user.php"); exit; }

$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if(!$user){ header("Location: add_user.php"); exit; }

$message = '';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $name = $_POST['name'];
    $email = $_POST['email'];
    $role = $_POST['role'];
    $password = $_POST['password'] ? password_hash($_POST['password'], PASSWORD_DEFAULT) : $user['password'];

    $stmt = $pdo->prepare("UPDATE users SET name=?, email=?, role=?, password=? WHERE id=?");
    if($stmt->execute([$name,$email,$role,$password,$id])){
        $message="User updated successfully!";
        $user['name']=$name; $user['email']=$email; $user['role']=$role;
    } else { $message="Update failed!"; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit User</title>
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
<a href="add_user.php">Add User</a>
<a href="users_list.php">User List</a>
<a href="../logout.php">🚪 Logout</a>
</div>

<div class="content">
<h2>Edit User</h2>
<?php if($message): ?><div class="alert alert-info"><?= $message ?></div><?php endif; ?>
<div class="card shadow">
<div class="card-body">
<form method="POST">
<div class="mb-3">
<label>Name</label>
<input type="text" name="name" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required>
</div>
<div class="mb-3">
<label>Email</label>
<input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required>
</div>
<div class="mb-3">
<label>Role</label>
<select name="role" class="form-control" required>
    <option value="admin" <?= $user['role']=='admin'?'selected':'' ?>>Admin</option>
    <option value="teacher" <?= $user['role']=='teacher'?'selected':'' ?>>Teacher</option>
    <option value="user" <?= $user['role']=='user'?'selected':'' ?>>User</option>
</select>
</div>
<div class="mb-3">
<label>Password (leave blank to keep current)</label>
<input type="password" name="password" class="form-control">
</div>
<button type="submit" class="btn btn-primary">Update User</button>
<a href="add_user.php" class="btn btn-secondary">Back</a>
</form>
</div>
</div>
</div>

<footer>
<p>© <?= date("Y") ?> School Admission System - All Rights Reserved.</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
