<?php
session_start();

// ১. ডাটাবেজ কনফিগ এবং হেডার ফাইল
// আপনার ফোল্ডার স্ট্রাকচার অনুযায়ী পাথ ঠিক আছে কিনা দেখে নিবেন
require '../config_fees.php'; 
require '../header01.php'; 

// ডিফল্ট ভেরিয়েবল
$total_students = 0;
$monthly_collection = 0;
$today_collection = 0;
$total_due = 0;
$recent_payments = [];

try {
    // ---------------------------------------------------
    // ১. মোট শিক্ষার্থী (Active Students)
    // ---------------------------------------------------
    $stmt1 = $pdo_finance->query("SELECT COUNT(*) FROM school_finance.fees_management");
    $total_students = $stmt1->fetchColumn();


    // ---------------------------------------------------
    // ২. চলতি মাসের আদায় (Monthly Collection) - Payment Records থেকে
    // ---------------------------------------------------
    $stmt2 = $pdo_finance->prepare("
        SELECT SUM(amount) FROM school_finance.payment_records 
        WHERE MONTH(payment_date) = MONTH(CURRENT_DATE()) 
        AND YEAR(payment_date) = YEAR(CURRENT_DATE())
    ");
    $stmt2->execute();
    $monthly_collection = $stmt2->fetchColumn() ?: 0;


    // ---------------------------------------------------
    // ৩. আজকের আদায় (Today's Collection) - Live
    // ---------------------------------------------------
    $stmt3 = $pdo_finance->prepare("
        SELECT SUM(amount) FROM school_finance.payment_records 
        WHERE DATE(payment_date) = CURDATE()
    ");
    $stmt3->execute();
    $today_collection = $stmt3->fetchColumn() ?: 0;


    // ---------------------------------------------------
    // ৪. মোট বকেয়া (Total Due) - সব কলামের যোগফল
    // ---------------------------------------------------
    // বি:দ্র: `dec` সহ সব কলামের নাম ব্যাকটিক (`) দিয়ে নিরাপদ করা হয়েছে
    $sql_due = "SELECT SUM(
        `jan` + `feb` + `mar` + `apr` + `may` + `jun` + `jul` + `aug` + `sep` + `oct` + `nov` + `dec` + 
        `exam_1st_eval` + `exam_2nd_eval` + `exam_half_yearly` + `exam_yearly` + 
        `attendance_fine` + `others_fee`
    ) FROM school_finance.fees_management";
    
    $stmt4 = $pdo_finance->query($sql_due);
    $total_due = $stmt4->fetchColumn() ?: 0;


    // ---------------------------------------------------
    // ৫. সাম্প্রতিক ৫টি পেমেন্ট (Recent Transactions)
    // ---------------------------------------------------
    $stmt5 = $pdo_finance->query("
        SELECT p.*, f.student_name, f.class 
        FROM school_finance.payment_records p
        JOIN school_finance.fees_management f ON p.student_id = f.student_id
        ORDER BY p.id DESC LIMIT 5
    ");
    $recent_payments = $stmt5->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    echo "<div class='alert alert-danger'>Database Error: " . $e->getMessage() . "</div>";
}

// সংখ্যা ফরম্যাট করার ফাংশন (Ex: 2500 -> 2.5k)
function format_currency($amount) {
    if ($amount >= 1000) {
        return '৳' . number_format($amount / 1000, 1) . 'k';
    }
    return '৳' . number_format($amount);
}
?>

<div class="container-fluid py-4">
    
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-chart-line me-2"></i>ফিন্যান্সিয়াল ওভারভিউ</h1>
        <button onclick="window.print()" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
            <i class="fas fa-print fa-sm text-white-50"></i> প্রিন্ট রিপোর্ট
        </button>
    </div>

    <div class="row">

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2" style="border-left: 5px solid #4e73df;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">মোট শিক্ষার্থী</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($total_students); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-graduate fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2" style="border-left: 5px solid #1cc88a;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">আদায় (<?php echo date('M'); ?>)</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo format_currency($monthly_collection); ?></div>
                            <small class="text-muted">বর্তমান মাসের মোট সংগ্রহ</small>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-hand-holding-usd fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2" style="border-left: 5px solid #36b9cc;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">আজকের আদায়</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($today_collection); ?></div>
                            <small class="text-muted">লাইভ পেমেন্ট আপডেট</small>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-coins fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2" style="border-left: 5px solid #e74a3b;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">মোট বকেয়া</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo format_currency($total_due); ?></div>
                            <small class="text-muted">সকল ছাত্রের মোট পাওনা</small>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-exclamation-triangle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">সাম্প্রতিক পেমেন্ট তালিকা (সর্বশেষ ৫টি)</h6>
            <a href="payment_history.php" class="btn btn-sm btn-secondary">সব দেখুন</a>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" width="100%" cellspacing="0">
                    <thead class="bg-light text-dark">
                        <tr>
                            <th>তারিখ</th>
                            <th>শিক্ষার্থী (ID)</th>
                            <th>শ্রেণি</th>
                            <th>ফি বিবরণ</th>
                            <th>অ্যামাউন্ট</th>
                            <th>স্ট্যাটাস</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(!empty($recent_payments)): foreach($recent_payments as $pay): ?>
                        <tr>
                            <td><?php echo date('d M Y, h:i A', strtotime($pay['payment_date'])); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($pay['student_name']); ?></strong><br>
                                <small class="text-muted">ID: <?php echo $pay['student_id']; ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($pay['class']); ?></td>
                            <td><span class="badge bg-secondary"><?php echo strtoupper($pay['fee_head']); ?></span></td>
                            <td class="font-weight-bold text-primary">৳<?php echo number_format($pay['amount']); ?></td>
                            <td><span class="badge bg-success">Paid</span></td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">কোনো পেমেন্ট রেকর্ড পাওয়া যায়নি।</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<?php require '../footer_admin.php'; ?>