<?php
session_start();
// ১. পাথ কনফিগারেশন (এক ধাপ পেছনে গিয়ে config.php নেওয়া)
require '../config.php';

// ২. অ্যাডমিন এক্সেস চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'CSV এর মাধ্যমে শিক্ষার্থী যোগ করুন';

// ফর্ম সাবমিট হলে কাজ করবে
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
        $filename = $_FILES['csv_file']['tmp_name'];

        if (($handle = fopen($filename, "r")) !== FALSE) {
            $row_count = 0;
            $success_count = 0;
            
            // ডাটাবেস ট্রানজ্যাকশন শুরু (নিরাপত্তার জন্য)
            $pdo->beginTransaction();
            try {
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    // প্রথম সারি (Header) স্কিপ করা
                    if ($row_count == 0) { $row_count++; continue; }

                    $name = $data[0] ?? '';
                    $class = $data[1] ?? '';
                    $section = $data[2] ?? '';
                    $roll_number = $data[3] ?? '';
                    $parent_phone = $data[4] ?? '';

                    if ($name && $class && $section && $roll_number && $parent_phone) {
                        $stmt = $pdo->prepare("INSERT INTO students (name, class, section, roll_number, parent_phone) 
                                               VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$name, $class, $section, $roll_number, $parent_phone]);
                        $success_count++;
                    }
                    $row_count++;
                }
                $pdo->commit();
                $msg = "✅ সফল! মোট {$success_count} জন শিক্ষার্থী ডাটাবেসে যোগ করা হয়েছে।";
            } catch (Exception $e) {
                $pdo->rollBack();
                $msg = "❌ ত্রুটি: ডাটাবেসে আপলোড করতে সমস্যা হয়েছে। " . $e->getMessage();
            }
            fclose($handle);
        } else {
            $msg = "❌ ফাইল খোলা যায়নি।";
        }
    } else {
        $msg = "❌ সঠিক একটি CSV ফাইল সিলেক্ট করুন।";
    }
}

// ৩. অ্যাডমিন হেডার ইনক্লুড করা
require 'header_admin.php'; 
?>

<div class="container mt-4 main-content">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="mb-0"><i class="fas fa-file-csv"></i> 📂 Upload Student CSV</h5>
                </div>
                <div class="card-body p-4">
                    
                    <?php if (!empty($msg)): ?>
                        <div class="alert alert-info alert-dismissible fade show" role="alert">
                            <?= $msg ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <div class="alert alert-warning small">
                        <i class="fas fa-info-circle"></i> নিশ্চিত করুন যে আপনার CSV ফাইলটি <b>Name, Class, Section, Roll, Phone</b> এই ক্রমানুসারে আছে।
                    </div>

                    <form action="" method="post" enctype="multipart/form-data" class="mt-3">
                        <div class="mb-4">
                            <label for="csv_file" class="form-label fw-bold">সিলেক্ট করুন CSV ফাইল</label>
                            <input type="file" name="csv_file" id="csv_file" class="form-control" accept=".csv" required>
                            <div class="form-text text-muted">শুধুমাত্র .csv ফরম্যাট সাপোর্ট করে।</div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center">
                            <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                                <i class="fas fa-cloud-upload-alt"></i> Upload Now
                            </button>
                            <a href="demo_students.csv" download class="btn btn-link text-decoration-none">
                                <i class="fas fa-download"></i> Sample CSV ডাউনলোড করুন
                            </a>
                        </div>
                    </form>
                </div>
                <div class="card-footer bg-light text-center py-3">
                    <a href="admin_dashboard.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left"></i> ড্যাশবোর্ডে ফিরে যান
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
// ৪. অ্যাডমিন ফুটার ইনক্লুড করা
require 'footer_admin.php'; 
?>