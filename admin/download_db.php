<?php
session_start();
require '../config.php';

// অ্যাডমিন চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { 
    exit('Unauthorized Access'); 
}

function exportDatabase($pdo) {
    $tables = [];
    $result = $pdo->query("SHOW TABLES");
    while ($row = $result->fetch(PDO::FETCH_NUM)) { 
        $tables[] = $row[0]; 
    }

    $sqlScript = "SET FOREIGN_KEY_CHECKS = 0;\n"; 
    foreach ($tables as $table) {
        // বিদ্যমান টেবিল মুছে ফেলার কমান্ড (রিস্টোর এরর সমাধানের জন্য)
        $sqlScript .= "DROP TABLE IF EXISTS `$table`;\n";
        
        // টেবিল তৈরির কোড সংগ্রহ (ভুল সংশোধন করা হয়েছে এখানে)
        $query = $pdo->query("SHOW CREATE TABLE `$table` ");
        $row = $query->fetch(PDO::FETCH_NUM);
        $sqlScript .= "\n\n" . $row[1] . ";\n\n";

        // টেবিল ডাটা সংগ্রহ
        $query = $pdo->query("SELECT * FROM `$table` ");
        $columnCount = $query->columnCount();

        while ($row = $query->fetch(PDO::FETCH_NUM)) {
            $sqlScript .= "INSERT INTO `$table` VALUES(";
            for ($j = 0; $j < $columnCount; $j++) {
                $row[$j] = ($row[$j] !== null) ? str_replace("\n", "\\n", addslashes($row[$j])) : "NULL";
                $sqlScript .= (isset($row[$j]) && $row[$j] !== "NULL") ? '"' . $row[$j] . '"' : "NULL";
                if ($j < ($columnCount - 1)) $sqlScript .= ',';
            }
            $sqlScript .= ");\n";
        }
        $sqlScript .= "\n";
    }
    $sqlScript .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    // ডাউনলোড হেডার
    header('Content-Type: application/octet-stream');
    header("Content-disposition: attachment; filename=\"attendance_backup_" . date("Y-m-d_H-i") . ".sql\"");
    echo $sqlScript;
    exit;
}

try {
    exportDatabase($pdo);
} catch (PDOException $e) {
    echo "ডাটাবেস এরর: " . $e->getMessage();
}