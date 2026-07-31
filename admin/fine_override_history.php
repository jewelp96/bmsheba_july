<?php
/**
 * admin/fine_override_history.php
 * Fine override history/log viewer (filter + pagination + print)
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$page_title = "Fine Override History";
$message = "";

/* -----------------------------
   Filters
------------------------------*/
$month   = $_GET['month'] ?? date('Y-m');
$class   = $_GET['class'] ?? '';
$section = $_GET['section'] ?? '';
$roll    = $_GET['roll'] ?? '';
$q       = trim($_GET['q'] ?? '');              // name search
$action  = $_GET['action'] ?? '';               // SAVE / RESET
$from    = $_GET['from'] ?? '';                 // YYYY-MM-DD
$to      = $_GET['to'] ?? '';                   // YYYY-MM-DD

// pagination
$limit = 30;
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start_from = ($page - 1) * $limit;

/* -----------------------------
   Sections list
------------------------------*/
$sec_stmt = $pdo->query("SELECT DISTINCT section_name FROM class_section ORDER BY section_name ASC");
$sections = $sec_stmt->fetchAll(PDO::FETCH_COLUMN);

/* -----------------------------
   WHERE build
------------------------------*/
$where = ["1=1"];
$params = [];

if ($month !== '') {
    $where[] = "l.month = :month";
    $params[':month'] = $month;
}

if ($action !== '') {
    $where[] = "l.action_type = :action";
    $params[':action'] = $action;
}

if ($class !== '') {
    $where[] = "s.class = :class";
    $params[':class'] = $class;
}

if ($section !== '') {
    $where[] = "s.section = :section";
    $params[':section'] = $section;
}

if ($roll !== '') {
    $where[] = "s.roll_number = :roll";
    $params[':roll'] = $roll;
}

if ($q !== '') {
    $where[] = "(s.name LIKE :q OR s.roll_number LIKE :q)";
    $params[':q'] = "%$q%";
}

if ($from !== '') {
    $where[] = "DATE(l.created_at) >= :from";
    $params[':from'] = $from;
}

if ($to !== '') {
    $where[] = "DATE(l.created_at) <= :to";
    $params[':to'] = $to;
}

$where_sql = implode(" AND ", $where);

/* -----------------------------
   Query with optional user join
   - tries users table join
   - if it fails, fallback without users join
------------------------------*/
function fetch_history(PDO $pdo, string $where_sql, array $params, int $start_from, int $limit, bool $with_user_join) {

    // Change this if your user table name/columns different
    $USER_TABLE = "users";          // if not exist, fallback will be used
    $USER_NAME_COL = "name";        // or 'username'

    $user_select = $with_user_join
        ? "u.$USER_NAME_COL AS updated_by_name"
        : "NULL AS updated_by_name";

    $user_join = $with_user_join
        ? "LEFT JOIN $USER_TABLE u ON u.id = l.updated_by"
        : "";

    $sql = "
        SELECT
            l.id,
            l.month,
            l.action_type,
            l.old_final_amount,
            l.new_final_amount,
            l.reason,
            l.updated_by,
            l.created_at,

            s.id AS student_id,
            s.name AS student_name,
            s.roll_number,
            s.class,
            s.section,

            $user_select
        FROM fine_override_logs l
        JOIN students s ON s.id = l.student_id
        $user_join
        WHERE $where_sql
        ORDER BY l.created_at DESC
        LIMIT $start_from, $limit
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function count_history(PDO $pdo, string $where_sql, array $params, bool $with_user_join) {

    $USER_TABLE = "users";
    $user_join = $with_user_join
        ? "LEFT JOIN $USER_TABLE u ON u.id = l.updated_by"
        : "";

    $sql = "
        SELECT COUNT(*)
        FROM fine_override_logs l
        JOIN students s ON s.id = l.student_id
        $user_join
        WHERE $where_sql
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

$rows = [];
$total_records = 0;

try {
    // try with user join
    $total_records = count_history($pdo, $where_sql, $params, true);
    $rows = fetch_history($pdo, $where_sql, $params, $start_from, $limit, true);
} catch (PDOException $e) {
    // fallback without user join
    $total_records = count_history($pdo, $where_sql, $params, false);
    $rows = fetch_history($pdo, $where_sql, $params, $start_from, $limit, false);
}

$total_pages = max(1, (int)ceil($total_records / $limit));

require 'header_admin.php';
?>

<style>
@media print {
  .no-print { display: none !important; }
  body { background:#fff !important; }
  .container { max-width: 100% !important; }
  table { font-size: 12px !important; }
}
.badge-soft {
  display:inline-block;
  padding: .2rem .5rem;
  border-radius: 999px;
  border:1px solid #ddd;
  font-size: 12px;
}
</style>

<div class="container my-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="text-primary mb-0"><i class="fas fa-history"></i> Fine Override History</h3>
    <button onclick="window.print()" class="btn btn-outline-dark no-print">Print</button>
  </div>

  <form method="get" class="row g-2 no-print p-3 bg-white border rounded shadow-sm mb-3">
    <div class="col-md-2">
      <label class="small fw-bold">Month</label>
      <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" class="form-control">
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
        <?php foreach($sections as $s): ?>
          <option value="<?= htmlspecialchars($s) ?>" <?= ($section===$s?'selected':'') ?>><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Action</label>
      <select name="action" class="form-select">
        <option value="">All</option>
        <option value="SAVE"  <?= ($action==='SAVE'?'selected':'') ?>>SAVE</option>
        <option value="RESET" <?= ($action==='RESET'?'selected':'') ?>>RESET</option>
      </select>
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Roll</label>
      <input type="text" name="roll" value="<?= htmlspecialchars($roll) ?>" class="form-control" placeholder="Roll">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">Name/Search</label>
      <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control" placeholder="Name/roll">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">From</label>
      <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" class="form-control">
    </div>

    <div class="col-md-2">
      <label class="small fw-bold">To</label>
      <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" class="form-control">
    </div>

    <div class="col-md-4 d-grid">
      <label>&nbsp;</label>
      <button class="btn btn-primary fw-bold">Filter</button>
    </div>
  </form>

  <div class="d-none d-print-block text-center mb-3">
    <h4 class="mb-0">Fine Override History</h4>
    <div class="small text-muted">
      Month: <?= htmlspecialchars($month) ?>
      <?php if($class) echo " | Class: ".htmlspecialchars($class); ?>
      <?php if($section) echo " | Section: ".htmlspecialchars($section); ?>
      <?php if($action) echo " | Action: ".htmlspecialchars($action); ?>
    </div>
    <hr>
  </div>

  <div class="card shadow-sm">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
      <span>Total Logs: <?= (int)$total_records ?></span>
      <span class="small text-white-50">Page <?= $page ?> / <?= $total_pages ?></span>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-hover align-middle mb-0">
        <thead class="table-secondary text-center">
          <tr>
            <th>#</th>
            <th>Time</th>
            <th>Student</th>
            <th>Class/Sec</th>
            <th>Action</th>
            <th>Old</th>
            <th>New</th>
            <th>Reason</th>
            <th>Updated By</th>
          </tr>
        </thead>
        <tbody class="text-center">
          <?php if($rows): foreach($rows as $r): ?>
            <tr>
              <td><?= (int)$r['id'] ?></td>
              <td class="text-nowrap"><?= htmlspecialchars(date('d-m-Y h:i A', strtotime($r['created_at']))) ?></td>

              <td class="text-start">
                <div class="fw-bold"><?= htmlspecialchars($r['student_name']) ?></div>
                <div class="small text-muted">Roll: <?= htmlspecialchars($r['roll_number']) ?> | ID: <?= (int)$r['student_id'] ?></div>
              </td>

              <td><?= htmlspecialchars($r['class']) ?> - <?= htmlspecialchars($r['section']) ?></td>

              <td>
                <?php if($r['action_type']==='SAVE'): ?>
                  <span class="badge-soft">SAVE</span>
                <?php else: ?>
                  <span class="badge-soft">RESET</span>
                <?php endif; ?>
              </td>

              <td class="text-danger fw-bold"><?= ($r['old_final_amount'] === null ? '-' : number_format((float)$r['old_final_amount'], 2)) ?></td>
              <td class="text-success fw-bold"><?= ($r['new_final_amount'] === null ? '-' : number_format((float)$r['new_final_amount'], 2)) ?></td>

              <td class="text-start"><?= htmlspecialchars($r['reason'] ?? '') ?></td>

              <td>
                <?php
                  $by = $r['updated_by_name'] ?? '';
                  if ($by) echo htmlspecialchars($by);
                  else echo "UserID: ".(int)$r['updated_by'];
                ?>
              </td>
            </tr>
          <?php endforeach; else: ?>
            <tr><td colspan="9" class="py-4 text-muted">No logs found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($total_pages > 1): ?>
    <nav class="no-print mt-3">
      <ul class="pagination justify-content-center">
        <li class="page-item <?= ($page<=1?'disabled':'') ?>">
          <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>$page-1])) ?>">Previous</a>
        </li>

        <?php
          $range = 2;
          for($i=1;$i<=$total_pages;$i++):
            if($i==1 || $i==$total_pages || ($i>=$page-$range && $i<=$page+$range)):
        ?>
          <li class="page-item <?= ($i==$page?'active':'') ?>">
            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>$i])) ?>"><?= $i ?></a>
          </li>
        <?php elseif ($i == $page-$range-1 || $i == $page+$range+1): ?>
          <li class="page-item disabled"><span class="page-link">...</span></li>
        <?php endif; endfor; ?>

        <li class="page-item <?= ($page>=$total_pages?'disabled':'') ?>">
          <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>$page+1])) ?>">Next</a>
        </li>
      </ul>
    </nav>
  <?php endif; ?>

</div>

<?php require 'footer_admin.php'; ?>
