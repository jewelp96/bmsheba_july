<?php
// ফাইল: Result_system/get_dropdown_data.php
session_start();

// ⚠️ db_config.php ফাইলটি অবশ্যই লোড করতে হবে
// কারণ $pdo_att এবং $pdo_result ভেরিয়েবলগুলো ওখান থেকেই আসবে
require_once 'db_config.php';

if (isset($_POST['action'])) {
    
    // ====================================================
    // 🟢 ১. সেকশন লোড করার লজিক
    // ====================================================
    if ($_POST['action'] == 'get_sections') {
        $class_name = $_POST['class_name'];
        echo '<option value="">সেকশন বাছুন...</option>';

        try {
            // $pdo_att সরাসরি অ্যাটেনডেন্স ডাটাবেসে কানেক্ট করা আছে
            // তাই টেবিলের আগে ডাটাবেস নাম (যেমন: mytkxyz1_...) লেখার দরকার নেই
            $sql = "SELECT DISTINCT section FROM students WHERE class = ? ORDER BY section ASC";
            
            $stmt = $pdo_att->prepare($sql);
            $stmt->execute([$class_name]);
            $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($sections) > 0) {
                foreach ($sections as $sec) {
                    $sec_name = trim($sec['section']);
                    if(!empty($sec_name)) {
                        echo '<option value="' . htmlspecialchars($sec_name) . '">' . htmlspecialchars($sec_name) . '</option>';
                    }
                }
            } else {
                echo '<option value="" disabled>সেকশন পাওয়া যায়নি</option>';
            }

        } catch (PDOException $e) {
            // এরর ডিবাগ করার জন্য নিচের লাইনটি চালু করতে পারেন
            // echo '<option disabled>Error: ' . $e->getMessage() . '</option>';
            echo '<option value="">লোড করতে সমস্যা</option>';
        }
    }

    // ====================================================
    // 🟢 ২. বিষয় (Subject) লোড করার লজিক
    // ====================================================
    if ($_POST['action'] == 'get_subjects') {
        $class_name = $_POST['class_name'];
        echo '<option value="">বিষয় বাছুন...</option>';
        
        try {
            // $pdo_result রেজাল্ট ডাটাবেসে কানেক্ট করা আছে
            $stmt = $pdo_result->prepare("SELECT * FROM subjects WHERE class_name = ? ORDER BY subject_name ASC");
            $stmt->execute([$class_name]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if(count($subjects) > 0){
                foreach ($subjects as $sub) {
                    echo '<option value="' . $sub['id'] . '">' . htmlspecialchars($sub['subject_name']) . '</option>';
                }
            } else {
                echo '<option value="" disabled>কোনো বিষয় পাওয়া যায়নি</option>';
            }
            
        } catch (PDOException $e) {
            echo '<option value="">বিষয় লোড এরর</option>';
        }
    }
}
?>