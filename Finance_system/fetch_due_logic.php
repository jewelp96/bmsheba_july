<?php
// ১. যদি config_fees.php একই ফোল্ডারে থাকে
require 'config_fees.php'; 

$sid = $_GET['sid'] ?? '';

if (empty($sid)) {
    echo json_encode(['success' => false, 'message' => 'No ID provided']);
    exit;
}

try {
    $stmt = $pdo_finance->prepare("SELECT * FROM fees_management WHERE student_id = :sid");
    $stmt->execute([':sid' => $sid]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        // সব মাসের বেতন এবং জরিমানা যোগ করা
        $total = 0;
        $cols = ['jan_salary','feb_salary','mar_salary','apr_salary','may_salary','jun_salary','jul_salary','aug_salary','sep_salary','oct_salary','nov_salary','dec_salary','attendance_fine','exam_yearly'];
        
        foreach($cols as $c) { 
            if(isset($student[$c])) {
                $total += (float)$student[$c]; 
            }
        }

        echo json_encode([
            'success' => true,
            'name' => $student['student_name'],
            'class' => $student['class'],
            'total_due' => number_format($total, 2)
        ]);
    } else {
        echo json_encode(['success' => false]);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}