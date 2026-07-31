<?php
// error suppress & session start
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
session_start();

// Upload directories
$photo_dir = __DIR__ . '/uploads/photos/';
$doc_dir = __DIR__ . '/uploads/docs/';


// Ensure folders exist
if (!file_exists($photo_dir)) mkdir($photo_dir, 0777, true);
if (!file_exists($doc_dir)) mkdir($doc_dir, 0777, true);

// Include TCPDF
require_once __DIR__ . '/../tcpdf/tcpdf.php';


// Check form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $data = $_POST;

    // Handle photo upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        $photo_file = uniqid() . '_' . basename($_FILES['photo']['name']);
        $photo_path = $photo_dir . $photo_file;

        // Convert transparent PNG to JPG
        $photo_tmp = $_FILES['photo']['tmp_name'];
        $img_info = getimagesize($photo_tmp);
        if ($img_info['mime'] == 'image/png') {
            $img = imagecreatefrompng($photo_tmp);
            $bg = imagecreatetruecolor(imagesx($img), imagesy($img));
            $white = imagecolorallocate($bg, 255, 255, 255);
            imagefill($bg, 0, 0, $white);
            imagecopy($bg, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
            imagejpeg($bg, $photo_path, 90);
            imagedestroy($img);
            imagedestroy($bg);
        } else {
            move_uploaded_file($photo_tmp, $photo_path);
        }
        $data['photo'] = $photo_file;
    } else {
        $data['photo'] = null;
    }

    // Handle document upload
    if (isset($_FILES['documents']) && $_FILES['documents']['error'] == 0) {
        $doc_file = uniqid() . '_' . basename($_FILES['documents']['name']);
        move_uploaded_file($_FILES['documents']['tmp_name'], $doc_dir . $doc_file);
        $data['documents'] = $doc_file;
    } else {
        $data['documents'] = null;
    }

    $_SESSION['form_data'] = $data;

    // Generate PDF
    $pdf = new TCPDF();
    $pdf->SetCreator('BM Union School');
    $pdf->SetTitle('Admission Form');
    $pdf->AddPage();

    $html = '<style>
    .card {border:2px solid #007bff;border-radius:12px;padding:15px;background:#f8f9fa;font-family:dejavusans;}
    .card-header {text-align:center;font-size:18pt;font-weight:bold;color:#fff;background:#007bff;padding:8px;border-radius:10px 10px 0 0;}
    .card-subtitle {text-align:center;font-size:12pt;margin-bottom:15px;color:#555;}
    .student-info {display:flex;align-items:flex-start;margin-top:10px;}
    .photo-frame {border:2px solid #007bff;width:120px;height:140px;text-align:center;margin-right:15px;}
    .photo-frame img {width:100%;height:100%;object-fit:cover;}
    .info-table {width:100%;font-size:11pt;}
    .info-table td {padding:3px;vertical-align:top;}
    .section-title {font-size:13pt;font-weight:bold;margin-top:15px;color:#007bff;}
    </style>';

    $html .= '<div class="card">';
    $html .= '<div class="card-header">BM Union School and College</div>';
    $html .= '<div class="card-subtitle">Bandar Narayanganj / Admission Form - 2026</div>';
    $html .= '<p><strong>Application No:</strong> ' . htmlspecialchars($data['application_no']) . '</p>';

    $html .= '<div class="student-info">';
    $html .= '<div class="photo-frame">';
    if (!empty($data['photo']) && file_exists($photo_dir.$data['photo'])) {
        $html .= '<img src="'.$photo_dir.$data['photo'].'" />';
    } else {
        $html .= '<span>No Photo</span>';
    }
    $html .= '</div>';

    $html .= '<div><table class="info-table">';
    $fields = [
        'Student Name (EN)' => 'student_name_en',
        'Father Name (EN)' => 'father_name_en',
        'Mother Name (EN)' => 'mother_name_en',
        'NID' => 'nid',
        'Birth Reg No' => 'birth_registration_no',
        'Nationality' => 'nationality',
        'Religion' => 'religion',
        'Date of Birth' => 'dob',
        'Permanent Address' => 'permanent_address',
        'Present Address' => 'present_address',
        'Guardian Mobile' => 'guardian_mobile'
    ];
    foreach ($fields as $label => $key) {
        $html .= '<tr><td><strong>'.$label.':</strong></td><td>'.htmlspecialchars($data[$key]).'</td></tr>';
    }
    $html .= '</table></div></div>';

    $html .= '<div class="section-title">Guardian Info</div>';
    $html .= '<p>
        Name: '.htmlspecialchars($data['guardian_name']).'<br>
        Mobile: '.htmlspecialchars($data['guardian_mobile']).'<br>
        Occupation: '.htmlspecialchars($data['guardian_occupation']).'<br>
        Permanent Address: '.htmlspecialchars($data['guardian_permanent_address']).'<br>
        Present Address: '.htmlspecialchars($data['guardian_present_address']).'
    </p>';

    $html .= '<div class="section-title">Previous Study</div>';
    $html .= '<p>
        5th Grade: Roll '.htmlspecialchars($data['fifth_grade_roll']).' / Session '.htmlspecialchars($data['fifth_grade_session']).' / Grade '.htmlspecialchars($data['fifth_grade_grade']).' / Marks '.htmlspecialchars($data['fifth_grade_marks']).' / School '.htmlspecialchars($data['fifth_school_name']).'
    </p>';
    $html .= '<p>
        Previous Class: Grade '.htmlspecialchars($data['prev_class_grade']).' / Marks '.htmlspecialchars($data['prev_class_marks']).' / Session '.htmlspecialchars($data['prev_class_session']).' / School '.htmlspecialchars($data['prev_school_name']).'
    </p>';

    $html .= '<div class="section-title">Documents</div>';
    if(!empty($data['documents']) && file_exists($doc_dir.$data['documents'])){
        $html .= '<p><a href="'.$doc_dir.$data['documents'].'">Download Documents</a></p>';
    } else {
        $html .= '<p>No Documents</p>';
    }
    $html .= '</div>';

    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Output("admission_form_".htmlspecialchars($data['application_no']).".pdf", "I");
    exit;

} else {
    die("No form submission detected.");
}
?>
