<?php
require '../config.php';
$class=$_POST['class']??'';
$rows=$pdo->prepare("SELECT section_name FROM class_section WHERE class_name=?");
$rows->execute([$class]);
echo '<option value="">Section</option>';
foreach($rows as $r){ echo '<option value="'.$r['section_name'].'">'.$r['section_name'].'</option>'; }