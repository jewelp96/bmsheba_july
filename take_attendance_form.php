<?php
require 'config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'teacher' && $_SESSION['role'] != 'admin')) {
    header('Location: login.php');
    exit;
}

$class = isset($_GET['class']) ? $_GET['class'] : '';
$section = isset($_GET['section']) ? $_GET['section'] : '';
$session = isset($_GET['session']) ? $_GET['session'] : '';

if (empty($class) || empty($section) || empty($session)) {
    // যদি কোনো প্যারামিটার না থাকে, তাহলে ক্লাস নির্বাচনের পেজে ফেরত পাঠাবে
    header('Location: select_class.php');
    exit;
}

try {
    // শুধুমাত্র বর্তমান ক্লাসের শিক্ষার্থীদের ডেটা বের করার জন্য
    $stmt = $pdo->prepare("SELECT id, name, roll_number FROM students WHERE class = :class AND section = :section ORDER BY roll_number ASC");
    $stmt->bindParam(':class', $class, PDO::PARAM_STR);
    $stmt->bindParam(':section', $section, PDO::PARAM_STR);
    $stmt->execute();
    $all_students_in_class = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}

// সমস্ত শিক্ষার্থীর আইডি একটি কমা-সেপারেটেড স্ট্রিং হিসেবে তৈরি করা হয়েছে
$all_student_ids = implode(',', array_column($all_students_in_class, 'id'));

?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>অ্যাটেনডেন্স নিন</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <h2>অ্যাটেনডেন্স নিন</h2>
        <p>ক্লাস: **<?php echo htmlspecialchars($class); ?>** | সেকশন: **<?php echo htmlspecialchars($section); ?>** | সেশন: **<?php echo htmlspecialchars($session); ?>**</p>

        <form action="save_attendance.php" method="post">
            <input type="hidden" name="class" value="<?php echo htmlspecialchars($class); ?>">
            <input type="hidden" name="section" value="<?php echo htmlspecialchars($section); ?>">
            <input type="hidden" name="session" value="<?php echo htmlspecialchars($session); ?>">
            <input type="hidden" name="all_student_ids" value="<?php echo htmlspecialchars($all_student_ids); ?>">

            <div class="table-container">
                <table border="1" cellpadding="10" cellspacing="0" width="100%">
                    <thead>
                        <tr>
                            <th>রোল নম্বর</th>
                            <th>শিক্ষার্থীর নাম</th>
                            <th>উপস্থিত (টিক দিন)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($all_students_in_class)): ?>
                            <?php foreach ($all_students_in_class as $student): ?>
                                <tr>
                                    <td data-label="রোল নম্বর"><?php echo htmlspecialchars($student['roll_number']); ?></td>
                                    <td data-label="শিক্ষার্থীর নাম"><?php echo htmlspecialchars($student['name']); ?></td>
                                    <td data-label="উপস্থিত">
                                        <input type="checkbox" name="attendance[<?php echo $student['id']; ?>]" value="present" checked>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3">এই ক্লাস ও সেকশনে কোনো শিক্ষার্থী নেই।</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <br>
            <button type="submit" name="save_attendance">অ্যাটেনডেন্স সেভ করুন</button>
        </form>
        <p><a href="dashboard.php">ড্যাশবোর্ডে ফিরে যান</a></p>
    </div>
</body>
</html>