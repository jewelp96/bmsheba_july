<?php
session_start();
require_once __DIR__ . '/../config/database.php';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>🎯 Admission Lottery & SMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; }
        .lottery-card { border-radius: 15px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); background: #fff; padding: 20px; }
        .winner { background: #d1fae5; color: #065f46; font-weight: 600; }
        .btn-lottery { background: #2563eb; color: white; font-weight: 600; }
        .btn-lottery:hover { background: #1e40af; }
        .sms-section { background: #fff; border-radius: 15px; box-shadow: 0 3px 10px rgba(0,0,0,0.1); padding: 20px; margin-top: 40px; }
        .table thead { background: #1e3a8a; color: white; }
        @media(max-width:768px){ .lottery-card, .sms-section{ padding:15px; } }
    </style>
</head>
<body>
<div class="container my-4">

    <div class="lottery-card text-center">
        <h2 class="mb-3">🎯 Admission Lottery System</h2>
        <button class="btn btn-lottery mb-3" id="startLottery">🎲 Run Lottery</button>
        <div id="lotteryResult" class="mt-3"></div>
    </div>

    <!-- ✅ SMS Batch Section -->
    <div class="sms-section mt-5">
        <h4 class="mb-3 text-center">📩 Send Lottery SMS (Batch Wise)</h4>
        <form id="smsForm" class="row g-3 justify-content-center">
            <div class="col-md-4 col-12">
                <label class="form-label">Start ID</label>
                <input type="number" name="start" class="form-control" placeholder="e.g. 1" required>
            </div>
            <div class="col-md-4 col-12">
                <label class="form-label">End ID</label>
                <input type="number" name="end" class="form-control" placeholder="e.g. 50" required>
            </div>
            <div class="col-12 text-center">
                <button type="submit" class="btn btn-success px-4">🚀 Send SMS to Selected Batch</button>
            </div>
        </form>
        <div id="smsResult" class="mt-3 text-center"></div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.getElementById('startLottery').addEventListener('click', () => {
    Swal.fire({
        title: 'Run Lottery?',
        text: "Are you sure you want to randomly select winners?",
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Run It!',
        cancelButtonText: 'Cancel'
    }).then(result => {
        if(result.isConfirmed){
            fetch('run_lottery.php')
            .then(res => res.json())
            .then(data => {
                if(data.success){
                    let html = `
                        <table class="table table-bordered table-striped mt-3">
                            <thead><tr><th>#</th><th>Applicant No</th><th>Name</th><th>Phone</th></tr></thead>
                            <tbody>`;
                    data.winners.forEach((w,i)=>{
                        html += `<tr class="winner"><td>${i+1}</td><td>${w.application_no}</td><td>${w.student_name_en}</td><td>${w.guardian_mobile}</td></tr>`;
                    });
                    html += `</tbody></table>`;
                    document.getElementById('lotteryResult').innerHTML = html;
                    Swal.fire('✅ Success!', 'Lottery has been completed!', 'success');
                } else {
                    Swal.fire('⚠️ Error', data.message, 'error');
                }
            })
            .catch(()=>Swal.fire('Error','Something went wrong!','error'));
        }
    });
});

// ✅ Batch SMS Sending
document.getElementById('smsForm').addEventListener('submit', e=>{
    e.preventDefault();
    const formData = new FormData(e.target);
    document.getElementById('smsResult').innerHTML = '<div class="text-info">⏳ Sending SMS...</div>';
    fetch('send_batch_sms.php', {method:'POST', body:formData})
    .then(res=>res.json())
    .then(data=>{
        if(data.success){
            document.getElementById('smsResult').innerHTML = `<div class="alert alert-success">${data.message}</div>`;
        }else{
            document.getElementById('smsResult').innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
        }
    })
    .catch(()=>document.getElementById('smsResult').innerHTML='<div class="alert alert-danger">Error sending SMS!</div>');
});
</script>
</body>
</html>
