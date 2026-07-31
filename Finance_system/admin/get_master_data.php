<?php
/**
 * get_master_data.php
 * অ্যাডমিন প্যানেলের মাস্টার রিপোর্ট ডাটা প্রসেসিং
 */

error_reporting(0); 
header('Content-Type: application/json');

// ১. পাথ আপডেট: রুট ফোল্ডার থেকে কনফিগ ফাইল আনা
require '../config_fees.php';

try {
    // ২. ডাটাটেবল প্যারামিটার গ্রহণ
    $draw = isset($_POST['draw']) ? intval($_POST['draw']) : 1;
    $start = isset($_POST['start']) ? intval($_POST['start']) : 0;
    $length = isset($_POST['length']) ? intval($_POST['length']) : 10;
    $searchValue = isset($_POST['custom_search']) ? $_POST['custom_search'] : '';
    $classFilter = isset($_POST['class_filter']) ? $_POST['class_filter'] : '';

    // ৩. কুয়েরি ফিল্টার তৈরি
    $searchQuery = " WHERE 1=1 ";
    $params = [];

    if(!empty($searchValue)){
        $searchQuery .= " AND (f.student_id LIKE :s1 OR f.student_name LIKE :s2) ";
        $params[':s1'] = '%' . $searchValue . '%';
        $params[':s2'] = '%' . $searchValue . '%';
    }
    
    if(!empty($classFilter)){
        $searchQuery .= " AND f.class = :class ";
        $params[':class'] = $classFilter;
    }

    // ৪. মোট রেকর্ড সংখ্যা (সার্ভার সাইড প্রসেসিং)
    $countSql = "SELECT COUNT(*) AS allcount FROM school_finance.fees_management f" . $searchQuery;
    $stmtCount = $pdo_finance->prepare($countSql);
    $stmtCount->execute($params);
    $totalRecords = $stmtCount->fetchColumn();

    // ৫. মূল ডাটা ফেচ (JOIN কুয়েরি - Section এবং Name নিয়ে আসার জন্য)
    $dataSql = "SELECT f.*, s.section 
                FROM school_finance.fees_management AS f 
                LEFT JOIN attendance.students AS s ON f.student_id = s.id " 
                . $searchQuery . 
                " ORDER BY f.student_id ASC LIMIT :start, :length";
                
    $stmtData = $pdo_finance->prepare($dataSql);
    
    foreach($params as $key => $val) {
        $stmtData->bindValue($key, $val);
    }
    $stmtData->bindValue(':start', (int)$start, PDO::PARAM_INT);
    $stmtData->bindValue(':length', (int)$length, PDO::PARAM_INT);
    $stmtData->execute();
    
    $dataList = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    $data = array();

    // ৬. ডাটা লুপ এবং ফরম্যাটিং
    foreach ($dataList as $r) {
        // বকেয়া হিসাব করা
        $total_due = $r['jan'] + $r['feb'] + $r['mar'] + $r['apr'] + $r['may'] + $r['jun'] + 
                     $r['jul'] + $r['aug'] + $r['sep'] + $r['oct'] + $r['nov'] + $r['dec'] + 
                     $r['exam_1st_eval'] + $r['exam_2nd_eval'] + $r['exam_half_yearly'] + 
                     $r['exam_yearly'] + $r['attendance_fine'] + $r['others_fee'];

        $data[] = array(
            "0" => "<div class='student-info'>
                        <span class='name' style='font-weight:700; color:#2e3759; display:block;'>".$r['student_name']."</span>
                        <span class='id' style='font-size:11px; color:#858796;'>ID: ".$r['student_id']."</span>
                    </div>",
            "1" => "<span class='badge bg-light text-dark border'>".$r['class']."</span>",
            "2" => "<span class='badge bg-info text-dark'>".($r['section'] ?: 'N/A')."</span>",
            "3" => formatCell($r['jan']),
            "4" => formatCell($r['feb']),
            "5" => formatCell($r['mar']),
            "6" => formatCell($r['apr']),
            "7" => formatCell($r['may']),
            "8" => formatCell($r['jun']),
            "9" => formatCell($r['jul']),
            "10" => formatCell($r['aug']),
            "11" => formatCell($r['sep']),
            "12" => formatCell($r['oct']),
            "13" => formatCell($r['nov']),
            "14" => formatCell($r['dec']),
            "15" => formatCell($r['exam_1st_eval']),
            "16" => formatCell($r['exam_2nd_eval']),
            "17" => formatCell($r['exam_half_yearly']),
            "18" => formatCell($r['exam_yearly']),
            "19" => formatCell($r['attendance_fine']),
            "20" => formatCell($r['others_fee']),
            "21" => "<b style='color:#dc3545;'>৳" . number_format($total_due, 0) . "</b>"
        );
    }

    $response = array(
        "draw" => intval($draw),
        "iTotalRecords" => $totalRecords,
        "iTotalDisplayRecords" => $totalRecords,
        "aaData" => $data
    );

} catch (Exception $e) {
    $response = array(
        "error" => $e->getMessage(),
        "aaData" => []
    );
}

// সেল ফরম্যাটিং ফাংশন (Paid/Unpaid নির্ধারণ)
function formatCell($val) {
    if ($val <= 0) {
        return '<span style="color: #1cc88a; font-weight: 800; font-size: 11px;">PAID</span>';
    } else {
        return '<span style="color: #e74a3b; font-weight: 700;">' . number_format($val, 0) . '</span>';
    }
}

echo json_encode($response);
exit();
?>