<?php
// fine_report.php
session_start();
require 'config.php';

/*
|--------------------------------------------------------------------------
| CONFIG: DB creds + table/column mapping
|--------------------------------------------------------------------------
*/
const DB_DSN  = 'mysql:host=localhost;dbname=school;charset=utf8mb4';
const DB_USER = 'root';
const DB_PASS = '';

// Table names (change if needed)
const T_STUDENTS = 'students';
const T_CLASSES  = 'classes';
const T_SECTIONS = 'sections';
const T_ATTEND   = 'attendance';
const T_FINESET  = 'fine_settings';

// Column names you may tweak (if different)
const COL_STU_ID      = 'id';
const COL_STU_NAME    = 'name';
const COL_STU_ROLL    = 'roll';
const COL_STU_CLASSID = 'class_id';
const COL_STU_SECTID  = 'section_id';

const COL_CLS_NAME = 'name';
const COL_SEC_NAME = 'name';

const COL_ATT_DATE   = 'date';
const COL_ATT_SESS   = 'session';   // 'morning' | 'afternoon'
const COL_ATT_STATUS = 'status';    // 'present' | 'absent'
const COL_ATT_EXCUSE = 'excuse';    // 'none' | 'medical' | NULL
const COL_ATT_FINE   = 'fine_amount';

// Default date range = current month
$today = new DateTimeImmutable('today');
$fromDefault = $today->modify('first day of this month')->format('Y-m-d');
$toDefault   = $today->modify('last day of this month')->format('Y-m-d');

// Read filters
$classId   = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
$sectionId = isset($_GET['section_id']) && $_GET['section_id'] !== '' ? (int)$_GET['section_id'] : null;
$fromDate  = !empty($_GET['from']) ? $_GET['from'] : $fromDefault;
$toDate    = !empty($_GET['to'])   ? $_GET['to']   : $toDefault;
$q         = isset($_GET['q']) ? trim($_GET['q']) : '';

// DB connect
try {
  $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  exit('Database connection failed');
}

// Pull latest fine settings (fallback 0 if not found)
$fs = $pdo->query("
  SELECT absent_fine, after_tiffin_fine
  FROM ".T_FINESET."
  ORDER BY updated_at DESC, id DESC
  LIMIT 1
")->fetch() ?: ['absent_fine' => 0, 'after_tiffin_fine' => 0];

$absentFine = (float)$fs['absent_fine'];
$afterFine  = (float)$fs['after_tiffin_fine'];

// Build base filters
$where = [];
$params = [
  ':from' => $fromDate,
  ':to'   => $toDate,
  ':absent_fine' => $absentFine,
  ':after_tiffin_fine' => $afterFine,
];

if ($classId !== null) {
  $where[] = 's.'.COL_STU_CLASSID.' = :class_id';
  $params[':class_id'] = $classId;
}
if ($sectionId !== null) {
  $where[] = 's.'.COL_STU_SECTID.' = :section_id';
  $params[':section_id'] = $sectionId;
}
if ($q !== '') {
  $where[] = '(s.'.COL_STU_NAME.' LIKE :q OR s.'.COL_STU_ROLL." LIKE :q)";
  $params[':q'] = "%$q%";
}
$whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

// Fetch options for filters (classes/sections)
$classes  = $pdo->query("SELECT id, ".COL_CLS_NAME." AS name FROM ".T_CLASSES." ORDER BY name")->fetchAll();
$sections = $pdo->query("SELECT id, ".COL_SEC_NAME." AS name FROM ".T_SECTIONS." ORDER BY name")->fetchAll();

// Aggregate per student between range
$sql = "
SELECT
  s.".COL_STU_ID."   AS student_id,
  s.".COL_STU_ROLL." AS roll,
  s.".COL_STU_NAME." AS student_name,
  c.".COL_CLS_NAME." AS class_name,
  sec.".COL_SEC_NAME." AS section_name,

  -- Morning absences (normal vs medical)
  SUM(CASE WHEN a.".COL_ATT_SESS."='morning' AND a.".COL_ATT_STATUS."='absent' AND (a.".COL_ATT_EXCUSE." IS NULL OR a.".COL_ATT_EXCUSE."='none') THEN 1 ELSE 0 END) AS m_absent,
  SUM(CASE WHEN a.".COL_ATT_SESS."='morning' AND a.".COL_ATT_STATUS."='absent' AND a.".COL_ATT_EXCUSE."='medical' THEN 1 ELSE 0 END) AS m_medical,

  -- Afternoon absences (normal vs medical)
  SUM(CASE WHEN a.".COL_ATT_SESS."='afternoon' AND a.".COL_ATT_STATUS."='absent' AND (a.".COL_ATT_EXCUSE." IS NULL OR a.".COL_ATT_EXCUSE."='none') THEN 1 ELSE 0 END) AS a_absent,
  SUM(CASE WHEN a.".COL_ATT_SESS."='afternoon' AND a.".COL_ATT_STATUS."='absent' AND a.".COL_ATT_EXCUSE."='medical' THEN 1 ELSE 0 END) AS a_medical,

  -- Total fine (only non-medical absences)
  ROUND(SUM(
    CASE
      WHEN a.".COL_ATT_STATUS."='absent' AND (a.".COL_ATT_EXCUSE." IS NULL OR a.".COL_ATT_EXCUSE."='none')
      THEN COALESCE(NULLIF(a.".COL_ATT_FINE.",0),
                    CASE WHEN a.".COL_ATT_SESS."='morning' THEN :absent_fine ELSE :after_tiffin_fine END)
      ELSE 0
    END
  ), 2) AS total_fine

FROM ".T_STUDENTS." s
JOIN ".T_CLASSES."  c   ON c.id = s.".COL_STU_CLASSID."
JOIN ".T_SECTIONS." sec ON sec.id = s.".COL_STU_SECTID."
LEFT JOIN ".T_ATTEND." a
  ON a.student_id = s.".COL_STU_ID."
 AND a.".COL_ATT_DATE." BETWEEN :from AND :to

{$whereSql}
GROUP BY s.".COL_STU_ID."
ORDER BY c.".COL_CLS_NAME.", sec.".COL_SEC_NAME.", CAST(s.".COL_STU_ROLL." AS UNSIGNED), s.".COL_STU_NAME."
";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Totals
$totFine = 0.0; $totM = $totMM = $totA = $totAM = 0;
foreach ($rows as $r) {
  $totFine += (float)$r['total_fine'];
  $totM    += (int)$r['m_absent'];
  $totMM   += (int)$r['m_medical'];
  $totA    += (int)$r['a_absent'];
  $totAM   += (int)$r['a_medical'];
}

// Helper for base url (adjust if app in subdir)
function base_url(string $path=''): string {
  $base = rtrim($_GET['base'] ?? '', '/'); // optional override
  $root = $base ?: (rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'));
  return rtrim($root, '/').'/'.ltrim($path,'/');
}
?>
<!doctype html>
<html lang="bn">
<head>
  <meta charset="utf-8">
  <title>Fine Report</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background:#f8f9fa; }
    .report-card { overflow: hidden; }
    @media print {
      @page { size: A4 landscape; margin: 10mm; }
      body { background:#fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .no-print { display:none !important; }
      .card, .table { box-shadow:none !important; }
      .table th, .table td { padding: 6px 8px !important; font-size: 12px; }
      .container { width: 100% !important; max-width: 100% !important; }
    }
    .table thead th { white-space: nowrap; }
    .kpi .value { font-size: 1.25rem; font-weight: 600; }
    .subtext { font-size: .85rem; color: #6c757d; }
  </style>
</head>
<body>
<div class="container py-3">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 no-print">
    <h4 class="mb-0">Fine Report</h4>
    <div class="d-flex gap-2">
      <button class="btn btn-outline-secondary" onclick="window.print()">Print</button>
    </div>
  </div>

  <!-- Filters -->
  <form class="row g-2 align-items-end mt-2 no-print" method="get" action="">
    <div class="col-12 col-sm-6 col-md-2">
      <label class="form-label">Class</label>
      <select name="class_id" class="form-select">
        <option value="">All</option>
        <?php foreach ($classes as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= ($classId===(int)$c['id'])?'selected':'' ?>>
            <?= htmlspecialchars($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-sm-6 col-md-2">
      <label class="form-label">Section</label>
      <select name="section_id" class="form-select">
        <option value="">All</option>
        <?php foreach ($sections as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= ($sectionId===(int)$s['id'])?'selected':'' ?>>
            <?= htmlspecialchars($s['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label">From</label>
      <input type="date" name="from" value="<?= htmlspecialchars($fromDate) ?>" class="form-control">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label">To</label>
      <input type="date" name="to" value="<?= htmlspecialchars($toDate) ?>" class="form-control">
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label">Search (name/roll)</label>
      <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control" placeholder="e.g., Rajib or 6">
    </div>
    <div class="col-12 col-md-1 d-grid">
      <button class="btn btn-primary">Filter</button>
    </div>
  </form>

  <!-- KPIs -->
  <div class="row g-3 mt-2 no-print">
    <div class="col-6 col-md-3">
      <div class="card shadow-sm kpi">
        <div class="card-body">
          <div class="subtext">Morning absent</div>
          <div class="value"><?= (int)$totM ?> <span class="subtext">normal</span></div>
          <div class="subtext">Medical: <?= (int)$totMM ?></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card shadow-sm kpi">
        <div class="card-body">
          <div class="subtext">Tiffin-after absent</div>
          <div class="value"><?= (int)$totA ?> <span class="subtext">normal</span></div>
          <div class="subtext">Medical: <?= (int)$totAM ?></div>
        </div>
      </div>
    </div>
    <div class="col-12 col-md-3">
      <div class="card shadow-sm kpi">
        <div class="card-body">
          <div class="subtext">Total fine (৳)</div>
          <div class="value"><?= number_format($totFine, 2) ?></div>
          <div class="subtext">Default: M=<?= number_format($absentFine,2) ?>, A=<?= number_format($afterFine,2) ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Report Table -->
  <div class="card shadow-sm mt-3 report-card">
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>ক্লাস</th>
              <th>সেকশন</th>
              <th>রোল</th>
              <th>নাম</th>
              <th class="text-center">Morning অনুপস্থিত</th>
              <th class="text-center">Morning মেডিকেল</th>
              <th class="text-center">Tiffin-পর অনুপস্থিত</th>
              <th class="text-center">Tiffin-পর মেডিকেল</th>
              <th class="text-end">মোট জরিমানা (৳)</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= htmlspecialchars($r['class_name']) ?></td>
              <td><?= htmlspecialchars($r['section_name']) ?></td>
              <td><?= htmlspecialchars((string)$r['roll']) ?></td>
              <td><?= htmlspecialchars($r['student_name']) ?></td>
              <td class="text-center"><?= (int)$r['m_absent'] ?></td>
              <td class="text-center text-muted"><?= (int)$r['m_medical'] ?></td>
              <td class="text-center"><?= (int)$r['a_absent'] ?></td>
              <td class="text-center text-muted"><?= (int)$r['a_medical'] ?></td>
              <td class="text-end fw-semibold"><?= number_format((float)$r['total_fine'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($rows)): ?>
            <tr><td colspan="9" class="text-center text-muted py-4">No records</td></tr>
          <?php endif; ?>
          </tbody>
          <?php if (!empty($rows)): ?>
          <tfoot class="table-light">
            <tr>
              <th colspan="4" class="text-end">Totals:</th>
              <th class="text-center"><?= (int)$totM ?></th>
              <th class="text-center"><?= (int)$totMM ?></th>
              <th class="text-center"><?= (int)$totA ?></th>
              <th class="text-center"><?= (int)$totAM ?></th>
              <th class="text-end"><?= number_format($totFine, 2) ?></th>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>
    <div class="card-footer d-flex flex-wrap justify-content-between align-items-center bg-white">
      <small class="text-muted">Range: <?= htmlspecialchars($fromDate) ?> → <?= htmlspecialchars($toDate) ?></small>
      <small class="text-muted">Defaults: Morning = <?= number_format($absentFine,2) ?>, Tiffin-পর = <?= number_format($afterFine,2) ?></small>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
