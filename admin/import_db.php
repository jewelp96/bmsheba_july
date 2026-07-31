<?php
if (session_status() === PHP_SESSION_NONE) session_start();
// ১. পাথ আপডেট: config.php মেইন ডিরেক্টরিতে আছে
require '../config.php';

// অ্যাডমিন চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php"); exit;
}

$message = "";

// ২. ডাটাবেস রিস্টোর লজিক
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import'])) {
    if (isset($_FILES['db_file']) && $_FILES['db_file']['error'] === UPLOAD_ERR_OK) {
        $file_path = $_FILES['db_file']['tmp_name'];

        try {
            // SQL ফাইল থেকে কন্টেন্ট পড়া
            $sql = file_get_contents($file_path);
            
            // ডাটাবেসে কুয়েরি চালানো
            $pdo->exec($sql);
            
            $message = '<div class="alert alert-success shadow-sm border-0"><i class="fas fa-check-circle me-2"></i> ডাটাবেস সফলভাবে রিস্টোর হয়েছে!</div>';
        } catch (PDOException $e) {
            $message = '<div class="alert alert-danger shadow-sm border-0"><i class="fas fa-exclamation-triangle me-2"></i> রিস্টোর এরর: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-warning shadow-sm border-0">❌ দয়া করে একটি সঠিক .sql ফাইল আপলোড করুন।</div>';
    }
}

require 'header_admin.php'; //
?>

<div class="container-fluid py-5 bg-light min-vh-100">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="card-header bg-dark text-white py-3 text-center border-0">
                    <h5 class="mb-0 fw-bold"><i class="fas fa-upload me-2"></i> ডাটাবেস রিস্টোর / ইমপোর্ট</h5>
                </div>
                <div class="card-body p-4 p-md-5 bg-white text-center">
                    <div class="mb-4">
                        <i class="fas fa-database fa-4x text-primary opacity-25"></i>
                    </div>
                    
                    <p class="text-muted small mb-4">আপনার ব্যাকআপ ফাইলটি (.sql ফরম্যাট) সিলেক্ট করে ইমপোর্ট বাটনে ক্লিক করুন। এটি আপনার বর্তমান ডাটাবেস আপডেট করবে।</p>

                    <?= $message ?>

                    <form action="" method="POST" enctype="multipart/form-data" class="text-start">
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-muted">SQL ফাইলটি বেছে নিন</label>
                            <div class="input-group custom-file-button">
                                <label class="input-group-text bg-light border-primary text-primary" for="db_file">
                                    <i class="fas fa-folder-open"></i>
                                </label>
                                <input type="file" name="db_file" class="form-control border-primary" id="db_file" accept=".sql" required>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" name="import" class="btn btn-primary fw-bold py-2 shadow-sm" onclick="return confirm('আপনি কি নিশ্চিত? এটি আপনার বর্তমান ডাটাবেসের ডাটা পরিবর্তন করতে পারে!')">
                                <i class="fas fa-cloud-upload-alt me-1"></i> ইমপোর্ট শুরু করুন
                            </button>
                            <a href="admin_dashboard.php" class="btn btn-link text-decoration-none text-muted small mt-2">
                                <i class="fas fa-arrow-left me-1"></i> ড্যাশবোর্ডে ফিরে যান
                            </a>
                        </div>
                    </form>
                </div>
                <div class="card-footer bg-light py-3 border-0">
                    <div class="d-flex align-items-center justify-content-center text-danger small">
                        <i class="fas fa-info-circle me-2"></i> <strong>সতর্কতা:</strong> ভুল ফাইল আপলোড করবেন না।
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .custom-file-button input[type=file]::-webkit-file-upload-button {
        display: none;
    }
    .card { transition: transform 0.3s ease; }
    .card:hover { transform: translateY(-5px); }
    .btn-primary { background: #4e73df; border: none; }
    .btn-primary:hover { background: #224abe; }
</style>

<?php require 'footer_admin.php'; // ?>