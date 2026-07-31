<?php
session_start();
require '../config_fees.php'; 

$sid = $_GET['sid'] ?? '';

if (empty($sid)) {
    die("<div style='text-align:center; padding:50px; font-family:sans-serif;'>
            <h3 style='color:red;'>দুঃখিত! কোনো স্টুডেন্ট আইডি পাওয়া যায়নি।</h3>
         </div>");
}

try {
    // ১. প্রথমে শুধু ফিন্যান্স টেবিল থেকে ডাটা নেওয়া হচ্ছে
    $stmt = $pdo_finance->prepare("SELECT * FROM school_finance.fees_management WHERE student_id = ?");
    $stmt->execute([$sid]);
    $student_finance = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student_finance) {
        die("<h3 style='text-align:center; margin-top:50px; color:orange;'>শিক্ষার্থীর কোনো তথ্য পাওয়া যায়নি।</h3>");
    }

    // ২. অ্যাটেনডেন্স টেবিল থেকে ব্যক্তিগত তথ্য নেওয়া (কলাম এরর এড়াতে আলাদা কুয়েরি)
    $stmt_std = $pdo_finance->prepare("SELECT * FROM attendance.students WHERE id = ?");
    $stmt_std->execute([$sid]);
    $student_personal = $stmt_std->fetch(PDO::FETCH_ASSOC);

    // ৩. বকেয়া ক্যালকুলেশন
    $total_due = $student_finance['jan'] + $student_finance['feb'] + $student_finance['mar'] + $student_finance['apr'] + 
                 $student_finance['may'] + $student_finance['jun'] + $student_finance['jul'] + $student_finance['aug'] + 
                 $student_finance['sep'] + $student_finance['oct'] + $student_finance['nov'] + $student_finance['dec'] + 
                 $student_finance['exam_1st_eval'] + $student_finance['exam_2nd_eval'] + $student_finance['exam_half_yearly'] + 
                 $student_finance['exam_yearly'] + $student_finance['attendance_fine'] + $student_finance['others_fee'];

} catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}

require '../header01.php'; 
?>

<style>
    body { background: #f4f7f6; }
    .ledger-paper { max-width: 900px; margin: 20px auto; background: #fff; padding: 40px; border: 1px solid #ddd; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
    .school-header { border-bottom: 3px double #000; margin-bottom: 20px; padding-bottom: 10px; }
    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
    .info-table { width: 100%; border-collapse: collapse; }
    .info-table td { padding: 5px; font-size: 14px; }
    .label { font-weight: bold; width: 140px; }
    .fee-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    .fee-table th, .fee-table td { border: 1px solid #000; padding: 8px; text-align: center; font-size: 13px; }
    .fee-table th { background: #f2f2f2; }
    .paid { color: green; font-weight: bold; }
    .due { color: red; font-weight: bold; }
    @media print { .no-print { display: none; } .ledger-paper { border: none; box-shadow: none; width: 100%; } }
</style>

<div class="container no-print text-end my-3">
    <button onclick="window.print()" class="btn btn-dark btn-sm"><i class="fas fa-print me-1"></i> প্রিন্ট লেজার</button>
</div>

<div class="ledger-paper">
    <div class="school-header text-center">
        <h2 class="m-0 fw-bold">BM UNION SCHOOL & COLLEGE</h2>
        <h5 class="mt-2 text-decoration-underline">শিক্ষার্থীর ব্যক্তিগত ও ফি লেজার (২০২৬)</h5>
    </div>

    <div class="info-grid">
        <table class="info-table">
            <tr><td class="label">শিক্ষার্থীর নাম:</td><td>: <?= htmlspecialchars($student_finance['student_name']) ?></td></tr>
            <tr><td class="label">পিতার নাম:</td><td>: <?= htmlspecialchars($student_personal['fathers_name'] ?? $student_personal['father_name'] ?? 'N/A') ?></td></tr>
            <tr><td class="label">মাতার নাম:</td><td>: <?= htmlspecialchars($student_personal['mothers_name'] ?? $student_personal['mother_name'] ?? 'N/A') ?></td></tr>
            <tr><td class="label">ঠিকানা:</td><td>: <?= htmlspecialchars($student_personal['address'] ?? 'N/A') ?></td></tr>
            <tr><td class="label">মোবাইল নম্বর:</td><td>: <?= htmlspecialchars($student_personal['mobile'] ?? $student_personal['phone'] ?? 'N/A') ?></td></tr>
        </table>
        <table class="info-table">
            <tr><td class="label">আইডি নম্বর:</td><td>: <strong><?= htmlspecialchars($student_finance['student_id']) ?></strong></td></tr>
            <tr><td class="label">বর্তমান ক্লাস:</td><td>: Class <?= htmlspecialchars($student_finance['class']) ?></td></tr>
            <tr><td class="label">বর্তমান রোল:</td><td>: <?= htmlspecialchars($student_personal['roll_number'] ?? 'N/A') ?></td></tr>
            <tr><td class="label">এডমিশন ফরম:</td><td>: <?= htmlspecialchars($student_personal['admission_form_no'] ?? 'N/A') ?></td></tr>
        </table>
    </div>

    <table class="fee-table">
        <thead>
            <tr><th>বিবরণ (Description)</th><th>পরিমাণ (৳)</th><th>বিবরণ (Description)</th><th>পরিমাণ (৳)</th></tr>
        </thead>
        <tbody>
            <?php 
            $fees = [
                'jan' => 'জানুয়ারি', 'feb' => 'ফেব্রুয়ারি', 'mar' => 'মার্চ', 'apr' => 'এপ্রিল',
                'may' => 'মে', 'jun' => 'জুন', 'jul' => 'জুলাই', 'aug' => 'আগস্ট',
                'sep' => 'সেপ্টেম্বর', 'oct' => 'অক্টোবর', 'nov' => 'নভেম্বর', 'dec' => 'ডিসেম্বর',
                'exam_1st_eval' => '১ম মূল্যায়ন', 'exam_2nd_eval' => '২য় মূল্যায়ন',
                'exam_half_yearly' => 'অর্ধ-বার্ষিকী', 'exam_yearly' => 'বার্ষিক পরীক্ষা',
                'attendance_fine' => 'জরিমানা', 'others_fee' => 'অন্যান্য'
            ];
            
            $chunks = array_chunk($fees, 2, true);
            foreach($chunks as $pair): ?>
                <tr>
                    <?php foreach($pair as $key => $label): ?>
                        <td class="text-start ps-3"><?= $label ?> বেতন/ফি</td>
                        <td class="<?= ($student_finance[$key] <= 0) ? 'paid' : 'due' ?>">
                            <?= ($student_finance[$key] <= 0) ? 'PAID' : number_format($student_finance[$key]) ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <tr style="background: #f9f9f9;">
                <td colspan="3" class="text-end fw-bold pe-3">সর্বমোট বকেয়া পাওনা (Total Due):</td>
                <td class="due">৳ <?= number_format($total_due) ?></td>
            </tr>
        </tbody>
    </table>
    
    <div class="footer-sign" style="margin-top: 50px; display: flex; justify-content: space-between;">
        <div style="border-top: 1px solid #000; width: 150px; text-align: center;">অভিভাবক</div>
        <div style="border-top: 1px solid #000; width: 150px; text-align: center;">অফিস সহকারী</div>
        <div style="border-top: 1px solid #000; width: 150px; text-align: center;">প্রধান শিক্ষক</div>
    </div>
</div>

<?php require '../footer_admin.php'; ?>