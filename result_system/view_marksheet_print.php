<?php
// ফাইল: Result_system/view_marksheet_print.php
session_start();
error_reporting(0);

// ১. ইনপুট রিসিভ করা
$class_name = trim($_POST['class_name'] ?? '');

// ২. ক্লাস নেম থেকে শুধু সংখ্যা বের করা (যেমন: "9 (Science)" -> 9)
$class_num = (int) filter_var($class_name, FILTER_SANITIZE_NUMBER_INT);

// ৩. সঠিক ফাইলে পাঠানো
if ($class_num == 9 || $class_num == 10) {
    // ক্লাস ৯-১০ এর জন্য সিনিয়রের ফাইল
    include 'view_marksheet_print_senior.php';
} else {
    // ক্লাস ৬-৮ এর জন্য জুনিয়রের ফাইল
    include 'view_marksheet_print_junior.php';
}
?>
