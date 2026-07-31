<?php
// session_start(); // <<<--- এটি মুছে ফেলা হলো
require '../config.php';

// লগইন চেক (header.php রিকোয়ার হওয়ার আগে সেশন ডেটা ব্যবহার করা দরকার)
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'teacher' && $_SESSION['role'] != 'admin')) {
    header('Location: login.php');
    exit;
}

// এই ভ্যারিয়েবলটি header.php-এ পেজের টাইটেল সেট করবে
$page_title = 'অ্যাটেনডেন্সের জন্য ক্লাস নির্বাচন'; 

// Fetch all distinct classes
$stmt = $pdo->query("SELECT DISTINCT class_name FROM class_section ORDER BY class_name DESC");
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ----------------------------------------------------
// ✅ HEADER ফাইল রিকোয়ার করুন
// ----------------------------------------------------
require '../header.php'; 
// ----------------------------------------------------
?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<div class="container mt-5 main-content">
    <div class="row justify-content-center">
        <div class="col-md-6 col-sm-10 col-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="card-title mb-4 text-center">অ্যাটেনডেন্সের জন্য ক্লাস নির্বাচন করুন</h2>

                    <form action="take_attendance.php" method="get" novalidate>
                        <div class="mb-3">
                            <label for="class" class="form-label">ক্লাস:</label>
                            <select id="class" name="class" class="form-select" required>
                                <option value="" disabled selected>ক্লাস নির্বাচন করুন</option>
                                <?php foreach($classes as $c): ?>
                                    <option value="<?= $c['class_name'] ?>"><?= $c['class_name'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="section" class="form-label">সেকশন:</label>
                            <select id="section" name="section" class="form-select" required>
                                <option value="" disabled selected>সেকশন নির্বাচন করুন</option>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="session" class="form-label">সেশন:</label>
                            <select id="session" name="session" class="form-select" required>
                                <option value="" disabled selected>সেশন নির্বাচন করুন</option>
                                <option value="morning">সকাল</option>
                                <option value="afternoon">টিফিনের পর</option>
                            </select>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">অ্যাটেনডেন্স নিন</button>
                        </div>
                    </form>

                    <div class="mt-3 text-center">
                        <a href="dashboard.php" class="text-decoration-none">&larr; ড্যাশবোর্ডে ফিরে যান</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// jQuery কোড ফুটারে Bootstrap JS এর আগে রাখতে হবে, তাই এটি এখানে রাখা হলো।
$(document).ready(function(){
    $('#class').change(function(){
        var className = $(this).val();
        if(className){
            $.ajax({
                url: 'get_sections.php',
                type: 'POST',
                data: {class: className},
                success:function(data){
                    $('#section').html(data);
                }
            });
        } else {
            $('#section').html('<option value="" disabled selected>সেকশন নির্বাচন করুন</option>');
        }
    });
});
</script>

<?php 
// ----------------------------------------------------
// ✅ FOOTER ফাইল রিকোয়ার করুন
// ----------------------------------------------------
require '../footer.php'; 
?>