<?php
// ফাইল: Result_system/db_config.php

$host_name = $_SERVER['HTTP_HOST'];

// ডিফল্ট ভেরিয়েবল
$db_host = '';
$db_user = '';
$db_pass = '';
$db_port = ''; // পোর্ট ভেরিয়েবল
$prefix  = '';

// --- ১. সার্ভার ডিটেকশন (লোকালহোস্ট নাকি লাইভ) ---
if ($host_name == 'localhost' || $host_name == '127.0.0.1') {
    // === LOCALHOST (আপনার পিসি - XAMPP Port 3307) ===
    $db_host = '127.0.0.1';
    $db_port = ';port=3307'; // ⚠️ আপনার XAMPP পোর্ট
    $db_user = 'root';
    $db_pass = '';
    $prefix  = ''; 
} else {
    // === LIVE SERVER (cPanel) ===
    // ⚠️ লাইভ সার্ভারে আইপি (127.0.0.1) ব্যবহার করবেন না, 'localhost' ব্যবহার করুন
    $db_host = 'localhost'; 
    $db_port = ''; // লাইভ সার্ভারে পোর্টের দরকার নেই
    $db_user = 'mytkxyz1_attendance'; 
    $db_pass = 'mytkxyz1_attendance'; 
    $prefix  = 'mytkxyz1_'; 
}

// --- ২. ডাটাবেসের নাম তৈরি ---
$db_result_name = $prefix . 'school_result_db';
$db_att_name    = $prefix . 'attendance';

try {
    // --- ৩. রেজাল্ট ডাটাবেস কানেকশন ---
    $dsn_result = "mysql:host=$db_host{$db_port};dbname=$db_result_name;charset=utf8mb4";
    $pdo_result = new PDO($dsn_result, $db_user, $db_pass);
    
    $pdo_result->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo_result->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // --- ৪. অ্যাটেনডেন্স ডাটাবেস কানেকশন ---
    $dsn_att = "mysql:host=$db_host{$db_port};dbname=$db_att_name;charset=utf8mb4";
    $pdo_att = new PDO($dsn_att, $db_user, $db_pass);
    
    $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo_att->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // মেইন কানেকশন ভেরিয়েবল
    $pdo = $pdo_result; 

} catch(PDOException $e) {
    // কানেকশন ফেইল হলে সুন্দর এরর দেখাবে
    die("<div style='color:red; text-align:center; padding:20px; border:1px solid red; margin:20px;'>
            <h3>Database Connection Failed!</h3>
            <p>Error: " . $e->getMessage() . "</p>
         </div>");
}

// গ্রেড ক্যালকুলেশন ফাংশন (যা ছিল তাই থাকবে)
function getGradeFromDB($obtained_mark, $full_mark, $pdo) {
    if($full_mark == 0) return ['grade' => 'N/A', 'point' => 0.00];
    if($obtained_mark < 0) return ['grade' => 'F', 'point' => 0.00];
    $percentage = ($obtained_mark / $full_mark) * 100;
    $percentage = round($percentage); 
    try {
        $stmt = $pdo->prepare("SELECT * FROM grading_system WHERE :pct BETWEEN min_mark AND max_mark LIMIT 1");
        $stmt->execute([':pct' => $percentage]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if($res) return ['grade' => $res['letter_grade'], 'point' => $res['grade_point']];
        else return ['grade' => 'F', 'point' => 0.00];
    } catch(Exception $e) { return ['grade' => 'F', 'point' => 0.00]; }
}
?>