<?php
// ফাইল: Result_system/exam_setup.php
session_start();

// পারমিশন চেক (শুধুমাত্র অ্যাডমিন এক্সেস)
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
        $pdo_result->prepare("DELETE FROM exams WHERE id = ?")->execute([$_GET['delete_id']]);
        echo "<script>window.location.href='exam_setup.php';</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>ডিলিট করা সম্ভব হয়নি!</div>";
    }
}

// ২. স্ট্যাটাস পরিবর্তন লজিক (Publish/Pending)
if(isset($_GET['toggle_id']) && isset($_GET['status'])) {
    $id = $_GET['toggle_id'];
    $new_status = $_GET['status']; // 1 = Published, 0 = Pending
    
    try {
        $sql = "UPDATE exams SET is_published = ? WHERE id = ?";
        $pdo_result->prepare($sql)->execute([$new_status, $id]);
        echo "<script>window.location.href='exam_setup.php';</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>স্ট্যাটাস পরিবর্তন করা যায়নি!</div>";
    }
}

// ৩. এডিট ডাটা লোড (Edit Data Load)
if(isset($_GET['edit_id'])) {
    $stmt = $pdo_result->prepare("SELECT * FROM exams WHERE id = ?");
    $stmt->execute([$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
}

// ৪. সেভ বা আপডেট লজিক
if(isset($_POST['save_exam'])) {
    $ex_name = $_POST['exam_name'];
    $sess = $_POST['session_year'];
    $s_date = $_POST['start_date'];
    $update_id = $_POST['update_id'];

    try {
        if(!empty($update_id)) {
            // আপডেট কুয়েরি
            $sql = "UPDATE exams SET exam_name=?, session_year=?, start_date=? WHERE id=?";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$ex_name, $sess, $s_date, $update_id]);
            $message = "<div class='alert alert-success'>পরীক্ষা সফলভাবে আপডেট হয়েছে!</div>";
        } else {
            // নতুন ইনসার্ট কুয়েরি (ডিফল্ট Pending)
            $sql = "INSERT INTO exams (exam_name, session_year, start_date, is_published) VALUES (?, ?, ?, 0)";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$ex_name, $sess, $s_date]);
            $message = "<div class='alert alert-success'>নতুন পরীক্ষা তৈরি হয়েছে!</div>";
        }
        // ১ সেকেন্ড পর রিফ্রেশ
        echo "<script>setTimeout(() => window.location.href='exam_setup.php', 1000);</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}
?>

<div class="container-fluid mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="text-gray-800"><i class="fas fa-edit text-primary"></i> পরীক্ষা সেটআপ (Exam Setup)</h3>
        <a href="index.php" class="btn btn-secondary shadow-sm">ড্যাশবোর্ড</a>
    </div>

    <?php echo $message; ?>

    <div class="row">
        
        <div class="col-lg-4 mb-4">
            <div class="card shadow border-left-primary h-100">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 fw-bold"><?php echo $edit_data ? 'পরীক্ষা আপডেট করুন' : 'নতুন পরীক্ষা যোগ করুন'; ?></h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="update_id" value="<?php echo $edit_data['id'] ?? ''; ?>">

                        <div class="mb-3">
                            <label class="fw-bold small text-muted">পরীক্ষার নাম</label>
                            <input type="text" name="exam_name" class="form-control" placeholder="যেমন: Half Yearly Exam" value="<?php echo $edit_data['exam_name'] ?? ''; ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold small text-muted">শিক্ষাবর্ষ (Session)</label>
                            <input type="text" name="session_year" class="form-control" placeholder="2026" value="<?php echo $edit_data['session_year'] ?? date('Y'); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold small text-muted">শুরুর তারিখ</label>
                            <input type="date" name="start_date" class="form-control" value="<?php echo $edit_data['start_date'] ?? date('Y-m-d'); ?>" required>
                        </div>

                        <div class="d-grid gap-2">
                            <?php if($edit_data): ?>
                                <button type="submit" name="save_exam" class="btn btn-warning fw-bold text-dark">আপডেট করুন</button>
                                <a href="exam_setup.php" class="btn btn-secondary btn-sm">বাতিল করুন</a>
                            <?php else: ?>
                                <button type="submit" name="save_exam" class="btn btn-primary fw-bold">সেভ করুন</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-white">
                    <h6 class="m-0 font-weight-bold text-primary">পরীক্ষার তালিকা</h6>
                </div>
                
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover mb-0 text-center align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>পরীক্ষার নাম</th>
                                    <th>সাল</th>
                                    <th>তারিখ</th>
                                    <th>স্ট্যাটাস</th>
                                    <th>অ্যাকশন</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC");
                                while($row = $stmt->fetch()) {
                                    $date = date('d M', strtotime($row['start_date']));
                                    
                                    // স্ট্যাটাস বাটন লজিক
                                    if($row['is_published'] == 1) {
                                        $status_btn = "<a href='exam_setup.php?toggle_id={$row['id']}&status=0' class='btn btn-sm btn-success fw-bold shadow-sm' onclick='return confirm(\"আপনি কি এটি পেন্ডিং করতে চান?\")'><i class='fas fa-check-circle'></i> Published</a>";
                                    } else {
                                        $status_btn = "<a href='exam_setup.php?toggle_id={$row['id']}&status=1' class='btn btn-sm btn-warning fw-bold text-dark shadow-sm' onclick='return confirm(\"আপনি কি রেজাল্ট প্রকাশ করতে চান?\")'><i class='fas fa-clock'></i> Pending</a>";
                                    }

                                    echo "<tr>
                                        <td>#{$row['id']}</td> 
                                        <td class='fw-bold text-start'>{$row['exam_name']}</td>
                                        <td>{$row['session_year']}</td>
                                        <td>{$date}</td>
                                        <td>$status_btn</td>
                                        <td>
                                            <a href='exam_setup.php?edit_id={$row['id']}' class='btn btn-sm btn-primary shadow-sm me-1' title='Edit'>
                                                <i class='fas fa-edit'></i> Edit
                                            </a>
                                            
                                            <a href='exam_setup.php?delete_id={$row['id']}' onclick='return confirm(\"আপনি কি নিশ্চিত ডিলিট করতে চান?\")' class='btn btn-sm btn-danger shadow-sm' title='Delete'>
                                                <i class='fas fa-trash'></i>
                                            </a>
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
</div>

<?php include 'footer.php'; ?>