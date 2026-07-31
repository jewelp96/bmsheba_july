<?php
session_start();
require '../header01.php'; 
?>

<div class="container-fluid py-4">
    
    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-white">
            <div class="d-sm-flex align-items-center justify-content-between">
                <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-file-invoice-dollar me-2"></i> পেমেন্ট স্ট্যাটাস রিপোর্ট</h5>
                
                <div class="d-flex gap-2 mt-2 mt-sm-0">
                    <select id="status_filter" class="form-select form-select-sm shadow-sm" style="width: 150px;">
                        <option value="">সকল স্ট্যাটাস</option>
                        <option value="Success">Success (সফল)</option>
                        <option value="Failed">Failed (ব্যর্থ)</option>
                        <option value="Cancelled">Cancelled (বাতিল)</option>
                    </select>

                    <div class="position-relative">
                        <input type="text" id="search_text" class="form-control form-control-sm shadow-sm" placeholder="ID, নাম বা ফোন খুঁজুন..." style="min-width: 220px;">
                        <span id="loader" class="position-absolute end-0 top-50 translate-middle-y me-2" style="display:none;">
                            <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle" width="100%" cellspacing="0">
                    <thead class="bg-light">
                        <tr>
                            <th>Student ID</th>
                            <th>শিক্ষার্থীর নাম (Name)</th>
                            <th>মোবাইল নম্বর (Phone)</th>
                            <th>ট্রানজেকশন আইডি</th>
                            <th>টাকা (Amount)</th>
                            <th class="text-center">স্ট্যাটাস</th>
                            <th class="text-center">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody id="report_table_body">
                        </tbody>
                </table>
            </div>

            <div id="pagination_link"></div>
            <div class="text-center small text-muted mt-2">
                মোট রেকর্ড: <span id="total_records">0</span> টি
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function(){

    function load_data(page, query = '', status = '') {
        $('#loader').show();
        $.ajax({
            url: "fetch_order_status.php",
            method: "POST",
            data: {page: page, query: query, status: status},
            dataType: "json",
            success: function(data) {
                $('#report_table_body').html(data.table_data);
                $('#pagination_link').html(data.pagination);
                $('#total_records').text(data.total);
                $('#loader').hide();
            },
            error: function(xhr, status, error) {
                $('#report_table_body').html('<tr><td colspan="7" class="text-center text-danger">ডাটা লোড সমস্যা!</td></tr>');
                $('#loader').hide();
            }
        });
    }

    load_data(1);

    $('#search_text').keyup(function(){
        var search = $(this).val();
        var status = $('#status_filter').val();
        load_data(1, search, status);
    });

    $('#status_filter').change(function(){
        var status = $(this).val();
        var search = $('#search_text').val();
        load_data(1, search, status);
    });

    $(document).on('click', '.page-scroll', function(){
        var page = $(this).data('page_number');
        var search = $('#search_text').val();
        var status = $('#status_filter').val();
        load_data(page, search, status);
    });
});
</script>

<?php require '../footer_admin.php'; ?>