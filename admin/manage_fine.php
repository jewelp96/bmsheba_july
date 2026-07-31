<?php
/**
 * admin/manage_fine.php
 * Features:
 *  - System Total (auto from attendance)
 *  - Final Amount edit (monthly override)
 *  - Reason
 *  - Save (upsert) + Audit Log
 *  - Reset per-student override + Audit Log
 *
 * Rules:
 *  - Default Final = System Total
 *  - If admin saves without changes (final == system && reason empty) => override removed
 *  - If final=0 (waive) then reason must, else override removed
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$message = '';
$message_type = 'success';

/* -----------------------------
   HELPERS
------------------------------*/
function fetch_old_override(PDO $pdo, int $student_id, string $month): array {
    $st = $pdo->prepare("SELECT final_amount, reason FROM monthly_fine_overrides WHERE student_id=? AND month=? LIMIT 1");
    $st->execute([$student_id, $month]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: ['final_amount' => null, 'reason' => null];
}

function log_override(PDO $pdo, int $student_id, string $month, $old_amount, $new_amount, string $reason, int $updated_by, string $action_type): void {
    $log = $pdo->prepare("
        INSERT INTO fine_override_logs
            (student_id, month, old_final_amount, new_final_amount, reason, updated_by, action_type)
        VALUES
            (?, ?, ?, ?, ?, ?, ?)
    ");
    $log->execute([$student_id, $month, $old_amount, $new_amount, $reason, $updated_by, $action_type]);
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

        $del = $pdo->prepare("DELETE FROM monthly_fine_overrides WHERE student_id=? AND month=?");
        $del->execute([$student_id, $month]);

        // log RESET only if something existed
        if ($old['final_amount'] !== null || ($old['reason'] ?? '') !== null) {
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
        $pdo->rollBack();
        $message_type = 'danger';
        $message = "❌ Error: " . $e->getMessage();
    }
}

/* -----------------------------
   SAVE OVERRIDES
------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_fines'])) {

    $month       = $_POST['h_month'] ?? date('Y-m');
    $fines       = $_POST['fine'] ?? [];
    $notes       = $_POST['reason'] ?? [];
    $sys_totals  = $_POST['sys_total'] ?? [];

    try {
        $pdo->beginTransaction();

        $upsert = $pdo->prepare("
            INSERT INTO monthly_fine_overrides (student_id, month, final_amount, reason, updated_by)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                final_amount = VALUES(final_amount),
                reason = VALUES(reason),
                updated_by = VALUES(updated_by),
                updated_at = CURRENT_TIMESTAMP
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

            $sys = isset($sys_totals[$sid]) ? (float)$sys_totals[$sid] : 0.0;

            // old override
            $old = fetch_old_override($pdo, $sid, $month);
            $old_amount = $old['final_amount'];

            // If input empty => reset override
            if ($amountRaw === '') {
                $delete->execute([$sid, $month]);

                if ($old_amount !== null) {
                    log_override($pdo, $sid, $month, $old_amount, null, 'RESET(empty)', $updated_by, 'RESET');
                }
                continue;
            }

            $amount = is_numeric($amountRaw) ? (float)$amountRaw : $sys;

            // Rule: waive needs reason
            if ($amount == 0.0 && $reason === '') {
                $delete->execute([$sid, $month]);

                if ($old_amount !== null) {
                    log_override($pdo, $sid, $month, $old_amount, null, 'RESET(0-no-reason)', $updated_by, 'RESET');
                }
                continue;
            }

            // Rule: no change => remove override
            if ($amount == $sys && $reason === '') {
                $delete->execute([$sid, $month]);

                if ($old_amount !== null) {
                    log_override($pdo, $sid, $month, $old_amount, null, 'RESET(no-change)', $updated_by, 'RESET');
                }
                continue;
            }

            // Save override
            $upsert->execute([$sid, $month, $amount, $reason, $updated_by]);

            // Log only if changed (avoid noisy logs)
            $changed = false;
            if ($old_amount === null) {
                $changed = true;
            } else {
                // decimal compare
                if (abs((float)$old_amount - $amount) > 0.0001) $changed = true;
            }

            if ($changed || ($old['reason'] ?? '') !== $reason) {
                log_override($pdo, $sid, $month, $old_amount, $amount, $reason, $updated_by, 'SAVE');
            }
        }

        $pdo->commit();
        $message = "✅ Save সফল হয়েছে!";
    } catch (Exception $e) {
        $pdo->rollBack();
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

$sec_stmt = $pdo->query("SELECT DISTINCT section_name FROM class_section ORDER BY section_name ASC");
$sections = $sec_stmt->fetchAll(PDO::FETCH_COLUMN);

$students_data = [];

if ($class && $section) {
    $start = "$month-01";
    $end   = date("Y-m-t", strtotime($start));

    $sql = "
        SELECT
            s.id,
            s.name,
            s.roll_number,
            s.class,
            s.section,

            COALESCE(SUM(CASE
                WHEN a.attendance_date BETWEEN :start AND :end
                 AND LOWER(a.status) = 'absent'
                THEN a.fine_amount ELSE 0 END), 0) AS sys_total,

            mfo.final_amount AS saved_amt,
            mfo.reason AS saved_reason

        FROM students s
        LEFT JOIN attendance a ON a.student_id = s.id
        LEFT JOIN monthly_fine_overrides mfo
            ON mfo.student_id = s.id AND mfo.month = :month

        WHERE s.class = :class AND s.section = :section
        GROUP BY s.id
        ORDER BY s.roll_number ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':start' => $start,
        ':end' => $end,
        ':month' => $month,
        ':class' => $class,
        ':section' => $section
    ]);
    $students_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

require 'header_admin.php';
?>

<div class="container my-4">
    <h3 class="text-primary">জরিমানা এডিট করুন (মাসভিত্তিক)</h3>

    <?php if($message): ?>
        <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="row g-2 mb-4 p-3 border rounded bg-light">
        <div class="col-md-3">
            <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" class="form-control" required>
        </div>
        <div class="col-md-3">
            <select name="class" class="form-select" required>
                <option value="">Class</option>
                <?php for($i=6;$i<=12;$i++): ?>
                    <option value="<?= $i ?>" <?= ($class==$i?'selected':'') ?>><?= $i ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select name="section" class="form-select" required>
                <option value="">Section</option>
                <?php foreach($sections as $s): ?>
                    <option value="<?= htmlspecialchars($s) ?>" <?= ($section==$s?'selected':'') ?>>
                        <?= htmlspecialchars($s) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button class="btn btn-primary w-100">Load</button>
        </div>
    </form>

    <?php if($students_data): ?>
    <form method="POST">
        <input type="hidden" name="h_month" value="<?= htmlspecialchars($month) ?>">

        <div class="card shadow">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                <span>Student List (Class <?= htmlspecialchars($class) ?> - <?= htmlspecialchars($section) ?>)</span>
                <button name="save_fines" class="btn btn-success btn-sm">Save Changes</button>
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
                        <?php foreach($students_data as $st):
                            $sid = (int)$st['id'];
                            $sys = (float)$st['sys_total'];

                            // Default final = system; if override exists use it
                            $final = ($st['saved_amt'] !== null) ? (float)$st['saved_amt'] : $sys;
                            $reason = (string)($st['saved_reason'] ?? '');

                            $has_override = ($st['saved_amt'] !== null) || (trim($reason) !== '');
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($st['roll_number']) ?></td>
                            <td class="text-start"><?= htmlspecialchars($st['name']) ?></td>

                            <td><span class="badge bg-secondary"><?= number_format($sys, 2) ?></span></td>

                            <td style="min-width:160px;">
                                <input type="hidden" name="sys_total[<?= $sid ?>]" value="<?= htmlspecialchars(number_format($sys, 2, '.', '')) ?>">
                                <input type="number" step="0.01"
                                       name="fine[<?= $sid ?>]"
                                       value="<?= htmlspecialchars(number_format($final, 2, '.', '')) ?>"
                                       class="form-control text-center fw-bold text-danger">
                            </td>

                            <td style="min-width:220px;">
                                <input type="text"
                                       name="reason[<?= $sid ?>]"
                                       value="<?= htmlspecialchars($reason) ?>"
                                       class="form-control"
                                       placeholder="sick / discount / waive...">
                                <small class="text-muted">Final=0 (waive) করতে চাইলে Reason লিখুন</small>
                            </td>

                            <td style="min-width:120px;">
                                <?php if ($has_override): ?>
                                    <button type="submit"
                                            name="reset_one"
                                            value="<?= $sid ?>"
                                            class="btn btn-sm btn-outline-danger"
                                            onclick="return confirm('Reset করলে এই মাসের override delete হয়ে যাবে। Continue?')">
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
    <?php elseif($class && $section): ?>
        <div class="alert alert-warning">কোনো শিক্ষার্থী পাওয়া যায়নি।</div>
    <?php endif; ?>
</div>

<?php require 'footer_admin.php'; ?>
