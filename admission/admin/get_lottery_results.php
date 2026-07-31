<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$stmt = $pdo->query("SELECT * FROM lottery_results ORDER BY id ASC");
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($results) {
    echo json_encode(['success'=>true, 'results'=>$results]);
} else {
    echo json_encode(['success'=>false]);
}
