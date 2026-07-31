<?php
session_start();
require 'config.php';

// ১. অথেন্টিকেশন ও আইডি চেক
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    die('Access Denied');
}

$sid = isset($_GET['id']) ? trim($_GET['id']) : '';

if (empty($sid)) {
    die('শিক্ষার্থী আইডি পাওয়া যায়নি।');
}

// ২. BulkSMSBD API তথ্য (আগের মতই)
$api_info = [
    'url'       => 'http://bulksmsbd.net/api/smsapi',
    'api_key'   => 'jTwFY0duEJSLBlXQpnbi', 
    'sender_id' => '8809617623972'          
];

// এসএমএস পাঠানোর ফাংশন
function sendSMS($phone, $message, $api_info) {
    $params = [
        'api_key'   => $api_info['api_key'],
        'senderid'  => $api_info['sender_id'],
        'number'    => $phone,
        'type'      => 'text',
        'message'   => $message
    ];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_info['url']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);
    return (strpos($response, "SMS Submitted Successfully") !== false) ? 'success' : 'failed';
}

try {
    // ৩. শিক্ষার্থীর নাম, ফোন এবং মোট বকেয়া জরিমানা বের করা
    $sql = "SELECT 
                s.name, 
                s.parent_phone, 
                SUM(a.fine_amount) as total_due 
            FROM students s 
            JOIN attendance a ON s.id = a.student_id 
            WHERE s.id = :id AND a.fine_status = 'unpaid'
            GROUP BY s.id";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $sid]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($data && !empty($data['parent_phone']) && $data['total_due'] > 0) {
        $phone = trim($data['parent_phone']);
        $name = $data['name'];
        $due = number_format($data['total_due'], 2);
        
        // ফোন নম্বর ফরম্যাট ঠিক করা
        if (strlen($phone) == 11) { $phone = '88' . $phone; }
        
        // রিমাইন্ডার মেসেজ
        $message = "আপনার সন্তান এর মোট $due টাকা জরিমানা বকেয়া আছে।-BMUSC";
        
        // এসএমএস পাঠানো
        $result = sendSMS($phone, $message, $api_info);
        
        if ($result == 'success') {
            // ৪. এসএমএস লগ আপডেট করা
            $stmt_log = $pdo->prepare("INSERT INTO sms_logs (student_id, student_name, phone, message, status, sent_at) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_log->execute([$sid, $name, $phone, $message, 'success', date('Y-m-d H:i:s')]);
            
            echo "<script>alert('রিমাইন্ডার এসএমএস সফলভাবে পাঠানো হয়েছে।'); window.history.back();</script>";
        } else {
            echo "<script>alert('এসএমএস পাঠাতে ব্যর্থ হয়েছে। এপিআই ব্যালেন্স চেক করুন।'); window.history.back();</script>";
        }
    } else {
        echo "<script>alert('কোনো বকেয়া তথ্য পাওয়া যায়নি।'); window.history.back();</script>";
    }

} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}
?>