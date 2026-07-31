<?php 
// ১. হেডার ফাইল পাথ সংশোধন (admin ফোল্ডারে header01.php আছে)
require '../header01.php'; 
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<style>
    :root {
        --primary-soft: #f0f5ff;
        --primary-deep: #4e73df;
        --success-soft: #e6fffa;
        --success-text: #1cc88a;
        --danger-soft: #fff5f5;
        --danger-text: #e74a3b;
    }

    body { background-color: #f8f9fc; }
    
    .report-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.05) !important;
        background: white;
    }

    .filter-box {
        background: white;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 25px;
        border: 1px solid #e3e6f0;
    }

    /* টেবিল ডিজাইন */
    #masterTable { border-collapse: separate; border-spacing: 0 8px; width: 100% !important; }
    #masterTable thead th {
        background: #f8f9fc !important;
        color: #4e73df;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 11px;
        letter-spacing: 0.5px;
        border: none;
        padding: 15px 10px;
    }

    #masterTable tbody tr {
        background-color: white !important;
        transition: all 0.2s;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    }

    #masterTable td {
        padding: 12px 10px;
        border: none;
        border-top: 1px solid #f1f1f1;
        border-bottom: 1px solid #f1f1f1;
    }

    #masterTable td:first-child { border-left: 1px solid #f1f1f1; border-radius: 10px 0 0 10px; }
    #masterTable td:last-child { border-right: 1px solid #f1f1f1; border-radius: 0 10px 10px 0; }

    .student-info .name { font-weight: 700; color: #2e3759; display: block; }
    .student-info .id { font-size: 11px; color: #858796; }

    .total-due {
        color: var(--danger-text);
        font-weight: 800;
        font-size: 14px;
        background: #fffafa;
    }
</style>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold text-dark m-0">মাস্টার রিপোর্ট</h3>
            <p class="text-muted small">শিক্ষা বর্ষ: ২০২৫ | সকল লেনদেনের সারাংশ</p>
        </div>
        <button onclick="printReport()" class="btn btn-primary shadow-sm rounded-pill px-4">
            <i class="fas fa-print me-2"></i>প্রিন্ট রিপোর্ট
        </button>
    </div>

    <div class="filter-box shadow-sm">
        <div class="row g-3 align-items-center">
            <div class="col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-transparent border-end-0 text-muted"><i class="fas fa-search"></i></span>
                    <input type="text" id="mainSearch" class="form-control border-start-0 ps-0 shadow-none" placeholder="নাম বা আইডি দিয়ে খুঁজুন...">
                </div>
            </div>
            <div class="col-md-4">
                <select id="classDropdown" class="form-select shadow-none">
                    <option value="">সকল ক্লাস</option>
                    <?php $classes = ['6', '7', '8', '9', '10', 'SSC', 'JSC'];
                    foreach($classes as $c) echo "<option value='$c'>Class $c</option>"; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button id="clearFilter" class="btn btn-light w-100 fw-bold border">রিসেট ফিল্টার</button>
            </div>
        </div>
    </div>

    <div class="report-card p-2">
        <div class="table-responsive">
            <table id="masterTable" class="table align-middle">
                <thead>
                    <tr>
                        <th class="text-start">শিক্ষার্থী</th>
                        <th>ক্লাস</th>
                        <th>সেকশন</th> <th>JAN</th><th>FEB</th><th>MAR</th><th>APR</th><th>MAY</th><th>JUN</th>
                        <th>JUL</th><th>AUG</th><th>SEP</th><th>OCT</th><th>NOV</th><th>DEC</th>
                        <th>1st Ev.</th><th>2nd Ev.</th><th>Half Yr</th><th>Yearly</th>
                        <th>Fine</th><th>Other</th>
                        <th class="text-end">মোট বকেয়া</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
$(document).ready(function() {
    var table = $('#masterTable').DataTable({
        "processing": true,
        "serverSide": true,
        "ajax": {
            "url": "get_master_data.php", // নিশ্চিত করুন এই ফাইলটি admin ফোল্ডারেই আছে
            "type": "POST",
            "data": function (d) {
                d.custom_search = $('#mainSearch').val();
                d.class_filter = $('#classDropdown').val();
            }
        },
        "pageLength": 50,
        "dom": 'rtip',
        "language": { "processing": "<div class='p-3 fw-bold text-primary'>ডাটা লোড হচ্ছে...</div>" },
        "columnDefs": [
            { "targets": "_all", "className": "text-center" },
            { "targets": 0, "className": "text-start ps-3" },
            { "targets": 21, "className": "text-end pe-3 total-due" }
        ]
    });

    $('#mainSearch').on('keyup', function() { table.draw(); });
    $('#classDropdown').on('change', function() { table.draw(); });
    $('#clearFilter').on('click', function() {
        $('#mainSearch').val('');
        $('#classDropdown').val('');
        table.draw();
    });
});

function printReport() {
    var table = $('#masterTable').DataTable();
    table.page.len(-1).draw();
    table.one('draw', function () {
        setTimeout(function() {
            var printContents = document.getElementById("masterTable").outerHTML;
            var printWindow = window.open('', '_blank', 'height=800,width=1200');
            printWindow.document.write('<html><head><title>মাস্টার রিপোর্ট - সকল পেজ</title>');
            printWindow.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">');
            printWindow.document.write('<style>body { font-family: sans-serif; padding: 20px; font-size: 9px; } table { width: 100%; border-collapse: collapse; margin-top: 15px; } th, td { border: 1px solid #ccc; padding: 4px; text-align: center; } .text-start { text-align: left !important; } hr { margin: 10px 0; } tr { page-break-inside: avoid; } </style></head><body>');
            printWindow.document.write('<div class="text-center"><h2>বি এম ইউনিয়ন স্কুল (BM UNION SCHOOL)</h2><h5>মাস্টার রিপোর্ট - সকল শিক্ষার্থীর তালিকা</h5><hr></div>');
            printWindow.document.write(printContents);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.onload = function() {
                printWindow.focus();
                printWindow.print();
                printWindow.close();
                table.page.len(50).draw();
            };
        }, 1500);
    });
}
</script>

<?php 
// ৩. ফুটার ফাইল পাথ সংশোধন (admin ফোল্ডারে footer_admin.php আছে)
require '../footer_admin.php'; 
?>