<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    // 🔹 Input values
    $start = isset($_POST['start']) ? trim($_POST['start']) : '';
    $end   = isset($_POST['end']) ? trim($_POST['end']) : '';

    if ($start === '' || $end === '' || !is_numeric($start) || !is_numeric($end) || $end < $start) {
        echo json_encode(['success' => false, 'message' => '❌ Invalid student ID range.']);
        exit;
    }

    // 🔹 Fetch students by student_id range
    $stmt = $pdo->prepare("
        SELECT student_id, application_no, student_name_en, guardian_mobile 
        FROM lottery_results 
        WHERE CAST(student_id AS UNSIGNED) BETWEEN :start AND :end
    ");
    $stmt->execute(['start' => $start, 'end' => $end]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$students) {
        echo json_encode(['success' => false, 'message' => '⚠️ No students found in this student_id range.']);
        exit;
    }

    // 🔹 SMS API config
    $apiKey   = "jTwFY0duEJSLBlXQpnbi";
    $senderId = "8809617623972";

    $successCount = 0;
    $failCount    = 0;

    foreach ($students as $s) {
        $studentId = $s['student_id'];
        $mobile    = preg_replace('/\D/', '', $s['guardian_mobile']);

        // ✅ Validate number
        if (!preg_match('/^01[0-9]{9}$/', $mobile)) {
            $failCount++;
            continue;
        }

        // 🔹 Message content
        $message = "Hi, your child {$s['student_name_en']} (App No: {$s['application_no']}) has been selected lottery.-BMUSC";

        // 🔹 API URL
        $apiUrl = "http://bulksmsbd.net/api/smsapi?api_key={$apiKey}&type=text&number={$mobile}&senderid={$senderId}&message=" . urlencode($message);

        // 🔹 Send SMS via CURL
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // 🔹 Determine success
        $isSent = ($httpCode == 200 && stripos($response, 'SMS SUBMITTED') !== false);
        if ($isSent) $successCount++; else $failCount++;

        // 🔹 Log into sms_logs table
        $log = $pdo->prepare("
            INSERT INTO sms_logs (student_id, guardian_mobile, message, total_sent, sent_at)
            VALUES (:student_id, :guardian_mobile, :message, 1, NOW())
        ");
        $log->execute([
            ':student_id' => $studentId,
            ':guardian_mobile' => $mobile,
            ':message' => $message
        ]);

        // Short delay to protect API
        usleep(300000);
    }

    echo json_encode([
        'success' => true,
        'message' => "✅ SMS sent successfully to {$successCount} students. Failed: {$failCount}."
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => '❌ Error: ' . $e->getMessage()
    ]);
}
?>
