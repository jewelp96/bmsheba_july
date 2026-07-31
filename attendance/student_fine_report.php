<?php
/**
 * attendance/student_fine_report.php
 * কাজ: মাসভিত্তিক Student Fine Report (System Total + Final Total + Reason)
 * Final Total রুল:
 *  - Default: Final = System Total
 *  - Override থাকলে: Final = override
 *  - Waive (Final=0) করতে চাইলে reason অবশ্যই থাকতে হবে
 *  - Override final_amount=0 কিন্তু reason খালি হলে => ignore override => Final = System Total
 */

if (session_status() === PHP_SESSION_NONE) session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

require '../config.php';

// Role check (Admin + Teacher)
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'teacher'])) {
    header("Location: ../login.php");
    exit;
}

$page_title = 'জরিমানা রিপোর্ট (মাসভিত্তিক)';

// Filters
$month   = $_GET['month'] ?? date("Y-m");
$class   = $_GET['class'] ?? '';
$section = $_GET['section'] ?? '';
$roll    = $_GET['roll'] ?? '';

$start_date = $month . "-01";
$end_date   = date("Y-m-t", strtotime($start_date));

// Pagination
$limit = 20;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$start_from = ($page - 1) * $limit;

// WHERE conditions (students-based)
$where = ["1=1"];
$params = [
    ':start' => $start_date,
    ':end'   => $end_date,
    ':month' => $month
];

if ($class !== '')   { $where[] = "s.class = :class";     $params[':class'] = $class; }
if ($section !== '') { $where[] = "s.section = :section"; $params[':section'] = $section; }
if ($roll !== '')    { $where[] = "s.roll_number = :roll";$params[':roll'] = $roll; }

$where_sql = implode(" AND ", $where);

/* -------------------------------------------------------
   COUNT (student-wise)
--------------------------------------------------------*/
$count_sql = "
    SELECT COUNT(*) FROM (
        SELECT 
            s.id,
            COALESCE(SUM(CASE WHEN LOWER(a.status)='absent' THEN a.fine_amount ELSE 0 END),0) AS system_total,
            MAX(mfo.id) AS has_override
        FROM students s
        LEFT JOIN attendance a
            ON a.student_id = s.id
            AND a.attendance_date BETWEEN :start AND :end
        LEFT JOIN monthly_fine_overrides mfo
            ON mfo.student_id = s.id AND mfo.month = :month
        WHERE $where_sql
        GROUP BY s.id
        HAVING (system_total > 0) OR (has_override IS NOT NULL)
    ) x
";
$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($params);
$total_records = (int)$stmt_count->fetchColumn();
$total_pages = max(1, (int)ceil($total_records / $limit));

/* -------------------------------------------------------
   MAIN LIST (student-wise)
   Final logic implemented with CASE
--------------------------------------------------------*/
$main_sql = "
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
        END AS final_total,

        MAX(a.fine_status) AS fine_status

    FROM students s
    LEFT JOIN attendance a
        ON a.student_id = s.id
        AND a.attendance_date BETWEEN :start AND :end
    LEFT JOIN monthly_fine_overrides mfo
        ON mfo.student_id = s.id AND mfo.month = :month

    WHERE $where_sql
    GROUP BY s.id
    HAVING (system_total > 0) OR (MAX(mfo.id) IS NOT NULL)
    ORDER BY s.class ASC, s.section ASC, s.roll_number ASC
    LIMIT $start_from, $limit
";
$stmt = $pdo->prepare($main_sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* -------------------------------------------------------
   SUMMARY (class-wise sum of FINAL)
   Avoid nested aggregates via subquery
--------------------------------------------------------*/
$summary_sql = "
    SELECT 
        t.class,
        SUM(t.final_total) AS class_total_final
    FROM (
        SELECT
            s.id,
            s.class,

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
            ON mfo.student_id = s.id AND mfo.month = :month
        WHERE $where_sql
        GROUP BY s.id
    ) t
    GROUP BY t.class
    ORDER BY t.class ASC
";
$summary_stmt = $pdo->prepare($summary_sql);
$summary_stmt->execute($params);
$summary_rows = $summary_stmt->fetchAll(PDO::FETCH_ASSOC);

// Header load
if ($_SESSION['role'] === 'admin') require '../admin/header_admin.php';
else require '../header.php';
?>

<style>
/* Screen polish */
.report-card { border:1px solid #e8e8e8; border-radius:12px; overflow:hidden; }
.report-title { font-weight:800; letter-spacing:.2px; }
.small-muted { color:#6c757d; font-size:12px; }

/* Print */
@media print {
  @page { size: A4; margin: 12mm; }

  body { background:#fff !important; }
  .no-print { display:none !important; }
  .container { width:100% !important; max-width:100% !important; margin:0 !important; padding:0 !important; }

  .print-header { display:block !important; }
  .print-footer { display:block !important; position: fixed; bottom: 0; left: 0; right: 0; padding-top: 6mm; }
  .print-footer .line { border-top: 1px solid #222; margin-top: 3mm; }

  table { width:100% !important; border-collapse: collapse !important; font-size: 11px !important; }
  th, td { border: 1px solid #222 !important; padding: 6px !important; }
  thead th { background:#f2f2f2 !important; color:#000 !important; }

  tr { page-break-inside: avoid !important; }
  .table-responsive { overflow: visible !important; }

  .no-print-badge { display:none !important; }
}

/* Print blocks hidden on screen */
.print-header, .print-footer { display:none; }
.signature-box { display:flex; justify-content:space-between; gap:20px; }
.signature { width:32%; text-align:center; }
.signature .sig-line { border-top:1px solid #222; margin-top:24px; }
</style>

<div class="container mt-4">

    <!-- PRINT HEADER -->
    <div class="print-header">
        <div style="text-align:center;">
            <div style="font-size:18px; font-weight:800;">YOUR SCHOOL NAME</div>
            <div style="font-size:12px;">Attendance Fine Report (Monthly)</div>
            <div style="font-size:12px; margin-top:4px;">
                Month: <?= htmlspecialchars($month) ?>
                <?php if($class) echo " | Class: ".htmlspecialchars($class); ?>
                <?php if($section) echo " | Section: ".htmlspecialchars($section); ?>
                <?php if($roll) echo " | Roll: ".htmlspecialchars($roll); ?>
            </div>
            <hr style="border-top:1px solid #222; margin:10px 0;">
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div>
            <h3 class="text-primary mb-0 report-title"><i class="fas fa-file-invoice-dollar"></i> জরিমানা রিপোর্ট</h3>
            <div class="small-muted">System Total (Auto) + Final Total (Override হলে Edited)</div>
        </div>
        <button onclick="window.print()" class="btn btn-outline-dark">প্রিন্ট / PDF</button>
    </div>

    <!-- FILTER FORM -->
    <form method="get" class="row g-2 no-print shadow-sm p-3 bg-white rounded border mb-4">
        <div class="col-md-2">
            <label class="small fw-bold">মাস</label>
            <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" class="form-control">
        </div>

        <div class="col-md-2">
            <label class="small fw-bold">ক্লাস</label>
            <select name="class" id="classSelect" class="form-select" onchange="fetchSections(this.value)">
                <option value="">সকল ক্লাস</option>
                <?php for($i=6; $i<=12; $i++): ?>
                    <option value="<?= $i ?>" <?= ((string)$class === (string)$i ? 'selected' : '') ?>>Class <?= $i ?></option>
                <?php endfor; ?>
            </select>
        </div>

        <div class="col-md-3">
            <label class="small fw-bold">সেকশন</label>
            <select name="section" id="sectionSelect" class="form-select">
                <option value="">সকল সেকশন</option>
                <?php if($section): ?>
                    <option value="<?= htmlspecialchars($section) ?>" selected><?= htmlspecialchars($section) ?></option>
                <?php endif; ?>
            </select>
        </div>

        <div class="col-md-2">
            <label class="small fw-bold">রোল</label>
            <input type="text" name="roll" value="<?= htmlspecialchars($roll) ?>" class="form-control" placeholder="রোল">
        </div>

        <div class="col-md-3 d-grid">
            <label>&nbsp;</label>
            <button type="submit" class="btn btn-primary fw-bold">অনুসন্ধান</button>
        </div>
    </form>

    <!-- SUMMARY -->
    <?php if (!empty($summary_rows)): ?>
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="report-card bg-white shadow-sm">
                    <div class="p-3 border-bottom">
                        <div class="fw-bold">ক্লাসওয়াইজ মোট জরিমানা (Final)</div>
                        <div class="small-muted">Edited override থাকলে সেটাই ধরা হয়েছে</div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>ক্লাস</th>
                                <th class="text-end">মোট জরিমানা</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php $grand_total = 0; foreach($summary_rows as $sum): $grand_total += (float)$sum['class_total_final']; ?>
                                <tr>
                                    <td>Class <?= htmlspecialchars($sum['class']) ?></td>
                                    <td class="text-end fw-bold">৳ <?= number_format((float)$sum['class_total_final'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                                <tr class="table-info fw-bold">
                                    <td>সর্বমোট</td>
                                    <td class="text-end">৳ <?= number_format($grand_total, 2) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- MAIN TABLE -->
    <div class="report-card bg-white shadow-sm mb-3">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <div class="fw-bold">Student-wise Fine List</div>
            <div class="small-muted">
                Showing <?= count($rows) ?> rows | Page <?= $page ?> / <?= $total_pages ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark text-center">
                    <tr>
                        <th>Roll</th>
                        <th class="text-start">Name</th>
                        <th>Class & Sec</th>
                        <th>System Total</th>
                        <th>Final Total</th>
                        <th class="text-start">Reason</th>
                        <th>Fine Status</th>
                    </tr>
                </thead>

                <tbody class="text-center">
                <?php if ($rows): foreach ($rows as $r):
                    $system  = (float)$r['system_total'];
                    $override = $r['override_amount']; // may be null
                    $reason  = trim((string)($r['override_reason'] ?? ''));

                    // Edited tag: override exists AND (override != system OR reason != '')
                    $edited = ($override !== null) && (((float)$override != $system) || ($reason !== ''));
                ?>
                    <tr>
                        <td><?= htmlspecialchars($r['roll_number']) ?></td>
                        <td class="text-start"><?= htmlspecialchars($r['name']) ?></td>
                        <td><?= htmlspecialchars($r['class']) ?> - <?= htmlspecialchars($r['section']) ?></td>

                        <td class="fw-bold">৳ <?= number_format($system, 2) ?></td>

                        <td class="fw-bold text-danger">
                            ৳ <?= number_format((float)$r['final_total'], 2) ?>
                            <?php if ($edited): ?>
                                <span class="badge bg-warning text-dark ms-1 no-print-badge">Edited</span>
                            <?php endif; ?>
                        </td>

                        <td class="text-start"><?= htmlspecialchars($r['override_reason'] ?? '') ?></td>

                        <td>
                            <span class="badge bg-info"><?= strtoupper($r['fine_status'] ?? 'UNPAID') ?></span>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7" class="py-4 text-muted">কোনো তথ্য পাওয়া যায়নি।</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- PAGINATION -->
    <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="no-print">
            <ul class="pagination justify-content-center">

                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Previous</a>
                </li>

                <?php
                $range = 2;
                for ($i = 1; $i <= $total_pages; $i++):
                    if ($i == 1 || $i == $total_pages || ($i >= $page - $range && $i <= $page + $range)):
                ?>
                    <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                    </li>
                <?php elseif ($i == $page - $range - 1 || $i == $page + $range + 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; endfor; ?>

                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next</a>
                </li>

            </ul>

            <p class="text-center text-muted small mb-0">
                Showing page <?= $page ?> of <?= $total_pages ?> (Total <?= $total_records ?> students)
            </p>
        </nav>
    <?php endif; ?>

    <!-- PRINT FOOTER / SIGNATURE -->
    <div class="print-footer">
        <div class="line"></div>
        <div class="signature-box" style="margin-top:10px;">
            <div class="signature">
                <div class="sig-line"></div>
                <div style="font-size:12px;">Prepared By</div>
            </div>
            <div class="signature">
                <div class="sig-line"></div>
                <div style="font-size:12px;">Checked By</div>
            </div>
            <div class="signature">
                <div class="sig-line"></div>
                <div style="font-size:12px;">Principal / Head</div>
            </div>
        </div>
    </div>

</div>

<script>
function fetchSections(className) {
    const sectionDropdown = document.getElementById('sectionSelect');
    if (!sectionDropdown) return;

    if (!className) {
        sectionDropdown.innerHTML = '<option value="">সকল সেকশন</option>';
        return;
    }

    sectionDropdown.innerHTML = '<option value="">লোডিং...</option>';

    fetch('../admin/get_sections_ajax.php?class=' + encodeURIComponent(className))
        .then(res => res.json())
        .then(data => {
            sectionDropdown.innerHTML = '<option value="">সকল সেকশন</option>';
            data.forEach(sec => {
                sectionDropdown.innerHTML += `<option value="${sec}">${sec}</option>`;
            });
        })
        .catch(err => {
            console.error('Error fetching sections:', err);
            sectionDropdown.innerHTML = '<option value="">সকল সেকশন</option>';
        });
}

window.onload = function() {
    const classSelect = document.getElementById('classSelect');
    const sectionSelect = document.getElementById('sectionSelect');
    if (!classSelect || !sectionSelect) return;

    const currentClass = classSelect.value;
    // যদি ক্লাস সিলেক্টেড থাকে আর সেকশন খালি থাকে তাহলে sections load
    if (currentClass && sectionSelect.value === '') {
        fetchSections(currentClass);
    }
};
</script>

<?php
// Footer load
if ($_SESSION['role'] === 'admin') require '../admin/footer_admin.php';
else require '../footer.php';
?>
