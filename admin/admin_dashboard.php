<?php
session_start();
require_once '../common_links.php';
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . ROOT_URL . 'login.php');
    exit;
}

// --- Stats ---
$total_students = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$total_teachers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('teacher', 'staff')")->fetchColumn();

$today = date('Y-m-d');
$today_fine_stmt = $pdo->prepare("SELECT COALESCE(SUM(fine_amount),0) FROM attendance WHERE attendance_date = ?");
$today_fine_stmt->execute([$today]);
$total_fine_today = (float)$today_fine_stmt->fetchColumn();

// Today Present/Absent
$today_present = 0; $today_absent = 0;
try {
    $st = $pdo->prepare("SELECT 
        SUM(CASE WHEN LOWER(status)='present' THEN 1 ELSE 0 END) AS p,
        SUM(CASE WHEN LOWER(status)='absent' THEN 1 ELSE 0 END) AS a
        FROM attendance WHERE attendance_date=?");
    $st->execute([$today]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $today_present = (int)($r['p'] ?? 0);
    $today_absent  = (int)($r['a'] ?? 0);
} catch(Exception $e) {}

// Last 7 days chart
$days = [];
$present_series = [];
$absent_series = [];
for ($i=6; $i>=0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $days[] = date('d M', strtotime($d));

    $p = 0; $a = 0;
    try {
        $st2 = $pdo->prepare("SELECT 
            SUM(CASE WHEN LOWER(status)='present' THEN 1 ELSE 0 END) AS p,
            SUM(CASE WHEN LOWER(status)='absent' THEN 1 ELSE 0 END) AS a
            FROM attendance WHERE attendance_date=?");
        $st2->execute([$d]);
        $rr = $st2->fetch(PDO::FETCH_ASSOC) ?: [];
        $p = (int)($rr['p'] ?? 0);
        $a = (int)($rr['a'] ?? 0);
    } catch(Exception $e) {}
    $present_series[] = $p;
    $absent_series[] = $a;
}

// Class-wise fine this month
$month = date('Y-m');
$class_labels = [];
$class_fines = [];
for ($c=6; $c<=12; $c++) {
    $class_labels[] = "Class $c";
    $sum = 0;
    try {
        $st3 = $pdo->prepare("SELECT COALESCE(SUM(fine_amount),0) 
            FROM attendance 
            WHERE class=? AND DATE_FORMAT(attendance_date,'%Y-%m')=? AND LOWER(status)='absent'");
        $st3->execute([$c, $month]);
        $sum = (float)$st3->fetchColumn();
    } catch(Exception $e) {}
    $class_fines[] = $sum;
}

require 'header_admin.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600;700;800&display=swap" rel="stylesheet">

<!-- ✅ External CSS -->
<link rel="stylesheet" href="assets/css/dashboard.css?v=2">

<!-- ✅ Mobile Topbar + Overlay -->
<div class="mobile-bar">
  <button class="toggle-btn" type="button" onclick="toggleSidebar()">☰</button>
  <strong>Admin Dashboard</strong>
</div>
<div class="overlay" onclick="toggleSidebar()"></div>

<div class="dash-shell">
  <div class="dash-wrap">

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">
      <div class="brand">
        <div class="logo">AD</div>
        <div>
          <div class="title">Admin Panel</div>
          <div class="sub">Dashboard & Controls</div>
        </div>
      </div>

      <div class="nav-title">Main</div>
      <a class="nav-btn" href="admin_dashboard.php">
        <span class="left"><span class="ico">🏠</span><span>Dashboard</span></span>
        <span>→</span>
      </a>

      <div class="nav-title">Management</div>

      <button class="nav-btn js-acc" type="button">
        <span class="left"><span class="ico">👨‍🏫</span><span>Teachers</span></span>
        <span class="js-arrow">▸</span>
      </button>
      <div class="submenu">
        <a href="manage_users.php">Manage Teachers</a>
        <a href="manage_teachers.php">Add New Teachers</a>
      </div>

      <button class="nav-btn js-acc" type="button">
        <span class="left"><span class="ico">🎓</span><span>Students</span></span>
        <span class="js-arrow">▸</span>
      </button>
      <div class="submenu">
        <a href="manage_students.php">Manage Students</a>
        <a href="upload.php">Excel Import</a>
      </div>

      <button class="nav-btn js-acc" type="button">
        <span class="left"><span class="ico">✅</span><span>Attendance</span></span>
        <span class="js-arrow">▸</span>
      </button>
      <div class="submenu">
        <a href="<?= ATT_URL ?>take_attendance.php">Take Attendance</a>
        <a href="backdate_attendance.php">Backdate Attendance</a>
        <a href="edit_all_attendance.php"> Edit Present/Absent</a>
      </div>

      <button class="nav-btn js-acc" type="button">
        <span class="left"><span class="ico">💸</span><span>Fine & Reports</span></span>
        <span class="js-arrow">▸</span>
      </button>
      <div class="submenu">
        <a href="fine_report_view.php">Fine Report</a>
        <a href="manage_fine.php">Manage Fine Section</a>
         <a href="student_fine_report.php">Delete Fine</a>
        <a href="fine_override_history.php">Fine Override History</a>
        <a href="fine_setting.php">Fine Settings</a>
      </div>

      <button class="nav-btn js-acc" type="button">
        <span class="left"><span class="ico">📩</span><span>SMS</span></span>
        <span class="js-arrow">▸</span>
      </button>
      <div class="submenu">
        <a href="bulk_sms.php">Bulk SMS</a>
        <a href="sms_reportshow.php">SMS Report</a>
        <a href="sms_templates_manage.php">Template Edit</a>
      </div>

      <div class="nav-title">System</div>
      <a class="nav-btn" href="logs.php">
        <span class="left"><span class="ico">🛡️</span><span>Login History</span></span>
        <span>→</span>
      </a>

      <button class="nav-btn js-acc" type="button">
        <span class="left"><span class="ico">🗄️</span><span>Database</span></span>
        <span class="js-arrow">▸</span>
      </button>
      <div class="submenu">
        <a href="download_db.php">Download DB</a>
        <a href="import_db.php">Restore DB</a>
      </div>

      <a class="nav-btn" href="manage_class_section.php">
        <span class="left"><span class="ico">🧩</span><span>Add Class-Section</span></span>
        <span>→</span>
      </a>

      <a class="nav-btn" href="<?= ROOT_URL ?>logout.php">
        <span class="left"><span class="ico">🚪</span><span>Logout</span></span>
        <span>→</span>
      </a>
    </aside>

    <!-- CONTENT -->
    <main class="content">
      <div class="topbar">
        <div class="hello">
          <div class="h1">Welcome, <?= htmlspecialchars($_SESSION['username']) ?> 👋</div>
          <div class="p">
            আজকের তারিখ: <b><?= htmlspecialchars(date('d-m-Y')) ?></b>
            &nbsp; | &nbsp; <span class="chip"><span class="dot g"></span> System Running</span>
          </div>
        </div>

        <div class="quick-actions">
          <a class="qbtn" href="<?= ATT_URL ?>take_attendance.php">Take Attendance</a>
          <a class="qbtn" href="student_fine_report.php">Fine Report</a>
          <a class="qbtn" href="bulk_sms.php">Bulk SMS</a>
        </div>
      </div>

      <!-- STATS -->
      <section class="grid cards">
        <div class="cardx">
          <div class="k">Total Students</div>
          <div class="v"><?= (int)$total_students ?></div>
          <div class="sub"><span class="chip"><span class="dot"></span> Active</span></div>
        </div>

        <div class="cardx">
          <div class="k">Total Teachers/Staff</div>
          <div class="v"><?= (int)$total_teachers ?></div>
          <div class="sub"><span class="chip"><span class="dot g"></span> Users</span></div>
        </div>

        <div class="cardx">
          <div class="k">Today Present</div>
          <div class="v"><?= (int)$today_present ?></div>
          <div class="sub"><span class="chip"><span class="dot g"></span> <?= htmlspecialchars($today) ?></span></div>
        </div>

        <div class="cardx">
          <div class="k">Today Fine</div>
          <div class="v">৳ <?= number_format((float)$total_fine_today, 0) ?></div>
          <div class="sub"><span class="chip"><span class="dot y"></span> Absent: <?= (int)$today_absent ?></span></div>
        </div>
      </section>

      <div style="height:14px"></div>

      <!-- CHARTS -->
      <section class="grid charts">
        <div class="cardx">
          <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
            <div>
              <div style="font-weight:900; font-size:16px;">Last 7 Days Attendance</div>
              <div style="color:var(--muted); font-size:12px;">Present vs Absent</div>
            </div>
            <span class="chip"><span class="dot"></span> Auto</span>
          </div>
          <div class="chart-wrap">
            <canvas id="attChart"></canvas>
          </div>
        </div>

        <div class="cardx">
          <div style="font-weight:900; font-size:16px;">This Month Fine</div>
          <div style="color:var(--muted); font-size:12px;">Class-wise (<?= htmlspecialchars($month) ?>)</div>
          <div class="chart-wrap">
            <canvas id="fineChart"></canvas>
          </div>
        </div>
      </section>

      <div style="height:14px"></div>

      <!-- QUICK LINKS -->
      <section class="cardx">
        <div style="font-weight:900; font-size:16px;">Quick Actions</div>
        <div style="color:var(--muted); font-size:12px;">সব ফিচার দ্রুত এক ক্লিকে</div>

        <div class="row g-3 mt-2">
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="manage_users.php">Manage Teachers</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="manage_students.php">Manage Students</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="fine_setting.php">Fine Settings</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="sms_reportshow.php">SMS Logs</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="manage_fine.php">Manage Fine</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="fine_override_history.php">Override History</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="bulk_sms.php">Bulk SMS</a></div>
          <div class="col-6 col-md-4 col-lg-3"><a class="qbtn w-100 d-block text-center" href="backdate_attendance.php">Backdate Attendance</a></div>
        </div>
      </section>

    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<script>
// ✅ Mobile sidebar toggle
function toggleSidebar(){
  const sb = document.getElementById('sidebar');
  const ov = document.querySelector('.overlay');
  if(!sb || !ov) return;
  sb.classList.toggle('show');
  ov.classList.toggle('show');
}

// ✅ Sidebar accordion
document.querySelectorAll('.js-acc').forEach(btn => {
  btn.addEventListener('click', () => {
    btn.classList.toggle('nav-open');
    const arrow = btn.querySelector('.js-arrow');
    if (arrow) arrow.textContent = btn.classList.contains('nav-open') ? '▾' : '▸';
  });
});

// Charts
const days = <?= json_encode($days) ?>;
const presentSeries = <?= json_encode($present_series) ?>;
const absentSeries = <?= json_encode($absent_series) ?>;

new Chart(document.getElementById('attChart'), {
  type: 'line',
  data: { labels: days, datasets: [
    { label: 'Present', data: presentSeries, tension: 0.35 },
    { label: 'Absent', data: absentSeries, tension: 0.35 }
  ]},
  options: { responsive:true, maintainAspectRatio:false, scales:{ y:{ beginAtZero:true } } }
});

const clsLabels = <?= json_encode($class_labels) ?>;
const clsFines  = <?= json_encode($class_fines) ?>;

new Chart(document.getElementById('fineChart'), {
  type: 'bar',
  data: { labels: clsLabels, datasets: [{ label: 'Fine (৳)', data: clsFines }] },
  options: { responsive:true, maintainAspectRatio:false, scales:{ y:{ beginAtZero:true } } }
});
</script>

<?php require 'footer_admin.php'; ?>
