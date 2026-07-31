<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$id = $_POST['id'] ?? 0;
if(!$id){
    echo json_encode(['success'=>false, 'message'=>'Invalid ID']);
    exit;
}

$stmt = $pdo->prepare("SELECT photo, documents FROM students WHERE id=:id");
$stmt->execute([':id'=>$id]);
$app = $stmt->fetch(PDO::FETCH_ASSOC);

$photo = $app['photo'];
$documents = $app['documents'];

// Photo upload
if(isset($_FILES['photo']) && $_FILES['photo']['error']===0){
    if($photo && file_exists(__DIR__.'/../public/uploads/photos/'.$photo)) unlink(__DIR__.'/../public/uploads/photos/'.$photo);
    $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
    $photo = time().'_'.uniqid().'.'.$ext;
    move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__.'/../public/uploads/photos/'.$photo);
}

// Documents upload
if(isset($_FILES['documents']) && $_FILES['documents']['error']===0){
    if($documents && file_exists(__DIR__.'/../public/uploads/documents/'.$documents)) unlink(__DIR__.'/../public/uploads/documents/'.$documents);
    $ext = pathinfo($_FILES['documents']['name'], PATHINFO_EXTENSION);
    $documents = time().'_'.uniqid().'.'.$ext;
    move_uploaded_file($_FILES['documents']['tmp_name'], __DIR__.'/../public/uploads/documents/'.$documents);
}

$stmt = $pdo->prepare("UPDATE students SET
    student_name_en=:student_name_en,
    father_name_en=:father_name_en,
    mother_name_en=:mother_name_en,
    guardian_mobile=:guardian_mobile,
    photo=:photo,
    documents=:documents
    WHERE id=:id
");
$stmt->execute([
    ':student_name_en'=>$_POST['student_name_en'],
    ':father_name_en'=>$_POST['father_name_en'],
    ':mother_name_en'=>$_POST['mother_name_en'],
    ':guardian_mobile'=>$_POST['guardian_mobile'],
    ':photo'=>$photo,
    ':documents'=>$documents,
    ':id'=>$id
]);

echo json_encode(['success'=>true]);
