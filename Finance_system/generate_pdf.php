<?php
// ১. Dompdf লাইব্রেরিটি লোড করা (আপনার ফোল্ডার পাথ অনুযায়ী)
require_once 'dompdf/autoload.inc.php'; 

// ডাটাবেস কানেকশন
require 'config_fees.php';

use Dompdf\Dompdf;
use Dompdf\Options;

if (isset($_GET['student_id']) && isset($_GET['trx'])) {
    $s_id = $_GET['student_id'];
    $trx = $_GET['trx'];

    // ২. ডাটাবেস থেকে পেমেন্ট তথ্য আনা
    $stmt = $pdo_finance->prepare("SELECT * FROM payment_logs WHERE student_id = :sid AND trx_id = :trx");
    $stmt->execute([':sid' => $s_id, ':trx' => $trx]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($log) {
        // ৩. Dompdf অপশন সেটআপ
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'Courier'); // বাংলায় করতে চাইলে পরে ফন্ট পাল্টাতে হবে
        
        $dompdf = new Dompdf($options);

        // ৪. রিসিট ডিজাইন (HTML)
        $html = "
        <html>
        <head>
            <style>
                body { font-family: 'Helvetica', sans-serif; color: #333; }
                .container { border: 2px solid #4e73df; padding: 20px; width: 80%; margin: auto; }
                .header { text-align: center; color: #4e73df; }
                .info { margin-top: 20px; }
                .info td { padding: 5px; }
                .amount-section { background: #f8f9fc; padding: 20px; text-align: center; margin-top: 20px; border-radius: 10px; }
                .footer { margin-top: 30px; text-align: center; font-size: 10px; color: #888; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>SCHOOL NAME</h1>
                    <p>Money Receipt (Official Copy)</p>
                </div>
                <table class='info' width='100%'>
                    <tr><td>Student ID:</td><td><strong>{$log['student_id']}</strong></td></tr>
                    <tr><td>Transaction ID:</td><td>{$log['trx_id']}</td></tr>
                    <tr><td>Payment Method:</td><td>{$log['payment_method']}</td></tr>
                    <tr><td>Date:</td><td>".date('d M Y, h:i A', strtotime($log['payment_date']))."</td></tr>
                </table>
                <div class='amount-section'>
                    <p>Total Paid Amount</p>
                    <h1 style='color: #1cc88a;'>BDT ".number_format($log['amount'], 2)."</h1>
                </div>
                <div class='footer'>
                    <p>This is an electronically generated document. No signature is required.</p>
                </div>
            </div>
        </body>
        </html>";

        // ৫. পিডিএফ জেনারেট করা
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        // ৬. ব্রাউজারে পিডিএফ দেখানো বা ডাউনলোড করা
        $dompdf->stream("Receipt_".$s_id.".pdf", array("Attachment" => 1)); // 1 দিলে ডাউনলোড হবে, 0 দিলে ব্রাউজারে ওপেন হবে
    } else {
        echo "No record found!";
    }
}
?>