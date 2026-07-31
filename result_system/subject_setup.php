<?php
// ফাইল: Result_system/subject_setup.php
session_start();
if(!isset($_SESSION['user_type']) || $_SESSION['user_type'] != 'admin') {
    echo "<h3 class='text-danger text-center mt-5'>Access Denied! Only Admin Access.</h3>"; exit;
}

include 'header.php'; 
include 'db_config.php'; 

$message = "";
$edit_data = null;
$selected_class_filter = isset($_GET['class_filter']) ? $_GET['class_filter'] : '';

// ১. ডিলিট লজিক
if(isset($_GET['delete_id'])) {
    try {
        $pdo_result->prepare("DELETE FROM subjects WHERE id = ?")->execute([$_GET['delete_id']]);
        echo "<script>window.location.href='subject_setup.php';</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>ডিলিট করা সম্ভব হয়নি!</div>";
    }
}

// ২. এডিট ডাটা লোড
if(isset($_GET['edit_id'])) {
    $stmt = $pdo_result->prepare("SELECT * FROM subjects WHERE id = ?");
    $stmt->execute([$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
}

// ৩. সেভ বা আপডেট লজিক
if(isset($_POST['save_subject'])) {
    $cls = $_POST['class_name'];
    $sub = $_POST['subject_name'];
    
    $wr_f = empty($_POST['wr_full']) ? 0 : $_POST['wr_full'];
    $wr_p = empty($_POST['wr_pass']) ? 0 : $_POST['wr_pass'];
    $mc_f = empty($_POST['mcq_full']) ? 0 : $_POST['mcq_full'];
    $mc_p = empty($_POST['mcq_pass']) ? 0 : $_POST['mcq_pass'];
    $pr_f = empty($_POST['prac_full']) ? 0 : $_POST['prac_full'];
    $pr_p = empty($_POST['prac_pass']) ? 0 : $_POST['prac_pass'];
    
    // 🔴 কম্বাইন্ড পাস চেকবক্স ভ্যালু নেওয়া (যদি টিক দেওয়া থাকে তবে 1, না থাকলে 0)
    $is_combined = isset($_POST['is_combined_pass']) ? 1 : 0;

    $total_full = $wr_f + $mc_f + $pr_f;
    $total_pass = $wr_p + $mc_p + $pr_p; 

    $update_id = $_POST['update_id'];

    try {
        if(!empty($update_id)) {
            $sql = "UPDATE subjects SET class_name=?, subject_name=?, 
                    wr_full=?, wr_pass=?, mcq_full=?, mcq_pass=?, prac_full=?, prac_pass=?, 
                    full_mark=?, pass_mark=?, is_combined_pass=? WHERE id=?";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$cls, $sub, $wr_f, $wr_p, $mc_f, $mc_p, $pr_f, $pr_p, $total_full, $total_pass, $is_combined, $update_id]);
            $message = "<div class='alert alert-success'>বিষয় আপডেট হয়েছে!</div>";
        } else {
            $sql = "INSERT INTO subjects (class_name, subject_name, wr_full, wr_pass, mcq_full, mcq_pass, prac_full, prac_pass, full_mark, pass_mark, is_combined_pass) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$cls, $sub, $wr_f, $wr_p, $mc_f, $mc_p, $pr_f, $pr_p, $total_full, $total_pass, $is_combined]);
            $message = "<div class='alert alert-success'>নতুন বিষয় যুক্ত হয়েছে!</div>";
        }
        echo "<script>setTimeout(() => window.location.href='subject_setup.php', 1000);</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}
?>

<div class="container-fluid mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="text-gray-800"><i class="fas fa-book-reader text-primary"></i> বিষয় সেটআপ (Subject Setup)</h3>
        <a href="index.php" class="btn btn-secondary shadow-sm">ড্যাশবোর্ড</a>
    </div>

    <?php echo $message; ?>

    <div class="row">
        
        <div class="col-lg-4 mb-4">
            <div class="card shadow border-left-primary h-100">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 fw-bold"><?php echo $edit_data ? 'বিষয় আপডেট করুন' : 'নতুন বিষয় যোগ করুন'; ?></h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="update_id" value="<?php echo $edit_data['id'] ?? ''; ?>">

                        <div class="mb-3">
                            <label class="fw-bold small text-muted">ক্লাস</label>
                            <select name="class_name" class="form-control" required>
                                <option value="">Select Class</option>
                                <?php
                                $stmt = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC");
                                while($row = $stmt->fetch()) {
                                    $sel = ($edit_data && $edit_data['class_name'] == $row['class']) ? 'selected' : '';
                                    echo "<option value='".$row['class']."' $sel>".$row['class']."</option>";
                                }
                                ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold small text-muted">বিষয়ের নাম</label>
                            <input type="text" name="subject_name" class="form-control" placeholder="Ex: Science" value="<?php echo $edit_data['subject_name'] ?? ''; ?>" required>
                        </div>

                        <div class="form-check mb-3 p-2 border rounded bg-light">
                            <input class="form-check-input ms-1" type="checkbox" name="is_combined_pass" id="combinedCheck" 
                                <?php echo ($edit_data && $edit_data['is_combined_pass'] == 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label fw-bold text-success ms-2" for="combinedCheck">
                                একত্রিত পাস? (Combined Pass)
                            </label>
                            <div class="text-muted small ms-4" style="font-size: 0.75rem;">
                                টিক দিলে আলাদা আলাদা পাস করতে হবে না। দুই অংশ মিলিয়ে মোট পাস মার্ক পেলেই পাস হবে।
                            </div>
                        </div>

                        <div class="p-2 mb-3 bg-light rounded border">
                            <label class="fw-bold small text-primary mb-2 border-bottom w-100">নম্বর বণ্টন (Distribution)</label>
                            
                            <div class="row g-2 align-items-center mb-2">
                                <div class="col-4 small fw-bold">CQ (Written)</div>
                                <div class="col-4"><input type="number" name="wr_full" class="form-control form-control-sm text-center" placeholder="Full" value="<?php echo $edit_data['wr_full'] ?? ''; ?>"></div>
                                <div class="col-4"><input type="number" name="wr_pass" class="form-control form-control-sm text-center border-danger" placeholder="Pass" value="<?php echo $edit_data['wr_pass'] ?? ''; ?>"></div>
                            </div>

                            <div class="row g-2 align-items-center mb-2">
                                <div class="col-4 small fw-bold">MCQ</div>
                                <div class="col-4"><input type="number" name="mcq_full" class="form-control form-control-sm text-center" placeholder="Full" value="<?php echo $edit_data['mcq_full'] ?? ''; ?>"></div>
                                <div class="col-4"><input type="number" name="mcq_pass" class="form-control form-control-sm text-center border-danger" placeholder="Pass" value="<?php echo $edit_data['mcq_pass'] ?? ''; ?>"></div>
                            </div>

                            <div class="row g-2 align-items-center">
                                <div class="col-4 small fw-bold">Practical</div>
                                <div class="col-4"><input type="number" name="prac_full" class="form-control form-control-sm text-center" placeholder="Full" value="<?php echo $edit_data['prac_full'] ?? ''; ?>"></div>
                                <div class="col-4"><input type="number" name="prac_pass" class="form-control form-control-sm text-center border-danger" placeholder="Pass" value="<?php echo $edit_data['prac_pass'] ?? ''; ?>"></div>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <?php if($edit_data): ?>
                                <button type="submit" name="save_subject" class="btn btn-warning fw-bold text-dark">আপডেট করুন</button>
                                <a href="subject_setup.php" class="btn btn-secondary btn-sm">Cancel</a>
                            <?php else: ?>
                                <button type="submit" name="save_subject" class="btn btn-primary fw-bold">সেভ করুন</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between bg-white">
                    <h6 class="m-0 font-weight-bold text-primary">বিষয়ের তালিকা (Subject List)</h6>
                    
                    <form method="GET" class="d-flex align-items-center">
                        <select name="class_filter" class="form-control form-control-sm me-2" onchange="this.form.submit()">
                            <option value="">All Classes</option>
                            <?php
                            $stmt = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC");
                            while($row = $stmt->fetch()) {
                                $sel = ($selected_class_filter == $row['class']) ? 'selected' : '';
                                echo "<option value='".$row['class']."' $sel>Class ".$row['class']."</option>";
                            }
                            ?>
                        </select>
                    </form>
                </div>
                
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover mb-0 text-center align-middle" style="font-size: 0.85rem;">
                            <thead class="table-dark">
                                <tr>
                                    <th>Class</th>
                                    <th>Subject</th>
                                    <th>Type</th> <th>CQ (F/P)</th>
                                    <th>MCQ (F/P)</th>
                                    <th>Total</th>
                                    <th width="150">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT * FROM subjects";
                                if($selected_class_filter != '') {
                                    $sql .= " WHERE class_name = '$selected_class_filter'";
                                }
                                $sql .= " ORDER BY class_name ASC, subject_name ASC";
                                
                                $stmt = $pdo_result->query($sql);
                                $rows = $stmt->fetchAll();

                                if(count($rows) > 0) {
                                    foreach($rows as $row) {
                                        // পাস টাইপ ব্যাজ
                                        $pass_type = ($row['is_combined_pass'] == 1) 
                                            ? "<span class='badge bg-success'>Combined</span>" 
                                            : "<span class='badge bg-secondary'>Separate</span>";

                                        echo "<tr>
                                            <td><span class='badge bg-info text-dark'>{$row['class_name']}</span></td> 
                                            <td class='fw-bold text-start text-primary'>{$row['subject_name']}</td>
                                            <td>$pass_type</td>
                                            <td>".($row['wr_full'] > 0 ? "{$row['wr_full']} / <span class='text-danger fw-bold'>{$row['wr_pass']}</span>" : "-")."</td>
                                            <td>".($row['mcq_full'] > 0 ? "{$row['mcq_full']} / <span class='text-danger fw-bold'>{$row['mcq_pass']}</span>" : "-")."</td>
                                            <td class='fw-bold'>{$row['full_mark']}</td>
                                            <td>
                                                <div class='d-flex justify-content-center gap-1'>
                                                    <a href='subject_setup.php?edit_id={$row['id']}' class='btn btn-sm btn-primary shadow-sm'><i class='fas fa-edit'></i> Edit</a>
                                                    <a href='subject_setup.php?delete_id={$row['id']}' onclick='return confirm(\"Are you sure?\")' class='btn btn-sm btn-danger shadow-sm'><i class='fas fa-trash-alt'></i></a>
                                                </div>
                                            </td>
                                        </tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='7' class='text-center text-muted py-4'>কোনো বিষয় পাওয়া যায়নি।</td></tr>";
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