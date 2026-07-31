<?php
session_start();
require_once __DIR__ . '/../config/database.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Chart - Live Update</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<style>
/* Medium chart container */
.chart-container {
    max-width: 600px;
    height: 400px;
    margin: auto;
}
</style>
</head>
<body>
<div class="container my-4">
    <h2 class="mb-4 text-center">Dashboard - Students Status (Live)</h2>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card text-bg-success mb-3">
                <div class="card-body text-center">
                    <h5 class="card-title">Approved Students</h5>
                    <p class="card-text fs-3" id="approvedCount">0</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-bg-danger mb-3">
                <div class="card-body text-center">
                    <h5 class="card-title">Rejected Students</h5>
                    <p class="card-text fs-3" id="rejectedCount">0</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-bg-warning mb-3">
                <div class="card-body text-center">
                    <h5 class="card-title">Pending Students</h5>
                    <p class="card-text fs-3" id="pendingCount">0</p>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body chart-container">
            <canvas id="statusChart"></canvas>
        </div>
    </div>
</div>

<script>
const ctx = document.getElementById('statusChart').getContext('2d');
const statusChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: ['Approved', 'Rejected', 'Pending'],
        datasets: [{
            label: 'Students Status',
            data: [0,0,0],
            backgroundColor: ['#198754', '#dc3545', '#ffc107'],
            borderColor: ['#ffffff','#ffffff','#ffffff'],
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { position: 'bottom' },
            title: { display: true, text: 'Students Status Distribution' }
        }
    }
});

// Function to fetch data and update chart
function updateChart(){
    $.getJSON('dashboard_data.php', function(data){
        $('#approvedCount').text(data.approved);
        $('#rejectedCount').text(data.rejected);
        $('#pendingCount').text(data.pending);

        statusChart.data.datasets[0].data = [data.approved, data.rejected, data.pending];
        statusChart.update();
    });
}

// Initial load
updateChart();

// Update every 5 seconds
setInterval(updateChart, 5000);
</script>

</body>
</html>
