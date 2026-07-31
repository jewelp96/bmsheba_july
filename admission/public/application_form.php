<?php
ob_start();
session_start();
require_once __DIR__ . '/../config/database.php';

// ==========================================
// SSLCOMMERZ CONFIGURATION (TEST/SANDBOX)
// ==========================================
$store_id = "testbox";       // আপনার স্যান্ডবক্স স্টোর আইডি
$store_passwd = "qwerty";    // আপনার স্যান্ডবক্স পাসওয়ার্ড
$amount = 2000;               // ফিস (টাকা)
$currency = "BDT";
// ==========================================

function generateApplicationNo($pdo) {
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM students");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $nextId = $row['max_id'] ? $row['max_id'] + 1 : 1;
    return "ADM" . date("Y") . str_pad($nextId, 4, "0", STR_PAD_LEFT);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    $app_no = generateApplicationNo($pdo);
    
    // ১. ফাইল আপলোড
    $photoName = '';
    $docName = '';
    
    $uploadDirPhoto = __DIR__ . '/uploads/photos/'; 
    $uploadDirDocs = __DIR__ . '/uploads/documents/';
    
    if (!file_exists($uploadDirPhoto)) @mkdir($uploadDirPhoto, 0777, true);
    if (!file_exists($uploadDirDocs)) @mkdir($uploadDirDocs, 0777, true);

    if (!empty($_FILES['photo']['name'])) {
        $photoName = time() . '_P_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $_FILES['photo']['name']);
        move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDirPhoto . $photoName);
    }
    if (!empty($_FILES['documents']['name'])) {
        $docName = time() . '_D_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $_FILES['documents']['name']);
        move_uploaded_file($_FILES['documents']['tmp_name'], $uploadDirDocs . $docName);
    }

    try {
        $pdo->beginTransaction();

        // ২. ডাটাবেসে ইনসার্ট (পেমেন্ট স্ট্যাটাস 'Pending')
        $sql = "INSERT INTO students (
            application_no, student_name_en, father_name_en, mother_name_en, nid, permanent_address, present_address,
            birth_registration_no, nationality, religion, dob, guardian_name, guardian_permanent_address,
            guardian_present_address, guardian_occupation, guardian_mobile, fifth_grade_roll, fifth_grade_session,
            fifth_grade_grade, fifth_grade_marks, fifth_school_name, prev_class_session, prev_class_grade,
            prev_class_marks, prev_school_name, photo, documents, 
            status, payment_status, created_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
            'Pending', 'Pending', NOW()
        )";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $app_no, $_POST['student_name_en'] ?? '', $_POST['father_name_en'] ?? '', $_POST['mother_name_en'] ?? '',
            $_POST['nid'] ?? '', $_POST['permanent_address'] ?? '', $_POST['present_address'] ?? '',
            $_POST['birth_registration_no'] ?? '', $_POST['nationality'] ?? '', $_POST['religion'] ?? '',
            $_POST['dob'] ?? '', $_POST['guardian_name'] ?? '', $_POST['guardian_permanent_address'] ?? '',
            $_POST['guardian_present_address'] ?? '', $_POST['guardian_occupation'] ?? '', $_POST['guardian_mobile'] ?? '',
            $_POST['fifth_grade_roll'] ?? '', $_POST['fifth_grade_session'] ?? '', $_POST['fifth_grade_grade'] ?? '',
            $_POST['fifth_grade_marks'] ?? '', $_POST['fifth_school_name'] ?? '', $_POST['prev_class_session'] ?? '',
            $_POST['prev_class_grade'] ?? '', $_POST['prev_class_marks'] ?? '', $_POST['prev_school_name'] ?? '',
            $photoName, $docName
        ]);

        $adm_id = $pdo->lastInsertId();
        $pdo->commit();

        // ৩. SSLCommerz এ রিডাইরেক্ট
        $post_data = array();
        $post_data['store_id'] = $store_id;
        $post_data['store_passwd'] = $store_passwd;
        $post_data['total_amount'] = $amount;
        $post_data['currency'] = $currency;
        $post_data['tran_id'] = $app_no;
        
        // 🔴🔴🔴 পরিবর্তন করা হয়েছে (attendancesystem -> bmsheba) 🔴🔴🔴
        $post_data['success_url'] = "http://localhost/bmsheba/admission/public/payment_success.php";
        $post_data['fail_url'] = "http://localhost/bmsheba/admission/public/payment_fail.php";
        $post_data['cancel_url'] = "http://localhost/bmsheba/admission/public/payment_fail.php";
        // 🔴🔴🔴---------------------------------------------🔴🔴🔴
        
        $post_data['cus_name'] = $_POST['student_name_en'];
        $post_data['cus_email'] = "student@example.com";
        $post_data['cus_add1'] = "Dhaka";
        $post_data['cus_city'] = "Dhaka";
        $post_data['cus_state'] = "Dhaka";
        $post_data['cus_postcode'] = "1000";
        $post_data['cus_country'] = "Bangladesh";
        $post_data['cus_phone'] = $_POST['guardian_mobile'];
        $post_data['shipping_method'] = "NO";
        $post_data['product_name'] = "Admission Fee";
        $post_data['product_category'] = "Education";
        $post_data['product_profile'] = "general";

        $handle = curl_init();
        curl_setopt($handle, CURLOPT_URL, "https://sandbox.sslcommerz.com/gwprocess/v4/api.php" );
        curl_setopt($handle, CURLOPT_TIMEOUT, 30);
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 30);
        curl_setopt($handle, CURLOPT_POST, 1 );
        curl_setopt($handle, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, FALSE);

        $content = curl_exec($handle );
        $code = curl_getinfo($handle, CURLINFO_HTTP_CODE);

        if($code == 200 && !( curl_errno($handle))) {
            $sslcz = json_decode($content, true );
            if(isset($sslcz['GatewayPageURL']) && $sslcz['GatewayPageURL']!="" ) {
                header("Location: ". $sslcz['GatewayPageURL']);
                exit;
            } else {
                echo "SSLCommerz Error: JSON Data parsing error!";
            }
        } else {
            echo "FAILED TO CONNECT WITH SSLCOMMERZ API";
        }

    } catch (Exception $e) {
        $pdo->rollBack();
        die("Error: " . $e->getMessage());
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Admission Form</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container my-5">
    <h2 class="mb-4 text-center">Admission Form - <?= date('Y') ?></h2>
    <form action="" method="post" enctype="multipart/form-data" class="bg-white p-4 rounded shadow">
        <h4 class="bg-secondary text-white p-2">Student Information</h4>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label">Student Name</label><input type="text" name="student_name_en" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">Guardian Mobile (Password)</label><input type="text" name="guardian_mobile" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">Father's Name</label><input type="text" name="father_name_en" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">Mother's Name</label><input type="text" name="mother_name_en" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">NID</label><input type="text" name="nid" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">DOB</label><input type="date" name="dob" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Permanent Address</label><input type="text" name="permanent_address" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Present Address</label><input type="text" name="present_address" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Birth Registration No</label><input type="text" name="birth_registration_no" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Nationality</label><input type="text" name="nationality" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Religion</label><input type="text" name="religion" class="form-control"></div>
        </div>
        <h4 class="bg-secondary text-white p-2">Guardian Information</h4>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label">Guardian Name</label><input type="text" name="guardian_name" class="form-control" ></div>
            <div class="col-md-6"><label class="form-label">Permanent Address</label><input type="text" name="guardian_permanent_address" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Present Address</label><input type="text" name="guardian_present_address" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Occupation</label><input type="text" name="guardian_occupation" class="form-control"></div>
        </div>
        <h4 class="bg-secondary text-white p-2">Previous Class Info</h4>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label">5th Roll</label><input type="text" name="fifth_grade_roll" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">5th Session</label><input type="text" name="fifth_grade_session" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">5th Grade</label><input type="text" name="fifth_grade_grade" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">5th Marks</label><input type="text" name="fifth_grade_marks" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">5th School</label><input type="text" name="fifth_school_name" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Previous Session</label><input type="text" name="prev_class_session" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Previous Grade</label><input type="text" name="prev_class_grade" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Previous Marks</label><input type="text" name="prev_class_marks" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Previous School</label><input type="text" name="prev_school_name" class="form-control"></div>
        </div>
        <h4 class="bg-secondary text-white p-2">Uploads</h4>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label">Photo</label><input type="file" name="photo" class="form-control" accept="image/*" required></div>
            <div class="col-md-6"><label class="form-label">Document</label><input type="file" name="documents" class="form-control"></div>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-3 fs-4">Pay 2000 TK & Submit</button>
    </form>
</div>
</body>
</html>