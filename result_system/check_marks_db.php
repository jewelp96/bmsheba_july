<?php
// ফাইল: Result_system/check_marks_db.php
include 'db_config.php';

echo "<h1>🔍 Marks Database Inspector</h1><hr>";

// ১. মার্কস টেবিলে সর্বশেষ ১০টি এন্ট্রি দেখা
echo "<h3>1. Last 10 Entries in 'marks' Table:</h3>";
try {
    $sql = "SELECT m.*, s.subject_name, e.exam_name, stu.name as student_name 
            FROM school_result_db.marks m
            LEFT JOIN school_result_db.subjects s ON m.subject_id = s.id
            LEFT JOIN school_result_db.exams e ON m.exam_id = e.id
            LEFT JOIN attendance.students stu ON m.student_id = stu.id
            ORDER BY m.id DESC LIMIT 10";
            
    $rows = $pdo_result->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    if(count($rows) > 0) {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr style='background:#f2f2f2'>
                <th>ID</th>
                <th>Student Name</th>
                <th>Class</th>
                <th>Exam Name (ID)</th>
                <th>Subject (ID)</th>
                <th>Total Mark</th>
              </tr>";
        foreach($rows as $r) {
            echo "<tr>
                    <td>{$r['id']}</td>
                    <td>{$r['student_name']} (ID: {$r['student_id']})</td>
                    <td>{$r['class_name']}</td>
                    <td>{$r['exam_name']} (ID: <b style='color:red'>{$r['exam_id']}</b>)</td>
                    <td>{$r['subject_name']} (ID: <b style='color:blue'>{$r['subject_id']}</b>)</td>
                    <td><b>{$r['total_mark']}</b></td>
                  </tr>";
        }
        echo "</table>";
    } else {
        echo "<h2 style='color:red'>❌ No marks found in database! (Table is empty)</h2>";
        echo "এর মানে সাবজেক্ট টিচার যখন সেভ বাটন চেপেছিলেন, তখন ডাটাবেসে কিছুই সেভ হয়নি।";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

// ২. এক্সাম লিস্ট চেক
echo "<hr><h3>2. Available Exams (Check IDs):</h3>";
$exams = $pdo_result->query("SELECT * FROM exams")->fetchAll();
foreach($exams as $ex) {
    echo "Exam: <b>{$ex['exam_name']}</b> (ID: <b style='color:red'>{$ex['id']}</b>)<br>";
}

echo "<hr><h3>কিভাবে বুঝবেন সমস্যা কোথায়?</h3>";
echo "<ul>
    <li>উপরের টেবিলে যদি <b>Subject ID</b> এবং <b>Exam ID</b> দেখেন, তবে ক্লাস টিচার প্যানেলে ড্রপডাউন থেকে ঠিক সেই সাবজেক্ট এবং এক্সাম সিলেক্ট করতে হবে।</li>
    <li>যদি টেবিল ফাঁকা থাকে, তার মানে সাবজেক্ট টিচার মার্ক সেভ করতে ব্যর্থ হয়েছেন। আবার মার্ক এন্ট্রি করতে হবে।</li>
</ul>";
?>