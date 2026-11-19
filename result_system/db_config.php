<?php
// File: result_system/db_config.php

$host_name = $_SERVER['HTTP_HOST'] ?? '';

// Default variables
$db_host = '';
$db_user = '';
$db_pass = '';
$db_port = '';
$prefix  = '';

// 1. Server detection
if ($host_name === 'localhost' || $host_name === '127.0.0.1') {
    // LOCALHOST (XAMPP Port 3307)
    $db_host = '127.0.0.1';
    $db_port = ';port=3307';
    $db_user = 'root';
    $db_pass = '';
    $prefix  = '';
} else {
    // LIVE SERVER (cPanel)
    $db_host = 'localhost';
    $db_port = '';
    $db_user = 'myt1_';
    $db_pass = 'myt1_';
    $prefix  = 'myt1_';
}

// 2. Database names
$db_result_name = $prefix . 'school_result_db';
$db_att_name    = $prefix . 'attendance';

try {
    // 3. Result DB connection
    $dsn_result = "mysql:host={$db_host}{$db_port};dbname={$db_result_name};charset=utf8mb4";
    $pdo_result = new PDO($dsn_result, $db_user, $db_pass);
    $pdo_result->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo_result->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // 4. Attendance DB connection
    $dsn_att = "mysql:host={$db_host}{$db_port};dbname={$db_att_name};charset=utf8mb4";
    $pdo_att = new PDO($dsn_att, $db_user, $db_pass);
    $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo_att->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Main/default connection
    $pdo = $pdo_result;

} catch (PDOException $e) {
    die("<div style='color:red; text-align:center; padding:20px; border:1px solid red; margin:20px;'>
            <h3>Database Connection Failed!</h3>
            <p>Error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>
         </div>");
}

// Grade calculation function (existing behavior preserved)
function getGradeFromDB($obtained_mark, $full_mark, $pdo) {
    if ($full_mark == 0) {
        return ['grade' => 'N/A', 'point' => 0.00];
    }

    if ($obtained_mark < 0) {
        return ['grade' => 'F', 'point' => 0.00];
    }

    $percentage = ($obtained_mark / $full_mark) * 100;
    $percentage = round($percentage);

    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM grading_system
             WHERE :pct BETWEEN min_mark AND max_mark
             LIMIT 1"
        );
        $stmt->execute([':pct' => $percentage]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($res) {
            return [
                'grade' => $res['letter_grade'],
                'point' => $res['grade_point'],
            ];
        }

        return ['grade' => 'F', 'point' => 0.00];
    } catch (Exception $e) {
        return ['grade' => 'F', 'point' => 0.00];
    }
}

/*
|--------------------------------------------------------------------------
| GLOBAL BLIND TEST PRIVACY GUARD
|--------------------------------------------------------------------------
| Every result-system page that includes db_config.php now automatically
| receives the Class 10 Blind Test privacy protection.
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/blind_teacher_privacy_guard.php';
