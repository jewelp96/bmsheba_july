<?php
// ১. ডাটাবেস কানেকশন ফাংশন
function getDBConnection($dbname) {
    $host = "127.0.0.1";
    $user = "root";
    $pass = "";
    
    // পোর্ট ৩৩০৭ এবং ৩৩০৬ উভয় পোর্ট চেক করবে
    try {
        $pdo = new PDO("mysql:host=$host;port=3307;dbname=$dbname", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        try {
            $pdo = new PDO("mysql:host=$host;port=3306;dbname=$dbname", $user, $pass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            return $pdo;
        } catch (PDOException $e2) {
            die("<h3 style='color:red'>Database Error: " . $e2->getMessage() . "</h3>");
        }
    }
}

// কানেকশন তৈরি
$pdo_admission = getDBConnection("admission_bm");
$pdo_attendance = getDBConnection("attendance");

$message = "";

// ২. বাটন ক্লিক করলে ইমপোর্ট শুরু হবে
if (isset($_POST['sync_btn'])) {
    try {
        // এডমিশন থেকে সব ছাত্রের ডাটা নিয়ে আসা
        $stmt = $pdo_admission->query("SELECT * FROM students ORDER BY id DESC");
        $admission_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $count = 0;
        $skipped = 0;

        foreach ($admission_students as $std) {
            // ডাটা সংগ্রহ
            $name = $std['student_name_en'];
            $mobile = $std['guardian_mobile'];
            // আমরা এডমিশনের 'id' কেই Attendance এর 'roll_number' হিসেবে ব্যবহার করছি যাতে ইউনিক থাকে
            $temp_roll = $std['id']; 
            
            // ডিফল্ট ক্লাস ও সেকশন
           $class_val = '6'; 
            $section_val = 'Admission'; 

            // ৩. লজিক পরিবর্তন: এখন আমরা চেক করবো 'roll_number' দিয়ে (মোবাইল দিয়ে নয়)
            $check = $pdo_attendance->prepare("SELECT id FROM students WHERE roll_number = ?");
            $check->execute([$temp_roll]);
            
            if ($check->rowCount() == 0) {
                // যদি এই রোলের কেউ না থাকে, তবে ইনসার্ট করো
                $sql = "INSERT INTO students (name, roll_number, class, section, parent_phone) 
                        VALUES (:name, :roll, :class, :section, :phone)";
                
                $insert = $pdo_attendance->prepare($sql);
                $insert->execute([
                    ':name' => $name,
                    ':roll' => $temp_roll,
                    ':class' => $class_val,
                    ':section' => $section_val,
                    ':phone' => $mobile
                ]);
                $count++;
            } else {
                $skipped++;
            }
        }
        
        $message = "<div style='color:green; border:1px solid green; padding:10px; background:#eaffea;'>
                        ✅ সফলভাবে সিঙ্ক সম্পন্ন হয়েছে!<br>
                        <h3>নতুন যুক্ত হয়েছে: $count জন</h3>
                        (আগে থেকেই ছিল: $skipped জন)
                    </div>";

    } catch (Exception $e) {
        $message = "<div style='color:red; border:1px solid red; padding:10px;'>Error: " . $e->getMessage() . "</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sync Students</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; text-align: center; padding: 50px; background: #f4f4f4; }
        .card { background: white; padding: 40px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); display: inline-block; max-width: 500px; }
        button { padding: 15px 30px; font-size: 18px; background: #0d6efd; color: white; border: none; border-radius: 5px; cursor: pointer; transition: 0.3s; }
        button:hover { background: #0b5ed7; }
        h2 { color: #333; margin-bottom: 10px; }
        p { color: #666; margin-bottom: 20px; }
        a { display: inline-block; margin-top: 20px; text-decoration: none; color: #0d6efd; }
    </style>
</head>
<body>

    <div class="card">
        <h2>🔄 Admission Sync Tool</h2>
        <p>এডমিশন ডাটাবেস থেকে নতুন ছাত্রদের Attendance সিস্টেমে নিয়ে আসুন।</p>
        
        <?= $message; ?>

        <form method="post">
            <button type="submit" name="sync_btn">Click to Sync Students</button>
        </form>
        
        <br>
        <a href="index.php">← Back to Dashboard</a>
    </div>

</body>
</html>