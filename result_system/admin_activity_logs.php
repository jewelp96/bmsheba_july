<?php
// ফাইল: Result_system/admin_activity_logs.php
session_start();

// ১. সিকিউরিটি চেক
if(!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') != 'admin') {
    header("Location: login.php");
    exit;
}

include 'header.php'; 
include 'db_config.php';

// ২. লগ ক্লিয়ার লজিক
if(isset($_POST['clear_all'])) {
    $pdo_result->query("TRUNCATE TABLE activity_logs"); 
    echo "<script>alert('সকল লগ মুছে ফেলা হয়েছে!'); window.location.href='admin_activity_logs.php';</script>";
}

// ==========================================
// 🔍 সার্চ এবং পেজিনেশন লজিক
// ==========================================

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20; 
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_query = "";
$params = [];

// ফ্লেক্সিবল সার্চ (কলামের নাম যাই হোক কাজ করবে)
if($search != "") {
    // এখানে আমরা কমন কলামগুলো চেক করছি
    $search_query = "WHERE username LIKE ? OR details LIKE ?";
    $params = ["%$search%", "%$search%"];
}

// মোট ডাটা গণনা
$count_sql = "SELECT COUNT(*) FROM activity_logs $search_query";
$stmt_count = $pdo_result->prepare($count_sql);
$stmt_count->execute($params);
$total_records = $stmt_count->fetchColumn();
$total_pages = ceil($total_records / $limit);

// ডাটা লোড করা
$sql = "SELECT * FROM activity_logs $search_query ORDER BY id DESC LIMIT $limit OFFSET $offset";
$stmt = $pdo_result->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();
// ==========================================
?>

<div class="container mt-5">
    
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="text-primary border-bottom pb-2"><i class="fas fa-history"></i> সিস্টেম অ্যাক্টিভিটি লগ</h3>
        <form method="POST" onsubmit="return confirm('সতর্কতা: আপনি কি নিশ্চিত যে সব লগ মুছে ফেলতে চান?');">
            <button type="submit" name="clear_all" class="btn btn-danger btn-sm shadow">
                <i class="fas fa-trash"></i> সব লগ মুছুন
            </button>
        </form>
    </div>

    <div class="card shadow-sm mb-4 border-0 bg-light">
        <div class="card-body p-3">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-10">
                    <div class="input-group">
                        <span class="input-group-text bg-white text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" class="form-control border-start-0" placeholder="ইউজারনেম বা বিবরণ দিয়ে খুঁজুন..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">খুঁজুন</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover mb-0 align-middle">
                    <thead class="bg-dark text-white text-center">
                        <tr>
                            <th width="15%">সময়</th>
                            <th width="15%">ইউজার (Role)</th>
                            <th width="10%">অ্যাকশন</th>
                            <th width="50%">বিবরণ (Details)</th>
                            <th width="10%">IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($logs as $row): 
                            // 🔴 ERROR FIX: কলামের নাম চেক করা হচ্ছে (যাতে এরর না আসে)
                            $role = $row['role'] ?? $row['user_type'] ?? 'User';
                            $action = $row['action'] ?? $row['action_type'] ?? 'Unknown';
                        ?>
                        <tr>
                            <td class="small text-muted text-center" style="white-space:nowrap;">
                                <?php echo date('d-M-y h:i A', strtotime($row['log_time'])); ?>
                            </td>
                            <td class="text-center">
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($row['username']); ?></div>
                                <span class="badge bg-secondary rounded-pill" style="font-size: 10px;"><?php echo ucfirst($role); ?></span>
                            </td>
                            <td class="text-center">
                                <?php 
                                    $badge_color = 'bg-info';
                                    if($action == 'Login') $badge_color = 'bg-success';
                                    elseif($action == 'Logout') $badge_color = 'bg-danger';
                                    elseif($action == 'Update Marks') $badge_color = 'bg-primary';
                                    
                                    echo "<span class='badge $badge_color'>$action</span>";
                                ?>
                            </td>
                            <td class="text-start ps-3">
                                <?php 
                                    $details = htmlspecialchars($row['details']);
                                    $max_len = 60; 
                                    
                                    if(strlen($details) > $max_len) {
                                        $short_text = substr($details, 0, $max_len);
                                        echo "<span class='short-text'>$short_text...</span>";
                                        echo "<span class='full-text' style='display:none;'>$details</span>";
                                        echo " <a href='javascript:void(0);' class='toggle-text text-decoration-none fw-bold small text-primary'>[বিস্তারিত]</a>";
                                    } else {
                                        echo $details;
                                    }
                                ?>
                            </td>
                            <td class="small text-muted text-center"><?php echo $row['ip_address']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if(empty($logs)): ?>
                            <tr><td colspan="5" class="text-center p-4 text-muted">কোনো লগ পাওয়া যায়নি।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <?php if($total_pages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center py-3">
            <small class="text-muted">Showing page <?php echo $page; ?> of <?php echo $total_pages; ?></small>
            <nav>
                <ul class="pagination pagination-sm m-0">
                    <li class="page-item <?php if($page <= 1) echo 'disabled'; ?>">
                        <a class="page-link" href="?page=<?php echo $page-1; ?>&search=<?php echo $search; ?>">Previous</a>
                    </li>
                    <?php for($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php if($page == $i) echo 'active'; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo $search; ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php if($page >= $total_pages) echo 'disabled'; ?>">
                        <a class="page-link" href="?page=<?php echo $page+1; ?>&search=<?php echo $search; ?>">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    var toggles = document.querySelectorAll(".toggle-text");
    toggles.forEach(function(btn) {
        btn.addEventListener("click", function() {
            var cell = this.parentElement;
            var shortTxt = cell.querySelector(".short-text");
            var fullTxt = cell.querySelector(".full-text");
            
            if (fullTxt.style.display === "none") {
                fullTxt.style.display = "inline";
                shortTxt.style.display = "none";
                this.innerHTML = " [লুকান]";
                this.classList.remove("text-primary");
                this.classList.add("text-danger");
            } else {
                fullTxt.style.display = "none";
                shortTxt.style.display = "inline";
                this.innerHTML = " [বিস্তারিত]";
                this.classList.remove("text-danger");
                this.classList.add("text-primary");
            }
        });
    });
});
</script>

<?php include 'footer.php'; ?>