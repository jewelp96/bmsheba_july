<?php
require_once __DIR__ . '/../config/database.php';
$id = $_GET['id'] ?? 0;
if(!$id) exit('Invalid ID');

$stmt = $pdo->prepare("SELECT * FROM students WHERE id=:id");
$stmt->execute([':id'=>$id]);
$app = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$app) exit('Applicant not found');
?>

<div class="row g-3">
    <input type="hidden" name="id" value="<?= $app['id'] ?>">
    <div class="col-md-6">
        <label class="form-label">Student Name</label>
        <input type="text" name="student_name_en" class="form-control" value="<?= htmlspecialchars($app['student_name_en']) ?>">
    </div>
    <div class="col-md-6">
        <label class="form-label">Father Name</label>
        <input type="text" name="father_name_en" class="form-control" value="<?= htmlspecialchars($app['father_name_en']) ?>">
    </div>
    <div class="col-md-6">
        <label class="form-label">Mother Name</label>
        <input type="text" name="mother_name_en" class="form-control" value="<?= htmlspecialchars($app['mother_name_en']) ?>">
    </div>
    <div class="col-md-6">
        <label class="form-label">Guardian Mobile</label>
        <input type="text" name="guardian_mobile" class="form-control" value="<?= htmlspecialchars($app['guardian_mobile']) ?>">
    </div>
    <div class="col-md-6">
        <label class="form-label">Photo</label>
        <input type="file" name="photo" class="form-control">
        <?php if($app['photo'] && file_exists(__DIR__.'/../public/uploads/photos/'.$app['photo'])): ?>
            <img src="<?= '../public/uploads/photos/'.$app['photo'] ?>" class="mt-2" style="max-width:80px;">
        <?php endif; ?>
    </div>
    <div class="col-md-6">
        <label class="form-label">Documents</label>
        <input type="file" name="documents" class="form-control">
        <?php if($app['documents'] && file_exists(__DIR__.'/../public/uploads/documents/'.$app['documents'])): ?>
            <a href="<?= '../public/uploads/documents/'.$app['documents'] ?>" target="_blank">View</a>
        <?php endif; ?>
    </div>
</div>
