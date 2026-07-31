<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    exit('Unauthorized');
}

$role = $_SESSION['role'] ?? '';
$search = $_GET['search'] ?? '';

if ($search) {
    $sql = "SELECT * FROM students 
            WHERE class LIKE :search 
               OR section LIKE :search 
               OR name LIKE :search 
               OR parent_phone LIKE :search
            ORDER BY class, section, roll_number";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['search' => "%$search%"]);
} else {
    $sql = "SELECT * FROM students ORDER BY class, section, roll_number";
    $stmt = $pdo->query($sql);
}

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<table class="table table-striped table-bordered">
    <thead>
        <tr>
            <th>ID</th>
            <th>নাম</th>
            <th>ক্লাস</th>
            <th>সেকশন</th>
            <th>রোল</th>
            <th>মোবাইল</th>
            <th>অ্যাকশন</th>
        </tr>
    </thead>
    <tbody>
        <?php if($students): ?>
            <?php foreach($students as $st): ?>
            <tr>
                <td><?= $st['id'] ?></td>
                <td><?= htmlspecialchars($st['name']) ?></td>
                <td><?= htmlspecialchars($st['class']) ?></td>
                <td><?= htmlspecialchars($st['section']) ?></td>
                <td><?= htmlspecialchars($st['roll_number']) ?></td>
                <td><?= htmlspecialchars($st['parent_phone']) ?></td>
                <td>
                    <a href="edit_student.php?id=<?= $st['id'] ?>" class="btn btn-sm btn-warning">✏️ Edit</a>
                    <?php if ($role === 'admin'): ?>
                        <a href="delete_student.php?id=<?= $st['id'] ?>" 
                           onclick="return confirm('আপনি কি নিশ্চিত ডিলিট করতে চান?')" 
                           class="btn btn-sm btn-danger">🗑️ Delete</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="7" class="text-center">কোনও রেকর্ড পাওয়া যায়নি।</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
