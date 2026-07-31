<?php
function uploadFile($file, $allowedTypes = ['jpg','jpeg','png','pdf'], $maxSizeMB = 2, $uploadDir="../public/uploads/") {
    if($file['error'] !== UPLOAD_ERR_OK) return false;

    $fileName = time() . '_' . basename($file['name']);
    $targetFile = $uploadDir . $fileName;
    $fileType = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
    $fileSizeMB = $file['size'] / (1024 * 1024);

    // Allowed type check
    if(!in_array($fileType, $allowedTypes)) return false;

    // Max size check
    if($fileSizeMB > $maxSizeMB) return false;

    if(move_uploaded_file($file['tmp_name'], $targetFile)) {
        return $fileName;
    }
    return false;
}
?>
