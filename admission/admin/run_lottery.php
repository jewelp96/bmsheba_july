<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if (!isset($_POST['count'])) {
    echo json_encode(['success' => false, 'message' => '❌ Invalid Request']);
    exit;
}

$count = intval($_POST['count']);
if ($count <= 0) {
    echo json_encode(['success' => false, 'message' => '⚠️ Invalid count']);
    exit;
}

try {
    // 🔄 আগের লটারির রেকর্ড মুছে ফেলা
    $pdo->exec("TRUNCATE TABLE lottery_results");

    // 🎲 Random নির্বাচন
    $stmt = $pdo->query("SELECT id, application_no, student_name_en, guardian_mobile FROM students ORDER BY RAND() LIMIT $count");
    $winners = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$winners) {
        echo json_encode(['success' => false, 'message' => '❌ No students found']);
        exit;
    }

    // ✅ lottery_results টেবিলে সংরক্ষণ
    $insert = $pdo->prepare("INSERT INTO lottery_results (student_id, application_no, student_name_en, guardian_mobile) VALUES (?,?,?,?)");
    foreach ($winners as $w) {
        $insert->execute([$w['id'], $w['application_no'], $w['student_name_en'], $w['guardian_mobile']]);
    }

    echo json_encode(['success' => true, 'winners' => $winners]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: '.$e->getMessage()]);
}
