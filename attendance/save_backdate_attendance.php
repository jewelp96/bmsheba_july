<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher', 'admin'])) {
    header('Location: ../login.php');
    exit;
}

// SMS API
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
    return $response;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: backdate_attendance.php');
    exit;
}

$class           = $_POST['class'] ?? '';
$section         = $_POST['section'] ?? '';
$session_name    = $_POST['session'] ?? 'morning';
$date            = $_POST['b_date'] ?? '';
$attendance_data = $_POST['attendance'] ?? []; // checked => absent
$teacher_id      = $_SESSION['user_id'];

if (!$class || !$section || !$date) {
    die("Missing class/section/date");
}

// Future date block
$today = date('Y-m-d');
if ($date > $today) die("Future date allowed na.");

// Backdate হলে SMS OFF
$send_sms = false;
if ($date === $today && isset($_POST['send_sms'])) {
    $send_sms = true;
}

/* ---------- Fine rule load (same as your save_attendance) ---------- */
$morning_fine_rate = 0;
$afternoon_fine_rate = 0;

$stmt_rules = $pdo->query("SELECT * FROM fine_setting");
$fine_rules = $stmt_rules->fetchAll(PDO::FETCH_ASSOC);
$matched_rule = null;

// Section high priority
foreach ($fine_rules as $rule) {
    if (strcasecmp(trim($rule['class_group']), trim($section)) == 0) {
        $matched_rule = $rule;
        break;
    }
}

// Class low priority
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
    $morning_fine_rate = (float)$matched_rule['morning_fine'];
    $afternoon_fine_rate = (float)($matched_rule['afternoon_fine'] ?? $matched_rule['after_tiffin_fine'] ?? 0);
}

/* ---------- Students load ---------- */
$stmt_students = $pdo->prepare("SELECT id, name, roll_number, class, section, parent_phone FROM students WHERE class=? AND section=?");
$stmt_students->execute([$class, $section]);
$students = $stmt_students->fetchAll(PDO::FETCH_ASSOC);
if (!$students) die("No students found.");

/* ---------- Save attendance ---------- */
$pdo->beginTransaction();
try {
    $absent_students = [];

    // backdate date দিয়ে morning status check
    $stmt_check_morning = $pdo->prepare("
        SELECT status FROM attendance
        WHERE student_id = ? AND attendance_date = ? AND attendance_session = 'morning'
        LIMIT 1
    ");

    $stmt_save = $pdo->prepare("
        INSERT INTO attendance
            (student_id, attendance_date, attendance_session, status, teacher_id, class, fine_amount, fine_status)
        VALUES
            (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            status     = VALUES(status),
            fine_amount= VALUES(fine_amount),
            fine_status= VALUES(fine_status),
            teacher_id = VALUES(teacher_id)
    ");

    foreach ($students as $st) {
        $student_id = (int)$st['id'];

        // ✅ backdate page rule: checked => absent, unchecked => present
        $status = (isset($attendance_data[$student_id]) && $attendance_data[$student_id] === 'absent')
            ? 'absent' : 'present';

        $fine_amount = 0;

        if ($status === 'absent') {
            if ($session_name === 'morning') {
                $fine_amount = $morning_fine_rate;
            } elseif ($session_name === 'afternoon') {
                $stmt_check_morning->execute([$student_id, $date]);
                $morning_status = $stmt_check_morning->fetchColumn();

                if ($morning_status === 'present') {
                    $fine_amount = $afternoon_fine_rate;
                } else {
                    $fine_amount = 0;
                }
            }
        }

        // ✅ recommend: fine_amount==0 => none
        $fine_status = ($fine_amount > 0) ? 'unpaid' : 'none';

        $stmt_save->execute([
            $student_id, $date, $session_name, $status,
            $teacher_id, $class, $fine_amount, $fine_status
        ]);

        if ($status === 'absent') $absent_students[] = $student_id;
    }

    /* ---------- SMS: only if today and checkbox checked ---------- */
    if ($send_sms && !empty($absent_students)) {
        $sent_numbers = [];
        $session_bn = ($session_name === 'morning') ? 'সকাল' : 'দুপুর';

        foreach ($students as $st) {
            if (!in_array((int)$st['id'], $absent_students, true)) continue;

            $phone = trim($st['parent_phone']);
            if ($phone && !in_array($phone, $sent_numbers, true)) {
                $msg = "আপনার সন্তান আজ {$date} তারিখে {$session_bn} সেশনে অনুপস্থিত।";
                $response = sendSMS($phone, $msg, $api_info);
                $sms_status = (stripos($response, "success") !== false || stripos($response, "Successfully") !== false) ? "success" : "failed";

                $log_stmt = $pdo->prepare("INSERT INTO sms_logs (student_id, student_name, phone, message, status, sent_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $log_stmt->execute([(int)$st['id'], $st['name'], $phone, $msg, $sms_status]);

                $sent_numbers[] = $phone;
            }
        }
    }

    $pdo->commit();

    header("Location: backdate_attendance.php?class=" . urlencode($class) . "&section=" . urlencode($section) . "&saved=1");
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    die("Error: " . $e->getMessage());
}
