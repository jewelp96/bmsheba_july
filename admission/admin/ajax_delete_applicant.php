<?php
session_start();
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$id = $_POST['id'] ?? 0;
if($id){
    $stmt = $pdo->prepare("SELECT photo, documents FROM students WHERE id=:id");
    $stmt->execute([':id'=>$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if($row){
        if($row['photo'] && file_exists(__DIR__.'/../public/uploads/photos/'.$row['photo'])){
            unlink(__DIR__.'/../public/uploads/photos/'.$row['photo']);
        }
        if($row['documents'] && file_exists(__DIR__.'/../public/uploads/documents/'.$row['documents'])){
            unlink(__DIR__.'/../public/uploads/documents/'.$row['documents']);
        }
    }

    $stmt2 = $pdo->prepare("DELETE FROM students WHERE id=:id");
    $stmt2->execute([':id'=>$id]);

    echo json_encode(['success'=>true]);
} else {
    echo json_encode(['success'=>false, 'message'=>'Invalid ID']);
}
