<?php
session_start();
require 'config_fees.php';

// ১. সার্চ এবং ফিল্টার লজিক সংগ্রহ
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$class_filter = isset($_GET['class_filter']) ? $_GET['class_filter'] : '';

try {
    // ২. SQL Query (JOIN ব্যবহার করে attendance ডাটাবেস থেকে section আনা হয়েছে)
    $sql = "SELECT f.*, s.section 
            FROM school_finance.fees_management AS f
            LEFT JOIN attendance.students AS s ON f.student_id = s.id
            WHERE 1=1";
    $params = [];

    // সার্চ প্যারামিটার যোগ করা
    if (!empty($search)) {
        $sql .= " AND (f.student_name LIKE :search OR f.student_id LIKE :search_id)";
        $params[':search'] = "%$search%";
        $params[':search_id'] = "%$search%";
    }

    // ক্লাস ফিল্টার যোগ করা
    if (!empty($class_filter)) {
        $sql .= " AND f.class = :class";
        $params[':class'] = $class_filter;
    }

    $sql .= " ORDER BY f.class ASC, f.student_id ASC";
    
    // ৩. কুয়েরি প্রিপেয়ার এবং এক্সিকিউট
    $stmt = $pdo_finance->prepare($sql);
    $stmt->execute($params);
    $reports = $stmt->fetchAll();

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

require 'header_admin.php';
?>

<div class="container-fluid py-4">
    <div class="d-md-flex justify-content-between align-items-center mb-4 text-center text-md-start">
        <h4 class="fw-bold text-dark"><i class="fas fa-file-invoice-dollar me-2 text-primary"></i> ফি মাস্টার রিপোর্ট</h4>
        <span class="badge bg-primary px-3 py-2"><?php echo count($reports); ?> জন শিক্ষার্থী</span>
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3">
            <form method="GET" class="row g-2">
                <div class="col-md-6">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0 ps-0 shadow-none" placeholder="নাম বা আইডি দিয়ে খুঁজুন..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="col-md-4">
                    <select name="class_filter" class="form-select shadow-none">
                        <option value="">সকল ক্লাস</option>
                        <?php 
                        $classes = ['6', '7', '8', '9', '10', 'SSC', 'JSC']; // আপনার ডাটাবেস ফরম্যাট অনুযায়ী
                        foreach($classes as $c) {
                            $selected = ($class_filter == $c) ? 'selected' : '';
                            echo "<option value='$c' $selected>Class $c</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">ফিল্টার করুন</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-container shadow-sm border rounded-3 bg-white">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark text-nowrap">
                    <tr>
                        <th class="ps-3">ID & Name</th>
                        <th>Class</th>
                        <th>Sec</th> <th>Jan</th><th>Feb</th><th>Mar</th><th>Apr</th><th>May</th><th>Jun</th>
                        <th>Jul</th><th>Aug</th><th>Sep</th><th>Oct</th><th>Nov</th><th>Dec</th>
                        <th class="bg-danger">Fine</th>
                        <th class="bg-success text-end pe-4">Total Due</th>
                    </tr>
                </thead>
                <tbody class="text-nowrap">
                    <?php if ($reports): foreach ($reports as $row): 
                        $months = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
                        $total_due = 0;
                        // ডাটাবেস কলাম অনুযায়ী সংশোধন: $row[$m] ব্যবহার করা হয়েছে
                        foreach($months as $m) { $total_due += (float)$row[$m]; }
                        $total_due += (float)$row['attendance_fine'] + (float)$row['others_fee'];
                    ?>
                    <tr>
                        <td class="ps-3">
                            <div class="fw-bold text-dark"><?php echo $row['student_id']; ?></div>
                            <small class="text-muted"><?php echo htmlspecialchars($row['student_name']); ?></small>
                        </td>
                        <td><span class="badge bg-light text-dark border"><?php echo $row['class']; ?></span></td>
                        <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($row['section'] ?? 'N/A'); ?></span></td>
                        
                        <?php foreach($months as $m): 
                            $amt = (float)$row[$m]; // সংশোধিত কলাম নাম
                        ?>
                            <td class="<?php echo ($amt > 0) ? 'text-danger fw-bold' : 'text-success'; ?>">
                                <?php echo ($amt > 0) ? '৳'.(int)$amt : '<i class="fas fa-check-circle"></i>'; ?>
                            </td>
                        <?php endforeach; ?>
                        
                        <td class="text-danger fw-bold">৳<?php echo (int)$row['attendance_fine']; ?></td>
                        <td class="text-end pe-4 fw-bold text-primary">৳<?php echo number_format($total_due, 2); ?></td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr>
                        <td colspan="17" class="text-center py-5 text-muted">কোনো ডাটা পাওয়া যায়নি।</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>