<?php
/**
 * ১. পাথ সেটআপ
 * ফাইলটি attendance/ ফোল্ডারে থাকায় রুট ফাইল পেতে '../' ব্যবহার নিশ্চিত করুন।
 */
$rootPath = dirname(__DIR__);
require_once $rootPath . '/config.php';
require_once $rootPath . '/common_links.php';

// ২. লগইন চেক (Header লোড করার আগেই চেক করা ভালো)
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['teacher','admin'])) {
    header("Location: " . ROOT_URL . "login.php");
    exit;
}

$page_title = 'Afternoon Absent Record'; 

// ৩. ক্লাস লোড করা
$classes = $pdo->query("SELECT DISTINCT class_name FROM class_section ORDER BY class_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// ৪. হেডার রিকোয়ার (পাথ ফিক্সড)
if ($_SESSION['role'] === 'admin') {
    require_once $rootPath . '/admin/header_admin.php';
} else {
    require_once $rootPath . '/header.php';
}
?>

<div class="container py-4 main-content"> 
    <div class="card shadow-sm">
        <div class="card-header bg-danger text-white">
            <h4 class="mb-0">🕒 Afternoon Absent (Tick = Absent)</h4>
        </div>
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <select id="class" class="form-select">
                        <option value="">Select Class</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?= $c['class_name'] ?>"><?= $c['class_name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <select id="section" class="form-select">
                        <option value="">Select Section</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <button id="load" class="btn btn-primary w-100">🔍 Load Students</button>
                </div>
            </div>

            <form id="attForm">
                <input type="hidden" name="class" id="h_class">
                <input type="hidden" name="section" id="h_section">
                <input type="hidden" name="session" value="afternoon">
                
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Roll</th>
                                <th>Name</th>
                                <th class="text-center">Absent</th>
                            </tr>
                        </thead>
                        <tbody id="students">
                            <tr><td colspan="4" class="text-center">Please select class and section first.</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-center mt-3">
                    <button type="submit" class="btn btn-danger px-5">💾 Save Afternoon Absent</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
// Section লোড (AJAX পাথ বর্তমান ফোল্ডারেই থাকবে)
$('#class').change(function(){ 
    let selectedClass = $(this).val();
    if(selectedClass) {
        $.post('get_sections.php', {class: selectedClass}, function(data) {
            $('#section').html(data);
        });
    } else {
        $('#section').html('<option value="">Select Section</option>');
    }
});

// Student লোড
$('#load').click(function(){
    let c = $('#class').val();
    let s = $('#section').val(); 
    
    if (!c || !s) {
        return alert('Please select both class & section');
    }
    
    $('#h_class').val(c); 
    $('#h_section').val(s);
    
    $.post('get_students.php', {class: c, section: s, session: 'afternoon'}, function(html) {
        $('#students').html(html);
    });
});

// ফর্ম সেভ করা
$('#attForm').submit(function(e){ 
    e.preventDefault();
    if ($('#students input[type="checkbox"]').length === 0) {
        return alert('Load students before saving.');
    }
    
    if(!confirm('Are you sure you want to save this record?')) return;

    $.post('save_afternoon.php', $(this).serialize(), function(res) {
        alert(res); 
        location.reload(); // ডাটা সেভ হওয়ার পর পেজ রিফ্রেশ করা নিরাপদ
    });
});
</script>

<?php 
// ৫. ফুটার রিকোয়ার
if ($_SESSION['role'] === 'admin') {
    require_once $rootPath . '/admin/footer_admin.php';
} else {
    require_once $rootPath . '/footer.php';
}
?>