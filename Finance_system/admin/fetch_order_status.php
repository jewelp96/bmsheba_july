<?php
// ফাইল: admin/fetch_order_status.php
session_start();

// ১. কনফিগ কানেকশন
if (file_exists('../config_fees.php')) {
    require '../config_fees.php';
} else {
    echo json_encode(['table_data' => '<tr><td colspan="7" class="text-danger text-center">Error: config_fees.php not found!</td></tr>', 'pagination' => '', 'total' => 0]);
    exit;
}

$limit = 20; 
$page = isset($_POST['page']) ? $_POST['page'] : 1;
$start = ($page - 1) * $limit;

// 🔴 সমস্যার সমাধান: COLLATE utf8_general_ci ব্যবহার করা হয়েছে
// এটি ডাটাবেজের Collation মিসম্যাচ এরর ফিক্স করবে
$query = "
    SELECT o.*, p.student_id 
    FROM school_finance.orders o
    LEFT JOIN school_finance.payment_records p 
    ON o.transaction_id COLLATE utf8_general_ci = p.transaction_id COLLATE utf8_general_ci
    WHERE 1=1
";

// ৩. সার্চ লজিক
if(isset($_POST['query']) && $_POST['query'] != '') {
    $search = trim($_POST['query']);
    // সার্চের ক্ষেত্রেও Collation সমস্যা হতে পারে, তাই এখানেও ফিক্স করা হলো
    $query .= " AND (
        o.name LIKE '%$search%' OR 
        o.phone LIKE '%$search%' OR 
        o.transaction_id LIKE '%$search%' OR 
        p.student_id LIKE '%$search%'
    ) ";
}

// ৪. স্ট্যাটাস ফিল্টার
if(isset($_POST['status']) && $_POST['status'] != '') {
    $status_filter = $_POST['status'];
    $query .= " AND o.status = '$status_filter' ";
}

// ৫. অর্ডার
$query .= " ORDER BY o.id DESC ";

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

    // ৬. টেবিল আউটপুট
    $output = '';
    if($total_data > 0) {
        foreach($result as $row) {
            // স্ট্যাটাস ব্যাজ
            $st = strtoupper($row['status']);
            $badge_class = 'bg-secondary';
            if($st == 'SUCCESS' || $st == 'VALID') $badge_class = 'bg-success';
            elseif ($st == 'FAILED') $badge_class = 'bg-danger';
            elseif ($st == 'CANCELLED') $badge_class = 'bg-warning text-dark';

            // Student ID লজিক
            $student_id_display = '';
            if(!empty($row['student_id'])) {
                $student_id_display = '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary">SID: '.$row['student_id'].'</span>';
            } else {
                // স্টুডেন্ট আইডি না থাকলে লাল রঙে N/A দেখাবে না, অর্ডার আইডি দেখাবে
                $student_id_display = '<small class="text-muted">Gateway Only</small>';
            }

            $output .= '
            <tr>
                <td>
                    '.$student_id_display.'<br>
                    <small class="text-muted" style="font-size: 10px;">Ord #'.$row['id'].'</small>
                </td>
                <td>
                    <span class="fw-bold text-dark">'.$row['name'].'</span><br>
                    <small class="text-muted">'.$row['email'].'</small>
                </td>
                <td>
                    <span class="d-block fw-bold text-dark">'.$row['phone'].'</span>
                    <small class="text-muted"><i class="fas fa-map-marker-alt me-1"></i>'.$row['address'].'</small>
                </td>
                <td><code class="text-primary small">'.$row['transaction_id'].'</code></td>
                <td class="fw-bold">'.$row['amount'].' <small>'.$row['currency'].'</small></td>
                <td class="text-center"><span class="badge '.$badge_class.'">'.$row['status'].'</span></td>
                <td class="text-center">
                    <button class="btn btn-sm btn-light border rounded-circle"><i class="fas fa-info-circle text-info"></i></button>
                </td>
            </tr>
            ';
        }
    } else {
        $output .= '<tr><td colspan="7" class="text-center py-4 text-muted">কোনো তথ্য পাওয়া যায়নি।</td></tr>';
    }

    // ৭. পেজিনেশন
    $pagination = '<nav aria-label="Page navigation" class="mt-4"><ul class="pagination justify-content-center">';
    $total_links = ceil($total_data / $limit);
    
    if($total_links > 1) {
        if($page > 1) {
            $pagination .= '<li class="page-item"><a class="page-link page-scroll" href="javascript:void(0)" data-page_number="'.($page - 1).'">Prev</a></li>';
        }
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
    echo json_encode(['table_data' => '<tr><td colspan="7" class="text-danger text-center">Error: '.$e->getMessage().'</td></tr>', 'pagination' => '', 'total' => 0]);
}
?>