<?php
// ১. ফাইল পাথ ঠিক করা (অ্যাটেনডেন্স সিস্টেমের মেইন কনফিগ এক ধাপ বাইরে আছে)
require '../config.php'; // মেইন অ্যাটেনডেন্স সিস্টেমের কানেকশন ($pdo)
require 'config_fees.php'; // ফিন্যান্স সিস্টেমের কানেকশন ($pdo_finance)

try {
    // ২. চলতি মাসের শুরুর এবং শেষের তারিখ বের করা
    $month_start = date('Y-m-01');
    $month_end = date('Y-m-t');

    // ৩. আপনার অ্যাটেনডেন্স টেবিল (attendance) থেকে স্টুডেন্ট আইডি অনুযায়ী জরিমানার যোগফল তুলে আনা
    // এটি আপনার ওই SMS সিস্টেমে থাকা fine_amount কলাম থেকে ডাটা নিবে
    $sql = "SELECT student_id, SUM(fine_amount) as total_fine 
            FROM attendance 
            WHERE attendance_date BETWEEN :start AND :end 
            GROUP BY student_id";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':start' => $month_start, ':end' => $month_end]);
    $fines = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $count = 0;
    if ($fines) {
        foreach ($fines as $f) {
            // ৪. ফিন্যান্স টেবিলের (fees_management) attendance_fine কলামে ডাটা সেভ করা
            // এখানে student_id মিলিয়ে জরিমানা আপডেট করা হচ্ছে
            $update_sql = "UPDATE fees_management 
                           SET attendance_fine = :fine 
                           WHERE student_id = :sid";
            
            $stmt_f = $pdo_finance->prepare($update_sql);
            $stmt_f->execute([
                ':fine' => (float)$f['total_fine'],
                ':sid'  => $f['student_id']
            ]);
            $count++;
        }
        echo "<div style='padding:20px; background:#d4edda; color:#155724; border-radius:10px; font-family:sans-serif;'>
                ✅ <strong>সফল!</strong> মোট $count জন শিক্ষার্থীর জরিমানা ফিন্যান্স প্যানেলে সিঙ্ক হয়েছে।
              </div>";
    } else {
        echo "<div style='padding:20px; background:#fff3cd; color:#856404; border-radius:10px; font-family:sans-serif;'>
                ⚠ এই মাসের জন্য কোনো জরিমানা পাওয়া যায়নি।
              </div>";
    }

} catch (PDOException $e) {
    echo "<div style='padding:20px; background:#f8d7da; color:#721c24; border-radius:10px; font-family:sans-serif;'>
            ❌ <strong>ত্রুটি:</strong> " . $e->getMessage() . "
          </div>";
}
?>