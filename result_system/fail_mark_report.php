<?php
// File: result_system/fail_mark_report.php
// Read-only component shortfall report. Does not change marks or official results.
declare(strict_types=1);

function normalizeTabulationGroup($group) {
    $group = strtolower(trim((string)$group));

    if (in_array($group, ['science', 'sci'], true)) {
        return 'Science';
    }

    if (in_array($group, ['commerce', 'business studies', 'business', 'com'], true)) {
        return 'Commerce';
    }

    if (in_array($group, ['arts', 'humanities', 'humanity'], true)) {
        return 'Arts';
    }

    return 'Common';
}

function detectTabulationGroupFromSection($sectionName): string {
    $key = strtoupper(
        preg_replace(
            '/[^A-Z0-9]/i',
            '',
            trim((string)$sectionName)
        )
    );

    // Science: SC-A1, SC-A2, S.C-A1, S.C-A2
    if (
        in_array(
            $key,
            ['SCA1', 'SCA2'],
            true
        )
    ) {
        return 'Science';
    }

    // Business Studies / Commerce
    if (
        in_array(
            $key,
            ['BSA', 'BSB', 'BSC'],
            true
        )
    ) {
        return 'Commerce';
    }

    // Humanities / Arts
    if (
        strpos($key, 'HUM') === 0
        ||
        strpos($key, 'HUMANITIES') === 0
        ||
        strpos($key, 'ARTS') === 0
    ) {
        return 'Arts';
    }

    return '';
}

function normalizeTabulationSubjectName($name) {
    $name = strtolower(trim((string)$name));
    $name = str_replace(['&', '_'], [' and ', ' '], $name);
    $name = preg_replace('/\s+/', ' ', $name);
    return $name;
}

function tabulationSubjectContainsAny($subjectName, array $keywords) {
    $subjectName = normalizeTabulationSubjectName($subjectName);

    foreach ($keywords as $keyword) {
        if (strpos($subjectName, strtolower($keyword)) !== false) {
            return true;
        }
    }

    return false;
}

function isTabulationSubjectAllowedForGroup($subjectName, $group) {
    $group = normalizeTabulationGroup($group);
    $normalized = normalizeTabulationSubjectName($subjectName);

    // Class 9–10-এর সব group-এর common subject
    if (tabulationSubjectContainsAny($normalized, [
        'bangla-i', 'bangla-ii', 'bangla-1', 'bangla-2',
        'bangla 1', 'bangla 2', 'bangla-1st', 'bangla-2nd',
        'english-i', 'english-ii', 'english-1', 'english-2',
        'english 1', 'english 2', 'english-1st', 'english-2nd',
        'ict', 'information and communication technology',
        'religion', 'islam', 'hindu', 'buddhist', 'christian',
        'physical education', 'physical education and health',
        'career education'
    ])) {
        return true;
    }

    // শুধু Math/Mathematics exact name common
    if (in_array($normalized, ['math', 'mathematic', 'mathematics'], true)) {
        return true;
    }

    $scienceSubjects = [
        'bgs', 'bangladesh and global', 'bangladesh and global studies',
        'higher math', 'physics', 'chemistry', 'biology'
    ];

    $commerceSubjects = [
        'science', 'general science',
        'accounting', 'finance', 'banking', 'entrepreneurship',
        'agri', 'agriculture'
    ];

    $artsSubjects = [
        'science', 'general science',
        'history', 'civics', 'geography',
        'agri', 'agriculture'
    ];

    if ($group === 'Science') {
        return tabulationSubjectContainsAny($subjectName, $scienceSubjects);
    }

    if ($group === 'Commerce') {
        return tabulationSubjectContainsAny($subjectName, $commerceSubjects);
    }

    if ($group === 'Arts') {
        return tabulationSubjectContainsAny($subjectName, $artsSubjects);
    }

    return true;
}

function tabulationClassNumber($className): int {
    return (int)preg_replace('/[^0-9]/', '', (string)$className);
}

function tabulationSubjectKey($subjectName): string {
    $name = strtolower(trim((string)$subjectName));
    $name = str_replace(['&', '_'], [' and ', ' '], $name);
    return preg_replace('/\s+/', ' ', $name);
}

function tabulationOptionalSubjectKey($subjectName): string {
    $name = strtolower(trim((string)$subjectName));

    $compact = preg_replace(
        '/[^a-z0-9]/',
        '',
        $name
    );

    if (strpos($compact, 'biology') !== false) {
        return 'biology';
    }

    if (
        strpos($compact, 'highermath') !== false ||
        strpos($compact, 'highermathematics') !== false
    ) {
        return 'highermath';
    }

    if (
        strpos($compact, 'agriculture') !== false ||
        strpos($compact, 'agristudies') !== false ||
        $compact === 'agri'
    ) {
        return 'agriculture';
    }

    return '';
}

function isJuniorTabulationExtraSubject($subjectName): bool {
    $name = tabulationSubjectKey($subjectName);

    return (
        strpos($name, 'physical education') !== false ||
        strpos($name, 'agriculture') !== false ||
        strpos($name, 'agri studies') !== false ||
        $name === 'agri'
    );
}

function isSeniorTabulationExtraSubject($subjectName): bool {
    $name = tabulationSubjectKey($subjectName);

    return (
        strpos($name, 'physical education') !== false ||
        strpos($name, 'career education') !== false
    );
}

function reportEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function reportFull(array $subject, array $keys): ?float {
    foreach ($keys as $key) {
        if (isset($subject[$key]) && is_numeric($subject[$key])) return (float)$subject[$key];
    }
    return null;
}
function reportRules(array $subject, int $class): array {
    $name = normalizeTabulationSubjectName($subject['subject_name'] ?? '');
    $ict = $name === 'ict' || strpos($name, 'information and communication technology') !== false;
    $spec = [
        'CQ' => ['written_mark', ['wr_full','written_full','cq_full','written_full_mark'], ['wr_pass','written_pass','cq_pass']],
        'MCQ' => ['mcq_mark', ['mcq_full','mcq_full_mark'], ['mcq_pass']],
        'P' => ['practical_mark', ['prac_full','practical_full','practical_full_mark'], ['prac_pass','practical_pass']],
    ];
    $out = [];
    foreach ($spec as $label => [$field, $fullKeys, $passKeys]) {
        $full = reportFull($subject, $fullKeys);
        $configured = reportFull($subject, $passKeys);
        // The requested junior ICT component thresholds are explicit.
        if ($class <= 8 && $ict && $label === 'CQ') { $full = 10; $pass = 4; }
        elseif ($class <= 8 && $ict && $label === 'MCQ') { $full = 15; $pass = 5; }
        elseif ($full !== null && $full <= 0) { continue; }
        else {
            $pass = null;
            if ($label === 'CQ' && $full === 70.0) $pass = 23;
            if ($label === 'CQ' && $full === 50.0) $pass = 17;
            if ($label === 'MCQ' && $full === 30.0) $pass = 10;
            if ($class >= 9 && $label === 'MCQ' && $full === 25.0) $pass = 8;
            if ($class >= 9 && $label === 'P' && $full === 25.0) $pass = 8;
            // For any other component, use only an existing configured threshold.
            if ($pass === null) $pass = $configured;
        }
        if ($pass === null || $pass <= 0 || ($full !== null && $pass > $full)) continue;
        $out[$label] = ['field'=>$field, 'full'=>$full, 'pass'=>(float)$pass];
    }
    // A 50-mark non-ICT paper also has the explicitly requested total threshold.
    // Avoid repeating an identical CQ-only threshold in the report.
    if (!$ict && (float)($subject['full_mark'] ?? 0) === 50.0 &&
        !(count($out) === 1 && isset($out['CQ']) && (float)$out['CQ']['full'] === 50.0)) {
        $out['T'] = ['field'=>'total_mark','full'=>50,'pass'=>17.0];
    }
    return $out;
}
function reportIssues(array $rules, ?array $mark): array {
    $issues = [];
    if ($mark === null) return [['label'=>'—','full'=>null,'pass'=>null,'actual'=>null,'short'=>null,'status'=>'missing']];
    foreach ($rules as $label => $rule) {
        $raw = $mark[$rule['field']] ?? null;
        $actual = is_numeric($raw) ? (float)$raw : null;
        if ($actual === null) $status = 'missing';
        elseif ($actual === -1.0) $status = 'absent';
        elseif ($actual < 0 || ($rule['full'] !== null && $actual > $rule['full'])) $status = 'invalid';
        elseif ($actual < $rule['pass']) $status = 'short';
        else continue;
        $issues[] = ['label'=>$label,'full'=>$rule['full'],'pass'=>$rule['pass'],
            'actual'=>$actual,'short'=>$status==='short' ? $rule['pass']-$actual : null,'status'=>$status];
    }
    return $issues;
}
function reportNum($value): string {
    return $value === null ? '—' : rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
}
function reportClassCondition(string $column): string {
    return "(TRIM($column) = ? OR TRIM($column) = ?)";
}
// The supplied project has a teacher result lock; its current implementation is not available.
// Never expose teacher marks until the existing lock policy is connected and explicitly allows access.
function reportTeacherCanView(PDO $pdo, int $exam, int $class, string $section): bool {
    $policy = __DIR__ . '/fail_mark_report_access.php';
    if (!is_file($policy)) return false;
    require_once $policy;
    return function_exists('failMarkReportTeacherAccessAllowed') &&
        failMarkReportTeacherAccessAllowed($pdo, $exam, $class, $section) === true;
}

if (defined('FAIL_MARK_REPORT_TEST_ONLY')) return;
require_once __DIR__ . '/auth_helper.php';
authStartSession();
require_once __DIR__ . '/db_config.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$isAdmin = ($_SESSION['user_type'] ?? '') === 'admin';
$role = (string)($_SESSION['user_type'] ?? '');
if (!$isAdmin && $role !== 'teacher' && $role !== 'class_teacher') { http_response_code(403); exit('Access denied.'); }
header('Cache-Control: no-store, private');
$examId = filter_var($_GET['exam_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$class = filter_var($_GET['class_name'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$section = trim((string)($_GET['section_name'] ?? ''));
$submitted = isset($_GET['search']);
$sections = []; $exams = []; $rows = []; $warnings = []; $error = '';
$studentCount = 0; $affected = []; $absent = 0; $missing = 0; $shortCount = 0;
$showReport = false;
try {
    if ($isAdmin) {
        $sectionRows = $pdo_att->query('SELECT DISTINCT class, section FROM students')->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // Match the current tabulation's assigned-class authorization; never trust query parameters alone.
        $stmt = $pdo_result->prepare('SELECT DISTINCT class_name AS class, section_name AS section FROM class_teachers WHERE teacher_id = ? OR teacher_id = ?');
        $stmt->execute([(string)$_SESSION['user_id'], (string)($_SESSION['username'] ?? '')]);
        $sectionRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    foreach ($sectionRows as $item) {
        $n = tabulationClassNumber($item['class']); $s = trim((string)$item['section']);
        if ($n >= 6 && $n <= 10 && $s !== '') $sections[$n][$s] = $s;
    }
    ksort($sections); foreach ($sections as &$list) natcasesort($list); unset($list);
    // Exam label is read from the existing exams table, not hardcoded IDs.
    foreach ($pdo_result->query('SELECT * FROM exams ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $id = (int)$e['id'];
        $exams[$id] = (string)($e['exam_name'] ?? $e['name'] ?? $e['title'] ?? ('Exam #' . $id));
    }
    if ($submitted) {
        if (!isset($sections[$class][$section], $exams[$examId])) throw new RuntimeException('সঠিক পরীক্ষা, ক্লাস ও সেকশন নির্বাচন করুন।');
        if (!$isAdmin && !reportTeacherCanView($pdo_result, $examId, $class, $section)) throw new RuntimeException('শিক্ষকের রিপোর্ট অ্যাক্সেস বর্তমানে বন্ধ। Result Lock-এর অনুমতি যাচাই প্রয়োজন।');
        $classArgs = [(string)$class, 'Class '.$class];
        $st = $pdo_att->prepare('SELECT id, name, section, roll_number, optional_subject_id FROM students WHERE '.reportClassCondition('class').' AND TRIM(section) = ? ORDER BY CAST(roll_number AS UNSIGNED), roll_number');
        $st->execute(array_merge($classArgs, [$section]));
        $students = $st->fetchAll(PDO::FETCH_ASSOC); $studentCount = count($students);
        $st = $pdo_result->prepare('SELECT * FROM subjects WHERE '.reportClassCondition('class_name').' ORDER BY id');
        $st->execute($classArgs); $subjects = $st->fetchAll(PDO::FETCH_ASSOC);
        $group = 'Common';
        if ($class >= 9) {
            $group = detectTabulationGroupFromSection($section);
            if ($group === '') {
                $st = $pdo_result->prepare('SELECT group_name FROM class_teachers WHERE '.reportClassCondition('class_name')." AND TRIM(section_name) = ? AND group_name IN ('Science','Commerce','Arts') ORDER BY id DESC LIMIT 1");
                $st->execute(array_merge($classArgs, [$section]));
                $group = normalizeTabulationGroup($st->fetchColumn());
            }
            if ($group === 'Common') throw new RuntimeException('Science/Commerce/Arts গ্রুপ নিশ্চিত করা যায়নি। Class Teacher Settings যাচাই করুন।');
            $subjects = array_values(array_filter($subjects, static function($s) use($group) { return isTabulationSubjectAllowedForGroup($s['subject_name'], $group); }));
        }
        $rulesById = [];
        foreach ($subjects as $sub) {
            $rulesById[(int)$sub['id']] = reportRules($sub, $class);
            if (!$rulesById[(int)$sub['id']]) $warnings[] = $sub['subject_name'];
        }
        if (!$subjects) throw new RuntimeException('নির্বাচিত ক্লাসের Subject Configuration পাওয়া যায়নি।');
        // Only fetch marks for students in the selected section; prepared placeholders.
        $marks = []; $duplicate = [];
        $studentIds = array_map(static function($s){return (int)$s['id'];}, $students);
        foreach (array_chunk($studentIds, 300) as $ids) {
            $sql = 'SELECT m.*, s.subject_name AS source_subject_name FROM marks m LEFT JOIN subjects s ON s.id=m.subject_id WHERE m.exam_id=? AND '.reportClassCondition('m.class_name').' AND m.student_id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
            $st = $pdo_result->prepare($sql); $st->execute(array_merge([$examId],$classArgs,$ids));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $sid=(int)$m['student_id']; $subid=(int)$m['subject_id'];
                if (isset($marks[$sid][$subid])) $duplicate[$sid][$subid]=true;
                $marks[$sid][$subid]=$m;
            }
        }
        // Resolve optional subject names saved against an older class/subject ID.
        $optionalNames=[];
        $optIds=array_values(array_unique(array_filter(array_map(static function($s){return (int)($s['optional_subject_id']??0);},$students))));
        if ($optIds) {
            $st=$pdo_result->prepare('SELECT id, subject_name FROM subjects WHERE id IN ('.implode(',',array_fill(0,count($optIds),'?')).')');
            $st->execute($optIds);
            foreach($st->fetchAll(PDO::FETCH_ASSOC) as $o) $optionalNames[(int)$o['id']]=$o['subject_name'];
        }
        foreach ($students as $student) {
            $sid=(int)$student['id']; $oid=(int)($student['optional_subject_id']??0);
            $optKey=tabulationOptionalSubjectKey($optionalNames[$oid]??'');
            if ($class>=9 && $optKey==='' && in_array($group,['Commerce','Arts'],true)) $optKey='agriculture';
            foreach ($subjects as $sub) {
                $subid=(int)$sub['id']; $name=(string)$sub['subject_name']; $rules=$rulesById[$subid];
                if (!$rules) continue;
                $key=tabulationOptionalSubjectKey($name);
                $optional=$class>=9 && ($oid===$subid || ($optKey!=='' && $key===$optKey));
                $extra=$class<=8 ? isJuniorTabulationExtraSubject($name) : isSeniorTabulationExtraSubject($name);
                $mark=$marks[$sid][$subid]??null; $sourceId=$subid;
                if ($optional && $mark===null && $key!=='') {
                    $matches=[];
                    foreach($marks[$sid]??[] as $candidateId=>$candidate) if(tabulationOptionalSubjectKey($candidate['source_subject_name']??'')===$key) $matches[$candidateId]=$candidate;
                    if(count($matches)===1){$sourceId=(int)array_key_first($matches);$mark=reset($matches);}
                    elseif(count($matches)>1){$warnings[]='Optional subject matching ambiguous: '.$name; continue;}
                }
                if (!empty($duplicate[$sid][$sourceId])) { $warnings[]='Duplicate marks: roll '.$student['roll_number'].' / '.$name; continue; }
                foreach(reportIssues($rules,$mark) as $issue) {
                    if($issue['status']==='short'){ $shortCount++; $affected[$sid]=true; }
                    elseif($issue['status']==='absent') $absent++;
                    elseif($issue['status']==='missing') $missing++;
                    $rows[] = $issue + ['name'=>$student['name'],'roll'=>$student['roll_number'],'subject'=>$name,'type'=>$optional?'Optional':($extra?'Extra':'Regular')];
                }
            }
        }
        $showReport=true;
    }
} catch (RuntimeException $e) {
    // PDOException is a RuntimeException too; never expose raw database errors.
    if ($e instanceof PDOException) { error_log('Fail mark report: '.$e->getMessage()); $error='রিপোর্ট লোড হয়নি। Database configuration যাচাই করুন।'; }
    else $error=$e->getMessage();
} catch (Throwable $e) { error_log('Fail mark report: '.$e->getMessage()); $error='রিপোর্ট লোড হয়নি। System configuration যাচাই করুন।'; }
?>
<!doctype html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fail Mark Analysis | BM Union School &amp; College</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#f3f5f9;color:#18263e;font-family:Segoe UI,Arial,sans-serif;margin:0} .top{background:#202b80;color:#fff;padding:18px clamp(16px,4vw,60px);display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.top a{color:white}.wrap{max-width:1450px;margin:auto;padding:28px 20px}.panel{background:white;border:1px solid #dfe5ef;border-radius:12px;padding:22px;margin-bottom:20px;box-shadow:0 4px 14px #17244b08}.summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:20px 0}.metric{background:#fff;border:1px solid #dfe5ef;border-radius:10px;padding:15px}.metric strong{display:block;font-size:25px}.table th{background:#202b80;color:white;white-space:nowrap}.short{color:#ba192c;font-weight:800}.muted{color:#59677c}.table td{vertical-align:middle}.btn-primary{background:#202b80;border-color:#202b80}.table-responsive{max-width:100%}@media print{.no-print{display:none!important}body{background:#fff}.wrap{padding:0}.panel{box-shadow:none;border:none;padding:0}.table th{color:#000;background:#eee}.table{font-size:11px}@page{size:A4 landscape;margin:8mm}}
</style></head><body>
<header class="top no-print"><strong>রেজাল্ট ম্যানেজমেন্ট সিস্টেম</strong><a href="<?= $isAdmin?'index.php':'teacher_dashboard.php' ?>">ড্যাশবোর্ডে ফিরে যান</a></header>
<main class="wrap"><h2 class="fw-bold mb-1">Fail Mark Analysis Report</h2><p class="muted">BM Union School &amp; College · Class 6–10 · Single Exam</p>
<section class="panel no-print"><form method="get" class="row g-3 align-items-end">
<div class="col-md-3"><label for="exam" class="form-label fw-semibold">পরীক্ষা</label><select required name="exam_id" id="exam" class="form-select"><option value="">Select Exam</option><?php foreach($exams as $id=>$name): ?><option value="<?= $id ?>" <?= $id===$examId?'selected':'' ?>><?= reportEscape($name) ?></option><?php endforeach ?></select></div>
<div class="col-md-3"><label for="cls" class="form-label fw-semibold">ক্লাস</label><select required name="class_name" id="cls" class="form-select"><option value="">Select Class</option><?php foreach($sections as $n=>$ss): ?><option value="<?= $n ?>" <?= $n===$class?'selected':'' ?>>Class <?= $n ?></option><?php endforeach ?></select></div>
<div class="col-md-3"><label for="sec" class="form-label fw-semibold">সেকশন</label><select required name="section_name" id="sec" class="form-select"><option value="">Select Section</option><?php foreach($sections[$class]??[] as $s): ?><option <?= $s===$section?'selected':'' ?>><?= reportEscape($s) ?></option><?php endforeach ?></select></div>
<div class="col-md-3 d-grid"><button class="btn btn-primary" name="search" value="1">রিপোর্ট দেখুন</button></div></form></section>
<?php if($error!==''): ?><div class="alert alert-warning"><?= reportEscape($error) ?></div><?php endif ?>
<?php if($showReport): ?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><h5 class="mb-0"><?= reportEscape($exams[$examId]) ?> | Class <?= $class ?> | Section <?= reportEscape($section) ?></h5><button type="button" onclick="window.print()" class="btn btn-outline-primary no-print">প্রিন্ট করুন</button></div>
<div class="summary"><div class="metric">মোট শিক্ষার্থী<strong><?= $studentCount ?></strong></div><div class="metric">কম নম্বর পাওয়া শিক্ষার্থী<strong class="short"><?= count($affected) ?></strong></div><div class="metric">কম নম্বরের Component<strong><?= $shortCount ?></strong></div><div class="metric">অনুপস্থিত Component<strong><?= $absent ?></strong></div><div class="metric">মার্কস পাওয়া যায়নি (রেকর্ড/Component)<strong><?= $missing ?></strong></div></div>
<p class="muted small">এটি component shortfall report, চূড়ান্ত Pass/Fail নয়। বাংলা/ইংরেজির combined result, Optional/Extra subject এবং combined-pass-এর নিয়মে মূল ফল ভিন্ন হতে পারে। অনুপস্থিত বা মার্ক এন্ট্রি না হলে ঘাটতি অনুমান করা হয়নি।</p>
<?php if($warnings): ?><div class="alert alert-warning small">যাচাই প্রয়োজন / কিছু রেকর্ড বাদ: <?= reportEscape(implode(' | ',array_unique($warnings))) ?></div><?php endif ?>
<section class="panel"><div class="table-responsive"><table class="table table-bordered table-hover mb-0"><thead><tr><th>Roll</th><th>Student Name</th><th>Class</th><th>Section</th><th>Subject</th><th>Part</th><th>Full</th><th>Pass</th><th>Obtained</th><th>Short by</th><th>Status</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><td><?= reportEscape($r['roll']) ?></td><td><?= reportEscape($r['name']) ?></td><td><?= $class ?></td><td><?= reportEscape($section) ?></td><td><?= reportEscape($r['subject']) ?><?php if($r['type']!=='Regular'): ?><small class="d-block muted"><?= reportEscape($r['type']) ?></small><?php endif ?></td><td><?= reportEscape($r['label']) ?></td><td><?= reportNum($r['full']) ?></td><td><?= reportNum($r['pass']) ?></td><td><?= $r['status']==='absent'?'AB':reportNum($r['actual']) ?></td><td class="short"><?= reportNum($r['short']) ?></td><td><?= ['short'=>'কম নম্বর','absent'=>'অনুপস্থিত','missing'=>'মার্ক পাওয়া যায়নি','invalid'=>'মার্ক যাচাই করুন'][$r['status']] ?></td></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="11" class="text-center py-4">পরীক্ষিত Component-এ কোনো ঘাটতি পাওয়া যায়নি।</td></tr><?php endif ?></tbody></table></div></section>
<?php endif ?></main>
<script>
const sections=<?= json_encode($sections, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?>;
const cls=document.getElementById('cls'), sec=document.getElementById('sec');
cls.addEventListener('change',()=>{sec.replaceChildren(new Option('Select Section','')); Object.values(sections[cls.value]||{}).forEach(s=>sec.add(new Option(s,s)));});
</script></body></html>
