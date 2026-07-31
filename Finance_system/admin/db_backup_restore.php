<?php
session_start();

// ১. সিকিউরিটি চেক (সঠিক ভেরিয়েবল দিয়ে আপডেট করা হয়েছে)
// এখন আমরা 'admin_id' চেক করছি, যা আপনার সিস্টেমে আছে
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php'); 
    exit;
}

// ২. ডাটাবেস কানেকশন
require '../payment/db_connection.php'; 

// ৩. ডাটাবেস সিলেক্ট
mysqli_select_db($conn, 'school_finance');

$message = '';

// --- ৪. ব্যাকআপ (DOWNLOAD) লজিক ---
if (isset($_POST['backup'])) {
    
    // বাফার ক্লিন (ফাইলে যাতে কোনো এরর টেক্সট না থাকে)
    while (ob_get_level()) {
        ob_end_clean();
    }

    $tables = array();
    $result = mysqli_query($conn, "SHOW TABLES");
    while ($row = mysqli_fetch_row($result)) {
        $tables[] = $row[0];
    }

    $return = "";
    
    foreach ($tables as $table) {
        $result = mysqli_query($conn, "SELECT * FROM " . $table);
        $num_fields = mysqli_num_fields($result);
        
        $return .= "DROP TABLE IF EXISTS " . $table . ";";
        $row2 = mysqli_fetch_row(mysqli_query($conn, "SHOW CREATE TABLE " . $table));
        $return .= "\n\n" . $row2[1] . ";\n\n";
        
        for ($i = 0; $i < $num_fields; $i++) {
            while ($row = mysqli_fetch_row($result)) {
                $return .= "INSERT INTO " . $table . " VALUES(";
                for ($j = 0; $j < $num_fields; $j++) {
                    $row[$j] = addslashes($row[$j]);
                    $row[$j] = str_replace("\n", "\\n", $row[$j]);
                    if (isset($row[$j])) { $return .= '"' . $row[$j] . '"'; } else { $return .= '""'; }
                    if ($j < ($num_fields - 1)) { $return .= ','; }
                }
                $return .= ");\n";
            }
        }
        $return .= "\n\n\n";
    }

    $dbname = 'school_finance_backup_' . date('d-m-Y_H-i-s') . '.sql';
    
    header('Content-Type: application/octet-stream');
    header("Content-Transfer-Encoding: Binary");
    header("Content-disposition: attachment; filename=\"" . $dbname . "\"");
    echo $return;
    exit;
}

// --- ৫. রিস্টোর (UPLOAD) লজিক ---
if (isset($_POST['restore'])) {
    if (!empty($_FILES['sql_file']['name'])) {
        $filename = $_FILES['sql_file']['tmp_name'];
        $file_ext = pathinfo($_FILES['sql_file']['name'], PATHINFO_EXTENSION);

        if ($file_ext != 'sql') {
             $message = '<div class="alert alert-danger">শুধুমাত্র .sql ফাইল আপলোড করা যাবে।</div>';
        } else {
            $handle = fopen($filename, "r+");
            $contents = fread($handle, filesize($filename));
            fclose($handle);
            
            $sql = explode(';', $contents);
            
            mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 0");
            
            $error_count = 0;
            foreach ($sql as $query) {
                if (trim($query) != "") {
                    $result = mysqli_query($conn, $query);
                    if (!$result) {
                        $error_count++;
                    }
                }
            }
            
            mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");
            
            if ($error_count > 0) {
                 $message = '<div class="alert alert-warning">ডাটাবেস রিস্টোর হয়েছে, তবে কিছু কুয়েরিতে সমস্যা ছিল।</div>';
            } else {
                 $message = '<div class="alert alert-success">ডাটাবেস (school_finance) সফলভাবে রিস্টোর হয়েছে!</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-danger">দয়া করে একটি ফাইল সিলেক্ট করুন।</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Database Backup & Restore</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: sans-serif; }
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .icon-box { font-size: 50px; margin-bottom: 20px; }
        .btn-custom { padding: 10px 20px; font-weight: bold; border-radius: 8px; }
    </style>
</head>
<body>

<div class="container mt-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-database text-primary"></i> ফাইন্যান্স ডাটাবেস ব্যাকআপ</h3>
        <div>
            <a href="indexx.php" class="btn btn-secondary me-2"><i class="fas fa-arrow-left"></i> ড্যাশবোর্ড</a>
            <a href="logout.php" class="btn btn-danger"><i class="fas fa-sign-out-alt"></i> লগআউট</a>
        </div>
    </div>

    <?= $message ?>

    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="card h-100 p-5 text-center">
                <div class="card-body">
                    <div class="icon-box text-success"><i class="fas fa-cloud-download-alt"></i></div>
                    <h4 class="card-title mb-3">ব্যাকআপ নিন (Export)</h4>
                    <p class="text-muted mb-4"><code>school_finance</code> ডাটাবেসের কপি ডাউনলোড করুন।</p>
                    <form method="post">
                        <button type="submit" name="backup" class="btn btn-success btn-custom w-100">
                            <i class="fas fa-download me-2"></i> ডাউনলোড করুন
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-6 mb-4">
            <div class="card h-100 p-5 text-center">
                <div class="card-body">
                    <div class="icon-box text-danger"><i class="fas fa-cloud-upload-alt"></i></div>
                    <h4 class="card-title mb-3">রিস্টোর করুন (Import)</h4>
                    <p class="text-muted mb-4">ব্যাকআপ ফাইল আপলোড করে ডাটা রিকভার করুন।</p>
                    <form method="post" enctype="multipart/form-data">
                        <div class="mb-3">
                            <input type="file" name="sql_file" class="form-control" accept=".sql" required>
                        </div>
                        <button type="submit" name="restore" class="btn btn-danger btn-custom w-100" onclick="return confirm('সতর্কতা: এটি বর্তমান ডাটাবেস মুছে ফেলবে। আপনি কি নিশ্চিত?')">
                            <i class="fas fa-upload me-2"></i> আপলোড করুন
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>