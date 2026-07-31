<?php
require_once __DIR__ . '/../config/database.php';
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=lottery_result.xls");

$stmt = $pdo->query("SELECT application_no, student_name_en, guardian_mobile FROM students WHERE status='Selected'");
$winners = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Application No\tName\tPhone\n";
foreach($winners as $w){
    echo "{$w['application_no']}\t{$w['student_name_en']}\t{$w['guardian_mobile']}\n";
}
