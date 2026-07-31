<?php
require 'config.php';

// লগইন এবং রোল চেক
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// রিপোর্ট দেখানোর জন্য ক্লাস, সেকশন, শুরুর তারিখ এবং শেষের তারিখের ডেটা নেওয়া
// GET মেথড ব্যবহার করা হচ্ছে যাতে পেজিনেশন কাজ করে
$class = isset($_GET['class']) ? $_GET['class'] : '';
$section = isset($_GET['section']) ? $_GET['section'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// পেজিনেশন লজিক
$records_per_page = 3;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($current_page - 1) * $records_per_page;

// মোট শিক্ষার্থীর সংখ্যা গণনা করা
$total_records_stmt = $pdo->prepare("SELECT COUNT(s.id) FROM students s WHERE s.class = :class AND s.section = :section");
$total_records_stmt->bindParam(':class', $class, PDO::PARAM_STR);
$total_records_stmt->bindParam(':section', $section, PDO::PARAM_STR);
$total_records_stmt->execute();
$total_records = $total_records_stmt->fetchColumn();
$total_pages = ceil($total_records / $records_per_page);

// ডেটাবেজ থেকে শিক্ষার্থীদের ডেটা এবং অ্যাটেনডেন্সের তথ্য নেওয়া
$query = "SELECT s.name, s.roll_number, a.status, a.attendance_date 
          FROM students s
          LEFT JOIN attendance a ON s.id = a.student_id AND a.attendance_date BETWEEN :date_from AND :date_to
          WHERE s.class = :class AND s.section = :section
          ORDER BY s.roll_number ASC, a.attendance_date DESC
          LIMIT :start_from, :records_per_page";

$stmt = $pdo->prepare($query);
$stmt->bindParam(':date_from', $date_from, PDO::PARAM_STR);
$stmt->bindParam(':date_to', $date_to, PDO::PARAM_STR);
$stmt->bindParam(':class', $class, PDO::PARAM_STR);
$stmt->bindParam(':section', $section, PDO::PARAM_STR);
$stmt->bindParam(':start_from', $start_from, PDO::PARAM_INT);
$stmt->bindParam(':records_per_page', $records_per_page, PDO::PARAM_INT);
$stmt->execute();
$report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// পেজিনেশন লিঙ্ক এর জন্য ইউআরএল তৈরি করা
$pagination_url = "report.php?class=" . urlencode($class) . "&section=" . urlencode($section) . "&date_from=" . urlencode($date_from) . "&date_to=" . urlencode($date_to) . "&page=";
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>রিপোর্ট দেখুন</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .pagination {
            margin-top: 20px;
            text-align: center;
        }
        .pagination a, .pagination span {
            display: inline-block;
            padding: 8px 16px;
            text-decoration: none;
            color: #007bff;
            border: 1px solid #ddd;
            margin: 0 4px;
            border-radius: 4px;
        }
        .pagination a.active {
            background-color: #007bff;
            color: white;
            border: 1px solid #007bff;
        }
        .pagination a:hover:not(.active) {
            background-color: #ddd;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>রিপোর্ট দেখুন</h2>
        <p><a href="dashboard.php">ড্যাশবোর্ড</a></p>

        <form action="report.php" method="get" class="report-form">
            <label for="class">ক্লাস:</label>
            <input type="text" id="class" name="class" value="<?php echo htmlspecialchars($class); ?>" required>

            <label for="section">সেকশন:</label>
            <input type="text" id="section" name="section" value="<?php echo htmlspecialchars($section); ?>" required>

            <label for="date_from">শুরুর তারিখ:</label>
            <input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" required>

            <label for="date_to">শেষের তারিখ:</label>
            <input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" required>
            
            <button type="submit">রিপোর্ট দেখুন</button>
        </form>
        
        <hr>

        <?php if (!empty($class) && !empty($section)): ?>
            <?php if (!empty($report_data)): ?>
                <h3>রিপোর্ট (ক্লাস: <?php echo htmlspecialchars($class); ?>, সেকশন: <?php echo htmlspecialchars($section); ?>, তারিখ: <?php echo htmlspecialchars($date_from); ?> থেকে <?php echo htmlspecialchars($date_to); ?>)</h3>
                <div class="table-container">
                    <table border="1" cellpadding="10" cellspacing="0" width="100%">
                        <thead>
                            <tr>
                                <th>রোল নম্বর</th>
                                <th>শিক্ষার্থীর নাম</th>
                                <th>উপস্থিতি</th>
                                <th>তারিখ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['roll_number']); ?></td>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['status'] == 'present' ? 'উপস্থিত' : ($row['status'] === null ? 'ডেটা নেই' : 'অনুপস্থিত')); ?></td>
                                    <td><?php echo htmlspecialchars($row['attendance_date'] ?? 'N/A'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pagination">
                    <?php if ($total_pages > 1): ?>
                        <?php if ($current_page > 1): ?>
                            <a href="<?php echo $pagination_url . ($current_page - 1); ?>">পূর্ববর্তী</a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a class="<?php echo ($i == $current_page) ? 'active' : ''; ?>" href="<?php echo $pagination_url . $i; ?>"><?php echo $i; ?></a>
                        <?php endfor; ?>
                        
                        <?php if ($current_page < $total_pages): ?>
                            <a href="<?php echo $pagination_url . ($current_page + 1); ?>">পরবর্তী</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p>এই ক্লাস বা সেকশনে কোনো ডেটা পাওয়া যায়নি।</p>
            <?php endif; ?>
        <?php else: ?>
             <p>ক্লাস, সেকশন এবং তারিখের তথ্য দিন।</p>
        <?php endif; ?>
    </div>
</body>
</html>