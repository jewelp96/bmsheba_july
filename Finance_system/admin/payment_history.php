<?php
// ফাইল: admin/payment_history.php
session_start();
require '../header01.php'; 
?>

<div class="container-fluid py-4">
    
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-sm-flex align-items-center justify-content-between bg-white">
            <h5 class="m-0 font-weight-bold text-primary"><i class="fas fa-history me-2"></i> পেমেন্ট হিস্ট্রি (Payment Records)</h5>
            
            <div class="d-flex mt-2 mt-sm-0 position-relative">
                <input type="text" id="search_text" class="form-control form-control-sm" placeholder="Student ID, নাম বা Txn ID..." style="min-width: 250px;">
                <span id="loader" class="position-absolute end-0 top-50 translate-middle-y me-2" style="display:none;">
                    <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                </span>
            </div>
        </div>
        
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle" width="100%" cellspacing="0">
                    <thead class="table-light">
                        <tr>
                            <th>তারিখ</th>
                            <th>শিক্ষার্থী (Student ID)</th>
                            <th>শ্রেণি</th>
                            <th>ফি বিবরণ</th>
                            <th>ট্রানজেকশন আইডি</th>
                            <th class="text-end">টাকা</th>
                            <th class="text-center">স্ট্যাটাস</th>
                        </tr>
                    </thead>
                    <tbody id="payment_table_body">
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
    function load_data(page, query = '') {
        $('#loader').show();
        $.ajax({
            url: "fetch_payment_data.php",
            method: "POST",
            data: {page: page, query: query},
            dataType: "json",
            success: function(data) {
                $('#payment_table_body').html(data.table_data);
                $('#pagination_link').html(data.pagination);
                $('#total_records').text(data.total);
                $('#loader').hide();
            },
            error: function(xhr, status, error) {
                console.error(xhr.responseText);
                $('#payment_table_body').html('<tr><td colspan="7" class="text-center text-danger">ডাটা লোড করতে সমস্যা হচ্ছে! (Check Console)</td></tr>');
                $('#loader').hide();
            }
        });
    }

    load_data(1);

    $('#search_text').keyup(function(){
        var search = $(this).val();
        load_data(1, search);
    });

    $(document).on('click', '.page-scroll', function(){
        var page = $(this).data('page_number');
        var search = $('#search_text').val();
        load_data(page, search);
    });
});
</script>

<?php require '../footer_admin.php'; ?>