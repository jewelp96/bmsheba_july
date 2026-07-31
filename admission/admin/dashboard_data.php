<?php
session_start();
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$approved = $pdo->query("SELECT COUNT(*) FROM students WHERE status='Approved'")->fetchColumn();
$rejected = $pdo->query("SELECT COUNT(*) FROM students WHERE status='Rejected'")->fetchColumn();
$pending  = $pdo->query("SELECT COUNT(*) FROM students WHERE status='Pending'")->fetchColumn();

echo json_encode([
    'approved' => intval($approved),
    'rejected' => intval($rejected),
    'pending' => intval($pending)
]);
