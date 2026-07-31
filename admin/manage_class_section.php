<?php
session_start();
require '../config.php'; // কনফিগ কানেকশন

// ১. এডমিন লগইন চেক
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$page_title = 'ক্লাস ও সেকশন ম্যানেজমেন্ট';
require 'header_admin.php'; // হেডার

// ২. ডাটাবেজ কানেকশন চেক
if (!isset($pdo_att)) {
    try {
        $pdo_att = new PDO("mysql:host=localhost;port=3307;dbname=attendance;charset=utf8mb4", "root", "");
        $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die("Connection Error: " . $e->getMessage());
    }
}

$message = "";
$edit_data = null; // এডিট মোড ভেরিয়েবল

// ৩. নতুন যুক্ত করা (INSERT)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_section'])) {
    $class_name = trim($_POST['class_name']);
    $section_name = trim($_POST['section_name']);

    if (!empty($class_name) && !empty($section_name)) {
        // ডুপ্লিকেট চেক
        $check_sql = "SELECT count(*) FROM class_section WHERE class_name = ? AND section_name = ?";
        $stmt_check = $pdo_att->prepare($check_sql);
        $stmt_check->execute([$class_name, $section_name]);
        
        if ($stmt_check->fetchColumn() > 0) {
            $message = '<div class="alert alert-warning">এই ক্লাস ও সেকশনটি ইতিমধ্যে যুক্ত আছে!</div>';
        } else {
            // ইনসার্ট
            $insert_sql = "INSERT INTO class_section (class_name, section_name) VALUES (?, ?)";
            $stmt_insert = $pdo_att->prepare($insert_sql);
            if ($stmt_insert->execute([$class_name, $section_name])) {
                $message = '<div class="alert alert-success">সফলভাবে নতুন সেকশন যুক্ত হয়েছে!</div>';
            } else {
                $message = '<div class="alert alert-danger">ত্রুটি হয়েছে।</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-danger">সব ঘর পূরণ করুন।</div>';
    }
}

// ৪. আপডেট করা (UPDATE) - নতুন কোড
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_section'])) {
    $id = $_POST['edit_id'];
    $class_name = trim($_POST['class_name']);
    $section_name = trim($_POST['section_name']);

    if (!empty($class_name) && !empty($section_name)) {
        $update_sql = "UPDATE class_section SET class_name = ?, section_name = ? WHERE id = ?";
        $stmt_update = $pdo_att->prepare($update_sql);
        if ($stmt_update->execute([$class_name, $section_name, $id])) {
            $message = '<div class="alert alert-success">সফলভাবে আপডেট করা হয়েছে!</div>';
            // আপডেট শেষে পেজ রিফ্রেশ (যাতে ফর্ম ক্লিয়ার হয়)
            echo "<script>window.location.href='manage_class_section.php';</script>"; 
        } else {
            $message = '<div class="alert alert-danger">আপডেট ব্যর্থ হয়েছে।</div>';
        }
    }
}

// ৫. ডিলিট করা (DELETE)
if (isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    $del_sql = "DELETE FROM class_section WHERE id = ?";
    $stmt_del = $pdo_att->prepare($del_sql);
    if ($stmt_del->execute([$id])) {
        $message = '<div class="alert alert-success">সেকশনটি ডিলিট করা হয়েছে।</div>';
    }
}

// ৬. এডিট করার জন্য ডাটা আনা (FETCH FOR EDIT)
if (isset($_GET['edit_id'])) {
    $id = $_GET['edit_id'];
    $fetch_sql = "SELECT * FROM class_section WHERE id = ?";
    $stmt_fetch = $pdo_att->prepare($fetch_sql);
    $stmt_fetch->execute([$id]);
    $edit_data = $stmt_fetch->fetch(PDO::FETCH_ASSOC);
}

// ৭. সব ডাটা আনা (LIST)
$sql_list = "SELECT * FROM class_section ORDER BY (class_name + 0) ASC, section_name ASC";
$stmt_list = $pdo_att->query($sql_list);
$all_data = $stmt_list->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container py-4">
    <h2 class="mb-4 text-primary"><i class="fas fa-cogs me-2"></i>ক্লাস ও সেকশন সেটিংস</h2>
    
    <?= $message ?>

    <div class="row">
        <div class="col-md-4 mb-4">
            <div class="card shadow border-0">
                <div class="card-header <?= $edit_data ? 'bg-warning text-dark' : 'bg-primary text-white' ?>">
                    <h5 class="mb-0">
                        <?= $edit_data ? '<i class="fas fa-edit"></i> তথ্য আপডেট করুন' : '<i class="fas fa-plus-circle"></i> নতুন যুক্ত করুন' ?>
                    </h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <?php if($edit_data): ?>
                            <input type="hidden" name="edit_id" value="<?= $edit_data['id'] ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label fw-bold">ক্লাস নাম (Class):</label>
                            <select name="class_name" class="form-select" required>
                                <option value="">নির্বাচন করুন</option>
                                <?php 
                                // ক্লাস ৬-১২ লুপ
                                for($i=6; $i<=12; $i++) { 
                                    $selected = ($edit_data && $edit_data['class_name'] == $i) ? 'selected' : '';
                                    echo "<option value='$i' $selected>Class $i</option>"; 
                                } 
                                // অন্যান্য ক্লাস
                                $others = ['Play', 'Nursery', 'KG', '1', '2', '3', '4', '5'];
                                foreach($others as $cls) {
                                    $selected = ($edit_data && $edit_data['class_name'] == $cls) ? 'selected' : '';
                                    echo "<option value='$cls' $selected>$cls</option>";
                                }
                                ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">সেকশন নাম (Section):</label>
                            <input type="text" name="section_name" class="form-control" 
                                   value="<?= $edit_data ? htmlspecialchars($edit_data['section_name']) : '' ?>" 
                                   placeholder="যেমন: A, B, SC-A1" required>
                        </div>

                        <?php if($edit_data): ?>
                            <div class="d-grid gap-2">
                                <button type="submit" name="update_section" class="btn btn-warning fw-bold">
                                    <i class="fas fa-save me-1"></i> আপডেট করুন
                                </button>
                                <a href="manage_class_section.php" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-times me-1"></i> বাতিল করুন
                                </a>
                            </div>
                        <?php else: ?>
                            <button type="submit" name="add_section" class="btn btn-success w-100">
                                <i class="fas fa-plus-circle me-1"></i> সেভ করুন
                            </button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="card shadow border-0">
                <div class="card-header bg-white">
                    <h5 class="mb-0 text-secondary">বর্তমান সেকশন তালিকা</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                        <table class="table table-striped table-hover mb-0 text-center align-middle">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th>ক্লাস</th>
                                    <th>সেকশন</th>
                                    <th>অ্যাকশন</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($all_data as $row): ?>
                                <tr>
                                    <td class="fw-bold">Class <?= $row['class_name'] ?></td>
                                    <td><span class="badge bg-info text-dark"><?= $row['section_name'] ?></span></td>
                                    <td>
                                        <a href="?edit_id=<?= $row['id'] ?>" class="btn btn-sm btn-primary me-1">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <a href="?delete_id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('আপনি কি নিশ্চিত এটি ডিলিট করতে চান?');">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require '../footer.php'; ?>