<?php
session_start();
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if(!isset($_POST['id'], $_POST['status'])){
    echo json_encode(['success'=>false, 'message'=>'Invalid Request']);
    exit;
}

$id = intval($_POST['id']);
$status = $_POST['status'];

$stmt = $pdo->prepare("SELECT guardian_mobile, student_name_en, application_no FROM students WHERE id=?");
$stmt->execute([$id]);
$applicant = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$applicant){
    echo json_encode(['success'=>false, 'message'=>'Applicant not found']);
    exit;
}

$update = $pdo->prepare("UPDATE students SET status=? WHERE id=?");
$update->execute([$status, $id]);

// SMS
$mobile = $applicant['guardian_mobile'];
$studentName = $applicant['student_name_en'];
$appNo = $applicant['application_no'];

$message = urlencode("Dear Guardian, the admission application ($appNo) of $studentName has been $status.");

$apiKey = "jTwFY0duEJSLBlXQpnbi";
$senderId = "880961762397";
$apiUrl = "http://bulksmsbd.net/api/smsapi?api_key=$apiKey&type=text&number=$mobile&senderid=$senderId&message=$message";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if($err){
    echo json_encode(['success'=>false, 'message'=>"Status updated but SMS failed: $err"]);
    exit;
}

echo json_encode(['success'=>true, 'status'=>$status]);
