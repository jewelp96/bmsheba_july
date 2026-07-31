<?php
require '../config_fees.php';
header('Content-Type: application/json');

if(isset($_GET['class'])) {
    $class = $_GET['class'];
    try {
        // আগে আপনি students টেবিল থেকে আনছিলেন, যা ভুল ছিল (কারণ নতুন সেকশন খালি থাকে)।
        // এখন আমরা 'class_section' টেবিল থেকে ফিক্সড সেকশনগুলো আনব।
        
        // কুয়েরি আপডেট করা হয়েছে (Screenshot 41 অনুযায়ী কলামের নাম)
        $stmt = $pdo_finance->prepare("SELECT section_name FROM attendance.class_section WHERE class_name = ? ORDER BY section_name ASC");
        $stmt->execute([$class]);
        $sections = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        echo json_encode($sections);
    } catch (Exception $e) {
        // এরর হলে ফাঁকা অ্যারে রিটার্ন করবে
        echo json_encode([]);
    }
}
?>