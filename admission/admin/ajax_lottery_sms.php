<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if(!isset($_POST['id'])){
    echo json_encode(['success'=>false, 'message'=>'Invalid Request']);
    exit;
}

$id = intval($_POST['id']);

$stmt = $pdo->prepare("SELECT guardian_mobile, student_name_en, application_no FROM students WHERE id=?");
$stmt->execute([$id]);
$applicant = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$applicant){
    echo json_encode(['success'=>false, 'message'=>'Applicant not found']);
    exit;
}

$mobile = $applicant['guardian_mobile'];
$studentName = $applicant['student_name_en'];
$appNo = $applicant['application_no'];
$message = urlencode("🎉 Congratulations! The admission application ($appNo) of $studentName has been selected in the lottery.");

$apiKey = "jTwFY0duEJSLBlXQpnbi";
$senderId = "8809617623972";
$apiUrl = "http://bulksmsbd.net/api/smsapi?api_key=$apiKey&type=text&number=$mobile&senderid=$senderId&message=$message";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = curl_exec($ch);
curl_close($ch);

echo json_encode(['success'=>true, 'response'=>$response]);
?>
