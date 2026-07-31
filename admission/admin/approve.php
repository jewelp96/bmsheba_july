<?php
header('Content-Type: application/json');
require_once "../config/database.php";
$id = intval($_POST['id'] ?? 0);
if($id){
    $stmt = $pdo->prepare("UPDATE students SET status='Approved' WHERE id=?");
    $ok = $stmt->execute([$id]);
    echo json_encode(['success'=>$ok,'message'=>$ok?'Updated':'Failed']);
} else {
    echo json_encode(['success'=>false,'message'=>'Invalid ID']);
}
