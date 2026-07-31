<?php
// admin/ajax_search.php
require_once __DIR__ . '/../config/database.php';

$search = $_POST['search'] ?? '';
$status = $_POST['status'] ?? 'Approved';

// ১. বেস কুয়েরি তৈরি
$sql = "SELECT * FROM students WHERE status = :status";
$params = [':status' => $status];

// ২. সার্চ লজিক (Error Fix: আলাদা প্লেসহোল্ডার ব্যবহার করা হয়েছে)
if (!empty($search)) {
    $sql .= " AND (student_name_en LIKE :search1 
              OR application_no LIKE :search2 
              OR guardian_mobile LIKE :search3)";
    
    $searchTerm = "%$search%";
    $params[':search1'] = $searchTerm;
    $params[':search2'] = $searchTerm;
    $params[':search3'] = $searchTerm;
}

$sql .= " ORDER BY id DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($students) > 0) {
        foreach ($students as $key => $std) {
            // ছবির পাথ সেট করা (Public folder থেকে)
            $photoPath = "../public/uploads/photos/" . $std['photo'];
            
            // ছবি আছে কি না চেক করা
            $photoDisplay = "No Photo";
            if (!empty($std['photo'])) {
                // ফাইল সিস্টেম চেক করার জন্য __DIR__ ব্যবহার করা ভালো
                $serverPath = __DIR__ . "/../../public/uploads/photos/" . $std['photo']; // পাথ এডজাস্টমেন্ট
                // বা সরাসরি ইমেজের নাম চেক করা
                $photoDisplay = "<img src='$photoPath' width='50' height='50' style='border-radius:5px; object-fit:cover;'>";
            }

            // স্ট্যাটাস ব্যাজ কালার
            $badgeColor = ($std['status'] == 'Approved') ? 'success' : 'danger';

            // ৩. টেবিল রো প্রিন্ট করা
            echo "<tr>
                <td>" . ($key + 1) . "</td>
                <td><span class='fw-bold text-primary'>{$std['application_no']}</span></td>
                <td>{$std['student_name_en']}</td>
                <td>{$std['father_name_en']}</td>
                <td>{$std['guardian_mobile']}</td>
                <td class='text-center'>$photoDisplay</td>
                <td><span class='badge bg-$badgeColor'>{$std['status']}</span></td>
                <td>
                    <a href='student_details.php?id={$std['id']}' class='btn btn-sm btn-info text-white'>View</a>
                </td>
            </tr>";
        }
    } else {
        echo "<tr><td colspan='8' class='text-center text-danger fw-bold p-3'>কোনো তথ্য পাওয়া যায়নি!</td></tr>";
    }

} catch (PDOException $e) {
    // এরর হ্যান্ডলিং
    echo "<tr><td colspan='8' class='text-center text-danger'>Database Error: " . $e->getMessage() . "</td></tr>";
}
?>