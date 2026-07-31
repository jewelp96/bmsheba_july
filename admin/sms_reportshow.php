<?php
session_start();
require '../config.php';

// ১. সার্চ টার্ম সংগ্রহ
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// ২. পেজিনেশন সেটআপ
$limit = 20; 
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

try {
    // ৩. সার্চ অনুযায়ী কুয়েরি তৈরি
    if (!empty($search)) {
        $search_param = "%$search%";
        $count_sql = "SELECT COUNT(*) FROM sms_logs WHERE student_name LIKE :s OR student_id LIKE :s OR phone LIKE :s";
        $data_sql = "SELECT * FROM sms_logs WHERE student_name LIKE :s OR student_id LIKE :s OR phone LIKE :s ORDER BY id DESC LIMIT $limit OFFSET $offset";
        
        $total_stmt = $pdo->prepare($count_sql);
        $total_stmt->execute(['s' => $search_param]);
        
        $stmt = $pdo->prepare($data_sql);
        $stmt->execute(['s' => $search_param]);
    } else {
        $total_stmt = $pdo->query("SELECT COUNT(*) FROM sms_logs");
        // সরাসরি লিমিট এবং অফসেট কুয়েরিতে বসানো হয়েছে যেন ডেটা টাইপ এরর না আসে
        $stmt = $pdo->prepare("SELECT * FROM sms_logs ORDER BY id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute();
    }

    $total_rows = $total_stmt->fetchColumn();
    $total_pages = ceil($total_rows / $limit);
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

require 'header_admin.php';
?>

<div class="container mt-4">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">📩 SMS লগ রিপোর্ট</h5>
            <span class="badge bg-light text-dark">Total Records: <?php echo $total_rows; ?></span>
        </div>
        
        <div class="card-body bg-white">
            <form method="GET" action="" class="row g-2 mb-4">
                <div class="col-md-10">
                    <input type="text" name="search" class="form-control" placeholder="শিক্ষার্থীর নাম, আইডি বা ফোন নম্বর দিয়ে খুঁজুন..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Search</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>ID & Name</th>
                            <th>Phone</th>
                            <th>Message</th>
                            <th>Status</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($reports)): ?>
                            <?php foreach ($reports as $row): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['student_id']); ?></strong><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($row['student_name']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                <td style="max-width: 300px;"><small><?php echo htmlspecialchars($row['message']); ?></small></td>
                                <td>
                                    <?php 
                                    // আপনার স্ক্রিনশট অনুযায়ী স্ট্যাটাস success
                                    $statusClass = ($row['status'] == 'success') ? 'bg-success' : 'bg-danger'; 
                                    ?>
                                    <span class="badge <?php echo $statusClass; ?>">
                                        <?php echo ucfirst(htmlspecialchars($row['status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <small class="text-muted d-block">
                                        <?php echo date('d M, Y', strtotime($row['sent_at'])); ?>
                                    </small>
                                    <small class="fw-bold">
                                        <?php echo date('h:i A', strtotime($row['sent_at'])); ?>
                                    </small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">কোনো ডাটা পাওয়া যায়নি।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                    </li>
                    <?php 
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    for ($i = $start; $i <= $end; $i++): 
                    ?>
                        <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>">Next</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'footer_admin.php'; ?>