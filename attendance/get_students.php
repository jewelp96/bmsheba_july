<?php
require '../config.php';
$class = $_POST['class']; 
$section = $_POST['section'];

$q = $pdo->prepare("SELECT id, name, roll_number FROM students WHERE class=? AND section=? ORDER BY roll_number ASC");
$q->execute([$class, $section]);

$i = 1; 
foreach($q as $s){
    echo '<tr>
            <td>'.$i++.'</td>
            <td>'.htmlspecialchars($s['name']).' ('.$s['roll_number'].')</td>
            <td class="text-center">
                <input type="checkbox" name="absent['.$s['id'].']" value="1" class="student_checkbox" data-id="'.$s['id'].'">
            </td>
          </tr>';
}
?>