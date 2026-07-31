<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// লগিন চেক
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: login.php");
    exit;
}

// ডাটা লোড
$total      = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$approved   = $pdo->query("SELECT COUNT(*) FROM students WHERE status='Approved'")->fetchColumn();
$rejected   = $pdo->query("SELECT COUNT(*) FROM students WHERE status='Rejected'")->fetchColumn();
$pending    = $pdo->query("SELECT COUNT(*) FROM students WHERE status='Pending'")->fetchColumn();
$latest_applicants = $pdo->query("SELECT application_no, student_name_en, guardian_mobile, status FROM students ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

// ইউজার ইনফো
$userName = $_SESSION['user']['name'] ?? 'Admin';
$userRole = $_SESSION['user']['role'] ?? 'Admin';

// হেডার ইনক্লুড
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    /* ড্যাশবোর্ড লেআউট */
    .dashboard-container { display: flex; min-height: calc(100vh - 66px); }

    /* সাইডবার ডিজাইন (ডেস্কটপ) */
    .sidebar {
        width: 250px;
        background: #2c3e50;
        color: white;
        transition: 0.3s;
        flex-shrink: 0;
    }
    .sidebar a {
        display: block;
        padding: 12px 20px;
        color: #adb5bd;
        text-decoration: none;
        border-left: 3px solid transparent;
    }
    .sidebar a:hover, .sidebar a.active {
        background: rgba(255,255,255,0.1);
        color: white;
        border-left-color: #3498db;
    }
    .sidebar .dropdown-toggle::after { float: right; margin-top: 8px; }
    .collapse-menu { background: rgba(0,0,0,0.2); }
    .collapse-menu a { padding-left: 40px; font-size: 0.9em; }

    /* মেইন কন্টেন্ট */
    .main-content {
        flex-grow: 1;
        padding: 20px;
        background: #eef2f7;
        width: 100%;
    }

    /* মোবাইল রেসপন্সিভ */
    @media (max-width: 991px) {
        .dashboard-container { flex-direction: column; }
        .sidebar {
            width: 100%;
            height: auto;
            display: none; /* ডিফল্টভাবে লুকানো থাকবে */
        }
        .sidebar.show { display: block; }
        
        .mobile-menu-btn {
            display: block;
            width: 100%;
            background: #2c3e50;
            color: white;
            border: none;
            padding: 10px;
            text-align: left;
            font-weight: bold;
        }
    }
    
    @media (min-width: 992px) {
        .mobile-menu-btn { display: none; } /* ডেস্কটপে বাটন লুকানো */
    }

    /* কার্ড ডিজাইন */
    .stats-card {
        border-radius: 10px;
        padding: 20px;
        color: white;
        position: relative;
        overflow: hidden;
        border: none;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .card-icon { position: absolute; right: 15px; top: 20px; font-size: 2.5rem; opacity: 0.2; }
    .bg-blue { background: linear-gradient(45deg, #4e73df, #224abe); }
    .bg-green { background: linear-gradient(45deg, #1cc88a, #13855c); }
    .bg-red { background: linear-gradient(45deg, #e74a3b, #be2617); }
    .bg-yellow { background: linear-gradient(45deg, #f6c23e, #dda20a); }
</style>

<button class="mobile-menu-btn" onclick="document.getElementById('sidebar').classList.toggle('show')">
    <i class="fas fa-bars me-2"></i> Show Admin Menu
</button>

<div class="dashboard-container">
    
    <div class="sidebar" id="sidebar">
        <div class="p-3 text-center border-bottom border-secondary">
            <h5 class="mb-0">Admin Panel</h5>
        </div>
        
        <a href="dashboard.php" class="active"><i class="fas fa-home me-2"></i> Dashboard</a>
        <a href="applicants_list.php"><i class="fas fa-users me-2"></i> Applicants</a>
        
        <a class="dropdown-toggle" data-bs-toggle="collapse" href="#reportsMenu">
            <i class="fas fa-chart-bar me-2"></i> Reports
        </a>
        <div class="collapse collapse-menu" id="reportsMenu">
            <a href="approved_list.php">Approved List</a>
            <a href="rejected_list.php">Rejected List</a>
            <a href="payment_reports.php">Payment Info</a>
        </div>

        <a class="dropdown-toggle" data-bs-toggle="collapse" href="#teachersMenu">
            <i class="fas fa-chalkboard-teacher me-2"></i> Teachers
        </a>
        <div class="collapse collapse-menu" id="teachersMenu">
            <a href="add_teacher.php">Add Teacher</a>
            <a href="teachers_list.php">Teacher List</a>
        </div>

        <a class="dropdown-toggle" data-bs-toggle="collapse" href="#usersMenu">
            <i class="fas fa-user-cog me-2"></i> Users
        </a>
        <div class="collapse collapse-menu" id="usersMenu">
            <a href="add_user.php">Add User</a>
            <a href="users_list.php">User List</a>
        </div>
        
        <a class="dropdown-toggle" data-bs-toggle="collapse" href="#settingsMenu">
            <i class="fas fa-cogs me-2"></i> Settings
        </a>
        <div class="collapse collapse-menu" id="settingsMenu">
            <a href="notices.php">Notices</a>
        </div>

        <a class="dropdown-toggle" data-bs-toggle="collapse" href="#resultMenu">
            <i class="fas fa-trophy me-2"></i> Result & SMS
        </a>
        <div class="collapse collapse-menu" id="resultMenu">
            <a href="lottery.php">Lottery System</a>
            <a href="get_sms_history.php">SMS History</a>
        </div>

        <a href="logout.php" class="text-danger mt-3 border-top border-secondary"><i class="fas fa-sign-out-alt me-2"></i> Logout</a>
    </div>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3 class="fw-bold text-dark m-0">Dashboard</h3>
            <span class="badge bg-secondary p-2">Role: <?= htmlspecialchars($userRole) ?></span>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3 col-6">
                <div class="stats-card bg-blue">
                    <i class="fas fa-users card-icon"></i>
                    <h6>Applicants</h6>
                    <h3><?= $total ?></h3>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stats-card bg-green">
                    <i class="fas fa-check-circle card-icon"></i>
                    <h6>Approved</h6>
                    <h3><?= $approved ?></h3>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stats-card bg-red">
                    <i class="fas fa-times-circle card-icon"></i>
                    <h6>Rejected</h6>
                    <h3><?= $rejected ?></h3>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stats-card bg-yellow text-white">
                    <i class="fas fa-clock card-icon"></i>
                    <h6>Pending</h6>
                    <h3><?= $pending ?></h3>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="m-0 fw-bold text-primary">Recent Applicants</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>App ID</th>
                            <th>Name</th>
                            <th>Mobile</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($latest_applicants as $app): ?>
                        <tr>
                            <td class="fw-bold text-primary"><?= htmlspecialchars($app['application_no']) ?></td>
                            <td><?= htmlspecialchars($app['student_name_en']) ?></td>
                            <td><?= htmlspecialchars($app['guardian_mobile']) ?></td>
                            <td>
                                <span class="badge rounded-pill 
                                    <?= $app['status']=='Approved' ? 'bg-success' : 
                                       ($app['status']=='Rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                                    <?= $app['status'] ?>
                                </span>
                            </td>
                            <td><a href="applicants_list.php" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <footer class="text-center text-muted mt-5">
            <small>© <?= date("Y") ?> School Admission System</small>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>