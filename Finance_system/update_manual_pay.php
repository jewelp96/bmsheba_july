<?php
// ১. এরর রিপোর্টিং অন
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// ২. পাথ চেক করুন (config_fees.php একই ফোল্ডারে থাকলে)
if (file_exists('config_fees.php')) {
    require 'config_fees.php';
} else {
    die("Error: config_fees.php ফাইলটি খুঁজে পাওয়া যায়নি।");
}

$message = "";

// ৩. পেমেন্ট প্রসেস করা (টাকা জমা নেওয়া)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['pay_now'])) {
    $student_id = $_POST['student_id'];
    $fee_type = $_POST['fee_type']; 
    $amount_to_pay = (float)$_POST['amount'];

    if (!empty($student_id) && !empty($fee_type)) {
        try {
            // লেনদেন নিরাপদ করতে Transaction শুরু করা
            $pdo_finance->beginTransaction();

            // ক. বকেয়া আপডেট (০ করে দেওয়া)
            $sql = "UPDATE fees_management SET $fee_type = 0 WHERE student_id = :sid";
            $stmt = $pdo_finance->prepare($sql);
            $stmt->execute([':sid' => $student_id]);

            // খ. ট্রানজেকশন টেবিলে রেকর্ড জমা করা
            $log_sql = "INSERT INTO transactions (student_id, fee_type, amount, method, payment_date) 
                        VALUES (:sid, :type, :amt, 'Cash', NOW())";
            $log_stmt = $pdo_finance->prepare($log_sql);
            $log_stmt->execute([
                ':sid' => $student_id, 
                ':type' => $fee_type, 
                ':amt' => $amount_to_pay
            ]);

            // শেষ ট্রানজেকশন আইডি নেওয়া (রিসিটের জন্য)
            $last_id = $pdo_finance->lastInsertId();

            // সব ঠিক থাকলে ডাটা সেভ করা
            $pdo_finance->commit();

            $message = "<div class='alert alert-success shadow-lg border-0'>
                            <div class='d-flex align-items-center'>
                                <i class='fas fa-check-circle fa-2x me-3'></i>
                                <div>
                                    <h6 class='mb-0 fw-bold'>পেমেন্ট সফল হয়েছে!</h6>
                                    <small>৳$amount_to_pay জমা নেওয়া হয়েছে।</small>
                                </div>
                                <a href='receipt.php?id=$last_id' target='_blank' class='btn btn-dark btn-sm ms-auto'>
                                    <i class='fas fa-print me-1'></i> রিসিট প্রিন্ট
                                </a>
                            </div>
                        </div>";
        } catch (PDOException $e) {
            $pdo_finance->rollBack(); // সমস্যা হলে আগের অবস্থায় ফিরে যাওয়া
            $message = "<div class='alert alert-danger'>❌ ভুল হয়েছে: " . $e->getMessage() . "</div>";
        }
    } else {
        $message = "<div class='alert alert-warning'>⚠ দয়া করে আইডি এবং ফির ধরণ সঠিকভাবে দিন।</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অফিস ক্যাশ কাউন্টার</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background: #f0f2f5; font-family: 'Segoe UI', sans-serif; }
        .payment-card { border-radius: 15px; border: none; overflow: hidden; }
        .card-header { background: #0d6efd; color: white; font-weight: bold; }
        #due_info_box { display: none; transition: 0.3s; background: #fffde7; border-left: 5px solid #fbc02d; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card payment-card shadow-lg">
                <div class="card-header text-center py-3">
                    <h5 class="mb-0"><i class="fas fa-university me-2"></i> অফিস ক্যাশ কাউন্টার</h5>
                </div>
                <div class="card-body p-4">
                    <?php echo $message; ?>

                    <div class="mb-4">
                        <label class="form-label fw-bold text-secondary">শিক্ষার্থীর আইডি লিখুন</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="fas fa-id-card text-primary"></i></span>
                            <input type="text" id="student_id_input" class="form-control" placeholder="যেমন: 2565">
                            <button class="btn btn-primary" type="button" id="checkBtn" onclick="checkDue()">Check Due</button>
                        </div>
                    </div>

                    <div id="due_info_box" class="p-3 mb-4 rounded shadow-sm">
                        <div class="d-flex align-items-center mb-2">
                            <div class="avatar me-2 bg-primary text-white rounded-circle p-2" style="width:35px; height:35px; display:flex; align-items:center; justify-content:center;">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div>
                                <h6 class="mb-0 fw-bold" id="res_name">---</h6>
                                <small class="text-muted" id="res_class">ক্লাস: ---</small>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between mt-2 pt-2 border-top">
                            <span class="text-secondary">মোট বকেয়া:</span>
                            <span class="fw-bold text-danger" id="res_due">৳ ০.০০</span>
                        </div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="student_id" id="final_sid">
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold text-secondary">ফির ধরণ</label>
                            <select name="fee_type" class="form-select" required>
                                <option value="">নির্বাচন করুন...</option>
                                <option value="jan">জানুয়ারি বেতন</option>
                                <option value="feb">ফেব্রুয়ারি বেতন</option>
                                <option value="mar">মার্চ বেতন</option>
                                <option value="apr">এপ্রিল বেতন</option>
                                <option value="may">মে বেতন</option>
                                <option value="jun">জুন বেতন</option>
                                <option value="jul">জুলাই বেতন</option>
                                <option value="aug">আগস্ট বেতন</option>
                                <option value="sep">সেপ্টেম্বর বেতন</option>
                                <option value="oct">অক্টোবর বেতন</option>
                                <option value="nov">নভেম্বর বেতন</option>
                                <option value="dec">ডিসেম্বর বেতন</option>
                                <option value="attendance_fine">অনুপস্থিতি জরিমানা</option>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold text-secondary">টাকার পরিমাণ</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white">৳</span>
                                <input type="number" name="amount" class="form-control" placeholder="0.00" required>
                            </div>
                        </div>

                        <button type="submit" name="pay_now" class="btn btn-success btn-lg w-100 shadow-sm rounded-pill">
                            <i class="fas fa-check-circle me-2"></i> পেমেন্ট নিশ্চিত করুন
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function checkDue() {
    const sid = document.getElementById('student_id_input').value;
    const btn = document.getElementById('checkBtn');
    
    if(!sid) {
        alert("অনুগ্রহ করে আইডি লিখুন!");
        return;
    }

    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    btn.disabled = true;

    fetch('fetch_due_logic.php?sid=' + sid)
    .then(response => response.json())
    .then(data => {
        btn.innerHTML = 'Check Due';
        btn.disabled = false;

        if(data.success) {
            document.getElementById('due_info_box').style.display = 'block';
            document.getElementById('res_name').innerText = data.name;
            document.getElementById('res_class').innerText = "ক্লাস: " + data.class;
            document.getElementById('res_due').innerText = "৳ " + data.total_due;
            document.getElementById('final_sid').value = sid; 
        } else {
            alert(data.message || "শিক্ষার্থী পাওয়া যায়নি!");
            document.getElementById('due_info_box').style.display = 'none';
        }
    })
    .catch(err => {
        btn.innerHTML = 'Check Due';
        btn.disabled = false;
        alert("সার্ভারে সমস্যা হচ্ছে!");
        console.error(err);
    });
}
</script>

</body>
</html>