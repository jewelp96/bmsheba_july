<?php
// File: result_system/blind_exam_manager.php
//
// FINAL SAFE MANAGER
// - Rebuild cannot duplicate normalized sections.
// - S.C-A1 / SC-A1 are treated as one section.
// - Actual Roll is editable when mapping is revealed.
// - Editing Roll does NOT edit the students table.
// - Name + Student ID preview updates automatically from the selected Roll.
// - Save changes Blind Code -> existing Student mapping only.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userType = strtolower(
    trim((string)(
        $_SESSION['user_type']
        ?? $_SESSION['role']
        ?? ''
    ))
);

if (
    !in_array(
        $userType,
        ['admin', 'administrator'],
        true
    )
) {
    http_response_code(403);
    die('Access Denied');
}

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/blind_exam_helper.php';

$message = '';

$examId =
    (int)($_REQUEST['exam_id'] ?? 0);

$className =
    trim(
        (string)(
            $_REQUEST['class_name']
            ?? '10'
        )
    );

$sectionName =
    trim(
        (string)(
            $_REQUEST['section_name']
            ?? ''
        )
    );

if ($sectionName !== '') {
    $sectionName =
        blindCanonicalSectionName(
            $sectionName
        );
}


/* ============================================================
 * ACTIONS
 * ============================================================ */

if (
    isset($_POST['enable_blind'])
    && $examId > 0
) {
    blindSetEnabled(
        $pdo_result,
        $examId,
        $className,
        true
    );

    $message =
        "<div class='alert alert-success shadow-sm'>
            Blind Mode enabled.
        </div>";
}


if (
    isset($_POST['disable_blind'])
    && $examId > 0
) {
    blindSetEnabled(
        $pdo_result,
        $examId,
        $className,
        false
    );

    $message =
        "<div class='alert alert-warning shadow-sm'>
            Blind Mode disabled.
        </div>";
}


if (
    isset($_POST['generate_codes'])
    && $examId > 0
    && $sectionName !== ''
) {
    try {
        $before =
            blindGetExamMaxCode(
                $pdo_result,
                $examId
            );

        $count =
            blindGenerateSectionCodes(
                $pdo_result,
                $pdo_att,
                $examId,
                $className,
                $sectionName
            );

        $after =
            blindGetExamMaxCode(
                $pdo_result,
                $examId
            );

        if ($count > 0) {
            $message =
                "<div class='alert alert-success shadow-sm'>
                    <strong>{$count}</strong> জন নতুন Student-এর missing Code তৈরি হয়েছে।
                    Range:
                    <strong>"
                    . ($before + 1)
                    . " - {$after}</strong>.
                    পুরোনো mapping পরিবর্তন হয়নি।
                </div>";
        } else {
            $message =
                "<div class='alert alert-info shadow-sm'>
                    এই Section-এর সব active Roll-এর Code আগে থেকেই আছে।
                </div>";
        }

    } catch (Throwable $e) {
        $message =
            "<div class='alert alert-danger shadow-sm'>
                Generate হয়নি:
                "
                . htmlspecialchars(
                    $e->getMessage(),
                    ENT_QUOTES,
                    'UTF-8'
                )
                . "
            </div>";
    }
}


if (
    isset($_POST['save_mappings'])
    && $examId > 0
    && $sectionName !== ''
) {
    $editResult =
        blindUpdateSectionMappings(
            $pdo_result,
            $pdo_att,
            $examId,
            $className,
            $sectionName,
            $_POST['code_number'] ?? [],
            $_POST['actual_roll'] ?? []
        );

    $alertClass =
        !empty($editResult['ok'])
            ? 'success'
            : 'danger';

    $message =
        "<div class='alert alert-{$alertClass} shadow-sm'>"
        . htmlspecialchars(
            (string)$editResult['message'],
            ENT_QUOTES,
            'UTF-8'
        )
        . "</div>";
}


if (
    isset($_POST['rebuild_all_codes'])
    && $examId > 0
) {
    $rebuildResult =
        blindRebuildAllExamCodes(
            $pdo_result,
            $pdo_att,
            $examId,
            $className
        );

    if (!empty($rebuildResult['ok'])) {
        $parts = [];

        foreach (
            $rebuildResult['ranges']
            as $range
        ) {
            $parts[] =
                htmlspecialchars(
                    (string)$range['section'],
                    ENT_QUOTES,
                    'UTF-8'
                )
                . ': '
                . (int)$range['start']
                . '-'
                . (int)$range['end']
                . ' ('
                . (int)$range['count']
                . ')';
        }

        $message =
            "<div class='alert alert-success shadow-sm'>
                <strong>"
                . (int)$rebuildResult['total']
                . "</strong> জন unique Roll-এর Code rebuild হয়েছে।
                <br>
                <small>"
                . implode(' | ', $parts)
                . "</small>
                <br>
                <small>
                    S.C-A1 / SC-A1-এর মতো alias একবারই process হয়েছে।
                </small>
            </div>";

    } else {
        $message =
            "<div class='alert alert-danger shadow-sm'>"
            . htmlspecialchars(
                (string)$rebuildResult['message'],
                ENT_QUOTES,
                'UTF-8'
            )
            . "</div>";
    }
}



if (
    isset($_POST['lock_teacher_result'])
    && $examId > 0
) {
    $privacyResult =
        blindSetTeacherResultLocked(
            $pdo_result,
            $examId,
            $className,
            true
        );

    $message =
        "<div class='alert alert-"
        . (!empty($privacyResult['ok'])
            ? "success"
            : "danger")
        . " shadow-sm'>"
        . htmlspecialchars(
            (string)$privacyResult['message'],
            ENT_QUOTES,
            'UTF-8'
        )
        . "</div>";
}


if (
    isset($_POST['allow_teacher_result'])
    && $examId > 0
) {
    $privacyResult =
        blindSetTeacherResultLocked(
            $pdo_result,
            $examId,
            $className,
            false
        );

    $message =
        "<div class='alert alert-"
        . (!empty($privacyResult['ok'])
            ? "warning"
            : "danger")
        . " shadow-sm'>"
        . htmlspecialchars(
            (string)$privacyResult['message'],
            ENT_QUOTES,
            'UTF-8'
        )
        . "</div>";
}


if (
    isset($_POST['lock_marks'])
    && $examId > 0
) {
    blindSetLocked(
        $pdo_result,
        $examId,
        $className,
        true
    );

    $message =
        "<div class='alert alert-danger shadow-sm'>
            Blind Test Mark Entry locked.
        </div>";
}


if (
    isset($_POST['unlock_marks'])
    && $examId > 0
) {
    blindSetLocked(
        $pdo_result,
        $examId,
        $className,
        false
    );

    $message =
        "<div class='alert alert-success shadow-sm'>
            Blind Test Mark Entry unlocked.
        </div>";
}


if (
    isset($_POST['reveal_mapping'])
    && $examId > 0
    && $sectionName !== ''
) {
    blindSetSectionReveal(
        $pdo_result,
        $examId,
        $className,
        $sectionName,
        true
    );

    $message =
        "<div class='alert alert-info shadow-sm'>
            Mapping revealed. Actual Roll এখন edit করতে পারবেন।
        </div>";
}


if (
    isset($_POST['hide_mapping'])
    && $examId > 0
    && $sectionName !== ''
) {
    blindSetSectionReveal(
        $pdo_result,
        $examId,
        $className,
        $sectionName,
        false
    );

    $message =
        "<div class='alert alert-secondary shadow-sm'>
            Mapping hidden.
        </div>";
}


/* ============================================================
 * LOAD DATA
 * ============================================================ */

$exams = [];

try {
    $exams = $pdo_result->query(
        "SELECT *
         FROM exams
         ORDER BY id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exams = [];
}


$sections = [];

try {
    $sections =
        blindGetAvailableSections(
            $pdo_att,
            $className
        );
} catch (Throwable $e) {
    $sections = [];
}


$setting = null;

if ($examId > 0) {
    $setting = blindGetSetting(
        $pdo_result,
        $examId,
        $className
    );
}

$teacherResultLocked =
    $examId > 0
        ? blindTeacherResultLocked(
            $pdo_result,
            $examId,
            $className
        )
        : true;


$mapping = [];

if (
    $examId > 0
    && $sectionName !== ''
) {
    $mapping =
        blindGetAdminMapping(
            $pdo_result,
            $pdo_att,
            $examId,
            $className,
            $sectionName
        );
}


$sectionStudents = [];

if ($sectionName !== '') {
    try {
        $sectionStudents =
            blindGetUniqueSectionStudents(
                $pdo_att,
                $className,
                $sectionName
            );
    } catch (Throwable $e) {
        $sectionStudents = [];
    }
}


$studentDirectory = [];

foreach ($sectionStudents as $student) {
    $rollKey =
        blindNormalizeRoll(
            $student['roll_number']
            ?? ''
        );

    if ($rollKey === '') {
        continue;
    }

    $studentDirectory[$rollKey] = [
        'id' => (int)$student['id'],
        'name' => (string)$student['name'],
        'roll' => (string)$student['roll_number'],
    ];
}


$examMaxCode =
    $examId > 0
        ? blindGetExamMaxCode(
            $pdo_result,
            $examId
        )
        : 0;


include __DIR__ . '/header.php';
?>

<style>
.blind-manager-card {
    border: 0;
    border-radius: 14px;
}

.blind-code-input,
.blind-roll-input {
    width: 120px;
    min-width: 95px;
    text-align: center;
    font-size: 17px;
    font-weight: 900;
}

.blind-code-input {
    color: #0d6efd;
}

.blind-roll-input {
    color: #212529;
}

.blind-info-box {
    border-left: 5px solid #0d6efd;
}

.exam-max-box {
    border-left: 5px solid #1cc88a;
}

.code-table th,
.code-table td {
    vertical-align: middle;
}

.mapping-invalid {
    background: #fff1f1 !important;
    border-color: #dc3545 !important;
}

.mapping-valid {
    background: #f0fff7 !important;
    border-color: #198754 !important;
}

.student-preview-name {
    font-weight: 700;
}

.student-preview-id {
    font-weight: 700;
}

@media (max-width: 767.98px) {
    .blind-code-input,
    .blind-roll-input {
        width: 95px;
    }
}
</style>


<div class="container-fluid px-4 mt-4 mb-5">

    <div class="d-flex flex-column flex-md-row
                justify-content-between
                align-items-md-center
                gap-3 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="fas fa-user-secret text-primary"></i>
                Blind Test Code Management
            </h3>

            <small class="text-muted">
                Class 10 Blind Test — Safe Code + Roll Mapping
            </small>
        </div>

        <a
            href="admin_dashboard.php"
            class="btn btn-secondary"
        >
            Dashboard
        </a>

    </div>


    <div class="alert alert-light shadow-sm blind-info-box">

        <strong>Important:</strong>

        Actual Roll edit করলে মূল Student Roll পরিবর্তন হবে না।

        System ওই Roll-এর existing Student Name + Student ID খুঁজে
        শুধু Blind Code mapping update করবে।

        <br>

        <strong>
            S.C-A1 / SC-A1
        </strong>

        একই Section হিসেবে ধরা হবে; Rebuild করলে double হবে না।

    </div>


    <?php if ($examId > 0): ?>

        <div class="alert alert-light shadow-sm exam-max-box">

            Current Exam Highest Code:

            <strong>
                <?= $examMaxCode > 0
                    ? $examMaxCode
                    : 'None' ?>
            </strong>

        </div>

    <?php endif; ?>


    <?= $message ?>


    <?php if ($examId > 0): ?>

        <div class="alert alert-light shadow-sm"
             style="border-left:5px solid #dc3545;">

            <strong>Teacher Privacy Rule:</strong>

            Blind Mode enabled থাকলে Class Teacher/Subject Teacher
            পুরোনো Name/Roll mark-entry page ব্যবহার করতে পারবে না।

            <?php if ($teacherResultLocked): ?>

                বর্তমানে
                <strong class="text-danger">
                    Result Privacy LOCKED
                </strong>
                — Teacher Class 10 Test-এর Marksheet/Result/Tabulation
                দেখতে পারবে না।

            <?php else: ?>

                বর্তমানে
                <strong class="text-warning">
                    Result Privacy ALLOWED
                </strong>
                — Teacher result view করতে পারবে,
                কিন্তু mark entry Code Number দিয়েই হবে।

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <div class="card shadow blind-manager-card mb-4">

        <div class="card-body">

            <form method="GET">

                <div class="row g-3">

                    <div class="col-md-5">

                        <label class="fw-bold">
                            Exam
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
                                    value="<?= (int)$exam['id'] ?>"
                                    <?= $examId === (int)$exam['id']
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= htmlspecialchars(
                                        (string)$exam['exam_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                    (<?= htmlspecialchars(
                                        (string)$exam['session_year'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-2">

                        <label class="fw-bold">
                            Class
                        </label>

                        <input
                            type="text"
                            name="class_name"
                            value="10"
                            class="form-control"
                            readonly
                        >

                    </div>


                    <div class="col-md-3">

                        <label class="fw-bold">
                            Section
                        </label>

                        <select
                            name="section_name"
                            class="form-control"
                            required
                        >

                            <option value="">
                                Select Section
                            </option>

                            <?php foreach ($sections as $section): ?>

                                <option
                                    value="<?= htmlspecialchars(
                                        $section,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                    <?= blindNormalizeSection($sectionName)
                                        === blindNormalizeSection($section)
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= htmlspecialchars(
                                        $section,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-2 d-flex align-items-end">

                        <button
                            class="btn btn-primary w-100 fw-bold"
                        >
                            Load
                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>


    <?php if ($examId > 0): ?>

        <div class="card shadow blind-manager-card mb-4">

            <div class="card-body">

                <div class="row g-3 mb-3">

                    <div class="col-md-4">

                        <strong>
                            Blind Mode:
                        </strong>

                        <?php if (!empty($setting['enabled'])): ?>

                            <span class="badge bg-success">
                                ENABLED
                            </span>

                        <?php else: ?>

                            <span class="badge bg-secondary">
                                DISABLED
                            </span>

                        <?php endif; ?>

                    </div>


                    <div class="col-md-4">

                        <strong>
                            Mark Entry:
                        </strong>

                        <?php if (!empty($setting['marks_locked'])): ?>

                            <span class="badge bg-danger">
                                LOCKED
                            </span>

                        <?php else: ?>

                            <span class="badge bg-success">
                                OPEN
                            </span>

                        <?php endif; ?>

                    </div>


                    <div class="col-md-4">

                        <strong>
                            Teacher Result:
                        </strong>

                        <?php if ($teacherResultLocked): ?>

                            <span class="badge bg-danger">
                                LOCKED
                            </span>

                        <?php else: ?>

                            <span class="badge bg-warning text-dark">
                                ALLOWED
                            </span>

                        <?php endif; ?>

                    </div>

                </div>


                <form
                    method="POST"
                    class="d-flex flex-wrap gap-2"
                >

                    <input
                        type="hidden"
                        name="exam_id"
                        value="<?= $examId ?>"
                    >

                    <input
                        type="hidden"
                        name="class_name"
                        value="10"
                    >

                    <input
                        type="hidden"
                        name="section_name"
                        value="<?= htmlspecialchars(
                            $sectionName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >


                    <button
                        name="enable_blind"
                        class="btn btn-success"
                    >
                        <i class="fas fa-toggle-on"></i>
                        Enable Blind Mode
                    </button>


                    <button
                        name="disable_blind"
                        class="btn btn-secondary"
                    >
                        <i class="fas fa-toggle-off"></i>
                        Disable
                    </button>


                    <?php if ($sectionName !== ''): ?>

                        <button
                            name="generate_codes"
                            class="btn btn-primary"
                        >
                            <i class="fas fa-user-plus"></i>
                            Generate / Add Missing Codes
                        </button>


                        <button
                            name="reveal_mapping"
                            class="btn btn-info"
                        >
                            <i class="fas fa-eye"></i>
                            Reveal Mapping
                        </button>


                        <button
                            name="hide_mapping"
                            class="btn btn-dark"
                        >
                            <i class="fas fa-eye-slash"></i>
                            Hide Mapping
                        </button>

                    <?php endif; ?>


                    <button
                        type="submit"
                        name="rebuild_all_codes"
                        class="btn btn-outline-primary"
                        onclick="return confirm(
                            'Rebuild করলে এই Test Exam-এর Class 10 Blind Mapping clean করে unique normalized section দিয়ে নতুন mapping তৈরি হবে। Marks Entry শুরু হয়ে থাকলে system block করবে। Continue?'
                        );"
                    >
                        <i class="fas fa-sync-alt"></i>
                        Rebuild All Exam Codes
                    </button>



                    <button
                        type="submit"
                        name="lock_teacher_result"
                        class="btn btn-danger"
                    >
                        <i class="fas fa-user-lock"></i>
                        Lock Teacher Result
                    </button>


                    <button
                        type="submit"
                        name="allow_teacher_result"
                        class="btn btn-outline-warning"
                        onclick="return confirm(
                            'এতে Class 10 Blind Test-এর result/marksheet teacher দেখতে পারবে। Mark Entry তবুও Code Number দিয়েই হবে। Continue?'
                        );"
                    >
                        <i class="fas fa-user-check"></i>
                        Allow Teacher Result
                    </button>


                    <button
                        name="lock_marks"
                        class="btn btn-danger"
                    >
                        <i class="fas fa-lock"></i>
                        Lock Mark Entry
                    </button>


                    <button
                        name="unlock_marks"
                        class="btn btn-warning"
                    >
                        <i class="fas fa-unlock"></i>
                        Unlock
                    </button>

                </form>

            </div>

        </div>

    <?php endif; ?>


    <?php if ($sectionName !== ''): ?>

        <div class="card shadow blind-manager-card">

            <div class="card-header bg-dark text-white">

                <strong>
                    Code Mapping — Admin Only
                </strong>

            </div>


            <?php if (empty($mapping)): ?>

                <div class="card-body text-center text-muted py-5">

                    এই Section-এর mapping নেই।

                    <br><br>

                    Generate / Add Missing Codes অথবা
                    Rebuild All Exam Codes ব্যবহার করুন।

                </div>

            <?php else: ?>

                <form method="POST" id="mappingForm">

                    <input
                        type="hidden"
                        name="exam_id"
                        value="<?= $examId ?>"
                    >

                    <input
                        type="hidden"
                        name="class_name"
                        value="<?= htmlspecialchars(
                            $className,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >

                    <input
                        type="hidden"
                        name="section_name"
                        value="<?= htmlspecialchars(
                            $sectionName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >


                    <div class="table-responsive">

                        <table class="table table-bordered
                                      table-hover mb-0
                                      code-table">

                            <thead class="table-light">

                                <tr>
                                    <th width="17%">
                                        Code Number
                                    </th>

                                    <th width="18%">
                                        Actual Roll
                                    </th>

                                    <th>
                                        Student Name
                                    </th>

                                    <th width="16%">
                                        Student ID
                                    </th>
                                </tr>

                            </thead>


                            <tbody>

                            <?php foreach ($mapping as $row): ?>

                                <?php
                                $mid =
                                    (int)$row['mapping_id'];
                                ?>

                                <tr>

                                    <td>

                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            pattern="[0-9]+"
                                            class="form-control blind-code-input"
                                            name="code_number[<?= $mid ?>]"
                                            value="<?= htmlspecialchars(
                                                (string)$row['code_number'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                            required
                                        >

                                    </td>


                                    <?php if (!empty($row['is_revealed'])): ?>

                                        <td>

                                            <input
                                                type="text"
                                                inputmode="numeric"
                                                class="form-control blind-roll-input"
                                                name="actual_roll[<?= $mid ?>]"
                                                value="<?= htmlspecialchars(
                                                    (string)$row['roll_number'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                                data-mapping-id="<?= $mid ?>"
                                                oninput="blindPreviewStudent(this)"
                                                required
                                            >

                                            <small
                                                class="d-block mt-1"
                                                id="roll_status_<?= $mid ?>"
                                            ></small>

                                        </td>


                                        <td>
                                            <span
                                                class="student-preview-name"
                                                id="student_name_<?= $mid ?>"
                                            >
                                                <?= htmlspecialchars(
                                                    (string)$row['name'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </span>
                                        </td>


                                        <td>
                                            <span
                                                class="student-preview-id"
                                                id="student_id_<?= $mid ?>"
                                            >
                                                <?= (int)$row['student_id'] ?>
                                            </span>
                                        </td>

                                    <?php else: ?>

                                        <td colspan="3" class="text-muted">
                                            Identity Hidden —
                                            Roll edit করতে আগে
                                            <strong>Reveal Mapping</strong>
                                            চাপুন।
                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>


                    <div class="card-footer bg-white p-3">

                        <button
                            type="submit"
                            name="save_mappings"
                            class="btn btn-success w-100 fw-bold"
                        >
                            <i class="fas fa-save"></i>
                            Save Code + Roll Mapping
                        </button>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>


<script>
const blindStudentDirectory =
    <?= json_encode(
        $studentDirectory,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    ) ?>;

function blindNormalizeRollJs(value) {
    let roll = String(value || '').trim();

    if (roll === '') {
        return '';
    }

    if (/^\d+$/.test(roll)) {
        return String(parseInt(roll, 10));
    }

    return roll
        .replace(/\s+/g, '')
        .toUpperCase();
}

function blindPreviewStudent(input) {
    const mappingId = input.dataset.mappingId;
    const key = blindNormalizeRollJs(input.value);

    const nameEl =
        document.getElementById(
            'student_name_' + mappingId
        );

    const idEl =
        document.getElementById(
            'student_id_' + mappingId
        );

    const statusEl =
        document.getElementById(
            'roll_status_' + mappingId
        );

    const student =
        blindStudentDirectory[key];

    if (student) {
        if (nameEl) {
            nameEl.textContent = student.name;
        }

        if (idEl) {
            idEl.textContent = student.id;
        }

        if (statusEl) {
            statusEl.textContent =
                'Matched: Roll ' + student.roll;

            statusEl.className =
                'd-block mt-1 text-success';
        }

        input.classList.remove(
            'mapping-invalid'
        );

        input.classList.add(
            'mapping-valid'
        );

    } else {
        if (nameEl) {
            nameEl.textContent =
                'Roll not found';
        }

        if (idEl) {
            idEl.textContent = '-';
        }

        if (statusEl) {
            statusEl.textContent =
                'এই Section-এ Roll পাওয়া যায়নি';

            statusEl.className =
                'd-block mt-1 text-danger';
        }

        input.classList.remove(
            'mapping-valid'
        );

        input.classList.add(
            'mapping-invalid'
        );
    }
}

document.addEventListener(
    'DOMContentLoaded',
    function () {
        document
            .querySelectorAll(
                '.blind-roll-input[data-mapping-id]'
            )
            .forEach(function (input) {
                blindPreviewStudent(input);
            });
    }
);
</script>


<?php include __DIR__ . '/footer.php'; ?>
