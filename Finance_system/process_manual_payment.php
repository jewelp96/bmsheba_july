<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'config_fees.php'; 

// এসএমএস পাঠানোর ফাংশন (BulkSMSBD API)
function sendSMS($number, $message) {
    $api_key = "jTwFY0duEJSLBIXQpnbi"; 
    $senderid = "8809617623972";      
    $url = "http://bulksmsbd.net/api/smsapi";

    $data = [
        "api_key"  => $api_key,
        "senderid" => $senderid,
        "number"   => $number,
        "message"  => $message
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 
    $response = curl_exec($ch); // এপিআই রেসপন্স
    curl_close($ch);
    
    return $response;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $student_id   = htmlspecialchars(trim($_POST['student_id']));
    $method       = htmlspecialchars($_POST['method']);
    $ref_id       = htmlspecialchars($_POST['ref_id']); 
    $total_amount = isset($_POST['total_amount']) ? $_POST['total_amount'] : 0;
    $year         = date('Y');

    try {
        // ১. JOIN Query: ফিন্যান্স এবং অ্যাটেনডেন্স ডাটাবেস থেকে তথ্য আনা
        // নিশ্চিত করুন আপনার attendance ডাটাবেস এবং students টেবিল এই নামেই আছে
        $stmt_check = $pdo_finance->prepare("
            SELECT f.*, s.parent_phone 
            FROM fees_management f
            LEFT JOIN attendance.students s ON f.student_id = s.id 
            WHERE f.student_id = :sid AND f.academic_year = :year
        ");
        $stmt_check->execute([':sid' => $student_id, ':year' => $year]);
        $data = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$data) {
            die("Error: শিক্ষার্থীর তথ্য ডাটাবেসে পাওয়া যায়নি। আইডি চেক করুন।");
        }

        // পেমেন্ট ডিটেইলস তৈরি
        $details_list = [];
        $month_map = ['jan'=>'Jan','feb'=>'Feb','mar'=>'Mar','apr'=>'Apr','may'=>'May','jun'=>'Jun','jul'=>'Jul','aug'=>'Aug','sep'=>'Sep','oct'=>'Oct','nov'=>'Nov','dec'=>'Dec'];
        foreach ($month_map as $key => $name) {
            $col = $key . "_salary";
            if (isset($data[$col]) && $data[$col] > 0) $details_list[] = "$name: " . $data[$col];
        }
        $payment_details = implode(", ", $details_list);

        // ২. ডাটাবেস আপডেট (ট্রানজেকশন)
        $pdo_finance->beginTransaction();

        $sql_update = "UPDATE fees_management SET 
                jan_salary=0, feb_salary=0, mar_salary=0, apr_salary=0, may_salary=0, jun_salary=0, 
                jul_salary=0, aug_salary=0, sep_salary=0, oct_salary=0, nov_salary=0, dec_salary=0,
                exam_1st_eval=0, exam_2nd_eval=0, exam_half_yearly=0, exam_yearly=0, 
                others_fee=0, attendance_fine=0
                WHERE student_id = :sid AND academic_year = :year";
        
        $pdo_finance->prepare($sql_update)->execute([':sid' => $student_id, ':year' => $year]);

        $log_sql = "INSERT INTO payment_logs (student_id, amount, details, payment_method, trx_id) VALUES (?, ?, ?, ?, ?)";
        $pdo_finance->prepare($log_sql)->execute([$student_id, $total_amount, $payment_details, $method, $ref_id]);

        $pdo_finance->commit();

        // --- ৩. এসএমএস পাঠানোর উন্নত লজিক ---
        $mobile = trim($data['parent_phone'] ?? ''); 

        if (!empty($mobile)) {
            // নম্বর ফরম্যাট ঠিক করা (যেমন: ০১৮... থেকে ৮৮০১৮...)
            if (strlen($mobile) == 11 && substr($mobile, 0, 1) == '0') {
                $mobile = "88" . $mobile;
            }

            $sms_text = "Priy Obhibhabok, BM UNION SCHOOL-e ID: $student_id er fee babor $total_amount taka joma hoyeche. TrxID: $ref_id. Dhonyobad.";
            
            // এসএমএস পাঠিয়ে রেসপন্স চেক করা
            $api_response = sendSMS($mobile, $sms_text);
            
            // রেসপন্স লগ করতে চাইলে (debugging এর জন্য)
            // error_log("SMS Response: " . $api_response);
        }

        echo "<script>
                alert('পেমেন্ট সফলভাবে সম্পন্ন হয়েছে!');
                window.location.href = 'view_receipt.php?student_id=$student_id&trx=$ref_id';
              </script>";
        exit;

    } catch (Exception $e) {
        if ($pdo_finance->inTransaction()) $pdo_finance->rollBack();
        die("ভুল হয়েছে: " . $e->getMessage());
    }
}
?>