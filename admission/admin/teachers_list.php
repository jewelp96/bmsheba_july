<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check admin login
if(!isset($_SESSION['admin_logged_in'])){
    // ফাইলের লোকেশন অনুযায়ী পাথ ঠিক করা হলো
    header("Location: login.php"); 
    exit;
}

$teachers = $pdo->query("SELECT * FROM teachers ORDER BY id DESC")->fetchAll();
$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);

// ১. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container mt-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-chalkboard-teacher"></i> Teachers List</h2>
        <a href="add_teacher.php" class="btn btn-success">
            <i class="fas fa-plus-circle"></i> Add Teacher
        </a>
    </div>

    <?php if($message): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover mb-0 align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Username</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($teachers as $t): ?>
                        <tr>
                            <td><?= $t['id'] ?></td>
                            <td><?= htmlspecialchars($t['name']) ?></td>
                            <td><?= htmlspecialchars($t['username']) ?></td>
                            <td class="text-center">
                                <a href="edit_teacher.php?id=<?= $t['id'] ?>" class="btn btn-warning btn-sm">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <a href="delete_teacher.php?id=<?= $t['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure?')">
                                    <i class="fas fa-trash-alt"></i> Delete
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if(count($teachers) == 0): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted p-4">No teachers found.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php 
// ২. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>