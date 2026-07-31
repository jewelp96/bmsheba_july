<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    die('Auth: Access Denied');
}

$api_info = [
    'url'       => 'http://bulksmsbd.net/api/smsapi',
    'api_key'   => 'jTwFY0duEJSLBlXQpnbi',
    'sender_id' => '880961762397'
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
    return (strpos($response, "success") !== false || strpos($response, "Successfully") !== false) ? 'success' : 'failed';
}

// Inputs
$class = $_POST['class'] ?? '';
$section = $_POST['section'] ?? '';
$date = date('Y-m-d');
$absent_ids = array_keys($_POST['absent'] ?? []);
$teacher_id = $_SESSION['user_id'];

if (!$class || !$section) die("Invalid class/section");
if (empty($absent_ids)) {
    die('<div class="alert alert-warning text-center mt-5">কোনো শিক্ষার্থী সিলেক্ট করা হয়নি। <a href="afternoon_attendance.php" class="btn btn-primary btn-sm">ফিরে যান</a></div>');
}

/* --------------------------
   Fine rate resolve (section priority)
---------------------------*/
$afternoon_fine_rate = 0;

$stmt_rules = $pdo->query("SELECT * FROM fine_setting");
$fine_rules = $stmt_rules->fetchAll(PDO::FETCH_ASSOC);
$matched_rule = null;

// section priority
foreach ($fine_rules as $rule) {
    if (strcasecmp(trim($rule['class_group']), trim($section)) == 0) { $matched_rule = $rule; break; }
}
// class fallback
if (!$matched_rule) {
    foreach ($fine_rules as $rule) {
        $rule_name = trim($rule['class_group']);
        if (strpos($rule_name, '-') !== false) {
            $range = explode('-', $rule_name);
            if (count($range) == 2 && (int)$class >= (int)$range[0] && (int)$class <= (int)$range[1]) { $matched_rule = $rule; break; }
        } elseif (is_numeric($rule_name) && (int)$rule_name == (int)$class) { $matched_rule = $rule; break; }
    }
}
if ($matched_rule) {
    $afternoon_fine_rate = (float)($matched_rule['afternoon_fine'] ?? $matched_rule['after_tiffin_fine'] ?? 0);
}

/* --------------------------
   Recommended (run once in DB):
   ALTER TABLE attendance ADD UNIQUE KEY uniq_att (student_id, attendance_date, attendance_session);
---------------------------*/

try {
    $pdo->beginTransaction();

    // ✅ 1) Ensure morning present (fine=0)
    $stmt_upsert_morning_present = $pdo->prepare("
        INSERT INTO attendance 
          (student_id, attendance_date, attendance_session, status, teacher_id, class, fine_amount, fine_status)
        VALUES
          (?, ?, 'morning', 'present', ?, ?, 0, 'paid')
        ON DUPLICATE KEY UPDATE
          status='present',
          teacher_id=VALUES(teacher_id),
          class=VALUES(class),
          fine_amount=0,
          fine_status='paid'
    ");

    // ✅ 2) Save afternoon absent with ONLY afternoon fine
    $stmt_upsert_afternoon_absent = $pdo->prepare("
        INSERT INTO attendance 
          (student_id, attendance_date, attendance_session, status, teacher_id, class, fine_amount, fine_status)
        VALUES
          (?, ?, 'afternoon', 'absent', ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          status='absent',
          teacher_id=VALUES(teacher_id),
          class=VALUES(class),
          fine_amount=VALUES(fine_amount),
          fine_status=VALUES(fine_status)
    ");

    // student fetch + logs
    $stmt_student = $pdo->prepare("SELECT id, name, roll_number, parent_phone FROM students WHERE id=? LIMIT 1");
    $stmt_log = $pdo->prepare("INSERT INTO sms_logs (student_id, student_name, phone, message, status, sent_at) VALUES (?, ?, ?, ?, ?, NOW())");

    $sms_results = [];
    $sent_numbers = [];

    foreach ($absent_ids as $sid) {
        $sid = (int)$sid;
        if ($sid <= 0) continue;

        // 1) Assume morning present (always)
        $stmt_upsert_morning_present->execute([$sid, $date, $teacher_id, $class]);

        // 2) Afternoon absent only
        $fine_amount = $afternoon_fine_rate;
        $fine_status = ($fine_amount > 0) ? 'unpaid' : 'paid';
        $stmt_upsert_afternoon_absent->execute([$sid, $date, $teacher_id, $class, $fine_amount, $fine_status]);

        // 3) SMS
        $stmt_student->execute([$sid]);
        $stu = $stmt_student->fetch(PDO::FETCH_ASSOC);

        if ($stu && !empty($stu['parent_phone'])) {
            $phone = trim($stu['parent_phone']);
            if ($phone !== '' && !in_array($phone, $sent_numbers)) {
                $msg = "আপনার সন্তান আজ {$date} দুপুরের সেশনে অনুপস্থিত। (Fine: {$afternoon_fine_rate} Tk)।-BMUSC";
                $sms_status = sendSMS($phone, $msg, $api_info);

                $stmt_log->execute([$sid, $stu['name'], $phone, $msg, $sms_status]);

                $sms_results[] = [
                    'name' => $stu['name'],
                    'roll_number' => $stu['roll_number'],
                    'class' => $class,
                    'section' => $section,
                    'parent_phone' => $phone,
                    'status' => $sms_status
                ];
                $sent_numbers[] = $phone;
            }
        }
    }

    $pdo->commit();

    $_SESSION['sms_log'] = [
        'summary' => "দুপুরের সেশনে (Class: $class, Section: $section) অনুপস্থিত: " . count($sms_results) . " জন। (সকাল auto present ধরা হয়েছে)",
        'students' => $sms_results
    ];

    header("Location: sms_report.php");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("Error: " . $e->getMessage());
}
