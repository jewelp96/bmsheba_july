<?php
// File: result_system/result_control.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// আগের security rule রাখা হয়েছে।
if (
    !isset($_SESSION['user_id']) ||
    (
        isset($_SESSION['user_type']) &&
        strtolower((string)$_SESSION['user_type']) !== 'admin'
    )
) {
    header('Location: index.php');
    exit;
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';

$message = '';
$edit_data = null;
$global_table_ready = false;

function resultControlE($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function resultControlStatus($value)
{
    return $value === 'closed' ? 'closed' : 'open';
}

/*
|--------------------------------------------------------------------------
| Global control table
|--------------------------------------------------------------------------
| SQL import না করা থাকলেও page নিজে table তৈরি করার চেষ্টা করবে।
*/
try {
    $pdo_result->exec(
        "CREATE TABLE IF NOT EXISTS `result_global_control` (
            `id` TINYINT UNSIGNED NOT NULL,
            `ct_status` ENUM('open','closed')
                NOT NULL DEFAULT 'open',
            `st_status` ENUM('open','closed')
                NOT NULL DEFAULT 'open',
            `lock_message` VARCHAR(255)
                NOT NULL DEFAULT
                'Time is over. Please contact your admin.',
            `updated_by` BIGINT UNSIGNED NULL,
            `updated_at` TIMESTAMP NOT NULL
                DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci"
    );

    $pdo_result->exec(
        "INSERT INTO `result_global_control`
            (`id`, `ct_status`, `st_status`, `lock_message`)
         VALUES
            (
                1,
                'open',
                'open',
                'Time is over. Please contact your admin.'
            )
         ON DUPLICATE KEY UPDATE
            `id` = VALUES(`id`)"
    );

    $global_table_ready = true;
} catch (Throwable $e) {
    error_log(
        'result_control global table error: ' .
        $e->getMessage()
    );

    $message .=
        "<div class='alert alert-danger shadow-sm'>
            Global control table তৈরি করা যায়নি।
            Database user-এর CREATE/ALTER privilege পরীক্ষা করুন।
        </div>";
}

/*
|--------------------------------------------------------------------------
| Global mark-entry control save
|--------------------------------------------------------------------------
*/
if (
    $global_table_ready &&
    isset($_POST['save_global_control'])
) {
    try {
        $ct_global_status = resultControlStatus(
            $_POST['ct_global_status'] ?? 'open'
        );

        $st_global_status = resultControlStatus(
            $_POST['st_global_status'] ?? 'open'
        );

        $lock_message = trim(
            (string)($_POST['lock_message'] ?? '')
        );

        if ($lock_message === '') {
            $lock_message =
                'Time is over. Please contact your admin.';
        }

        $stmt = $pdo_result->prepare(
            "UPDATE result_global_control
             SET
                ct_status = ?,
                st_status = ?,
                lock_message = ?,
                updated_by = ?
             WHERE id = 1"
        );

        $stmt->execute([
            $ct_global_status,
            $st_global_status,
            $lock_message,
            (int)$_SESSION['user_id'],
        ]);

        $message .=
            "<div class='alert alert-success shadow-sm'>
                Global mark-entry control update হয়েছে।
            </div>";
    } catch (Throwable $e) {
        error_log(
            'result_control global save error: ' .
            $e->getMessage()
        );

        $message .=
            "<div class='alert alert-danger shadow-sm'>
                Global control save করা যায়নি।
            </div>";
    }
}

/*
|--------------------------------------------------------------------------
| Section rule delete
|--------------------------------------------------------------------------
*/
if (isset($_GET['delete_id'])) {
    try {
        $delete_id = (int)$_GET['delete_id'];

        if ($delete_id > 0) {
            $stmt = $pdo_result->prepare(
                "DELETE FROM exam_deadlines WHERE id = ?"
            );

            $stmt->execute([$delete_id]);

            $message .=
                "<div class='alert alert-danger shadow-sm border-0'>
                    সফলভাবে রুলটি মুছে ফেলা হয়েছে!
                </div>";
        }
    } catch (Throwable $e) {
        $message .=
            "<div class='alert alert-warning'>
                Delete Error:
                " . resultControlE($e->getMessage()) . "
            </div>";
    }
}

/*
|--------------------------------------------------------------------------
| Section rule edit load
|--------------------------------------------------------------------------
*/
if (isset($_GET['edit_id'])) {
    try {
        $edit_id = (int)$_GET['edit_id'];

        $stmt = $pdo_result->prepare(
            "SELECT *
             FROM exam_deadlines
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([$edit_id]);
        $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $edit_data = null;
    }
}

/*
|--------------------------------------------------------------------------
| Section rule save/update
|--------------------------------------------------------------------------
*/
if (isset($_POST['set_deadline'])) {
    try {
        $exam_id = (int)($_POST['exam_id'] ?? 0);

        $class_name = trim(
            (string)($_POST['class_name'] ?? '')
        );

        $section_name = trim(
            (string)($_POST['section_name'] ?? '')
        );

        $last_date_input = trim(
            (string)($_POST['last_date'] ?? '')
        );

        $ct_status = resultControlStatus(
            $_POST['ct_status'] ?? 'closed'
        );

        $st_status = resultControlStatus(
            $_POST['st_status'] ?? 'closed'
        );

        $update_id = (int)($_POST['update_id'] ?? 0);

        if (
            $exam_id < 1 ||
            $class_name === '' ||
            $section_name === '' ||
            $last_date_input === ''
        ) {
            throw new RuntimeException(
                'সব তথ্য সঠিকভাবে নির্বাচন করুন।'
            );
        }

        $last_timestamp = strtotime($last_date_input);

        if ($last_timestamp === false) {
            throw new RuntimeException(
                'Deadline date সঠিক নয়।'
            );
        }

        $last_date = date(
            'Y-m-d H:i:s',
            $last_timestamp
        );

        if ($update_id > 0) {
            $stmt = $pdo_result->prepare(
                "UPDATE exam_deadlines
                 SET
                    exam_id = ?,
                    class_name = ?,
                    section_name = ?,
                    last_date = ?,
                    ct_status = ?,
                    st_status = ?
                 WHERE id = ?"
            );

            $stmt->execute([
                $exam_id,
                $class_name,
                $section_name,
                $last_date,
                $ct_status,
                $st_status,
                $update_id,
            ]);

            $message .=
                "<div class='alert alert-info shadow-sm border-0'>
                    আপডেট সফল হয়েছে!
                </div>";

            $edit_data = null;
        } else {
            $check = $pdo_result->prepare(
                "SELECT id
                 FROM exam_deadlines
                 WHERE
                    exam_id = ? AND
                    class_name = ? AND
                    section_name = ?
                 LIMIT 1"
            );

            $check->execute([
                $exam_id,
                $class_name,
                $section_name,
            ]);

            $existing_id = (int)$check->fetchColumn();

            if ($existing_id > 0) {
                $stmt = $pdo_result->prepare(
                    "UPDATE exam_deadlines
                     SET
                        last_date = ?,
                        ct_status = ?,
                        st_status = ?
                     WHERE id = ?"
                );

                $stmt->execute([
                    $last_date,
                    $ct_status,
                    $st_status,
                    $existing_id,
                ]);

                $message .=
                    "<div class='alert alert-primary shadow-sm border-0'>
                        বিদ্যমান রুল আপডেট করা হয়েছে!
                    </div>";
            } else {
                $stmt = $pdo_result->prepare(
                    "INSERT INTO exam_deadlines
                        (
                            exam_id,
                            class_name,
                            section_name,
                            last_date,
                            ct_status,
                            st_status
                        )
                     VALUES (?, ?, ?, ?, ?, ?)"
                );

                $stmt->execute([
                    $exam_id,
                    $class_name,
                    $section_name,
                    $last_date,
                    $ct_status,
                    $st_status,
                ]);

                $message .=
                    "<div class='alert alert-success shadow-sm border-0'>
                        নতুন ডেডলাইন সেট করা হয়েছে!
                    </div>";
            }
        }
    } catch (Throwable $e) {
        error_log(
            'result_control section save error: ' .
            $e->getMessage()
        );

        $message .=
            "<div class='alert alert-danger'>
                Save Error:
                " . resultControlE($e->getMessage()) . "
            </div>";
    }
}

/*
|--------------------------------------------------------------------------
| Global control current values
|--------------------------------------------------------------------------
*/
$global_control = [
    'ct_status' => 'open',
    'st_status' => 'open',
    'lock_message' =>
        'Time is over. Please contact your admin.',
];

if ($global_table_ready) {
    try {
        $stmt = $pdo_result->query(
            "SELECT
                ct_status,
                st_status,
                lock_message
             FROM result_global_control
             WHERE id = 1
             LIMIT 1"
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $global_control = array_merge(
                $global_control,
                $row
            );
        }
    } catch (Throwable $e) {
        error_log(
            'result_control global load error: ' .
            $e->getMessage()
        );
    }
}

/*
|--------------------------------------------------------------------------
| Page data
|--------------------------------------------------------------------------
*/
try {
    $exams = $pdo_result->query(
        "SELECT id, exam_name
         FROM exams
         ORDER BY id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exams = [];
}

try {
    $classes = $pdo_att->query(
        "SELECT DISTINCT class
         FROM students
         WHERE class IS NOT NULL
           AND TRIM(class) <> ''
         ORDER BY CAST(class AS UNSIGNED), class"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $classes = [];
}

try {
    $deadlines = $pdo_result->query(
        "SELECT ed.*, e.exam_name
         FROM exam_deadlines ed
         INNER JOIN exams e
            ON ed.exam_id = e.id
         ORDER BY ed.id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $deadlines = [];
}

// সব processing শেষ হওয়ার পর header load হবে।
include __DIR__ . '/header.php';

$section_value =
    $edit_data['section_name']
    ?? $edit_data['section']
    ?? '';

$date_value = '';

if (
    $edit_data &&
    !empty($edit_data['last_date'])
) {
    $date_value = date(
        'Y-m-d\TH:i',
        strtotime($edit_data['last_date'])
    );
}
?>

<div class="container mt-4 mb-5">
    <?= $message ?>

    <!-- Global mark-entry control -->
    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="m-0">
                <i class="fas fa-globe"></i>
                Global Mark Entry Control
            </h5>
        </div>

        <div class="card-body bg-light">
            <form
                method="POST"
                class="row g-3 border p-4 bg-white rounded shadow-sm"
            >
                <div class="col-md-3">
                    <label class="fw-bold text-primary">
                        All Class Teachers
                    </label>

                    <select
                        name="ct_global_status"
                        class="form-control fw-bold"
                    >
                        <option
                            value="open"
                            <?= $global_control['ct_status'] === 'open'
                                ? 'selected'
                                : '' ?>
                        >
                            ✅ Open
                        </option>

                        <option
                            value="closed"
                            <?= $global_control['ct_status'] === 'closed'
                                ? 'selected'
                                : '' ?>
                        >
                            🔒 Lock All
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="fw-bold text-success">
                        All Subject Teachers
                    </label>

                    <select
                        name="st_global_status"
                        class="form-control fw-bold"
                    >
                        <option
                            value="open"
                            <?= $global_control['st_status'] === 'open'
                                ? 'selected'
                                : '' ?>
                        >
                            ✅ Open
                        </option>

                        <option
                            value="closed"
                            <?= $global_control['st_status'] === 'closed'
                                ? 'selected'
                                : '' ?>
                        >
                            🔒 Lock All
                        </option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="fw-bold text-danger">
                        Teacher Message
                    </label>

                    <input
                        type="text"
                        name="lock_message"
                        class="form-control"
                        maxlength="255"
                        value="<?= resultControlE(
                            $global_control['lock_message']
                        ) ?>"
                        placeholder="Time is over. Please contact your admin."
                        required
                    >
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button
                        type="submit"
                        name="save_global_control"
                        class="btn btn-dark w-100 fw-bold"
                        <?= !$global_table_ready
                            ? 'disabled'
                            : '' ?>
                    >
                        <i class="fas fa-save"></i>
                        Apply
                    </button>
                </div>
            </form>

            <div class="mt-3">
                <?php if (
                    $global_control['ct_status'] === 'closed' ||
                    $global_control['st_status'] === 'closed'
                ): ?>
                    <div class="alert alert-danger mb-0">
                        <strong>Global Lock Active</strong>

                        <br>

                        Class Teacher:
                        <?= strtoupper(
                            resultControlE(
                                $global_control['ct_status']
                            )
                        ) ?>

                        |

                        Subject Teacher:
                        <?= strtoupper(
                            resultControlE(
                                $global_control['st_status']
                            )
                        ) ?>

                        <br>

                        Message:
                        <?= resultControlE(
                            $global_control['lock_message']
                        ) ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success mb-0">
                        সব Teacher-এর mark entry বর্তমানে Open।
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- আগের Section-wise control -->
    <div class="card shadow border-0 mb-4">
        <div
            class="card-header bg-danger text-white
                   d-flex justify-content-between align-items-center"
        >
            <h5 class="m-0">
                <i class="fas fa-user-lock"></i>
                সেকশন ওয়াইজ মার্ক কন্ট্রোল
            </h5>

            <a
                href="index.php"
                class="btn btn-light btn-sm fw-bold"
            >
                ড্যাশবোর্ড
            </a>
        </div>

        <div class="card-body bg-light">
            <form
                method="POST"
                class="row g-3 border p-4 bg-white rounded shadow-sm"
            >
                <input
                    type="hidden"
                    name="update_id"
                    value="<?= resultControlE(
                        $edit_data['id'] ?? ''
                    ) ?>"
                >

                <div class="col-md-3">
                    <label class="fw-bold small">
                        পরীক্ষা
                    </label>

                    <select
                        name="exam_id"
                        class="form-control"
                        required
                    >
                        <option value="">
                            Select Exam
                        </option>

                        <?php foreach ($exams as $exam): ?>
                            <option
                                value="<?= resultControlE(
                                    $exam['id']
                                ) ?>"
                                <?= (
                                    $edit_data &&
                                    (string)$edit_data['exam_id'] ===
                                    (string)$exam['id']
                                ) ? 'selected' : '' ?>
                            >
                                <?= resultControlE(
                                    $exam['exam_name']
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold small">
                        ক্লাস
                    </label>

                    <select
                        name="class_name"
                        id="ctrl_class"
                        class="form-control"
                        required
                    >
                        <option value="">
                            Class
                        </option>

                        <?php foreach ($classes as $class): ?>
                            <option
                                value="<?= resultControlE(
                                    $class['class']
                                ) ?>"
                                <?= (
                                    $edit_data &&
                                    (string)$edit_data['class_name'] ===
                                    (string)$class['class']
                                ) ? 'selected' : '' ?>
                            >
                                <?= resultControlE(
                                    $class['class']
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold small">
                        সেকশন
                    </label>

                    <select
                        name="section_name"
                        id="ctrl_section"
                        class="form-control"
                        required
                    >
                        <option
                            value="<?= resultControlE(
                                $section_value
                            ) ?>"
                        >
                            <?= $section_value !== ''
                                ? resultControlE(
                                    $section_value
                                )
                                : 'Select Class First' ?>
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="fw-bold small text-danger">
                        শেষ সময় (Deadline)
                    </label>

                    <input
                        type="datetime-local"
                        name="last_date"
                        class="form-control"
                        value="<?= resultControlE(
                            $date_value
                        ) ?>"
                        required
                    >
                </div>

                <div class="col-md-2">
                    <div class="row">
                        <div class="col-12 mb-2">
                            <label
                                class="fw-bold small
                                       text-primary d-block"
                            >
                                Class Teacher
                            </label>

                            <select
                                name="ct_status"
                                class="form-control
                                       form-control-sm
                                       fw-bold text-primary"
                            >
                                <option
                                    value="open"
                                    <?= (
                                        !$edit_data ||
                                        ($edit_data['ct_status'] ?? '') ===
                                        'open'
                                    ) ? 'selected' : '' ?>
                                >
                                    ✅ Open
                                </option>

                                <option
                                    value="closed"
                                    <?= (
                                        $edit_data &&
                                        ($edit_data['ct_status'] ?? '') ===
                                        'closed'
                                    ) ? 'selected' : '' ?>
                                >
                                    ❌ Locked
                                </option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label
                                class="fw-bold small
                                       text-success d-block"
                            >
                                Subject Teacher
                            </label>

                            <select
                                name="st_status"
                                class="form-control
                                       form-control-sm
                                       fw-bold text-success"
                            >
                                <option
                                    value="open"
                                    <?= (
                                        !$edit_data ||
                                        ($edit_data['st_status'] ?? '') ===
                                        'open'
                                    ) ? 'selected' : '' ?>
                                >
                                    ✅ Open
                                </option>

                                <option
                                    value="closed"
                                    <?= (
                                        $edit_data &&
                                        ($edit_data['st_status'] ?? '') ===
                                        'closed'
                                    ) ? 'selected' : '' ?>
                                >
                                    ❌ Locked
                                </option>
                            </select>
                        </div>
                    </div>
                </div>

                <div
                    class="col-12 text-center
                           mt-4 pt-3 border-top"
                >
                    <button
                        type="submit"
                        name="set_deadline"
                        class="btn
                               <?= $edit_data
                                   ? 'btn-warning'
                                   : 'btn-danger' ?>
                               px-5 fw-bold shadow"
                    >
                        <i class="fas fa-save"></i>

                        <?= $edit_data
                            ? 'আপডেট করুন'
                            : 'সেভ করুন' ?>
                    </button>

                    <?php if ($edit_data): ?>
                        <a
                            href="result_control.php"
                            class="btn btn-secondary
                                   fw-bold ms-2 shadow"
                        >
                            বাতিল
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Current rules -->
    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white">
            <h6 class="m-0">
                <i class="fas fa-list"></i>
                বর্তমান লক তালিকা
            </h6>
        </div>

        <div class="card-body p-0 table-responsive">
            <table
                class="table table-bordered table-striped
                       text-center m-0 align-middle"
            >
                <thead class="bg-light">
                    <tr>
                        <th>পরীক্ষা</th>
                        <th>ক্লাস</th>
                        <th>সেকশন</th>
                        <th>শেষ সময়</th>
                        <th>CT Status</th>
                        <th>ST Status</th>
                        <th>অ্যাকশন</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($deadlines): ?>
                        <?php foreach ($deadlines as $row): ?>
                            <?php
                            $deadline_time = strtotime(
                                (string)$row['last_date']
                            );

                            $is_expired =
                                $deadline_time !== false &&
                                time() > $deadline_time;

                            $section_display =
                                $row['section_name']
                                ?? $row['section']
                                ?? 'N/A';

                            $ct_status =
                                $row['ct_status']
                                ?? 'closed';

                            $st_status =
                                $row['st_status']
                                ?? 'closed';
                            ?>

                            <tr>
                                <td>
                                    <?= resultControlE(
                                        $row['exam_name']
                                    ) ?>
                                </td>

                                <td>
                                    <?= resultControlE(
                                        $row['class_name']
                                    ) ?>
                                </td>

                                <td class="fw-bold text-danger">
                                    <?= resultControlE(
                                        $section_display
                                    ) ?>
                                </td>

                                <td class="fw-bold">
                                    <?= $deadline_time !== false
                                        ? resultControlE(
                                            date(
                                                'd-M-Y h:i A',
                                                $deadline_time
                                            )
                                        )
                                        : 'Invalid Date' ?>

                                    <?php if ($is_expired): ?>
                                        <br>

                                        <span
                                            class="badge
                                                   bg-warning
                                                   text-dark mt-1"
                                        >
                                            Time Over
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if (
                                        $ct_status === 'open' &&
                                        !$is_expired
                                    ): ?>
                                        <span class="badge bg-primary">
                                            ✅ Active
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">
                                            🔒 Locked
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if (
                                        $st_status === 'open' &&
                                        !$is_expired
                                    ): ?>
                                        <span class="badge bg-success">
                                            ✅ Active
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">
                                            🔒 Locked
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <a
                                        href="result_control.php?edit_id=<?= resultControlE(
                                            $row['id']
                                        ) ?>"
                                        class="btn btn-sm
                                               btn-info text-white mb-1"
                                    >
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <a
                                        href="result_control.php?delete_id=<?= resultControlE(
                                            $row['id']
                                        ) ?>"
                                        class="btn btn-sm
                                               btn-danger mb-1"
                                        onclick="return confirm(
                                            'মুছে ফেলবেন?'
                                        )"
                                    >
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td
                                colspan="7"
                                class="text-muted p-4"
                            >
                                কোনো ডেডলাইন সেট করা নেই।
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script>
$(document).ready(function () {
    $('#ctrl_class').change(function () {
        const className = $(this).val();

        $.ajax({
            url: 'get_dropdown_data.php',
            method: 'POST',
            data: {
                action: 'get_sections',
                class_name: className
            },
            success: function (data) {
                $('#ctrl_section').html(data);
            }
        });
    });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>