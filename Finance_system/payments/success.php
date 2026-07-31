<?php
session_start();
// ১. ডাটাবেজ কানেকশন
$host = 'localhost'; $dbname = 'school_finance'; $user = 'root'; $pass = ''; $port = '3307';
try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    die("Database connection failed: " . $e->getMessage()); 
}

// ২. গেটওয়ে থেকে তথ্য গ্রহণ
$sid    = $_GET['sid'] ?? ''; 
$head   = $_GET['head'] ?? ''; 
$amount = $_GET['amount'] ?? 0;
$status_gw = $_GET['Status'] ?? $_GET['status'] ?? ''; 
$txn    = $_GET['EPSTransactionId'] ?? $_GET['txn'] ?? 'N/A';

if (stripos($status_gw, 'Success') !== false || stripos($status_gw, 'Completed') !== false) {
    try {
        $pdo->beginTransaction(); 

        // ৩. ফি আপডেট (বেতন/পরীক্ষা ফি ০ করা)
        $heads_array = explode(',', $head); 
        foreach ($heads_array as $single_head) {
            $single_head = trim($single_head);
            if (!empty($single_head)) {
                $sql_up = "UPDATE fees_management SET `$single_head` = 0 WHERE student_id = ?";
                $pdo->prepare($sql_up)->execute([$sid]);
            }
        }

        // ৪. পেমেন্ট রেকর্ড ইনসার্ট
        $ins = $pdo->prepare("INSERT INTO payment_records (student_id, fee_head, amount, transaction_id, status, payment_date) VALUES (?, ?, ?, ?, 'Paid', NOW())");
        $ins->execute([$sid, $head, $amount, $txn]);

        // ৫. জরিমানা আপডেট
        if (strpos($head, 'attendance_fine') !== false) {
            $sql_fine_up = "UPDATE attendance.attendance 
                            SET fine_status = 'paid' 
                            WHERE student_id = ? AND status = 'absent'";
            $pdo->prepare($sql_fine_up)->execute([$sid]);
        }

        $pdo->commit(); 

        // ৬. এসএমএস লজিক (সঠিক টেবিল থেকে তথ্য আনা)
        $st_sql = "SELECT name, parent_phone FROM attendance.students WHERE id = ? LIMIT 1";
        $st_stmt = $pdo->prepare($st_sql);
        $st_stmt->execute([$sid]);
        $student_info = $st_stmt->fetch(PDO::FETCH_ASSOC);

        if ($student_info && !empty($student_info['parent_phone'])) {
            // আপনার SMS API কোড এখানে চলবে...
            $api_key = "jTwFY0duEJSLBIXQpnbi"; 
            $senderid = "8809617623972"; 
            $number = $student_info['parent_phone'];
            if (strlen($number) == 11) $number = "88" . $number;
            
            $msg = "Success! ID: $sid, Name: " . $student_info['name'] . ". Paid: TK $amount for $head. Txn: $txn.";
            file_get_contents("http://bulksmsbd.net/api/smsapi?api_key=$api_key&type=text&number=$number&senderid=$senderid&message=" . urlencode($msg));
        }

        echo "<div style='text-align:center; margin-top:100px; font-family:sans-serif;'>";
        echo "<h2 style='color:green;'>পেমেন্ট সফল হয়েছে! কিছু খনের মধ্যে আপনাকে ড্যাশ বোর্ডে ফিরে যাবেন । </h2>";
        echo "<p>ট্রানজেকশন আইডি: ".htmlspecialchars($txn)."</p>";
        echo "<script>setTimeout(function(){ window.location.href = '../student_panel/student_profile.php?student_id=$sid'; }, 3000);</script>";
        echo "</div>";

    } catch (Exception $e) { 
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo "Error: " . $e->getMessage(); 
    }
} else {
    echo "<h2 style='color:red; text-align:center;'>পেমেন্ট ব্যর্থ!</h2>";
}
?>