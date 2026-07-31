<?php
// ফাইল: Result_system/see_real_marks.php
include 'db_config.php';

echo "<h2>🕵️‍♂️ ডাটাবেস গোয়েন্দা রিপোর্ট (Database Spy)</h2>";
echo "<p>নিচে দেখুন সাবজেক্ট টিচার আসলে কোন আইডিতে নম্বর সেভ করেছেন:</p>";

$sql = "SELECT m.id, m.total_mark, 
        s.name as student_name, 
        sub.subject_name, sub.id as real_subject_id,
        ex.exam_name, ex.id as real_exam_id
        FROM school_result_db.marks m
        JOIN attendance.students s ON m.student_id = s.id
        JOIN school_result_db.subjects sub ON m.subject_id = sub.id
        JOIN school_result_db.exams ex ON m.exam_id = ex.id
        ORDER BY m.id DESC LIMIT 10";

try {
    $rows = $pdo_result->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    
    if(count($rows) > 0) {
        echo "<table border='1' cellpadding='10' style='border-collapse:collapse; background: #fff;'>";
        echo "<tr style='background: #ddd;'><th>Student</th><th>Subject Saved In</th><th>Exam Saved In</th><th>Mark</th></tr>";
        
        foreach($rows as $r) {
            echo "<tr>";
            echo "<td>{$r['student_name']}</td>";
            echo "<td>{$r['subject_name']} <br> <b style='color:red'>(ID: {$r['real_subject_id']})</b></td>";
            echo "<td>{$r['exam_name']} <br> <b style='color:blue'>(ID: {$r['real_exam_id']})</b></td>";
            echo "<td><b>{$r['total_mark']}</b></td>";
            echo "</tr>";
        }
        echo "</table>";
        echo "<h3>👉 এখন ক্লাস টিচার প্যানেলে গিয়ে হুবহু এই ID ওয়ালা সাবজেক্ট সিলেক্ট করুন।</h3>";
    } else {
        echo "<h1 style='color:red'>ডাটাবেস ফাঁকা! সাবজেক্ট টিচার কিছুই সেভ করেননি।</h1>";
    }
} catch(Exception $e) {
    echo $e->getMessage();
}
?>