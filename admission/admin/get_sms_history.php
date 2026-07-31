<?php
session_start();

// সিকিউরিটি চেক (এডমিন লগিন আছে কিনা)
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: login.php");
    exit;
}

require_once '../config/database.php';
date_default_timezone_set('Asia/Dhaka');

// ১. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';

// Filter by date range (optional)
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$query = "SELECT * FROM sms_logs WHERE 1";
$params = [];

if (!empty($from) && !empty($to)) {
    $query .= " AND DATE(sent_at) BETWEEN :from AND :to";
    $params[':from'] = $from;
    $params[':to'] = $to;
}

$query .= " ORDER BY sent_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$sms_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold text-primary"><i class="fas fa-history"></i> SMS History</h3>
        <a href="dashboard.php" class="btn btn-sm btn-secondary">🏠 Back to Dashboard</a>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body bg-light">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small">From Date</label>
                    <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small">To Date</label>
                    <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary w-100"><i class="fas fa-filter"></i> Filter</button>
                </div>
                <div class="col-md-3">
                    <a href="sms_history.php" class="btn btn-outline-secondary w-100">♻️ Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-body">
            <div class="table-responsive">
                <table id="smsTable" class="table table-striped table-bordered table-hover align-middle">
                    <thead class="table-dark text-center">
                        <tr>
                            <th>#</th>
                            <th>Student ID</th>
                            <th>Guardian Mobile</th>
                            <th>Message</th>
                            <th>Total Sent</th>
                            <th>Sent At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($sms_logs): ?>
                            <?php foreach ($sms_logs as $i => $row): ?>
                                <tr>
                                    <td class="text-center"><?= $i + 1 ?></td>
                                    <td class="text-center fw-bold text-info"><?= htmlspecialchars($row['student_id']) ?></td>
                                    <td><?= htmlspecialchars($row['guardian_mobile']) ?></td>
                                    <td><small class="text-muted"><?= htmlspecialchars($row['message']) ?></small></td>
                                    <td class="text-center">
                                        <span class="badge bg-success"><?= htmlspecialchars($row['total_sent']) ?></span>
                                    </td>
                                    <td class="text-nowrap small"><?= date('d M Y, h:i A', strtotime($row['sent_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function(){
    $('#smsTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            { extend: 'print', text: '<i class="fas fa-print"></i> Print', className: 'btn btn-outline-primary btn-sm' },
            { extend: 'excel', text: '<i class="fas fa-file-excel"></i> Excel', className: 'btn btn-outline-success btn-sm' },
            { extend: 'pdf', text: '<i class="fas fa-file-pdf"></i> PDF', className: 'btn btn-outline-danger btn-sm' }
        ],
        pageLength: 10,
        responsive: true,
        order: [[ 5, "desc" ]] // ডিফল্টভাবে তারিখ অনুযায়ী সর্ট হবে
    });
});
</script>

<?php 
// ২. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>