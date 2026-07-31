<?php
// ১. এরর রিপোর্টিং অন করা (যাতে কোনো এরর লুকানো না থাকে)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h1>Sync Process Starting...</h1>";

// ২. ডাটাবেস কানেকশন ফাংশন (লগ সহ)
function connectDB($dbname) {
    $host = "127.0.0.1";
    $user = "root";
    $pass = ""; // পাসওয়ার্ড থাকলে এখানে দিন
    
    // প্রথমে পোর্ট 3307 চেক
    try {
        echo "Attempting connection to <b>$dbname</b> on Port 3307... ";
        $pdo = new PDO("mysql:host=$host;port=3307;dbname=$dbname", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        echo "<span style='color:green'>Success!</span><br>";
        return $pdo;
    } catch (PDOException $e) {
        echo "<span style='color:orange'>Failed (3307). trying 3306...</span> ";
        // পোর্ট 3306 চেক
        try {
            $pdo = new PDO("mysql:host=$host;port=3306;dbname=$dbname", $user, $pass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            echo "<span style='color:green'>Success!</span><br>";
            return $pdo;
        } catch (PDOException $e2) {
            die("<h3 style='color:red'>Critical Error: Could not connect to $dbname. Error: " . $e2->getMessage() . "</h3>");
        }
    }
}

// কানেকশন তৈরি
$pdo_admission = connectDB("admission_bm");
$pdo_attendance = connectDB("attendance");

echo "<hr>";

try {
    // ৩. এডমিশন থেকে ডাটা আনা
    $stmt = $pdo_admission->query("SELECT * FROM students ORDER BY id DESC LIMIT 5"); // আপাতত শেষের ৫ জন চেক করবো
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Found <b>" . count($students) . "</b> students in Admission Database.<br><br>";

    foreach ($students as $std) {
        $name = $std['student_name_en'];
        $mobile = $std['guardian_mobile'];
        $temp_roll = $std['id'];
        
        echo "Checking Student: <b>$name</b> (Mobile: $mobile)... ";

        // ৪. মোবাইল নম্বর দিয়ে চেক করা আছে কি না
        // বি:দ্র: আপনার attendance টেবিলের কলামের নাম 'parent_phone' কিনা নিশ্চিত হোন
        $check = $pdo_attendance->prepare("SELECT id FROM students WHERE parent_phone = ?");
        $check->execute([$mobile]);
        
        if ($check->rowCount() > 0) {
            echo "<span style='color:blue'>Already Exists (Skipped)</span><br>";
        } else {
            // ৫. ইনসার্ট করার চেষ্টা
            try {
                // ভ্যালুগুলো হার্ডকোড করে দিয়ে দেখি কাজ করে কি না
                $sql = "INSERT INTO students (name, roll_number, class, section, parent_phone) 
                        VALUES (:name, :roll, :class, :section, :phone)";
                
                $insert = $pdo_attendance->prepare($sql);
                $result = $insert->execute([
                    ':name' => $name,
                    ':roll' => $temp_roll,
                    ':class' => '9',      // আপনার ডাটাবেসে যদি class কলামটি INT হয়, তবে এখানে সমস্যা হতে পারে
                    ':section' => 'SC-A1',
                    ':phone' => $mobile
                ]);

                if ($result) {
                    echo "<span style='color:green'>Inserted Successfully!</span><br>";
                }
            } catch (PDOException $e_insert) {
                // ইনসার্ট ফেইল করলে লাল কালিতে বিস্তারিত এরর দেখাবে
                echo "<br><span style='color:red; background: #ffe6e6; padding: 5px;'>INSERT FAILED! SQL Error: " . $e_insert->getMessage() . "</span><br>";
            }
        }
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>