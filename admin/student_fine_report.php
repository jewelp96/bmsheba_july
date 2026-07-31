<?php
if (session_status() === PHP_SESSION_NONE) session_start();
// ১. পাথ আপডেট: config.php মেইন ডিরেক্টরিতে আছে তাই এক ধাপ পেছনে যেতে হবে
require '../config.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'teacher'])) {
    header("Location: ../login.php"); exit;
}

// ফিল্টার ডাটা রিসিভ
$class    = $_GET['class'] ?? '';
$section  = $_GET['section'] ?? '';
$roll     = $_GET['roll'] ?? '';
$student_id_search = $_GET['student_id'] ?? '';
$name_search = $_GET['name'] ?? '';
$from_date = $_GET['from_date'] ?? date("Y-m-01");
$to_date   = $_GET['to_date'] ?? date("Y-m-t");

$where = ["1=1"];
$params = [':from' => $from_date, ':to' => $to_date];

// সার্চ লজিক
if ($class !== '')   { $where[] = "s.class = :class"; $params[':class'] = $class; }
if ($section !== '') { $where[] = "s.section = :section"; $params[':section'] = $section; }
if ($roll !== '')    { $where[] = "s.roll_number = :roll"; $params[':roll'] = $roll; }
if ($student_id_search !== '') { $where[] = "s.id = :sid"; $params[':sid'] = $student_id_search; }
if ($name_search !== '') { $where[] = "s.name LIKE :name"; $params[':name'] = "%$name_search%"; }

$where_sql = implode(" AND ", $where);

// মেইন কুয়েরি (সকাল ও বিকাল আলাদা করার লজিকসহ)
$main_sql = "
    SELECT s.id AS student_id, s.name, s.roll_number, s.class, s.section,
    COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' AND (LOWER(a.attendance_session)='morning' OR a.attendance_session IS NULL OR a.attendance_session='') THEN a.fine_amount ELSE 0 END),0) AS morning_fine,
    COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' AND LOWER(a.attendance_session)='afternoon' THEN a.fine_amount ELSE 0 END),0) AS afternoon_fine,
    COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' THEN a.fine_amount ELSE 0 END),0) AS system_total
    FROM students s
    LEFT JOIN attendance a ON a.student_id = s.id AND a.attendance_date BETWEEN :from AND :to
    WHERE $where_sql
    GROUP BY s.id
    HAVING (system_total > 0)
    ORDER BY s.class ASC, s.roll_number ASC";

$stmt = $pdo->prepare($main_sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ২. হেডার পাথ আপডেট: এখন ফাইলটি admin ফোল্ডারে তাই সরাসরি ফাইল কল হবে
if ($_SESSION['role'] === 'admin') require 'header_admin.php';
else require '../header.php';
?>

<style>
    .search-box { background: #fff; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); }
    .table-card { background: #fff; border-radius: 15px; overflow: hidden; }
    .checkbox-lg { width: 1.2rem; height: 1.2rem; cursor: pointer; }
    
    @media (max-width: 768px) {
        .table thead { display: none; }
        .table tr { display: block; border: 1px solid #eee; margin-bottom: 15px; border-radius: 10px; padding: 10px; background: #fff; position: relative; }
        .table td { display: block; text-align: right; border: none !important; padding: 8px 10px; position: relative; padding-left: 50%; }
        .table td::before { content: attr(data-label); position: absolute; left: 10px; font-weight: bold; color: #555; }
        .btn-bulk-edit { width: 100%; margin-top: 10px; }
    }
</style>

<div class="container-fluid py-4 bg-light min-vh-100">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <h4 class="fw-bold m-0"><i class="fas fa-file-invoice-dollar text-primary"></i> জরিমানা রিপোর্ট (সেশন ভিত্তিক)</h4>
        <button type="button" class="btn btn-primary fw-bold px-4 btn-bulk-edit no-print shadow-sm" onclick="openBulkEdit()">
            <i class="fas fa-check-double me-1"></i> একসাথে ঠিক করুন
        </button>
    </div>

    <div class="search-box p-4 mb-4 no-print border">
        <form method="get" class="row g-3">
            <div class="col-md-2 col-6">
                <label class="small fw-bold text-muted">শুরুর তারিখ</label>
                <input type="date" name="from_date" value="<?= $from_date ?>" class="form-control shadow-sm">
            </div>
            <div class="col-md-2 col-6">
                <label class="small fw-bold text-muted">শেষ তারিখ</label>
                <input type="date" name="to_date" value="<?= $to_date ?>" class="form-control shadow-sm">
            </div>
            <div class="col-md-2 col-6">
                <label class="small fw-bold text-muted">ক্লাস</label>
                <select name="class" id="classSelect" class="form-select border-primary shadow-sm">
                    <option value="">সকল ক্লাস</option>
                    <?php for($i=6;$i<=12;$i++) echo "<option value='$i' ".($class==$i?'selected':'').">Class $i</option>"; ?>
                </select>
            </div>
            <div class="col-md-2 col-6">
                <label class="small fw-bold text-muted">সেকশন</label>
                <select name="section" id="sectionSelect" class="form-select border-info shadow-sm">
                    <option value="<?= $section ?>"><?= $section ?: 'Section' ?></option>
                    </select>
            </div>
            <div class="col-md-2 col-6">
                <label class="small fw-bold text-muted">রোল</label>
                <input type="text" name="roll" value="<?= $roll ?>" class="form-control shadow-sm" placeholder="Roll">
            </div>
            <div class="col-md-2 col-6">
                <label class="small fw-bold text-muted">ID</label>
                <input type="text" name="student_id" value="<?= $student_id_search ?>" class="form-control shadow-sm" placeholder="Student ID">
            </div>
            <div class="col-md-10 col-12">
                <input type="text" name="name" value="<?= $name_search ?>" class="form-control shadow-sm" placeholder="শিক্ষার্থীর নাম লিখে খুঁজুন">
            </div>
            <div class="col-md-2 col-12 d-grid">
                <button type="submit" class="btn btn-dark fw-bold shadow-sm">অনুসন্ধান করুন</button>
            </div>
        </form>
    </div>

    <div class="table-card shadow-sm border">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-dark text-white text-center">
                    <tr>
                        <th width="45"><input type="checkbox" id="checkAll" class="checkbox-lg"></th>
                        <th class="text-start">রোল ও নাম</th>
                        <th>সকাল (Morning)</th> <th>বিকাল (Afternoon)</th> <th>সর্বমোট</th>
                        <th class="no-print">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="text-center">
                <?php if($rows): foreach ($rows as $r): ?>
                    <tr>
                        <td data-label="সিলেক্ট"><input type="checkbox" class="student-checkbox checkbox-lg" value="<?= $r['student_id'] ?>"></td>
                        <td data-label="শিক্ষার্থী" class="text-start">
                            <span class="text-primary fw-bold"><?= $r['roll_number'] ?></span> - <?= htmlspecialchars($r['name']) ?>
                            <div class="text-muted small">ID: <?= $r['student_id'] ?> | <?= $r['class'] ?>-<?= $r['section'] ?></div>
                        </td>
                        <td data-label="সকাল">৳ <?= number_format($r['morning_fine']) ?></td>
                        <td data-label="বিকাল">৳ <?= number_format($r['afternoon_fine']) ?></td>
                        <td data-label="মোট" class="fw-bold text-danger">৳ <?= number_format($r['system_total']) ?></td>
                        <td data-label="অ্যাকশন" class="no-print">
                            <button type="button" class="btn btn-sm btn-warning fw-bold px-3 shadow-sm" 
                                    onclick="openSingleEdit(<?= $r['student_id'] ?>, '<?= addslashes($r['name']) ?>')">ঠিক করুন</button>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6" class="py-5 text-muted">কোনো জরিমানা তথ্য পাওয়া যায়নি।</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="quickEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="quickEditForm" class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold">হাজিরা সংশোধন</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <input type="hidden" name="student_id" id="modal_student_id">
                <input type="hidden" name="from_date" value="<?= $from_date ?>">
                <input type="hidden" name="to_date" value="<?= $to_date ?>">
                <h6 id="modal_student_name" class="fw-bold text-primary mb-4 fs-5"></h6>
                
                <div class="row g-3 text-start">
                    <div class="col-12">
                        <label class="fw-bold small mb-1">সকাল (Morning) সেশন</label> 
                        <select name="morning_status" class="form-select border-primary">
                            <option value="keep">অপরিবর্তিত রাখুন</option>
                            <option value="present">উপস্থিত (জরিমানা মুছুন)</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="fw-bold small mb-1">বিকাল (Afternoon) সেশন</label> 
                        <select name="afternoon_status" class="form-select border-info">
                            <option value="keep">অপরিবর্তিত রাখুন</option>
                            <option value="present">উপস্থিত (জরিমানা মুছুন)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" id="saveBtn" class="btn btn-success w-100 fw-bold py-2 shadow">আপডেট নিশ্চিত করুন</button>
            </div>
        </form>
    </div>
</div>

<script>
// ৩. সেকশন অটো লোড পাথ আপডেট: ফাইলটি attendance ফোল্ডারে আছে
document.getElementById('classSelect').addEventListener('change', function() {
    const classVal = this.value;
    const sectionSelect = document.getElementById('sectionSelect');
    if (!classVal) { sectionSelect.innerHTML = '<option value="">Section</option>'; return; }

    const formData = new FormData();
    formData.append('class', classVal);

    // পাথ আপডেট করা হয়েছে: ../attendance/ ফোল্ডার কল করা হচ্ছে
    fetch('../attendance/get_sections.php', { 
        method: 'POST', 
        body: formData 
    })
    .then(res => res.text())
    .then(data => { sectionSelect.innerHTML = data; });
});

// ৪. ডাটা সাবমিট পাথ আপডেট: ফাইলটি attendance ফোল্ডারে আছে
document.getElementById('quickEditForm').onsubmit = function(e) {
    e.preventDefault();
    const btn = document.getElementById('saveBtn');
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> প্রসেসিং...';

    // পাথ আপডেট করা হয়েছে
    fetch('../attendance/ajax_quick_edit.php', { method: 'POST', body: new FormData(this) })
    .then(res => res.text()).then(data => { 
        alert(data); 
        location.reload(); 
    });
};

document.getElementById('checkAll').onclick = function() {
    document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = this.checked);
};

function openSingleEdit(id, name) {
    document.getElementById('modal_student_id').value = id;
    document.getElementById('modal_student_name').innerText = "শিক্ষার্থী: " + name;
    new bootstrap.Modal(document.getElementById('quickEditModal')).show();
}

function openBulkEdit() {
    let ids = Array.from(document.querySelectorAll('.student-checkbox:checked')).map(cb => cb.value);
    if (ids.length === 0) return alert("দয়া করে অন্তত একজন শিক্ষার্থী সিলেক্ট করুন!");
    document.getElementById('modal_student_id').value = ids.join(',');
    document.getElementById('modal_student_name').innerText = ids.length + " জন শিক্ষার্থী নির্বাচিত";
    new bootstrap.Modal(document.getElementById('quickEditModal')).show();
}
</script>

<?php 
// ৫. ফুটার পাথ আপডেট
if ($_SESSION['role'] === 'admin') require 'footer_admin.php';
else require '../footer.php';
?>