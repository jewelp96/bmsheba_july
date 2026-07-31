<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php'); exit;
}

$admin_id   = (int)$_SESSION['user_id'];
$student_id = (int)($_POST['student_id'] ?? 0);
$month      = $_POST['month'] ?? '';
$action     = $_POST['action'] ?? 'SAVE';

$final_amount_raw = $_POST['final_amount'] ?? null;
$reason = trim($_POST['reason'] ?? '');

if (!$student_id || !$month) die("Missing student/month");

$start = $month . "-01";
$end   = date("Y-m-t", strtotime($start));

// system total
$stmt_sys = $pdo->prepare("
  SELECT COALESCE(SUM(CASE WHEN LOWER(status)='absent' THEN fine_amount ELSE 0 END),0)
  FROM attendance
  WHERE student_id = ?
    AND attendance_date BETWEEN ? AND ?
");
$stmt_sys->execute([$student_id, $start, $end]);
$system_total = (float)$stmt_sys->fetchColumn();

// old override
$stmt_old = $pdo->prepare("SELECT final_amount, reason FROM monthly_fine_overrides WHERE student_id=? AND month=? LIMIT 1");
$stmt_old->execute([$student_id, $month]);
$old = $stmt_old->fetch(PDO::FETCH_ASSOC);

$old_final = $old ? (float)$old['final_amount'] : null;

// RESET
if ($action === 'RESET') {
    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM monthly_fine_overrides WHERE student_id=? AND month=?")->execute([$student_id, $month]);

        $log = $pdo->prepare("
          INSERT INTO fine_override_logs
          (student_id, month, action_type, old_final_amount, new_final_amount, reason, updated_by, created_at)
          VALUES (?, ?, 'RESET', ?, NULL, ?, ?, NOW())
        ");
        $log->execute([$student_id, $month, $old_final, "RESET override", $admin_id]);

        $pdo->commit();
    } catch(Exception $e){
        $pdo->rollBack();
        die($e->getMessage());
    }

    header("Location: fine_manage.php?month=" . urlencode($month));
    exit;
}

// SAVE
// blank final_amount => treat as NULL (means no override)
$final_amount = null;
if ($final_amount_raw !== null && $final_amount_raw !== '' && is_numeric($final_amount_raw)) {
    $final_amount = (float)$final_amount_raw;
}

// Waive rule: final_amount=0 হলে reason বাধ্যতামূলক
if ($final_amount === 0.0 && $reason === '') {
    die("Waive করতে চাইলে Reason দিতে হবে (final_amount=0).");
}

$pdo->beginTransaction();
try {
    if ($final_amount === null) {
        // no override value -> remove override row
        $pdo->prepare("DELETE FROM monthly_fine_overrides WHERE student_id=? AND month=?")->execute([$student_id, $month]);
        $new_final = null;
    } else {
        // upsert override
        $stmt = $pdo->prepare("
          INSERT INTO monthly_fine_overrides (student_id, month, final_amount, reason, updated_by, updated_at)
          VALUES (?, ?, ?, ?, ?, NOW())
          ON DUPLICATE KEY UPDATE
            final_amount=VALUES(final_amount),
            reason=VALUES(reason),
            updated_by=VALUES(updated_by),
            updated_at=NOW()
        ");
        $stmt->execute([$student_id, $month, $final_amount, $reason, $admin_id]);
        $new_final = $final_amount;
    }

    // log
    $log = $pdo->prepare("
      INSERT INTO fine_override_logs
      (student_id, month, action_type, old_final_amount, new_final_amount, reason, updated_by, created_at)
      VALUES (?, ?, 'SAVE', ?, ?, ?, ?, NOW())
    ");
    $log->execute([$student_id, $month, $old_final, $new_final, ($reason ?: "SAVE override"), $admin_id]);

    $pdo->commit();

} catch(Exception $e){
    $pdo->rollBack();
    die($e->getMessage());
}

header("Location: fine_manage.php?month=" . urlencode($month));
exit;
