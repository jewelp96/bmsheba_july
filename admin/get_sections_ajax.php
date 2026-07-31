<?php
// admin/get_sections_ajax.php
require '../config.php';

// প্যারামিটার চেক (class অথবা class_name)
$class = $_GET['class'] ?? $_GET['class_name'] ?? '';

if (!empty($class)) {
    try {
        $stmt = $pdo->prepare("SELECT DISTINCT section_name FROM class_section WHERE class_name = :class ORDER BY section_name ASC");
        $stmt->execute([':class' => $class]);
        $sections = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // যদি অনুরোধটি AJAX এর মাধ্যমে সরাসরি HTML অপশন চায়
        if (isset($_GET['format']) && $_GET['format'] == 'html') {
            echo '<option value="">Select Section</option>';
            foreach ($sections as $sec) {
                echo '<option value="' . htmlspecialchars($sec) . '">' . htmlspecialchars($sec) . '</option>';
            }
        } else {
            // ডিফল্ট হিসেবে JSON পাঠাবে (আপনার পুরনো পেজগুলোর জন্য)
            header('Content-Type: application/json');
            echo json_encode($sections);
        }
    } catch (Exception $e) {
        echo json_encode([]);
    }
} else {
    echo json_encode([]);
}