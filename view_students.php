<?php
session_start();
require 'config.php';

// ✅ লগইন চেক
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION['role']; // teacher বা admin

// ✅ স্টুডেন্ট ডাটা আনা
$stmt = $pdo->query("SELECT * FROM students ORDER BY id DESC");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>View Students</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container py-4">

  <h2 class="mb-3">📋 All Students</h2>

  <table class="table table-bordered table-striped">
    <thead>
      <tr>
        <th>ID</th>
        <th>Name</th>
        <th>Class</th>
        <th>Section</th>
        <th>Roll</th>
        <th>Phone</th>
        <th>Image</th>
        <th>Action</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($students): ?>
        <?php foreach ($students as $stu): ?>
          <tr>
            <td><?= $stu['id'] ?></td>
            <td><?= htmlspecialchars($stu['name']) ?></td>
            <td><?= htmlspecialchars($stu['class']) ?></td>
            <td><?= htmlspecialchars($stu['section']) ?></td>
            <td><?= htmlspecialchars($stu['roll']) ?></td>
            <td><?= htmlspecialchars($stu['parent_phone']) ?></td>
            <td>
              <?php if (!empty($stu['image'])): ?>
                <img src="uploads/<?= htmlspecialchars($stu['image']) ?>" width="50" height="50">
              <?php else: ?>
                <span class="text-muted">No Image</span>
              <?php endif; ?>
            </td>
            <td>
              <!-- ✅ Edit সব প্যানেলে -->
              <a href="edit_student.php?id=<?= $stu['id'] ?>" class="btn btn-sm btn-primary">Edit</a>
              
              <!-- ✅ Delete শুধু Admin এর জন্য -->
              <?php if ($role === 'admin'): ?>
                <a href="delete_student.php?id=<?= $stu['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?')">Delete</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr>
          <td colspan="8" class="text-center">No Students Found</td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>

</body>
</html>
