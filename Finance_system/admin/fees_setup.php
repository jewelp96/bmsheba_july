<?php
session_start();
require '../config_fees.php';

// CSRF Token Security
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";

// ১. ডিলিট অপারেশন
if (isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    try {
        $del = $pdo_finance->prepare("DELETE FROM fees_settings WHERE id = :id");
        $del->execute([':id' => $id]);
        $message = "success|সেটিংস সফলভাবে মুছে ফেলা হয়েছে!";
    } catch (PDOException $e) {
        $message = "danger|ত্রুটি: " . $e->getMessage();
    }
}

// ২. সেভ বা আপডেট অপারেশন (সংশোধিত ভার্সন)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Security Validation Failed!");
    }

    // ফর্ম থেকে ডাটা গ্রহণ
    $class_name       = $_POST['class_name'];
    $monthly_salary   = $_POST['monthly_salary'];
    $exam_1st_eval    = $_POST['exam_1st_eval'];
    $exam_2nd_eval    = $_POST['exam_2nd_eval'];
    $exam_half_yearly = $_POST['exam_half_yearly'];
    $exam_yearly      = $_POST['exam_yearly'];
    $others_fee       = $_POST['others_fee']; // নতুন ডাটা যোগ করা হয়েছে

    try {
        // SQL-এ 'others_fee' কলামটি যোগ করা হয়েছে
        $sql = "INSERT INTO fees_settings (class_name, monthly_salary, exam_1st_eval, exam_2nd_eval, exam_half_yearly, exam_yearly, others_fee) 
                VALUES (:class, :salary, :e1, :e2, :e_half, :e_yearly, :others)
                ON DUPLICATE KEY UPDATE 
                monthly_salary   = VALUES(monthly_salary), 
                exam_1st_eval    = VALUES(exam_1st_eval), 
                exam_2nd_eval    = VALUES(exam_2nd_eval), 
                exam_half_yearly = VALUES(exam_half_yearly), 
                exam_yearly      = VALUES(exam_yearly),
                others_fee       = VALUES(others_fee)"; // আপডেট পার্ট
        
        $stmt = $pdo_finance->prepare($sql);
        
        $stmt->execute([
            ':class'    => $class_name,
            ':salary'   => $monthly_salary,
            ':e1'       => $exam_1st_eval,
            ':e2'       => $exam_2nd_eval,
            ':e_half'   => $exam_half_yearly,
            ':e_yearly' => $exam_yearly,
            ':others'   => $others_fee // নতুন প্যারামিটার
        ]);
        
        $message = "success|ফি সেটিংস সফলভাবে আপডেট করা হয়েছে!";
    } catch (PDOException $e) {
        $message = "danger|ত্রুটি: " . $e->getMessage();
    }
}

// ডাটা রিড করা
$settings = $pdo_finance->query("SELECT * FROM fees_settings ORDER BY id ASC")->fetchAll();
require '../header01.php'; 
?>

<div class="container-fluid py-4">
    <div class="row g-4">
        <div class="col-12 col-lg-4">
            <div class="card shadow-sm border-0 rounded-3">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="mb-0"><i class="fas fa-cog me-2"></i> ফি কনফিগারেশন</h5>
                </div>
                <div class="card-body p-4">
                    <?php if($message): 
                        $msg = explode('|', $message);
                    ?>
                        <div class="alert alert-<?php echo $msg[0]; ?> alert-dismissible fade show" role="alert">
                            <?php echo $msg[1]; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" autocomplete="off" id="settingsForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        
                        <div class="form-floating mb-3">
                            <select name="class_name" class="form-select" id="floatingClass" required>
                                <option value="">ক্লাস সিলেক্ট করুন</option>
                                <?php 
                                $classes = ['6', '7', '8', '9', '10', 'SSC', 'JSC'];
                                foreach($classes as $c) echo "<option value='$c'>Class $c</option>";
                                ?>
                            </select>
                            <label for="floatingClass">ক্লাস লিস্ট</label>
                        </div>

                        <div class="form-floating mb-3">
                            <input type="number" step="0.01" name="monthly_salary" class="form-control" id="salary" placeholder="0" required>
                            <label for="salary">মাসিক বেতন (Salary)</label>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <div class="form-floating">
                                    <input type="number" step="0.01" name="exam_1st_eval" class="form-control" id="e1" placeholder="0" required>
                                    <label for="e1">১ম মূল্যায়ন</label>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-floating">
                                    <input type="number" step="0.01" name="exam_2nd_eval" class="form-control" id="e2" placeholder="0" required>
                                    <label for="e2">২য় মূল্যায়ন</label>
                                </div>
                            </div>
                        </div>

                        <div class="form-floating mb-3">
                            <input type="number" step="0.01" name="exam_half_yearly" class="form-control" id="e_half" placeholder="0" required>
                            <label for="e_half">অর্ধ-বার্ষিক ফি</label>
                        </div>

                        <div class="form-floating mb-3">
                            <input type="number" step="0.01" name="exam_yearly" class="form-control" id="e_yearly" placeholder="0" required>
                            <label for="e_yearly">বার্ষিক ফি</label>
                        </div>

                        <div class="form-floating mb-4">
                            <input type="number" step="0.01" name="others_fee" class="form-control" id="others" placeholder="0" required>
                            <label for="others">অন্যান্য ফি (Others)</label>
                        </div>

                        <button type="submit" name="save_settings" class="btn btn-primary w-100 py-3 fw-bold shadow-sm">
                            <i class="fas fa-save me-2"></i> সেভ সেটিংস
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <div class="card shadow-sm border-0 rounded-3">
                 <div class="card-header bg-dark text-white py-3">
                    <h5 class="mb-0"><i class="fas fa-list-ul me-2"></i> বর্তমান ফি তালিকা</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-center" style="font-size: 0.85rem;">
                        <thead class="table-light">
                            <tr>
                                <th>ক্লাস</th>
                                <th>বেতন</th>
                                <th>১ম মূল্যায়ন</th>
                                <th>২য় মূল্যায়ন</th>
                                <th>অর্ধ-বার্ষিক</th>
                                <th>বার্ষিক</th>
                                <th>অন্যান্য</th> <th>অ্যাকশন</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($settings as $row): ?>
                            <tr>
                                <td class="fw-bold text-primary">Class <?php echo $row['class_name']; ?></td>
                                <td>৳<?php echo number_format($row['monthly_salary'], 2); ?></td>
                                <td>৳<?php echo number_format($row['exam_1st_eval'], 2); ?></td>
                                <td>৳<?php echo number_format($row['exam_2nd_eval'], 2); ?></td>
                                <td>৳<?php echo number_format($row['exam_half_yearly'], 2); ?></td>
                                <td>৳<?php echo number_format($row['exam_yearly'], 2); ?></td>
                                <td>৳<?php echo number_format($row['others_fee'] ?? 0, 2); ?></td> 
                                <td>
                                    <button onclick='editSettings(<?php echo json_encode($row); ?>)' class="btn btn-sm btn-outline-info me-1">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete_id=<?php echo $row['id']; ?>" onclick="return confirm('নিশ্চিত তো?')" class="btn btn-sm btn-outline-danger">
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

<script>
function editSettings(data) {
    document.getElementById('floatingClass').value = data.class_name;
    document.getElementById('salary').value = data.monthly_salary;
    document.getElementById('e1').value = data.exam_1st_eval;
    document.getElementById('e2').value = data.exam_2nd_eval;
    document.getElementById('e_half').value = data.exam_half_yearly;
    document.getElementById('e_yearly').value = data.exam_yearly;
    document.getElementById('others').value = data.others_fee; // জাভাস্ক্রিপ্ট আপডেট
    
    window.scrollTo({ top: 0, behavior: 'smooth' });
    
    const formCard = document.querySelector('.card-header.bg-primary');
    formCard.classList.replace('bg-primary', 'bg-info');
    setTimeout(() => formCard.classList.replace('bg-info', 'bg-primary'), 1000);
}
</script>

<?php require '../footer_admin.php'; ?>