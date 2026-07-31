<?php
session_start();

// সিকিউরিটি চেক
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

// ১. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid mt-4">
    <div class="card shadow">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <h4 class="mb-0">❌ Rejected Applicants List</h4>
            <input type="text" id="search_text" class="form-control w-25" placeholder="Search by Name, App ID, Mobile...">
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>SL</th>
                            <th>App No</th>
                            <th>Student Name</th>
                            <th>Father's Name</th>
                            <th>Mobile</th>
                            <th>Photo</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="table_data">
                        </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function(){
    function load_data(query) {
        $.ajax({
            url: "ajax_search.php",
            method: "POST",
            data: {search: query, status: 'Rejected'}, 
            success: function(data) {
                $('#table_data').html(data);
            }
        });
    }

    load_data();

    $('#search_text').keyup(function(){
        var search = $(this).val();
        load_data(search);
    });
});
</script>

<?php 
// ২. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>