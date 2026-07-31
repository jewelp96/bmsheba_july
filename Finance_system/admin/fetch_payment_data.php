<?php
// ফাইল: admin/fetch_payment_data.php
session_start();

// ১. কনফিগ ফাইলের সঠিক পাথ (এক ধাপ পেছনে)
if (file_exists('../config_fees.php')) {
    require '../config_fees.php';
} else {
    echo json_encode(['table_data' => '<tr><td colspan="7" class="text-danger text-center">Error: config_fees.php not found!</td></tr>', 'pagination' => '', 'total' => 0]);
    exit;
}

$limit = 20; 
$page = isset($_POST['page']) ? $_POST['page'] : 1;
$start = ($page - 1) * $limit;

// ২. Payment Records টেবিল থেকে ডাটা আনা (সাথে স্টুডেন্ট নাম ও ক্লাস)
$query = "
    SELECT p.*, f.student_name, f.class 
    FROM school_finance.payment_records p
    LEFT JOIN school_finance.fees_management f ON p.student_id = f.student_id 
    WHERE 1=1
";

// ✅ ৩. সার্চ লজিক (Student ID দিয়ে সার্চ যোগ করা হয়েছে)
if(isset($_POST['query']) && $_POST['query'] != '') {
    $search = trim($_POST['query']);
    // এখানে p.student_id দিয়ে সার্চ হবে
    $query .= " AND (p.student_id LIKE '%$search%' OR p.transaction_id LIKE '%$search%' OR f.student_name LIKE '%$search%') ";
}

// ৪. অর্ডার (নতুন আগে)
$query .= " ORDER BY p.id DESC ";

try {
    // পেজিনেশন কাউন্ট
    $statement = $pdo_finance->prepare($query);
    $statement->execute();
    $total_data = $statement->rowCount();

    // লিমিট
    $query .= " LIMIT $start, $limit";
    $statement = $pdo_finance->prepare($query);
    $statement->execute();
    $result = $statement->fetchAll(PDO::FETCH_ASSOC);

    // ৫. টেবিল আউটপুট
    $output = '';
    if($total_data > 0) {
        foreach($result as $row) {
            // স্ট্যাটাস কালার
            $status_badge = ($row['status'] == 'Paid' || $row['status'] == 'Success') 
                ? '<span class="badge bg-success">Paid</span>' 
                : '<span class="badge bg-danger">'.$row['status'].'</span>';

            $output .= '
            <tr>
                <td>
                    <span class="fw-bold text-dark">'.date('d M Y', strtotime($row['payment_date'])).'</span><br>
                    <small class="text-muted">'.date('h:i A', strtotime($row['payment_date'])).'</small>
                </td>
                <td>
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary mb-1">ID: '.$row['student_id'].'</span><br>
                    <span class="fw-bold text-dark small">'.($row['student_name'] ?? 'Unknown').'</span>
                </td>
                <td>'.($row['class'] ?? '-').'</td>
                <td><span class="badge bg-light text-dark border">'.strtoupper(str_replace(',', ', ', $row['fee_head'])).'</span></td>
                <td><code class="text-primary small">'.$row['transaction_id'].'</code></td>
                <td class="text-end fw-bold">৳'.number_format($row['amount']).'</td>
                <td class="text-center">'.$status_badge.'</td>
            </tr>
            ';
        }
    } else {
        $output .= '<tr><td colspan="7" class="text-center py-4 text-muted">কোনো রেকর্ড পাওয়া যায়নি।</td></tr>';
    }

    // ৬. পেজিনেশন লিংক
    $pagination = '<nav aria-label="Page navigation" class="mt-4"><ul class="pagination justify-content-center">';
    $total_links = ceil($total_data / $limit);
    
    if($total_links > 1) {
        if($page > 1) {
            $pagination .= '<li class="page-item"><a class="page-link page-scroll" href="javascript:void(0)" data-page_number="'.($page - 1).'">Previous</a></li>';
        }
        // পেজিনেশন লিমিটার (বেশি পেজ হলে সব দেখাবে না)
        for($i = 1; $i <= $total_links; $i++) {
            if($i == 1 || $i == $total_links || ($i >= $page - 2 && $i <= $page + 2)) {
                $active = ($i == $page) ? 'active' : '';
                $pagination .= '<li class="page-item '.$active.'"><a class="page-link page-scroll" href="javascript:void(0)" data-page_number="'.$i.'">'.$i.'</a></li>';
            }
        }
        if($page < $total_links) {
            $pagination .= '<li class="page-item"><a class="page-link page-scroll" href="javascript:void(0)" data-page_number="'.($page + 1).'">Next</a></li>';
        }
    }
    $pagination .= '</ul></nav>';

    echo json_encode(['table_data' => $output, 'pagination' => $pagination, 'total' => $total_data]);

} catch (Exception $e) {
    echo json_encode(['table_data' => '<tr><td colspan="7" class="text-danger text-center">Database Error: '.$e->getMessage().'</td></tr>', 'pagination' => '', 'total' => 0]);
}
?>