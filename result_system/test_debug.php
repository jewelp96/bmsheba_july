<?php
// ফাইল: Result_system/test_debug.php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db_config.php';

echo "<h1>🔍 SYSTEM DIAGNOSIS REPORT</h1>";
echo "<hr>";

// ১. সেশন চেক
echo "<h3>1. Session Info:</h3>";
if(isset($_SESSION['user_id'])) {
    echo "Logged in ID (Session): <b style='color:blue'>" . $_SESSION['user_id'] . "</b><br>";
    echo "Logged in Name (Session): <b style='color:blue'>" . $_SESSION['username'] . "</b><br>";
    echo "User Type: <b>" . $_SESSION['user_type'] . "</b><br>";
} else {
    die("<h2 style='color:red'>FAILED: You are not logged in! Please login first.</h2>");
}

// ২. ডাটাবেস চেক
echo "<hr><h3>2. Checking Database for Assigned Classes:</h3>";

$my_id = $_SESSION['user_id'];
$my_name = $_SESSION['username'];

// চেক ১: আইডি দিয়ে খোঁজা
$sql_id = "SELECT * FROM school_result_db.subject_teachers WHERE teacher_id = '$my_id'";
$res_id = $pdo_result->query($sql_id)->fetchAll();
echo "Searching by ID ($my_id): Found <b>" . count($res_id) . "</b> rows.<br>";

// চেক ২: নাম দিয়ে খোঁজা
$sql_name = "SELECT * FROM school_result_db.subject_teachers WHERE teacher_id = '$my_name'";
$res_name = $pdo_result->query($sql_name)->fetchAll();
echo "Searching by Name ($my_name): Found <b>" . count($res_name) . "</b> rows.<br>";

// ৩. টেবিলে আসলে কী ডাটা আছে?
echo "<hr><h3>3. Raw Data in 'subject_teachers' Table (First 5 rows):</h3>";
$all_data = $pdo_result->query("SELECT * FROM school_result_db.subject_teachers LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

if(count($all_data) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Teacher ID (In DB)</th><th>Class</th><th>Subject ID</th></tr>";
    foreach($all_data as $row) {
        echo "<tr>";
        echo "<td>{$row['id']}</td>";
        echo "<td style='color:red; font-weight:bold;'>{$row['teacher_id']}</td>";
        echo "<td>{$row['class_name']}</td>";
        echo "<td>{$row['subject_id']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<b style='color:red'>Table is EMPTY! No data found.</b>";
}

echo "<hr>";
echo "<h3>CONCLUSION:</h3>";
if(count($res_id) == 0 && count($res_name) == 0) {
    echo "<h2 style='color:red'>❌ PROBLEM FOUND: No classes assigned to you!</h2>";
    echo "Admin panel is saving teacher ID differently than what you are logging in with.<br>";
    echo "Look at the table above. Compare 'Teacher ID' column with your Session ID.";
} else {
    echo "<h2 style='color:green'>✅ DATA FOUND!</h2>";
    echo "If you see this green message, the previous dropdown code SHOULD work.";
}
?>