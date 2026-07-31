<?php
require_once __DIR__ . "/../tcpdf/tcpdf.php";

$pdf = new TCPDF();
$pdf->AddPage();
$pdf->SetFont("dejavusans", "", 14);
$pdf->Write(0, "Hello, TCPDF is working!");
$pdf->Output("hello.pdf", "I");
