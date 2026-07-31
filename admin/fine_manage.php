<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$page_title = "Fine Manage (Admin)";

$month   = $_GET['month'] ?? date('Y-m');
$class   = $_GET['class'] ?? '';
$section = $_GET['section'] ?? '';
$roll    = trim($_GET['roll'] ?? '');
$sid     = trim($_GET['sid'] ?? '');      // student_id
$from    = $_GET['from'] ?? '';
$to      = $_GET['to'] ?? '';

$start_date = $month . "-01";
$end_date   = date("Y-m-t", strtotime($start_date));
if ($from) $start_date = $from;
if ($to)   $end_date = $to;

// sections list
$sec_stmt = $pdo->query("SELECT DISTINCT section_name FROM class_section ORDER BY section_name ASC");
$sections = $sec_stmt->fetchAll(PDO::FETCH_COLUMN);

// where
$where = ["1=1"];
$params = [':start'=>$start_date, ':end'=>$end_date, ':month'=>$month];

if ($class !== '')   { $where[] = "s.class = :class"; $params[':class'] = $class; }
if ($section !== '') { $where[] = "s.section = :section"; $params[':section'] = $section; }
if ($roll !== '')    { $where[] = "s.roll_number = :roll"; $params[':roll'] = $roll; }
if ($sid !== '')     { $where[] = "s.id = :sid"; $params[':sid'] = $sid; }

$where_sql = implode(" AND ", $where);

// list
$sql = "
SELECT
  s.id AS student_id,
  s.name,
  s.roll_number,
  s.class,
  s.section,

  COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' THEN a.fine_amount ELSE 0 END),0) AS system_total,

  mfo.final_amount AS override_amount,
  mfo.reason AS override_reason,

  CASE
    WHEN mfo.final_amount = 0 AND TRIM(COALESCE(mfo.reason,'')) <> '' THEN 0
    WHEN mfo.final_amount = 0 AND TRIM(COALESCE(mfo.reason,'')) = '' THEN
      COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' THEN a.fine_amount ELSE 0 END),0)
    WHEN mfo.final_amount IS NOT NULL THEN mfo.final_amount
    ELSE COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' THEN a.fine_amount ELSE 0 END),0)
  END AS final_total

FROM students s
LEFT JOIN attendance a
  ON a.student_id = s.id
  AND a.attendance_date BETWEEN :start AND :end
LEFT JOIN monthly_fine_overrides mfo
  ON mfo.student_id = s.id
  AND mfo.month = :month
WHERE $where_sql
GROUP BY s.id
HAVING (system_total > 0) OR (mfo.final_amount IS NOT NULL)
ORDER BY s.class ASC, s.section ASC, s.roll_number ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

require 'header_admin.php';
?>

<div class="container my-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="text-primary mb-0"><i class="fas fa-edit"></i> Fine Manage (Admin)</h3>
    <a href="fine_override_history.php" class="btn btn-outline-dark">Override History</a>
  </div>

  <form method="get" class="row g-2 p-3 bg-white border rounded shadow-sm mb-3">
    <div class="col-md-2">
      <label class="small fw-bold">Month</label>
      <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" class="form-control">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">From (optional)</label>
      <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" class="form-control">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">To (optional)</label>
      <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" class="form-control">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Class</label>
      <select name="class" class="form-select">
        <option value="">All</option>
        <?php for($i=6;$i<=12;$i++): ?>
          <option value="<?= $i ?>" <?= ($class==(string)$i?'selected':'') ?>><?= $i ?></option>
        <?php endfor; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Section</label>
      <select name="section" class="form-select">
        <option value="">All</option>
        <?php foreach($sections as $sec): ?>
          <option value="<?= htmlspecialchars($sec) ?>" <?= ($section===$sec?'selected':'') ?>><?= htmlspecialchars($sec) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Roll</label>
      <input type="text" name="roll" value="<?= htmlspecialchars($roll) ?>" class="form-control">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Student ID</label>
      <input type="text" name="sid" value="<?= htmlspecialchars($sid) ?>" class="form-control">
    </div>

    <div class="col-md-2 d-grid">
      <label>&nbsp;</label>
      <button class="btn btn-primary fw-bold">Search</button>
    </div>
  </form>

  <div class="card shadow-sm">
    <div class="card-header bg-dark text-white">
      Results: <?= count($rows) ?>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered align-middle mb-0">
        <thead class="table-secondary text-center">
          <tr>
            <th>ID</th>
            <th>Student</th>
            <th>Class/Sec</th>
            <th>System Total</th>
            <th>Override Final</th>
            <th>Reason</th>
            <th>Final Total</th>
            <th>Update</th>
          </tr>
        </thead>
        <tbody>
        <?php if($rows): foreach($rows as $r): ?>
          <tr>
            <td class="text-center"><?= (int)$r['student_id'] ?></td>
            <td>
              <div class="fw-bold"><?= htmlspecialchars($r['name']) ?></div>
              <div class="small text-muted">Roll: <?= htmlspecialchars($r['roll_number']) ?></div>
            </td>
            <td class="text-center"><?= htmlspecialchars($r['class']) ?>-<?= htmlspecialchars($r['section']) ?></td>

            <td class="text-center fw-bold">৳ <?= number_format((float)$r['system_total'], 2) ?></td>

            <td style="min-width:150px;">
              <form method="post" action="save_fine_override.php" class="d-flex gap-2">
                <input type="hidden" name="student_id" value="<?= (int)$r['student_id'] ?>">
                <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>">
                <input type="number" step="0.01" min="0" name="final_amount"
                       value="<?= htmlspecialchars($r['override_amount'] ?? '') ?>"
                       class="form-control" placeholder="leave blank = system">
            </td>

            <td style="min-width:220px;">
                <input type="text" name="reason" value="<?= htmlspecialchars($r['override_reason'] ?? '') ?>"
                       class="form-control" placeholder="Reason (waive হলে বাধ্যতামূলক)">
            </td>

            <td class="text-center fw-bold text-danger">
              ৳ <?= number_format((float)$r['final_total'], 2) ?>
            </td>

            <td class="text-center" style="min-width:140px;">
                <button name="action" value="SAVE" class="btn btn-sm btn-success fw-bold">Save</button>
                <button name="action" value="RESET" class="btn btn-sm btn-outline-danger">Reset</button>
              </form>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No data found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require 'footer_admin.php'; ?>
