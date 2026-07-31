<?php
// ফাইল: Result_system/get_assigned_data.php
include 'db_config.php';

// ১. সরাসরি জাভাস্ক্রিপ্ট থেকে পাঠানো আইডি ধরা
$tid = $_POST['teacher_id']; 
$cls = $_POST['class_name'];
$action = $_POST['action'];
$u_type = $_POST['user_type'];

// ২. সেকশন লোড
if($action == 'get_sections') {
    echo '<option value="">Select Section</option>';
    try {
        if($u_type == 'admin') {
            // এডমিন: attendance ডাটাবেস
            $sql = "SELECT DISTINCT section FROM attendance.students WHERE class = '$cls' ORDER BY section ASC";
            $stmt = $pdo_att->query($sql);
        } else {
            // টিচার: school_result_db ডাটাবেস
            $sql = "SELECT DISTINCT section_name FROM school_result_db.subject_teachers WHERE teacher_id = '$tid' AND class_name = '$cls' ORDER BY section_name ASC";
            $stmt = $pdo_result->query($sql);
        }
        
        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // ডাটাবেস ভেদে কলামের নাম আলাদা হতে পারে
            $val = $row['section'] ?? $row['section_name'];
            echo "<option value='$val'>$val</option>";
        }
    } catch(Exception $e) {}
}

// ৩. সাবজেক্ট লোড
if($action == 'get_subjects') {
    $sec = $_POST['section_name'];
    echo '<option value="">Select Subject</option>';
    try {
        if($u_type == 'admin') {
            $sql = "SELECT id, subject_name FROM school_result_db.subjects WHERE class_name = '$cls' ORDER BY subject_name ASC";
            $stmt = $pdo_result->query($sql);
        } else {
            $sql = "SELECT st.subject_id, s.subject_name 
                    FROM school_result_db.subject_teachers st 
                    JOIN school_result_db.subjects s ON st.subject_id = s.id 
                    WHERE st.teacher_id = '$tid' AND st.class_name = '$cls' AND st.section_name = '$sec' 
                    ORDER BY s.subject_name ASC";
            $stmt = $pdo_result->query($sql);
        }
        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $sid = $row['subject_id'] ?? $row['id'];
            echo "<option value='$sid'>{$row['subject_name']}</option>";
        }
    } catch(Exception $e) {}
}
?>