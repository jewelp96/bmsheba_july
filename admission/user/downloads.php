<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    die("Access denied!");
}

$student_id = $_SESSION['student_id'] ?? null;
if (!$student_id || !isset($_GET['file'])) {
    die("Invalid request!");
}

$file_type = $_GET['file'];
if (!in_array($file_type, ['form_pdf', 'admit_pdf'])) {
    die("Invalid file type!");
}

// Fetch file name from DB
$stmt = $pdo->prepare("SELECT $file_type FROM students WHERE id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student || empty($student[$file_type])) {
    die("File not available!");
}

// Use exact file name from DB
$filename = basename($student[$file_type]);  // sanitize

// Correct path
$filepath = realpath(__DIR__ . "/../public/pdfs/" . $filename);

// Check file exists
if (!$filepath || !file_exists($filepath)) {
    die("File not found on server! Path checked: " . __DIR__ . "/../public/pdfs/" . $filename);
}

// Force download
header('Content-Description: File Transfer');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);
exit;
