<?php
require_once '../config.php';
require_once '../common_links.php';

// অ্যাডমিন চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php"); 
    exit;
}

$page_title = 'হাজিরা ও জরিমানা সংশোধন (Admin)';
require_once 'header_admin.php';

// ক্লাসের তালিকা আনা
$classes = $pdo->query("SELECT DISTINCT class_name FROM class_section ORDER BY class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container py-4">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white py-3">
            <h5 class="mb-0 fw-bold">🛠 হাজিরা ও জরিমানা সংশোধন (অ্যাডমিন প্যানেল)</h5>
        </div>
        <div class="card-body bg-light">
            <div class="row g-3 mb-4 p-3 bg-white rounded shadow-sm">
                <div class="col-md-3">
                    <label class="form-label fw-bold small">তারিখ</label>
                    <input type="date" id="date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small">ক্লাস</label>
                    <select id="class" class="form-select">
                        <option value="">Select Class</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?= htmlspecialchars($c['class_name']) ?>"><?= htmlspecialchars($c['class_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small">সেকশন</label>
                    <select id="section" class="form-select">
                        <option value="">Select Section</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button id="load_data" class="btn btn-dark w-100 fw-bold">🔍 ডাটা লোড করুন</button>
                </div>
            </div>

            <div class="table-responsive rounded shadow-sm bg-white">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark text-center">
                        <tr>
                            <th width="8%">রোল</th>
                            <th>শিক্ষার্থীর নাম</th>
                            <th width="15%">সকাল (Morning)</th>
                            <th width="15%">টিফিন-পর (Afternoon)</th>
                            <th width="15%">জরিমানা (৳)</th>
                            <th width="12%">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody id="data_table">
                        <tr><td colspan="6" class="text-center p-4 text-muted">ফিল্টার ব্যবহার করে ডাটা লোড করুন।</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    // ১. ক্লাস সিলেক্ট করলে সেকশন লোড হবে (GET মেথড ব্যবহার করে)
    $('#class').on('change', function() {
        var className = $(this).val();
        if (className) {
            $.ajax({
                url: 'get_sections_ajax.php', 
                method: 'GET',
                data: { class: className, format: 'html' },
                success: function(data) {
                    $('#section').html(data); // সেকশন ড্রপডাউন লোড হবে
                },
                error: function() {
                    alert('সেকশন লোড করতে সমস্যা হয়েছে।');
                }
            });
        } else {
            $('#section').html('<option value="">Select Section</option>');
        }
    });

    // ২. ডাটা লোড বাটন ক্লিক করলে টেবিল আসবে
    $('#load_data').on('click', function() {
        var date = $('#date').val();
        var class_val = $('#class').val();
        var section = $('#section').val();

        if (date && class_val && section) {
            $('#data_table').html('<tr><td colspan="6" class="text-center">লোড হচ্ছে...</td></tr>');
            $.ajax({
                url: 'get_attendance_master.php',
                method: 'POST',
                data: { date: date, class: class_val, section: section },
                success: function(response) {
                    $('#data_table').html(response); // টেবিল ডাটা দেখাবে
                },
                error: function() {
                    alert('ডাটা লোড করতে সমস্যা হয়েছে।');
                }
            });
        } else {
            alert('দয়া করে তারিখ, ক্লাস এবং সেকশন সিলেক্ট করুন।');
        }
    });

    // ৩. আপডেট বাটন ক্লিক করলে ডাটা সেভ করা
    $(document).on('click', '.save-btn', function() {
        var btn = $(this);
        var studentId = btn.data('id'); 
        var date = $('#date').val(); // তারিখ ইনপুট থেকে নেওয়া
        
        var morning = $('.morning-' + studentId).val();
        var afternoon = $('.afternoon-' + studentId).val();
        var fine = $('.fine-' + studentId).val();

        btn.prop('disabled', true).text('Updating...');

        $.ajax({
            url: 'update_master_attendance.php',
            method: 'POST',
            data: {
                student_id: studentId,
                date: date,
                morning: morning,
                afternoon: afternoon,
                fine: fine
            },
            success: function(response) {
                if (response.trim() === 'success') {
                    alert('রোল ' + btn.closest('tr').find('td:first').text() + ' এর তথ্য সফলভাবে আপডেট হয়েছে!');
                } else {
                    // এরর মেসেজ হ্যান্ডেল করা
                    alert('এরর: ' + response);
                }
            },
            error: function() {
                alert('সার্ভারের সাথে যোগাযোগ করা যাচ্ছে না।');
            },
            complete: function() {
                btn.prop('disabled', false).text('Update');
            }
        });
    });
});
</script>

<?php require_once 'footer_admin.php'; ?>