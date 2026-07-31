<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check admin login
if (!isset($_SESSION['admin_logged_in'])) {
    // পাথ ঠিক করা হলো (যদি ফাইলটি admin ফোল্ডারে থাকে)
    header("Location: login.php"); 
    exit;
}

// Handle form submission
$success_msg = $error_msg = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    if ($name && $username && $_POST['password']) {
        // Check username
        $stmt = $pdo->prepare("SELECT * FROM teachers WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->rowCount() > 0) {
            $error_msg = "Username already exists!";
        } else {
            // Insert teacher
            $stmt = $pdo->prepare("INSERT INTO teachers (name, username, password) VALUES (?, ?, ?)");
            if ($stmt->execute([$name, $username, $password])) {
                $success_msg = "Teacher added successfully!";
            } else {
                $error_msg = "Failed to add teacher!";
            }
        }
    } else {
        $error_msg = "All fields are required!";
    }
}

// Fetch teachers
$teachers = $pdo->query("SELECT * FROM teachers ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

// ১. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container mt-5">
    <div class="row">
        <div class="col-md-12">
            <h2 class="mb-4"><i class="fas fa-chalkboard-teacher"></i> Add Teacher</h2>

            <?php if($success_msg): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= $success_msg ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if($error_msg): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= $error_msg ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card shadow mb-5">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">New Teacher Information</h5>
                </div>
                <div class="card-body">
                    <form method="POST" class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control" placeholder="Ex: Md. Rahim" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" placeholder="Ex: rahim123" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Enter secure password" required>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-success px-4">
                                <i class="fas fa-plus-circle me-1"></i> Add Teacher
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <h3 class="mb-3"><i class="fas fa-list"></i> Teachers List</h3>
            <div class="card shadow">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(count($teachers) > 0): ?>
                                    <?php foreach($teachers as $t): ?>
                                    <tr>
                                        <td><?= $t['id'] ?></td>
                                        <td><?= htmlspecialchars($t['name']) ?></td>
                                        <td><span class="badge bg-info text-dark"><?= htmlspecialchars($t['username']) ?></span></td>
                                        <td class="text-end">
                                            <a href="edit_teacher.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-warning">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                            <a href="delete_teacher.php?id=<?= $t['id'] ?>" onclick="return confirm('Are you sure you want to delete this teacher?')" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center p-4 text-muted">No teachers found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php 
// ২. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>