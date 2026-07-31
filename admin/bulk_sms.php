<?php
/**
 * admin/bulk_sms.php
 * Cleaned version - Fixes "Cannot redeclare sendSMS()" error
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php'; 

// অ্যাডমিন চেক
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$page_title = "Bulk SMS";

// ১. SMS Helper লোড (এরর এড়াতে require_once ব্যবহার করা হয়েছে)
if (file_exists(__DIR__ . '/sms_helper.php')) {
    require_once __DIR__ . '/sms_helper.php';
} else {
    die("Error: sms_helper.php not found in admin directory.");
}

// ২. ফাংশন চেক: যদি sms_helper এ sendSMS না থাকে তবেই নতুন করে তৈরি হবে
// এটি আপনার Fatal Error টি সমাধান করবে
if (!function_exists('sendSMS')) {
    function sendSMS($phone, $message) {
        // যদি আপনার হেল্পার ফাইলে ফাংশনের নাম sendPaymentSMS হয়
        if (function_exists('sendPaymentSMS')) {
            return sendPaymentSMS($phone, $message);
        }
        return "error: no sms function found";
    }
}

// --------- Templates (DB or Fallback) ----------
$templates = [];
try {
    $chk = $pdo->query("SHOW TABLES LIKE 'sms_templates'");
    if ($chk->fetchColumn()) {
        $t = $pdo->query("SELECT title, body FROM sms_templates WHERE is_active=1 ORDER BY id DESC");
        $templates = $t->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

if (!$templates) {
    $templates = [
        ['title' => 'ফি/জরিমানা অনুরোধ', 'body' => "প্রিয় অভিভাবক, আপনার সন্তানের বকেয়া/জরিমানা রয়েছে। অনুগ্রহ করে দ্রুত পরিশোধ করুন। ধন্যবাদ।"],
        ['title' => 'আজ অনুপস্থিত', 'body' => "প্রিয় অভিভাবক, আজ আপনার সন্তান স্কুলে অনুপস্থিত ছিল। কোনো সমস্যা থাকলে স্কুলে যোগাযোগ করুন।"],
        ['title' => 'আগামীকাল পরীক্ষা', 'body' => "প্রিয় অভিভাবক, আগামীকাল পরীক্ষা রয়েছে। সময়মতো উপস্থিত থাকতে অনুরোধ করা হলো। ধন্যবাদ।"],
    ];
}

// --------- Inputs & Initialization ----------
$class     = $_REQUEST['class'] ?? '';
$section   = $_REQUEST['section'] ?? '';
$send_mode = $_REQUEST['send_mode'] ?? 'ALL';
$today     = date('Y-m-d');

$message = '';
$message_type = 'success';
$preview_students = [];
$total_ready = 0;

// --------- Load Preview ----------
if ($class && $section) {
    if ($send_mode === 'ABSENT_TODAY') {
        $sql = "SELECT DISTINCT s.id, s.name, s.roll_number, s.parent_phone 
                FROM students s 
                JOIN attendance a ON a.student_id = s.id 
                WHERE s.class = ? AND s.section = ? AND a.attendance_date = ? AND LOWER(a.status) = 'absent' 
                ORDER BY s.roll_number ASC";
        $st = $pdo->prepare($sql);
        $st->execute([$class, $section, $today]);
    } else {
        $st = $pdo->prepare("SELECT id, name, roll_number, parent_phone FROM students WHERE class = ? AND section = ? ORDER BY roll_number ASC");
        $st->execute([$class, $section]);
    }
    $preview_students = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($preview_students as $s) if (trim($s['parent_phone'] ?? '') !== '') $total_ready++;
}

// --------- SEND ACTION (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_sms'])) {
    $sms_text = trim($_POST['sms_text'] ?? '');
    $test_number = trim($_POST['test_number'] ?? '');
    $selected_ids = $_POST['selected_ids'] ?? [];

    if ($sms_text === '') {
        $message_type = 'danger'; $message = "❌ SMS message লিখুন।";
    } else {
        $targets = [];
        if ($send_mode === 'SELECTED' && !empty($selected_ids)) {
            $in = implode(',', array_fill(0, count($selected_ids), '?'));
            $st = $pdo->prepare("SELECT id, name, parent_phone FROM students WHERE id IN ($in)");
            $st->execute($selected_ids);
            $targets = $st->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $targets = $preview_students;
        }

        if (!empty($targets) || $test_number !== '') {
            $sent = 0; $failed = 0; $skipped = 0;
            $log_stmt = $pdo->prepare("INSERT INTO sms_logs (student_id, student_name, phone, message, status, sent_at) VALUES (?, ?, ?, ?, ?, NOW())");

            // ১. টেস্ট নম্বরে পাঠানো
            if ($test_number !== '') {
                $resp = sendSMS($test_number, $sms_text);
                $status = (stripos($resp, "success") !== false) ? "success" : "failed";
                $log_stmt->execute([0, "TEST", $test_number, $sms_text, $status]);
                $sent++;
            }

            // ২. বাল্ক মেসেজ পাঠানো
            foreach ($targets as $stu) {
                $phone = trim($stu['parent_phone'] ?? '');
                if ($phone === '') { $skipped++; continue; }
                
                $resp = sendSMS($phone, $sms_text);
                $status = (stripos($resp, "success") !== false) ? "success" : "failed";
                $log_stmt->execute([$stu['id'], $stu['name'], $phone, $sms_text, $status]);
                
                if ($status === "success") $sent++; else $failed++;
                usleep(100000); // হালকা ডিলে
            }
            $message = "✅ SMS রিপোর্ট: পাঠানো হয়েছে $sent, ব্যর্থ $failed, ফোন নম্বর নেই $skipped";
        }
    }
}

require 'header_admin.php';
?>

<div class="container-fluid py-4 bg-light min-vh-100">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold text-primary mb-0"><i class="fas fa-sms"></i> Bulk SMS Panel</h4>
        <a href="sms_reportshow.php" class="btn btn-dark shadow-sm btn-sm"><i class="fas fa-history"></i> SMS Logs</a>
    </div>

    <?php if($message): ?>
        <div class="alert alert-<?= $message_type ?> shadow-sm border-0 alert-dismissible fade show">
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-primary text-white fw-bold py-3">মেসেজ কনফিগারেশন</div>
                <div class="card-body">
                    <form method="post" id="smsForm">
                        <div class="mb-3">
                            <label class="small fw-bold">ক্লাস</label>
                            <select name="class" id="classSelect" class="form-select border-primary" onchange="fetchSections(this.value)" required>
                                <option value="">Select Class</option>
                                <?php for($i=6;$i<=12;$i++) echo "<option value='$i' ".($class==$i?'selected':'').">Class $i</option>"; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="small fw-bold">সেকশন</label>
                            <select name="section" id="sectionSelect" class="form-select border-primary" onchange="reloadPreview()" required>
                                <option value="">Select Section</option>
                                <?php if($section) echo "<option value='$section' selected>$section</option>"; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="small fw-bold">সেন্ড মোড</label>
                            <select name="send_mode" class="form-select bg-light" onchange="reloadPreview()">
                                <option value="ALL" <?= ($send_mode==='ALL'?'selected':'') ?>>সবাইকে (All)</option>
                                <option value="SELECTED" <?= ($send_mode==='SELECTED'?'selected':'') ?>>সিলেক্ট করা শিক্ষার্থীদের</option>
                                <option value="ABSENT_TODAY" <?= ($send_mode==='ABSENT_TODAY'?'selected':'') ?>>আজ যারা অনুপস্থিত</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="small fw-bold">টেমপ্লেট</label>
                            <select class="form-select" id="templateSelect">
                                <option value="">-- টেমপ্লেট বেছে নিন --</option>
                                <?php foreach($templates as $t): ?>
                                    <option value="<?= htmlspecialchars($t['body']) ?>"><?= htmlspecialchars($t['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="small fw-bold text-danger">টেস্ট নম্বর (ঐচ্ছিক)</label>
                            <input type="text" name="test_number" class="form-control" placeholder="8801700000000">
                        </div>

                        <div class="mb-3">
                            <label class="small fw-bold">মেসেজ</label>
                            <textarea name="sms_text" id="smsText" class="form-control" rows="5" required></textarea>
                            <div class="text-end small text-muted mt-1" id="charCount">0 chars</div>
                        </div>

                        <div id="selectedHiddenBox"></div>
                        <button type="submit" name="send_sms" class="btn btn-primary w-100 fw-bold py-2 shadow" onclick="return confirm('আপনি কি নিশ্চিত?')">
                            <i class="fas fa-paper-plane me-1"></i> মেসেজ পাঠান
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3">
                    <span>প্রিভিউ লিস্ট</span>
                    <span class="badge bg-success">সচল ফোন: <?= $total_ready ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 550px;">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <?php if($send_mode==='SELECTED'): ?><th><input type="checkbox" id="checkAll"></th><?php endif; ?>
                                    <th>রোল</th>
                                    <th>নাম</th>
                                    <th>ফোন</th>
                                    <th>অবস্থা</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if($preview_students): foreach($preview_students as $s): ?>
                                    <tr>
                                        <?php if($send_mode==='SELECTED'): ?>
                                            <td><input type="checkbox" class="stuCheck" value="<?= $s['id'] ?>"></td>
                                        <?php endif; ?>
                                        <td><?= $s['roll_number'] ?></td>
                                        <td><?= htmlspecialchars($s['name']) ?></td>
                                        <td><?= $s['parent_phone'] ?: '<span class="text-danger">নেই</span>' ?></td>
                                        <td>
                                            <?= $s['parent_phone'] ? '<span class="badge bg-soft-success text-success">Ready</span>' : '<span class="badge bg-soft-danger text-danger">Missing</span>' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; else: ?>
                                    <tr><td colspan="5" class="text-center py-5 text-muted">ক্লাস ও সেকশন সিলেক্ট করলে লিস্ট এখানে দেখাবে।</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// ১. ক্যারেক্টার কাউন্টার ও টেমপ্লেট লোড
const smsText = document.getElementById('smsText');
const charCount = document.getElementById('charCount');
const templateSelect = document.getElementById('templateSelect');

smsText.addEventListener('input', () => { charCount.textContent = smsText.value.length + " chars"; });
templateSelect.addEventListener('change', function() {
    if(this.value) { smsText.value = this.value; charCount.textContent = smsText.value.length + " chars"; }
});

// ২. সেকশন লোড (AJAX)
function fetchSections(cls) {
    const secSelect = document.getElementById('sectionSelect');
    if(!cls) return;
    fetch('get_sections_ajax.php?class=' + cls)
        .then(res => res.json())
        .then(data => {
            secSelect.innerHTML = '<option value="">Select Section</option>';
            data.forEach(s => secSelect.innerHTML += `<option value="${s}">${s}</option>`);
        });
}

// ৩. পেজ রিলোড প্রিভিউ
function reloadPreview() {
    const cls = document.getElementById('classSelect').value;
    const sec = document.getElementById('sectionSelect').value;
    const mode = document.querySelector('select[name="send_mode"]').value;
    if(cls && sec) window.location.href = `bulk_sms.php?class=${cls}&section=${sec}&send_mode=${mode}`;
}

// ৪. সাবমিট হ্যান্ডলিং
document.getElementById('smsForm').onsubmit = function() {
    const box = document.getElementById('selectedHiddenBox');
    box.innerHTML = '';
    document.querySelectorAll('.stuCheck:checked').forEach(ch => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'selected_ids[]';
        input.value = ch.value;
        box.appendChild(input);
    });
};

// সিলেক্ট অল ফিচার
const checkAll = document.getElementById('checkAll');
if(checkAll) {
    checkAll.onclick = () => {
        document.querySelectorAll('.stuCheck').forEach(ch => ch.checked = checkAll.checked);
    };
}
</script>

<style>
    .bg-soft-success { background: #e8fadf; }
    .bg-soft-danger { background: #fceaea; }
    .table th { font-size: 0.85rem; text-transform: uppercase; }
</style>

<?php require 'footer_admin.php'; ?>