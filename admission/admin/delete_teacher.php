<?php
session_start();
require_once __DIR__ . '/../config/database.php';
if(!isset($_SESSION['admin_logged_in'])){ header("Location: login.php"); exit; }

$id = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("DELETE FROM teachers WHERE id=:id");
$stmt->execute(['id'=>$id]);
header("Location: teachers_list.php");
exit;
?>
