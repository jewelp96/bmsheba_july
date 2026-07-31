<?php
session_start();
// ১. কনফিগ ফাইল কল করুন (পাথ আপনার ফোল্ডার স্ট্রাকচার অনুযায়ী)
require '../config_fees.php';

// ২. নির্দিষ্ট তারিখ ফিল্টার (ডিফল্ট আজকের তারিখ)
$target_date = isset($_GET['report_date']) ? $_GET['report_date'] : date('Y-m-d');

try {
    // ৩. orders টেবিল থেকে ডাটা নেওয়া (যেখানে status = 'Success')
    // বি:দ্র: স্ক্রিনশটে তারিখের কলাম দেখা যাচ্ছে না, সাধারণত এটি 'order_date' বা 'created_at' হয়। 
    // আমি এখানে 'order_date' ব্যবহার করেছি। যদি এরর আসে তবে আপনার ডাটাবেসে তারিখের কলামের নামটি চেক করে এখানে বসিয়ে দিন।
    
    $sql = "SELECT * FROM school_finance.orders 
            WHERE status = 'Success' 
            AND DATE(order_date) = :t_date 
            ORDER BY id DESC";
            
    $stmt = $pdo_finance->prepare($sql);
    $stmt->execute([':t_date' => $target_date]);
    $collections = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ৪. লাইভ ক্যালকুলেশন (শুধুমাত্র অনলাইন)
    $total_cash = 0; // orders টেবিলে সাধারণত ক্যাশ থাকে না
    $total_online = 0;

    if ($collections) {
        foreach($collections as $c) {
            $total_online += (float)$c['amount'];
        }
    }

} catch (PDOException $e) {
    // যদি তারিখের কলাম না পায়, তবে তারিখ ছাড়া সব ডাটা দেখাবে (ফলব্যাক অপশন)
    if(strpos($e->getMessage(), "Unknown column 'order_date'") !== false){
        $stmt = $pdo_finance->prepare("SELECT * FROM school_finance.orders WHERE status = 'Success' ORDER BY id DESC");
        $stmt->execute();
        $collections = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $error_msg = "সতর্কতা: তারিখ ফিল্টার কাজ করছে না কারণ ডাটাবেসে ডেট কলাম পাওয়া যায়নি। সব রেকর্ড দেখানো হচ্ছে।";
        
        // রিক্যালকুলেট
        $total_online = 0;
        foreach($collections as $c) { $total_online += (float)$c['amount']; }
    } else {
        die("<div class='alert alert-danger'>Database Error: " . $e->getMessage() . "</div>");
    }
}

require '../header01.php';
?>

<div class="container py-4">
    
    <?php if(isset($error_msg)) echo "<div class='alert alert-warning'>$error_msg</div>"; ?>

    <div class="row mb-4 align-items-center">
        <div class="col-md-6">
            <h4 class="fw-bold text-dark"><i class="fas fa-chart-line me-2 text-primary"></i> অনলাইন পেমেন্ট রিপোর্ট (Gateway)</h4>
        </div>
        <div class="col-md-6 text-md-end">
            <form method="GET" class="d-flex justify-content-md-end gap-2">
                <input type="date" name="report_date" class="form-control w-auto shadow-sm" value="<?php echo $target_date; ?>">
                <button type="submit" class="btn btn-primary shadow-sm px-4">রিপোর্ট দেখুন</button>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4 text-center">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm text-white p-4 rounded-4" style="background: linear-gradient(45deg, #36b9cc, #1a8a97);">
                <small class="text-uppercase opacity-75 fw-bold">আজকের অনলাইন কালেকশন</small>
                <h2 class="fw-bold mb-0 mt-2">৳<?php echo number_format($total_online, 0); ?></h2>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm text-white p-4 rounded-4" style="background: linear-gradient(45deg, #1cc88a, #13855c);">
                <small class="text-uppercase opacity-75 fw-bold">সর্বমোট সফল পেমেন্ট</small>
                <h2 class="fw-bold mb-0 mt-2">৳<?php echo number_format($total_online, 0); ?></h2>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr class="text-dark">
                            <th class="ps-4 py-3">শিক্ষার্থীর নাম</th>
                            <th>মোবাইল ও ইমেইল</th>
                            <th>স্ট্যাটাস</th>
                            <th>ট্রানজেকশন আইডি</th>
                            <th class="text-end pe-4">পরিমাণ (৳)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(!empty($collections)): foreach($collections as $row): ?>
                        <tr>
                            <td class="ps-4">
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($row['name']); ?></div>
                                <small class="text-muted"><i class="fas fa-map-marker-alt me-1"></i><?php echo htmlspecialchars($row['address'] ?? 'N/A'); ?></small>
                            </td>
                            <td>
                                <div class="small fw-bold text-dark"><?php echo htmlspecialchars($row['phone']); ?></div>
                                <div class="small text-muted"><?php echo htmlspecialchars($row['email']); ?></div>
                            </td>
                            <td>
                                <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill">
                                    <?php echo htmlspecialchars($row['status']); ?>
                                </span>
                            </td>
                            <td><code class="small text-primary bg-light px-2 py-1 rounded"><?php echo htmlspecialchars($row['transaction_id']); ?></code></td>
                            <td class="text-end pe-4 fw-bold text-primary">
                                ৳<?php echo number_format($row['amount'], 2); ?>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fas fa-inbox fa-2x mb-3 d-block opacity-50"></i>
                                এই তারিখে কোনো সফল অনলাইন পেমেন্ট রেকর্ড পাওয়া যায়নি।
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require '../footer_admin.php'; ?>