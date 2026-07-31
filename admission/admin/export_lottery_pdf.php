<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';
use Dompdf\Dompdf;

$stmt = $pdo->query("SELECT application_no, student_name_en, guardian_mobile FROM students WHERE status='Selected'");
$winners = $stmt->fetchAll(PDO::FETCH_ASSOC);

$html = '<h2 style="text-align:center;">🎯 Admission Lottery Winners</h2>';
$html .= '<table border="1" cellpadding="6" cellspacing="0" width="100%"><thead><tr><th>#</th><th>Application No</th><th>Name</th><th>Phone</th></tr></thead><tbody>';
$i=1;
foreach($winners as $w){
    $html .= "<tr><td>{$i}</td><td>{$w['application_no']}</td><td>{$w['student_name_en']}</td><td>{$w['guardian_mobile']}</td></tr>";
    $i++;
}
$html .= '</tbody></table>';

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4','portrait');
$dompdf->render();
$dompdf->stream("lottery_result.pdf", ["Attachment"=>true]);
