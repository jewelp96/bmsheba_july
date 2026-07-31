<?php
// ফাইল: Result_system/get_class_teacher_data.php
include 'db_config.php';

$tid = $_POST['teacher_id'];
$cls = $_POST['class_name'];
$action = $_POST['action'];
$u_type = $_POST['user_type'];

// ১. সেকশন লোড
if($action == 'get_sections') {
    echo '<option value="">Select Section</option>';
    try {
        if($u_type == 'admin') {
            $sql = "SELECT DISTINCT section FROM attendance.students WHERE class = '$cls' ORDER BY section ASC";
            $stmt = $pdo_att->query($sql);
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) { echo "<option value='{$row['section']}'>{$row['section']}</option>"; }
        } else {
            // টিচার: দুটি টেবিল চেক (ID দিয়ে)
            $sql = "SELECT DISTINCT section_name FROM school_result_db.class_teachers WHERE teacher_id = '$tid' AND class_name = '$cls'
                    UNION
                    SELECT DISTINCT section_name FROM school_result_db.class_teacher_assign WHERE teacher_id = '$tid' AND class_name = '$cls'";
            $stmt = $pdo_result->query($sql);
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) { echo "<option value='{$row['section_name']}'>{$row['section_name']}</option>"; }
        }
    } catch(Exception $e) {}
}

// ২. সাবজেক্ট লোড
if($action == 'get_subjects') {
    echo '<option value="">Select Subject</option>';
    try {
        $sql = "SELECT id, subject_name FROM school_result_db.subjects WHERE class_name = '$cls' ORDER BY id ASC";
        $stmt = $pdo_result->query($sql);
        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo "<option value='{$row['id']}'>{$row['subject_name']}</option>";
        }
    } catch(Exception $e) {}
}
?>