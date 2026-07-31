<?php
// ফাইল: Result_system/grade_setup.php
session_start();
// পারমিশন চেক
if(!isset($_SESSION['user_type']) || $_SESSION['user_type'] != 'admin') {
    echo "<h3 class='text-danger text-center mt-5'>Access Denied! Only Admin Access.</h3>"; exit;
}

include 'header.php'; 
include 'db_config.php'; 

$message = "";
$edit_data = null;

// ১. ডিলিট লজিক
if(isset($_GET['delete_id'])) {
    try {
        $pdo_result->prepare("DELETE FROM grading_system WHERE id = ?")->execute([$_GET['delete_id']]);
        echo "<script>window.location.href='grade_setup.php';</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>ডিলিট করা সম্ভব হয়নি!</div>";
    }
}

// ২. এডিট ডাটা লোড
if(isset($_GET['edit_id'])) {
    $stmt = $pdo_result->prepare("SELECT * FROM grading_system WHERE id = ?");
    $stmt->execute([$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
}

// ৩. সেভ বা আপডেট লজিক
if(isset($_POST['save_grade'])) {
    $min = $_POST['min_mark'];
    $max = $_POST['max_mark'];
    $lg = $_POST['letter_grade'];
    $gp = $_POST['grade_point'];
    $update_id = $_POST['update_id'];

    try {
        if(!empty($update_id)) {
            $sql = "UPDATE grading_system SET min_mark=?, max_mark=?, letter_grade=?, grade_point=? WHERE id=?";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$min, $max, $lg, $gp, $update_id]);
            $message = "<div class='alert alert-success'>গ্রেড আপডেট হয়েছে!</div>";
        } else {
            $sql = "INSERT INTO grading_system (min_mark, max_mark, letter_grade, grade_point) VALUES (?, ?, ?, ?)";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$min, $max, $lg, $gp]);
            $message = "<div class='alert alert-success'>নতুন গ্রেড রুল যুক্ত হয়েছে!</div>";
        }
        echo "<script>setTimeout(() => window.location.href='grade_setup.php', 1000);</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}
?>

<div class="container-fluid mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="text-gray-800"><i class="fas fa-chart-line text-primary"></i> গ্রেডিং সিস্টেম সেটআপ</h3>
        <a href="index.php" class="btn btn-secondary shadow-sm">ড্যাশবোর্ড</a>
    </div>

    <?php echo $message; ?>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="card shadow border-left-primary h-100">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 fw-bold"><?php echo $edit_data ? 'গ্রেড আপডেট করুন' : 'নতুন গ্রেড রেঞ্জ যোগ করুন'; ?></h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="update_id" value="<?php echo $edit_data['id'] ?? ''; ?>">
                        
                        <div class="alert alert-info small">
                            <i class="fas fa-info-circle"></i> এখানে মার্কের <b>শতাংশ (Percentage)</b> রেঞ্জ সেট করুন। (যেমন: 80 থেকে 100)
                        </div>

                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="fw-bold small">শুরু (Min %)</label>
                                <input type="number" name="min_mark" class="form-control" placeholder="Ex: 80" value="<?php echo $edit_data['min_mark'] ?? ''; ?>" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="fw-bold small">শেষ (Max %)</label>
                                <input type="number" name="max_mark" class="form-control" placeholder="Ex: 100" value="<?php echo $edit_data['max_mark'] ?? ''; ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold small">লেটার গ্রেড (L.G)</label>
                            <input type="text" name="letter_grade" class="form-control" placeholder="Ex: A+" value="<?php echo $edit_data['letter_grade'] ?? ''; ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold small">গ্রেড পয়েন্ট (G.P)</label>
                            <input type="text" name="grade_point" class="form-control" placeholder="Ex: 5.00" value="<?php echo $edit_data['grade_point'] ?? ''; ?>" required>
                        </div>

                        <div class="d-grid gap-2">
                            <?php if($edit_data): ?>
                                <button type="submit" name="save_grade" class="btn btn-warning fw-bold text-dark">আপডেট করুন</button>
                                <a href="grade_setup.php" class="btn btn-secondary btn-sm">Cancel</a>
                            <?php else: ?>
                                <button type="submit" name="save_grade" class="btn btn-primary fw-bold">সেভ করুন</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-white">
                    <h6 class="m-0 font-weight-bold text-primary">গ্রেডিং তালিকা (Grading List)</h6>
                </div>
                <div class="card-body p-0">
                    <table class="table table-bordered table-striped table-hover mb-0 text-center align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Range (%)</th>
                                <th>Letter Grade</th>
                                <th>Grade Point</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $stmt = $pdo_result->query("SELECT * FROM grading_system ORDER BY min_mark DESC");
                            while($row = $stmt->fetch()) {
                                echo "<tr>
                                    <td class=" . ($row['letter_grade'] == 'F' ? 'text-danger fw-bold' : '') . ">
                                        {$row['min_mark']}% - {$row['max_mark']}%
                                    </td>
                                    <td class='fw-bold " . ($row['letter_grade'] == 'F' ? 'text-danger' : 'text-success') . "'>
                                        {$row['letter_grade']}
                                    </td>
                                    <td class='fw-bold'>{$row['grade_point']}</td>
                                    <td>
                                        <a href='grade_setup.php?edit_id={$row['id']}' class='btn btn-sm btn-primary py-0 px-2'><i class='fas fa-edit'></i></a>
                                        <a href='grade_setup.php?delete_id={$row['id']}' onclick='return confirm(\"Are you sure?\")' class='btn btn-sm btn-danger py-0 px-2'><i class='fas fa-trash'></i></a>
                                    </td>
                                </tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>