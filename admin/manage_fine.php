<?php
/**
 * admin/manage_fine.php
 *
 * Features:
 *  - System Total (attendance saved fine + fallback calculation)
 *  - Final Amount edit (monthly override)
 *  - Reason
 *  - Save (upsert) + Audit Log
 *  - Reset per-student override + Audit Log
 *
 * Fine calculation rules:
 *  1) attendance.fine_amount > 0 হলে saved fine ব্যবহার হবে
 *  2) absent কিন্তু fine_amount = 0 হলে fine_setting থেকে rate নিয়ে fallback calculation হবে
 *  3) morning absent = morning fine
 *  4) morning present + afternoon absent = afternoon fine
 *  5) morning absent + afternoon absent = শুধু morning fine (double fine নয়)
 *  6) fines table-এ একই student/date-এর amount > 0 থাকলে ওই দিনের manual fine-টাই final daily fine
 *
 * Monthly override rules:
 *  - Default Final = System Total
 *  - If admin saves without changes (final == system && reason empty) => override removed
 *  - If final=0 (waive) then reason must, else override removed
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$message = '';
$message_type = 'success';

/* -----------------------------
   HELPERS
------------------------------*/
function fetch_old_override(PDO $pdo, int $student_id, string $month): array
{
    $st = $pdo->prepare("
        SELECT final_amount, reason
        FROM monthly_fine_overrides
        WHERE student_id = ? AND month = ?
        LIMIT 1
    ");
    $st->execute([$student_id, $month]);

    $row = $st->fetch(PDO::FETCH_ASSOC);

    return $row ?: [
        'final_amount' => null,
        'reason' => null
    ];
}

function log_override(
    PDO $pdo,
    int $student_id,
    string $month,
    $old_amount,
    $new_amount,
    string $reason,
    int $updated_by,
    string $action_type
): void {
    $log = $pdo->prepare("
        INSERT INTO fine_override_logs
            (
                student_id,
                month,
                old_final_amount,
                new_final_amount,
                reason,
                updated_by,
                action_type
            )
        VALUES
            (?, ?, ?, ?, ?, ?, ?)
    ");

    $log->execute([
        $student_id,
        $month,
        $old_amount,
        $new_amount,
        $reason,
        $updated_by,
        $action_type
    ]);
}

/**
 * fine_setting থেকে student-এর জন্য applicable fine rate বের করে।
 *
 * Priority:
 *  1. Exact section match (যেমন B.S-A)
 *  2. Exact class match (যেমন 10)
 *  3. Class range match (যেমন 9-10 / 6-8)
 */
function get_fine_rates(array $fine_rules, $class, string $section): array
{
    $class = (int)$class;
    $section = trim($section);

    $matched_rule = null;

    // 1) Section exact match - highest priority
    foreach ($fine_rules as $rule) {
        $rule_name = trim((string)($rule['class_group'] ?? ''));

        if ($rule_name !== '' && strcasecmp($rule_name, $section) === 0) {
            $matched_rule = $rule;
            break;
        }
    }

    // 2) Exact class match
    if (!$matched_rule) {
        foreach ($fine_rules as $rule) {
            $rule_name = trim((string)($rule['class_group'] ?? ''));

            if (is_numeric($rule_name) && (int)$rule_name === $class) {
                $matched_rule = $rule;
                break;
            }
        }
    }

    // 3) Class range match, e.g. 6-8 / 9-10
    if (!$matched_rule) {
        foreach ($fine_rules as $rule) {
            $rule_name = trim((string)($rule['class_group'] ?? ''));

            if (preg_match('/^\s*(\d+)\s*-\s*(\d+)\s*$/', $rule_name, $m)) {
                $from = (int)$m[1];
                $to   = (int)$m[2];

                if ($class >= $from && $class <= $to) {
                    $matched_rule = $rule;
                    break;
                }
            }
        }
    }

    if (!$matched_rule) {
        return [
            'morning' => 0.0,
            'afternoon' => 0.0
        ];
    }

    return [
        'morning' => (float)($matched_rule['morning_fine'] ?? 0),
        'afternoon' => (float)(
            $matched_rule['afternoon_fine']
            ?? $matched_rule['after_tiffin_fine']
            ?? 0
        )
    ];
}

/**
 * এক student-এর এক মাসের System Total বের করে।
 */
function calculate_student_system_total(
    array $student,
    array $attendance_by_student,
    array $manual_fines_by_student,
    array $fine_rules
): float {
    $sid = (int)$student['id'];

    $rates = get_fine_rates(
        $fine_rules,
        $student['class'],
        (string)$student['section']
    );

    $student_attendance = $attendance_by_student[$sid] ?? [];
    $manual_fines       = $manual_fines_by_student[$sid] ?? [];

    // Date-wise attendance সাজাই
    $by_date = [];

    foreach ($student_attendance as $row) {
        $date = (string)$row['attendance_date'];
        $session = strtolower(trim((string)$row['attendance_session']));
        $status  = strtolower(trim((string)$row['status']));
        $saved_fine = (float)($row['fine_amount'] ?? 0);

        if (!isset($by_date[$date])) {
            $by_date[$date] = [
                'morning' => null,
                'afternoon' => null
            ];
        }

        if ($session === 'morning' || $session === 'afternoon') {
            $by_date[$date][$session] = [
                'status' => $status,
                'fine_amount' => $saved_fine
            ];
        }
    }

    $system_total = 0.0;

    // attendance-এর প্রতিটি date হিসাব
    foreach ($by_date as $date => $sessions) {

        // Admin master edit-এর manual daily fine থাকলে সেটাই ওই দিনের final fine
        $manual_day_fine = isset($manual_fines[$date])
            ? (float)$manual_fines[$date]
            : 0.0;

        if ($manual_day_fine > 0) {
            $system_total += $manual_day_fine;
            continue;
        }

        $morning = $sessions['morning'];
        $afternoon = $sessions['afternoon'];

        $morning_status = $morning
            ? strtolower(trim((string)$morning['status']))
            : '';

        // Morning absent
        if ($morning && $morning_status === 'absent') {
            $saved = (float)$morning['fine_amount'];

            $system_total += ($saved > 0)
                ? $saved
                : (float)$rates['morning'];
        }

        // Afternoon absent
        if ($afternoon) {
            $afternoon_status = strtolower(trim((string)$afternoon['status']));

            if ($afternoon_status === 'absent') {
                // শুধু morning present হলে afternoon fine
                if ($morning_status === 'present') {
                    $saved = (float)$afternoon['fine_amount'];

                    $system_total += ($saved > 0)
                        ? $saved
                        : (float)$rates['afternoon'];
                }
            }
        }
    }

    // attendance row না থাকলেও manual fine থাকলে বাদ যাবে না
    foreach ($manual_fines as $date => $amount) {
        if (!isset($by_date[$date]) && (float)$amount > 0) {
            $system_total += (float)$amount;
        }
    }

    return round($system_total, 2);
}

/* -----------------------------
   RESET ONE STUDENT OVERRIDE
------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_one'])) {

    $month = $_POST['h_month'] ?? date('Y-m');
    $student_id = (int)$_POST['reset_one'];

    try {
        $pdo->beginTransaction();

        $old = fetch_old_override($pdo, $student_id, $month);

        $del = $pdo->prepare("
            DELETE FROM monthly_fine_overrides
            WHERE student_id = ? AND month = ?
        ");
        $del->execute([$student_id, $month]);

        if (
            $old['final_amount'] !== null
            || trim((string)($old['reason'] ?? '')) !== ''
        ) {
            log_override(
                $pdo,
                $student_id,
                $month,
                $old['final_amount'],
                null,
                'RESET',
                (int)$_SESSION['user_id'],
                'RESET'
            );
        }

        $pdo->commit();
        $message = "✅ Override Reset হয়েছে!";

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $message_type = 'danger';
        $message = "❌ Error: " . $e->getMessage();
    }
}

/* -----------------------------
   SAVE OVERRIDES
------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_fines'])) {

    $month      = $_POST['h_month'] ?? date('Y-m');
    $fines      = $_POST['fine'] ?? [];
    $notes      = $_POST['reason'] ?? [];
    $sys_totals = $_POST['sys_total'] ?? [];

    try {
        $pdo->beginTransaction();

        $upsert = $pdo->prepare("
            INSERT INTO monthly_fine_overrides
                (student_id, month, final_amount, reason, updated_by)
            VALUES
                (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                final_amount = VALUES(final_amount),
                reason       = VALUES(reason),
                updated_by   = VALUES(updated_by),
                updated_at   = CURRENT_TIMESTAMP
        ");

        $delete = $pdo->prepare("
            DELETE FROM monthly_fine_overrides
            WHERE student_id = ? AND month = ?
        ");

        $updated_by = (int)$_SESSION['user_id'];

        foreach ($fines as $sid => $amountRaw) {

            $sid = (int)$sid;
            $amountRaw = trim((string)$amountRaw);
            $reason = trim((string)($notes[$sid] ?? ''));

            $sys = isset($sys_totals[$sid])
                ? (float)$sys_totals[$sid]
                : 0.0;

            $old = fetch_old_override($pdo, $sid, $month);
            $old_amount = $old['final_amount'];

            // Empty => reset
            if ($amountRaw === '') {

                $delete->execute([$sid, $month]);

                if ($old_amount !== null) {
                    log_override(
                        $pdo,
                        $sid,
                        $month,
                        $old_amount,
                        null,
                        'RESET(empty)',
                        $updated_by,
                        'RESET'
                    );
                }

                continue;
            }

            $amount = is_numeric($amountRaw)
                ? (float)$amountRaw
                : $sys;

            // waive হলে reason আবশ্যক
            if ($amount == 0.0 && $reason === '') {

                $delete->execute([$sid, $month]);

                if ($old_amount !== null) {
                    log_override(
                        $pdo,
                        $sid,
                        $month,
                        $old_amount,
                        null,
                        'RESET(0-no-reason)',
                        $updated_by,
                        'RESET'
                    );
                }

                continue;
            }

            // system total-এর সমান + reason empty => override দরকার নেই
            if (abs($amount - $sys) < 0.0001 && $reason === '') {

                $delete->execute([$sid, $month]);

                if ($old_amount !== null) {
                    log_override(
                        $pdo,
                        $sid,
                        $month,
                        $old_amount,
                        null,
                        'RESET(no-change)',
                        $updated_by,
                        'RESET'
                    );
                }

                continue;
            }

            $upsert->execute([
                $sid,
                $month,
                $amount,
                $reason,
                $updated_by
            ]);

            $changed = false;

            if ($old_amount === null) {
                $changed = true;
            } elseif (abs((float)$old_amount - $amount) > 0.0001) {
                $changed = true;
            }

            if ($changed || (string)($old['reason'] ?? '') !== $reason) {
                log_override(
                    $pdo,
                    $sid,
                    $month,
                    $old_amount,
                    $amount,
                    $reason,
                    $updated_by,
                    'SAVE'
                );
            }
        }

        $pdo->commit();
        $message = "✅ Save সফল হয়েছে!";

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $message_type = 'danger';
        $message = "❌ Error: " . $e->getMessage();
    }
}

/* -----------------------------
   FILTERS (GET)
------------------------------*/
$month   = $_GET['month'] ?? date("Y-m");
$class   = $_GET['class'] ?? '';
$section = $_GET['section'] ?? '';

$sec_stmt = $pdo->query("
    SELECT DISTINCT section_name
    FROM class_section
    ORDER BY section_name ASC
");
$sections = $sec_stmt->fetchAll(PDO::FETCH_COLUMN);

$students_data = [];

/* -----------------------------
   LOAD STUDENTS + CALCULATE FINE
------------------------------*/
if ($class && $section) {

    $start = "$month-01";
    $end   = date("Y-m-t", strtotime($start));

    // 1) Students + monthly override
    $student_sql = "
        SELECT
            s.id,
            s.name,
            s.roll_number,
            s.class,
            s.section,
            mfo.final_amount AS saved_amt,
            mfo.reason AS saved_reason
        FROM students s
        LEFT JOIN monthly_fine_overrides mfo
            ON mfo.student_id = s.id
            AND mfo.month = :month
        WHERE
            s.class = :class
            AND s.section = :section
        ORDER BY s.roll_number ASC
    ";

    $stmt = $pdo->prepare($student_sql);
    $stmt->execute([
        ':month' => $month,
        ':class' => $class,
        ':section' => $section
    ]);

    $students_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($students_data) {

        // 2) Fine rules
        $rule_stmt = $pdo->query("
            SELECT *
            FROM fine_setting
            ORDER BY id ASC
        ");
        $fine_rules = $rule_stmt->fetchAll(PDO::FETCH_ASSOC);

        // 3) Student IDs
        $student_ids = array_map(
            static fn($row) => (int)$row['id'],
            $students_data
        );

        $placeholders = implode(
            ',',
            array_fill(0, count($student_ids), '?')
        );

        // 4) Attendance
        $attendance_sql = "
            SELECT
                student_id,
                attendance_date,
                attendance_session,
                status,
                COALESCE(fine_amount, 0) AS fine_amount
            FROM attendance
            WHERE
                student_id IN ($placeholders)
                AND attendance_date BETWEEN ? AND ?
            ORDER BY
                student_id ASC,
                attendance_date ASC,
                attendance_session ASC
        ";

        $attendance_params = array_merge(
            $student_ids,
            [$start, $end]
        );

        $attendance_stmt = $pdo->prepare($attendance_sql);
        $attendance_stmt->execute($attendance_params);

        $attendance_rows = $attendance_stmt->fetchAll(PDO::FETCH_ASSOC);

        $attendance_by_student = [];

        foreach ($attendance_rows as $row) {
            $sid = (int)$row['student_id'];

            if (!isset($attendance_by_student[$sid])) {
                $attendance_by_student[$sid] = [];
            }

            $attendance_by_student[$sid][] = $row;
        }

        // 5) Manual daily fines
        $manual_fines_by_student = [];

        try {
            $fines_sql = "
                SELECT
                    student_id,
                    fine_date,
                    amount
                FROM fines
                WHERE
                    student_id IN ($placeholders)
                    AND fine_date BETWEEN ? AND ?
            ";

            $fines_params = array_merge(
                $student_ids,
                [$start, $end]
            );

            $fines_stmt = $pdo->prepare($fines_sql);
            $fines_stmt->execute($fines_params);

            $manual_rows = $fines_stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($manual_rows as $row) {
                $sid = (int)$row['student_id'];
                $date = (string)$row['fine_date'];

                if (!isset($manual_fines_by_student[$sid])) {
                    $manual_fines_by_student[$sid] = [];
                }

                $manual_fines_by_student[$sid][$date] = (float)$row['amount'];
            }

        } catch (Exception $e) {
            // fines table না থাকলেও fallback calculation চলবে
            $manual_fines_by_student = [];
        }

        // 6) Calculate System Total
        foreach ($students_data as &$student) {

            $student['sys_total'] = calculate_student_system_total(
                $student,
                $attendance_by_student,
                $manual_fines_by_student,
                $fine_rules
            );
        }

        unset($student);
    }
}

require 'header_admin.php';
?>

<div class="container my-4">
    <h3 class="text-primary">জরিমানা এডিট করুন (মাসভিত্তিক)</h3>

    <?php if ($message): ?>
        <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="row g-2 mb-4 p-3 border rounded bg-light">

        <div class="col-md-3">
            <input
                type="month"
                name="month"
                value="<?= htmlspecialchars($month) ?>"
                class="form-control"
                required
            >
        </div>

        <div class="col-md-3">
            <select name="class" class="form-select" required>
                <option value="">Class</option>

                <?php for ($i = 6; $i <= 12; $i++): ?>
                    <option
                        value="<?= $i ?>"
                        <?= ((string)$class === (string)$i ? 'selected' : '') ?>
                    >
                        <?= $i ?>
                    </option>
                <?php endfor; ?>
            </select>
        </div>

        <div class="col-md-3">
            <select name="section" class="form-select" required>
                <option value="">Section</option>

                <?php foreach ($sections as $s): ?>
                    <option
                        value="<?= htmlspecialchars($s) ?>"
                        <?= ((string)$section === (string)$s ? 'selected' : '') ?>
                    >
                        <?= htmlspecialchars($s) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-3">
            <button class="btn btn-primary w-100">Load</button>
        </div>

    </form>

    <?php if ($students_data): ?>

        <form method="POST">

            <input
                type="hidden"
                name="h_month"
                value="<?= htmlspecialchars($month) ?>"
            >

            <div class="card shadow">

                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <span>
                        Student List
                        (Class <?= htmlspecialchars($class) ?> - <?= htmlspecialchars($section) ?>)
                    </span>

                    <button
                        name="save_fines"
                        class="btn btn-success btn-sm"
                    >
                        Save Changes
                    </button>
                </div>

                <div class="table-responsive">

                    <table class="table table-bordered mb-0 text-center align-middle">

                        <thead class="table-secondary">
                            <tr>
                                <th>Roll</th>
                                <th class="text-start">Name</th>
                                <th>System Total</th>
                                <th>Final Amount (Edit)</th>
                                <th>Reason</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($students_data as $st):

                                $sid = (int)$st['id'];
                                $sys = (float)$st['sys_total'];

                                $final = ($st['saved_amt'] !== null)
                                    ? (float)$st['saved_amt']
                                    : $sys;

                                $reason = (string)($st['saved_reason'] ?? '');

                                $has_override =
                                    ($st['saved_amt'] !== null)
                                    || trim($reason) !== '';
                            ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars($st['roll_number']) ?>
                                    </td>

                                    <td class="text-start">
                                        <?= htmlspecialchars($st['name']) ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-secondary">
                                            <?= number_format($sys, 2) ?>
                                        </span>
                                    </td>

                                    <td style="min-width:160px;">

                                        <input
                                            type="hidden"
                                            name="sys_total[<?= $sid ?>]"
                                            value="<?= htmlspecialchars(
                                                number_format($sys, 2, '.', '')
                                            ) ?>"
                                        >

                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            name="fine[<?= $sid ?>]"
                                            value="<?= htmlspecialchars(
                                                number_format($final, 2, '.', '')
                                            ) ?>"
                                            class="form-control text-center fw-bold text-danger"
                                        >

                                    </td>

                                    <td style="min-width:220px;">

                                        <input
                                            type="text"
                                            name="reason[<?= $sid ?>]"
                                            value="<?= htmlspecialchars($reason) ?>"
                                            class="form-control"
                                            placeholder="sick / discount / waive..."
                                        >

                                        <small class="text-muted">
                                            Final=0 (waive) করতে চাইলে Reason লিখুন
                                        </small>

                                    </td>

                                    <td style="min-width:120px;">

                                        <?php if ($has_override): ?>

                                            <button
                                                type="submit"
                                                name="reset_one"
                                                value="<?= $sid ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                onclick="return confirm('Reset করলে এই মাসের override delete হয়ে যাবে। Continue?')"
                                            >
                                                Reset
                                            </button>

                                        <?php else: ?>

                                            <span class="text-muted">-</span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </form>

    <?php elseif ($class && $section): ?>

        <div class="alert alert-warning">
            কোনো শিক্ষার্থী পাওয়া যায়নি।
        </div>

    <?php endif; ?>

</div>

<?php require 'footer_admin.php'; ?>
