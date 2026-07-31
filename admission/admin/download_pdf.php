<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/fpdf.php';
if(!isset($_GET['id'])) exit;
$id = $_GET['id'];
$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$id]);
$student = $stmt->fetch();

if(!$student) exit;

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial','B',16);
$pdf->Cell(0,10,"Student Application Details",0,1,'C');
$pdf->Ln(5);
$pdf->SetFont('Arial','',12);

$pdf->Cell(50,8,"Student Name:",0,0);
$pdf->Cell(0,8,$student['student_name_bn'].' / '.$student['student_name_en'],0,1);

$pdf->Cell(50,8,"Father Name:",0,0);
$pdf->Cell(0,8,$student['father_name_bn'].' / '.$student['father_name_en'],0,1);

$pdf->Cell(50,8,"Mother Name:",0,0);
$pdf->Cell(0,8,$student['mother_name_bn'].' / '.$student['mother_name_en'],0,1);

$pdf->Cell(50,8,"NID:",0,0);
$pdf->Cell(0,8,$student['nid'],0,1);

$pdf->Cell(50,8,"Permanent Address:",0,0);
$pdf->MultiCell(0,8,$student['permanent_address'],0,1);

$pdf->Cell(50,8,"Present Address:",0,0);
$pdf->MultiCell(0,8,$student['present_address'],0,1);

$pdf->Cell(50,8,"Status:",0,0);
$pdf->Cell(0,8,$student['status'],0,1);

$pdf->Output("I","Application_".$student['id'].".pdf");
?>