<?php
require 'config.php';

// ফর্ম সাবমিট হলে কাজ করবে
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
        $filename = $_FILES['csv_file']['tmp_name'];

        if (($handle = fopen($filename, "r")) !== FALSE) {
            $row = 0;
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                // প্রথম সারি = header skip
                if ($row == 0) { $row++; continue; }

                $name = $data[0] ?? '';
                $class = $data[1] ?? '';
                $section = $data[2] ?? '';
                $roll_number = $data[3] ?? '';
                $parent_phone = $data[4] ?? '';

                if ($name && $class && $section && $roll_number && $parent_phone) {
                    $stmt = $pdo->prepare("INSERT INTO students (name, class, section, roll_number, parent_phone) 
                                           VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $class, $section, $roll_number, $parent_phone]);
                }
                $row++;
            }
            fclose($handle);
            $msg = "✅ CSV Upload successful! মোট {$row} লাইন প্রসেস করা হয়েছে।";
        } else {
            $msg = "❌ ফাইল খোলা যায়নি।";
        }
    } else {
        $msg = "❌ CSV ফাইল সিলেক্ট করুন।";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>CSV Upload</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container py-5">

  <h2>📂 Upload Student CSV</h2>

  <?php if (!empty($msg)): ?>
    <div class="alert alert-info"><?= $msg ?></div>
  <?php endif; ?>

  <form action="" method="post" enctype="multipart/form-data" class="mt-3">
      <div class="mb-3">
          <label for="csv_file" class="form-label">Select CSV File</label>
          <input type="file" name="csv_file" id="csv_file" class="form-control" accept=".csv" required>
      </div>
      <button type="submit" class="btn btn-primary">Upload</button>
  </form>

  <hr>
  <p>👉 Demo CSV format: <a href="demo_students.csv" download>Download Sample</a></p>

</body>
</html>
