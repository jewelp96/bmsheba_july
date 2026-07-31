<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// ১. সিকিউরিটি চেক
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: login.php");
    exit;
}

// ২. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<style>
    /* পেজ স্পেসিফিক স্টাইল */
    .lottery-card, .sms-section { 
        border-radius: 15px; 
        box-shadow: 0 4px 10px rgba(0,0,0,0.1); 
        background: #fff; 
        padding: 25px; 
    }
    .winner { background: #d1fae5; color: #065f46; font-weight: 600; }
    .btn-lottery { background: #2563eb; color: white; font-weight: 600; }
    .btn-lottery:hover { background: #1e40af; color: white; }
    .table thead { background: #1e3a8a; color: white; }
    .school-header { text-align: center; margin-bottom: 20px; }
    .school-header h2 { color: #1e3a8a; font-weight: 700; }
</style>

<div class="container my-4">

    <div class="school-header">
        <h2>BM UNION SCHOOL AND COLLEGE</h2>
        <p class="text-muted">Online Admission Result - 2025 | Class - 06</p>
    </div>

    <div class="lottery-card text-center mb-5">
        <h4 class="mb-3 text-primary"><i class="fas fa-bullseye"></i> Admission Lottery System</h4>
        <div class="row justify-content-center mb-3">
            <div class="col-md-4 col-10">
                <label class="form-label fw-semibold">Number of Students to Select</label>
                <input type="number" id="lotteryCount" class="form-control text-center" placeholder="e.g. 70" min="1" required>
            </div>
        </div>
        <button class="btn btn-lottery px-4 py-2" id="startLottery">
            <i class="fas fa-dice"></i> Run Lottery
        </button>
        <div id="lotteryResult" class="mt-4"></div>
    </div>

    <div class="lottery-card mb-5">
        <h4 class="text-center mb-3 text-secondary"><i class="fas fa-clipboard-list"></i> Previous Lottery Results</h4>
        <div id="prevLotteryResult" class="table-responsive text-center text-muted">
            <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
        </div>
    </div>

    <div class="sms-section text-center">
        <h4 class="mb-3 text-success"><i class="fas fa-sms"></i> Send Lottery SMS (Batch Wise)</h4>
        
        <?php
        // লটারি টেবিল থেকে ID রেঞ্জ বের করা
        $range_stmt = $pdo->query("SELECT MIN(student_id) AS min_id, MAX(student_id) AS max_id FROM lottery_results");
        $range = $range_stmt->fetch(PDO::FETCH_ASSOC);
        $min_id = $range['min_id'] ?? 0;
        $max_id = $range['max_id'] ?? 0;
        ?>
        
        <div class="alert alert-info d-inline-block mb-3">
            🔢 <strong>Available ID Range:</strong> <?= $min_id ?> → <?= $max_id ?>
        </div>
        
        <form id="smsForm" class="row g-3 justify-content-center align-items-end">
            <div class="col-md-3 col-12">
                <label class="form-label fw-semibold">Start ID</label>
                <input type="number" name="start" class="form-control text-center" min="<?= $min_id ?>" max="<?= $max_id ?>" placeholder="From <?= $min_id ?>" required>
            </div>
            <div class="col-md-3 col-12">
                <label class="form-label fw-semibold">End ID</label>
                <input type="number" name="end" class="form-control text-center" min="<?= $min_id ?>" max="<?= $max_id ?>" placeholder="To <?= $max_id ?>" required>
            </div>
            <div class="col-md-3 col-12">
                <button type="submit" class="btn btn-success w-100 fw-bold">
                    <i class="fas fa-paper-plane"></i> Send SMS
                </button>
            </div>
        </form>
        <div id="smsResult" class="mt-4 text-center"></div>
    </div>

</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>

<script>
// 🎲 Run Lottery
$('#startLottery').on('click', function(){
    const count = $('#lotteryCount').val().trim();
    if(!count || count <= 0){
        Swal.fire('⚠️ Warning', 'Enter number of students!', 'warning');
        return;
    }
    Swal.fire({
        title: 'Run Lottery?',
        text: `Select ${count} students? This cannot be undone!`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#2563eb',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Yes, Run it!'
    }).then(res => {
        if(res.isConfirmed){
            // Show loading
            Swal.fire({title: 'Processing...', allowOutsideClick: false, didOpen: () => { Swal.showLoading() }});
            
            fetch('run_lottery.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'count=' + encodeURIComponent(count)
            })
            .then(r => r.json())
            .then(d => {
                Swal.close();
                if(d.success){
                    let html = `<div class="table-responsive"><table id="lotteryTable" class="table table-bordered mt-3">
                        <thead class="table-dark"><tr><th>#</th><th>App No</th><th>Name</th><th>Phone</th></tr></thead><tbody>`;
                    d.winners.forEach((w, i) => {
                        html += `<tr class="winner"><td>${i+1}</td><td>${w.application_no}</td><td>${w.student_name_en}</td><td>${w.guardian_mobile}</td></tr>`;
                    });
                    html += '</tbody></table></div>';
                    
                    $('#lotteryResult').html(html);
                    $('#lotteryTable').DataTable({
                        dom: 'Bfrtip',
                        buttons: ['excel', 'print']
                    });
                    
                    Swal.fire('✅ Done!', 'Lottery completed successfully!', 'success');
                    // Reload previous list
                    loadPreviousLottery(); 
                } else {
                    Swal.fire('⚠️ Error', d.message, 'error');
                }
            })
            .catch(() => Swal.fire('Error', 'Something went wrong!', 'error'));
        }
    });
});

// Function to load previous results
function loadPreviousLottery() {
    fetch('get_lottery_results.php')
    .then(r => r.json())
    .then(d => {
        if(d.success && d.results.length > 0){
            let html = `<table id="prevTable" class="table table-striped table-bordered align-middle">
                <thead class="table-secondary"><tr><th>#</th><th>App No</th><th>Name</th><th>Mobile</th></tr></thead><tbody>`;
            d.results.forEach((r, i) => {
                html += `<tr><td>${i+1}</td><td>${r.application_no}</td><td>${r.student_name_en}</td><td>${r.guardian_mobile}</td></tr>`;
            });
            html += '</tbody></table>';
            $('#prevLotteryResult').html(html);
            $('#prevTable').DataTable();
        } else {
            $('#prevLotteryResult').html('<div class="alert alert-warning">No previous lottery results found.</div>');
        }
    })
    .catch(() => $('#prevLotteryResult').html('<div class="text-danger">Failed to load data.</div>'));
}

// 📋 Load Previous Lottery on Page Load
loadPreviousLottery();

// 📩 Batch SMS
$('#smsForm').on('submit', function(e){
    e.preventDefault();
    const fd = new FormData(this);
    $('#smsResult').html('<div class="spinner-border text-info" role="status"><span class="visually-hidden">Sending...</span></div> Sending SMS...');
    
    fetch('send_batch_sms.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        $('#smsResult').html(`<div class="alert ${d.success ? 'alert-success' : 'alert-danger'} alert-dismissible fade show">
            ${d.message} <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>`);
    })
    .catch(() => $('#smsResult').html('<div class="alert alert-danger">Error sending SMS!</div>'));
});
</script>

<?php 
// ৩. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>