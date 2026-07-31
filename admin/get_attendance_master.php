<?php
/**
 * admin/get_attendance_master.php
 */
require_once '../config.php';

$class = $_POST['class'] ?? '';
$section = $_POST['section'] ?? '';
$date = $_POST['date'] ?? '';

if (empty($class) || empty($section) || empty($date)) {
    echo "<tr><td colspan='6' class='text-center text-danger py-4'>সবগুলো তথ্য প্রদান করুন।</td></tr>";
    exit;
}

try {
    // শিক্ষার্থীদের তালিকা আনা
    $stmt = $pdo->prepare("SELECT id, roll_number, name FROM students WHERE class = ? AND section = ? ORDER BY roll_number ASC");
    $stmt->execute([$class, $section]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($students as $stu) {
        // ১. সকাল (Morning) সেশন চেক - ডাটাবেজ অনুযায়ী 'morning'
        $m = $pdo->prepare("SELECT status FROM attendance WHERE student_id=? AND attendance_date=? AND (attendance_session='morning' OR attendance_session='সকাল')");
        $m->execute([$stu['id'], $date]);
        $m_status = strtolower(trim($m->fetchColumn() ?: 'present'));

        // ২. টিফিন-পর (Afternoon) সেশন চেক - খালি সেশন বা 'afternoon' হ্যান্ডেল করা
        $a = $pdo->prepare("SELECT status FROM attendance WHERE student_id=? AND attendance_date=? AND (attendance_session='afternoon' OR attendance_session='টিফিন-পর' OR attendance_session='')");
        $a->execute([$stu['id'], $date]);
        $a_status = strtolower(trim($a->fetchColumn() ?: 'present'));

        // ৩. জরিমানা চেক - ইনপুট বক্স ফাঁকা থাকা রোধ করতে ০ (Zero) বসানো
        $f = $pdo->prepare("SELECT amount FROM fines WHERE student_id=? AND fine_date=?");
        $f->execute([$stu['id'], $date]);
        $fine_val = $f->fetchColumn();
        $fine = ($fine_val !== false) ? $fine_val : 0;

        // ৪. টেবিল রো তৈরি করা
        ?>
        <tr>
            <td class='text-center fw-bold'><?php echo htmlspecialchars($stu['roll_number']); ?></td>
            <td><?php echo htmlspecialchars($stu['name']); ?></td>
            <td>
                <select class="form-select form-select-sm morning-<?php echo $stu['id']; ?>">
                    <option value="present" <?php echo ($m_status == 'present' ? 'selected' : ''); ?>>Present</option>
                    <option value="absent" <?php echo ($m_status == 'absent' ? 'selected' : ''); ?>>Absent</option>
                </select>
            </td>
            <td>
                <select class="form-select form-select-sm afternoon-<?php echo $stu['id']; ?>">
                    <option value="present" <?php echo ($a_status == 'present' ? 'selected' : ''); ?>>Present</option>
                    <option value="absent" <?php echo ($a_status == 'absent' ? 'selected' : ''); ?>>Absent</option>
                </select>
            </td>
            <td>
                <input type="number" class="form-control form-control-sm fine-<?php echo $stu['id']; ?>" value="<?php echo $fine; ?>" min="0">
            </td>
            <td class="text-center">
                <button class="btn btn-success btn-sm save-btn" data-id="<?php echo $stu['id']; ?>">Update</button>
            </td>
        </tr>
        <?php
    }
} catch (PDOException $e) {
    echo "<tr><td colspan='6' class='text-center text-danger'>Error: " . $e->getMessage() . "</td></tr>";
}