<?php
// File: result_system/subject_mark_submission_monitor.php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/db_config.php';

$role = strtolower(trim((string)($_SESSION['user_type'] ?? $_SESSION['role'] ?? '')));
if (!in_array($role, ['admin','administrator'], true)) {
    http_response_code(403);
    die('Access Denied');
}

function msmE($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function msmClassNo(string $c): int { return preg_match('/\d+/', $c, $m) ? (int)$m[0] : 0; }
function msmIsAgri(string $s): bool {
    $s = strtolower(trim($s));
    return strpos($s, 'agri') !== false || strpos($s, 'agriculture') !== false;
}
function msmScienceSection(string $s): bool {
    $k = strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', $s));
    return str_starts_with($k, 'SC') || strpos($k, 'SCIENCE') !== false;
}
function msmExpectedStudentIds(PDO $pdoAtt, string $class, string $section, int $subjectId, string $subjectName): array {
    $st = $pdoAtt->prepare("SELECT id, optional_subject_id FROM students WHERE class=? AND section=? ORDER BY CAST(roll_number AS UNSIGNED), roll_number");
    $st->execute([$class, $section]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return [];

    // Class 9-10 Commerce/Arts Agriculture: only students who selected it as optional.
    if (in_array(msmClassNo($class), [9,10], true) && msmIsAgri($subjectName) && !msmScienceSection($section)) {
        $opt = array_filter($rows, fn($r) => (int)($r['optional_subject_id'] ?? 0) === $subjectId);
        if ($opt) return array_map('intval', array_column(array_values($opt), 'id'));
    }
    return array_map('intval', array_column($rows, 'id'));
}
function msmSubmittedCount(PDO $pdo, int $examId, int $subjectId, array $studentIds): int {
    if (!$studentIds) return 0;
    $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
    $ph = implode(',', array_fill(0, count($studentIds), '?'));
    $st = $pdo->prepare(
        "SELECT COUNT(DISTINCT student_id)
         FROM marks
         WHERE exam_id=?
           AND subject_id=?
           AND student_id IN ($ph)
           AND (
                mcq_mark <> 0
             OR written_mark <> 0
             OR practical_mark <> 0
             OR total_mark <> 0
           )"
    );
    $st->execute(array_merge([$examId, $subjectId], $studentIds));
    return (int)$st->fetchColumn();
}
function msmStatus(int $submitted, int $expected): array {
    if ($expected <= 0) return ['key'=>'none','label'=>'No Students','class'=>'secondary','icon'=>'fa-user-slash'];
    if ($submitted <= 0) return ['key'=>'pending','label'=>'Pending','class'=>'danger','icon'=>'fa-clock'];
    if ($submitted >= $expected) return ['key'=>'done','label'=>'Done','class'=>'success','icon'=>'fa-check-circle'];
    return ['key'=>'partial','label'=>'Partial','class'=>'warning','icon'=>'fa-hourglass-half'];
}

$exams = [];
$teacherGroups = [];
$rows = [];
$pageError = '';
$examId = (int)($_GET['exam_id'] ?? 0);

try {
    $exams = $pdo_result->query("SELECT id, exam_name, session_year FROM exams ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    if ($examId <= 0 && $exams) $examId = (int)$exams[0]['id'];

    $sql = "SELECT st.id assignment_id, st.teacher_id, st.class_name, st.section_name, st.subject_id,
                   s.subject_name,
                   COALESCE(NULLIF(TRIM(u.full_name),''), u.username, CONCAT('Teacher #',st.teacher_id)) teacher_name,
                   COALESCE(u.username,'') username
            FROM subject_teachers st
            INNER JOIN subjects s ON s.id=st.subject_id
            LEFT JOIN users u ON u.id=st.teacher_id
            ORDER BY teacher_name, CAST(st.class_name AS UNSIGNED), st.section_name, s.subject_name";
    $assigned = $pdo_result->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    foreach ($assigned as $a) {
        $ids = msmExpectedStudentIds($pdo_att, (string)$a['class_name'], (string)$a['section_name'], (int)$a['subject_id'], (string)$a['subject_name']);
        $expected = count($ids);
        $submitted = $examId > 0 ? msmSubmittedCount($pdo_result, $examId, (int)$a['subject_id'], $ids) : 0;
        $status = msmStatus($submitted, $expected);
        $a['expected'] = $expected;
        $a['submitted'] = $submitted;
        $a['pending_students'] = max(0, $expected - $submitted);
        $a['status'] = $status;
        $rows[] = $a;

        $k = (string)$a['teacher_id'];
        if (!isset($teacherGroups[$k])) {
            $teacherGroups[$k] = [
                'teacher_name'=>(string)$a['teacher_name'],
                'username'=>(string)$a['username'],
                'teacher_id'=>(int)$a['teacher_id'],
                'items'=>[], 'done'=>0, 'partial'=>0, 'pending'=>0, 'none'=>0
            ];
        }
        $teacherGroups[$k]['items'][] = $a;
        $teacherGroups[$k][$status['key']]++;
    }
} catch (Throwable $e) {
    $pageError = $e->getMessage();
    error_log('subject_mark_submission_monitor.php: '.$e->getMessage());
}

$summary = ['total'=>count($rows),'done'=>0,'partial'=>0,'pending'=>0,'none'=>0];
foreach ($rows as $r) $summary[$r['status']['key']]++;
$examName = '';
foreach ($exams as $ex) if ((int)$ex['id']===$examId) { $examName = $ex['exam_name'].(!empty($ex['session_year'])?' - '.$ex['session_year']:''); break; }

include __DIR__ . '/header.php';
?>
<style>
.msm-summary{border:0;border-radius:14px;transition:.25s}.msm-summary:hover{transform:translateY(-5px);box-shadow:0 12px 25px rgba(0,0,0,.14)}
.msm-teacher{border:0;border-radius:15px;overflow:hidden}.msm-tag{display:inline-block;margin:3px;padding:6px 9px;border-radius:8px;background:#eef4ff;border:1px solid #cfe0ff;color:#1d4ed8;font-size:12px;font-weight:700}
.msm-status{min-width:95px;padding:7px 10px}.msm-progress{height:9px}@media(max-width:768px){.msm-table{min-width:900px}}
</style>
<div class="container mt-4 mb-5">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div><h3 class="fw-bold mb-1"><i class="fas fa-clipboard-check text-primary"></i> Subject Mark Submission Monitor</h3><div class="text-muted">Subject Teacher-এর marks submission এক নজরে দেখুন</div></div>
    <a href="admin_dashboard.php" class="btn btn-dark"><i class="fas fa-arrow-left"></i> Dashboard</a>
  </div>

  <?php if ($pageError !== ''): ?>
    <div class="alert alert-danger"><strong>Error:</strong> <?= msmE($pageError) ?></div>
  <?php else: ?>
    <div class="card shadow-sm border-0 mb-4"><div class="card-body">
      <form method="GET" class="row g-3 align-items-end">
        <div class="col-md-5"><label class="form-label fw-bold">Exam</label><select name="exam_id" class="form-select" required>
          <?php foreach($exams as $ex): ?><option value="<?= (int)$ex['id'] ?>" <?= (int)$ex['id']===$examId?'selected':'' ?>><?= msmE($ex['exam_name']) ?><?= !empty($ex['session_year'])?' - '.msmE($ex['session_year']):'' ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-3"><button class="btn btn-primary w-100 fw-bold"><i class="fas fa-search"></i> Check Status</button></div>
        <div class="col-md-4"><label class="form-label fw-bold">Quick Search</label><input id="msmSearch" class="form-control" placeholder="Teacher / Class / Section / Subject"></div>
      </form>
    </div></div>

    <div class="alert alert-info"><strong>Selected Exam:</strong> <?= msmE($examName) ?> &nbsp; • Done = সব expected student save হয়েছে • Partial = কিছু হয়েছে • Pending = একটাও হয়নি</div>

    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3"><div class="card msm-summary bg-dark text-white h-100"><div class="card-body text-center"><div class="fs-2 fw-bold"><?= $summary['total'] ?></div><div>Total Assignment</div></div></div></div>
      <div class="col-6 col-md-3"><div class="card msm-summary bg-success text-white h-100"><div class="card-body text-center"><div class="fs-2 fw-bold"><?= $summary['done'] ?></div><div>Done</div></div></div></div>
      <div class="col-6 col-md-3"><div class="card msm-summary bg-warning h-100"><div class="card-body text-center"><div class="fs-2 fw-bold"><?= $summary['partial'] ?></div><div>Partial</div></div></div></div>
      <div class="col-6 col-md-3"><div class="card msm-summary bg-danger text-white h-100"><div class="card-body text-center"><div class="fs-2 fw-bold"><?= $summary['pending'] ?></div><div>Pending</div></div></div></div>
    </div>

    <?php if (!$teacherGroups): ?><div class="alert alert-warning text-center">কোনো Subject Teacher assignment পাওয়া যায়নি।</div><?php endif; ?>

    <?php foreach($teacherGroups as $t):
      $searchText = strtolower($t['teacher_name'].' '.$t['username'].' '.implode(' ', array_map(fn($x)=>$x['class_name'].' '.$x['section_name'].' '.$x['subject_name'], $t['items'])));
    ?>
      <div class="card shadow-sm msm-teacher mb-4 msm-teacher-block" data-search="<?= msmE($searchText) ?>">
        <div class="card-header bg-white py-3"><div class="row align-items-center g-2">
          <div class="col-lg-4"><h5 class="fw-bold mb-1"><i class="fas fa-chalkboard-teacher text-primary"></i> <?= msmE($t['teacher_name']) ?></h5><small class="text-muted">Login: <?= msmE($t['username']) ?> | ID: <?= $t['teacher_id'] ?></small></div>
          <div class="col-lg-8 text-lg-end"><?php foreach($t['items'] as $it): ?><span class="msm-tag">Class <?= msmE($it['class_name']) ?>/<?= msmE($it['section_name']) ?> — <?= msmE($it['subject_name']) ?></span><?php endforeach; ?></div>
        </div></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-bordered align-middle mb-0 msm-table">
          <thead class="table-light"><tr><th>Class</th><th>Section</th><th>Subject</th><th class="text-center">Expected</th><th class="text-center">Submitted</th><th class="text-center">Pending Students</th><th style="width:180px">Progress</th><th class="text-center">Status</th></tr></thead>
          <tbody>
          <?php foreach($t['items'] as $it): $e=(int)$it['expected']; $s=(int)$it['submitted']; $pct=$e>0?min(100,(int)round($s/$e*100)):0; $st=$it['status']; $bar=$st['key']==='done'?'bg-success':($st['key']==='partial'?'bg-warning':($st['key']==='pending'?'bg-danger':'bg-secondary')); ?>
            <tr><td class="fw-bold"><?= msmE($it['class_name']) ?></td><td><?= msmE($it['section_name']) ?></td><td class="fw-bold text-primary"><?= msmE($it['subject_name']) ?></td><td class="text-center"><?= $e ?></td><td class="text-center fw-bold text-success"><?= $s ?></td><td class="text-center fw-bold <?= $it['pending_students']>0?'text-danger':'text-success' ?>"><?= (int)$it['pending_students'] ?></td>
            <td><div class="d-flex justify-content-between small mb-1"><span><?= $s ?>/<?= $e ?></span><span><?= $pct ?>%</span></div><div class="progress msm-progress"><div class="progress-bar <?= $bar ?>" style="width:<?= $pct ?>%"></div></div></td>
            <td class="text-center"><span class="badge bg-<?= msmE($st['class']) ?> msm-status"><i class="fas <?= msmE($st['icon']) ?>"></i> <?= msmE($st['label']) ?></span></td></tr>
          <?php endforeach; ?>
          </tbody></table></div></div>
        <div class="card-footer bg-white"><span class="badge bg-success me-1">Done: <?= $t['done'] ?></span><span class="badge bg-warning text-dark me-1">Partial: <?= $t['partial'] ?></span><span class="badge bg-danger">Pending: <?= $t['pending'] ?></span></div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<script>
const msmSearch=document.getElementById('msmSearch');
if(msmSearch){msmSearch.addEventListener('input',function(){const q=this.value.toLowerCase().trim();document.querySelectorAll('.msm-teacher-block').forEach(el=>{el.style.display=(el.dataset.search||'').includes(q)?'':'none';});});}
</script>
<?php include __DIR__ . '/footer.php'; ?>
