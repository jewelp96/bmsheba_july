<?php
session_start();
require '../config.php';

// ১. লগইন চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    header('Location: ../login.php');
    exit;
}

// ২. SMS API কনফিগারেশন
$api_info = [
    'url'       => 'http://bulksmsbd.net/api/smsapi',
    'api_key'   => 'jTwFY0duEJSLBlXQpnbi',
    'sender_id' => '8809617623972'
];

function sendSMS($phone, $message, $api_info) {
    $params = [
        'api_key'   => $api_info['api_key'],
        'senderid'  => $api_info['sender_id'],
        'number'    => $phone,
        'type'      => 'text',
        'message'   => $message
    ];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_info['url'] . '?' . http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class           = $_POST['class'];
    $section         = $_POST['section'];
    $session_name    = $_POST['session']; 
    $attendance_data = $_POST['attendance'] ?? [];
    $all_student_ids = explode(',', $_POST['all_student_ids']);
    $teacher_id      = $_SESSION['user_id'];
    $date            = date('Y-m-d');

    // --- ৩. ফাইন রেট নির্ধারণ (সেকশন বা ক্লাস অনুযায়ী) ---
    $morning_fine_rate = 0;
    $afternoon_fine_rate = 0;
    
    $stmt_rules = $pdo->query("SELECT * FROM fine_setting");
    $fine_rules = $stmt_rules->fetchAll(PDO::FETCH_ASSOC);
    $matched_rule = null;

    // সেকশন চেক (High Priority)
    foreach ($fine_rules as $rule) {
        if (strcasecmp(trim($rule['class_group']), trim($section)) == 0) {
            $matched_rule = $rule;
            break; 
        }
    }
    // ক্লাস চেক (Low Priority)
    if (!$matched_rule) {
        foreach ($fine_rules as $rule) {
            $rule_name = trim($rule['class_group']);
            if (strpos($rule_name, '-') !== false) {
                $range = explode('-', $rule_name);
                if (count($range) == 2 && $class >= (int)$range[0] && $class <= (int)$range[1]) {
                    $matched_rule = $rule;
                    break;
                }
            } elseif (is_numeric($rule_name) && (int)$rule_name == $class) {
                $matched_rule = $rule;
                break;
            }
        }
    }

    if ($matched_rule) {
        $morning_fine_rate = $matched_rule['morning_fine'];
        // ডাটাবেস কলাম অনুযায়ী (afternoon_fine বা after_tiffin_fine)
        $afternoon_fine_rate = $matched_rule['afternoon_fine'] ?? $matched_rule['after_tiffin_fine'] ?? 0;
    }

    $pdo->beginTransaction();
    try {
        $absent_students = [];

        // সকালের স্ট্যাটাস চেক করার জন্য কুয়েরি প্রস্তুত
        $stmt_check_morning = $pdo->prepare("SELECT status FROM attendance WHERE student_id = ? AND attendance_date = ? AND attendance_session = 'morning'");

        foreach ($all_student_ids as $student_id) {
            if(empty($student_id)) continue;

            // বর্তমান সেশনের স্ট্যাটাস (Present/Absent)
            $status = isset($attendance_data[$student_id]) ? 'present' : 'absent';
            $fine_amount = 0;

            // --- ৪. আপনার চাওয়া ফাইন লজিক ---
            
            if ($status === 'absent') {
                if ($session_name === 'morning') {
                    // লজিক ১: সকালে অনুপস্থিত = সকালের রেট
                    $fine_amount = $morning_fine_rate;
                } 
                elseif ($session_name === 'afternoon') {
                    // বিকেলের লজিক:
                    $stmt_check_morning->execute([$student_id, $date]);
                    $morning_status = $stmt_check_morning->fetchColumn();

                    if ($morning_status === 'present') {
                        // লজিক ২: সকালে Present কিন্তু বিকেলে Absent = বিকেলের রেট
                        $fine_amount = $afternoon_fine_rate;
                    } else {
                        // লজিক ৩: সকালে Absent (বা ডাটা নেই), তাই বিকেলের জরিমানা ০ টাকা।
                        // কারণ সকালেই তার জরিমানা ধরা হয়ে গেছে।
                        $fine_amount = 0; 
                    }
                }
            } else {
                // উপস্থিত থাকলে জরিমানা ০
                $fine_amount = 0;
            }

            $fine_status = ($fine_amount > 0) ? 'unpaid' : 'paid';

            // ৫. ডাটাবেসে সেভ করা
            // এখানে শুধু বর্তমান সেশনের ডাটাই ইনসার্ট বা আপডেট হবে
            $stmt = $pdo->prepare("INSERT INTO attendance 
                (student_id, attendance_date, attendance_session, status, teacher_id, class, fine_amount, fine_status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE 
                status = VALUES(status), 
                fine_amount = VALUES(fine_amount), 
                fine_status = VALUES(fine_status), 
                teacher_id = VALUES(teacher_id)");
            
            $stmt->execute([$student_id, $date, $session_name, $status, $teacher_id, $class, $fine_amount, $fine_status]);

            if ($status === 'absent') {
                $absent_students[] = $student_id;
            }
        }

        // --- ৬. SMS পাঠানো (লজিক অপরিবর্তিত) ---
        $sms_results = [];
        if (!empty($absent_students)) {
            $placeholders = implode(',', array_fill(0, count($absent_students), '?'));
            $stmt = $pdo->prepare("SELECT id, name, roll_number, class, section, parent_phone FROM students WHERE id IN ($placeholders)");
            $stmt->execute($absent_students);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $sent_numbers = [];
            $session_bn = ($session_name === 'morning') ? 'সকাল' : 'দুপুর';

            foreach ($students as $student) {
                $phone = trim($student['parent_phone']);
                if (!empty($phone) && !in_array($phone, $sent_numbers)) {
                    $msg = "আপনার সন্তান আজ {$date} তারিখে {$session_bn} সেশনে অনুপস্থিত।";
                    $response = sendSMS($phone, $msg, $api_info);
                    $sms_status = (strpos($response, "success") !== false || strpos($response, "Successfully") !== false) ? "success" : "failed";
                    
                    $log_stmt = $pdo->prepare("INSERT INTO sms_logs (student_id, student_name, phone, message, status, sent_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $log_stmt->execute([$student['id'], $student['name'], $phone, $msg, $sms_status]);

                    $sms_results[] = [
                        'name' => $student['name'],
                        'roll_number' => $student['roll_number'],
                        'class' => $student['class'],
                        'section' => $student['section'],
                        'parent_phone' => $phone,
                        'status' => $sms_status
                    ];
                    $sent_numbers[] = $phone;
                }
            }
        }

        $pdo->commit();
        $_SESSION['sms_log'] = ['summary' => "{$class}-{$section} ক্লাসের উপস্থিতি সংরক্ষিত হয়েছে", 'students' => $sms_results];
        
        header("Location: sms_report.php"); 
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        die("Error: " . $e->getMessage());
    }
} else {
    header('Location: select_class.php');
    exit;
}
?>