<?php
// File: result_system/set_optional_subject.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (
    isset($_SESSION['user_type']) &&
    strtolower((string)$_SESSION['user_type']) !== 'admin'
) {
    header('Location: teacher_dashboard.php');
    exit;
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';

if (empty($_SESSION['optional_subject_csrf'])) {
    $_SESSION['optional_subject_csrf'] = bin2hex(
        random_bytes(32)
    );
}

$csrf_token = $_SESSION['optional_subject_csrf'];

$message = '';
$students = [];
$optional_subjects = [];
$subject_name_by_id = [];

$bulk_optional_subject_id = trim(
    (string)($_POST['bulk_optional_subject_id'] ?? '')
);

$selected_class = trim(
    (string)($_POST['class_name'] ?? $_GET['class_name'] ?? '')
);

$selected_section = trim(
    (string)($_POST['section_name'] ?? $_GET['section_name'] ?? '')
);

$selected_group = '';

function optionalE($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function optionalClassNumber($className): int
{
    return preg_match(
        '/\d+/',
        (string)$className,
        $match
    ) ? (int)$match[0] : 0;
}

function normalizeOptionalGroup($groupName): string
{
    $groupName = strtolower(trim((string)$groupName));
    $groupName = str_replace(
        ['_', '-', '.', '&'],
        [' ', ' ', ' ', ' and '],
        $groupName
    );

    $groupName = preg_replace(
        '/\s+/',
        ' ',
        $groupName
    );

    if (
        strpos($groupName, 'science') !== false ||
        $groupName === 'sc'
    ) {
        return 'Science';
    }

    if (
        strpos($groupName, 'commerce') !== false ||
        strpos($groupName, 'business studies') !== false ||
        $groupName === 'bs' ||
        $groupName === 'b s'
    ) {
        return 'Commerce';
    }

    if (
        strpos($groupName, 'arts') !== false ||
        strpos($groupName, 'humanities') !== false ||
        strpos($groupName, 'humanity') !== false
    ) {
        return 'Arts';
    }

    return '';
}

function inferOptionalGroupFromSection(
    string $sectionName
): string {
    $section = strtoupper(trim($sectionName));

    $compact = preg_replace(
        '/[^A-Z0-9]/',
        '',
        $section
    );

    if (
        strpos($compact, 'SCIENCE') !== false ||
        strpos($compact, 'SC') === 0
    ) {
        return 'Science';
    }

    if (
        strpos($compact, 'COMMERCE') !== false ||
        strpos($compact, 'BUSINESS') !== false ||
        strpos($compact, 'BS') === 0
    ) {
        return 'Commerce';
    }

    if (
        strpos($compact, 'ARTS') !== false ||
        strpos($compact, 'HUMANITIES') !== false ||
        strpos($compact, 'HUMANITY') !== false ||
        strpos($compact, 'HUM') === 0 ||
        preg_match('/^A\d*$/', $compact)
    ) {
        return 'Arts';
    }

    return '';
}

function getOptionalGroupForSection(
    PDO $pdoResult,
    string $className,
    string $sectionName
): string {
    $classNumber = optionalClassNumber($className);

    try {
        $stmt = $pdoResult->prepare(
            "SELECT group_name
             FROM class_teachers
             WHERE
                (
                    TRIM(class_name) = ?
                    OR TRIM(class_name) = ?
                    OR CAST(class_name AS UNSIGNED) = ?
                )
                AND TRIM(section_name) = ?
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute([
            (string)$classNumber,
            'Class ' . $classNumber,
            $classNumber,
            $sectionName,
        ]);

        $groupName = $stmt->fetchColumn();

        if ($groupName !== false) {
            $normalized = normalizeOptionalGroup(
                (string)$groupName
            );

            if ($normalized !== '') {
                return $normalized;
            }
        }
    } catch (Throwable $e) {
        error_log(
            'Optional group query: ' . $e->getMessage()
        );
    }

    return inferOptionalGroupFromSection($sectionName);
}

function optionalSubjectKey(
    string $subjectName
): string {
    $normalized = strtolower(trim($subjectName));

    $normalized = preg_replace(
        '/[^a-z0-9]/',
        '',
        $normalized
    );

    if (
        in_array(
            $normalized,
            [
                'highermath',
                'highermathematics',
            ],
            true
        )
    ) {
        return 'higher_math';
    }

    if ($normalized === 'biology') {
        return 'biology';
    }

    if (
        in_array(
            $normalized,
            [
                'agri',
                'agristudy',
                'agristudies',
                'agriculture',
                'agriculturestudy',
                'agriculturestudies',
                'agriculturalstudy',
                'agriculturalstudies',
            ],
            true
        )
    ) {
        return 'agriculture';
    }

    return '';
}

function allowedOptionalKeys(
    string $groupName
): array {
    if ($groupName === 'Science') {
        return [
            'higher_math',
            'biology',
        ];
    }

    if (
        $groupName === 'Commerce' ||
        $groupName === 'Arts'
    ) {
        return [
            'agriculture',
        ];
    }

    return [];
}

function verifyOptionalCsrf(): void
{
    $posted = (string)(
        $_POST['csrf_token'] ?? ''
    );

    $session = (string)(
        $_SESSION['optional_subject_csrf'] ?? ''
    );

    if (
        $session === '' ||
        !hash_equals($session, $posted)
    ) {
        throw new RuntimeException(
            'Security token invalid। Page refresh করে আবার চেষ্টা করুন।'
        );
    }
}

/*
|--------------------------------------------------------------------------
| Class 9-10 section list
|--------------------------------------------------------------------------
*/
$section_map = [
    '9' => [],
    '10' => [],
];

foreach ([9, 10] as $classNumber) {
    try {
        $stmt = $pdo_att->prepare(
            "SELECT DISTINCT TRIM(section) AS section_name
             FROM students
             WHERE
                (
                    TRIM(class) = ?
                    OR TRIM(class) = ?
                    OR CAST(class AS UNSIGNED) = ?
                )
                AND section IS NOT NULL
                AND TRIM(section) <> ''
             ORDER BY section_name"
        );

        $stmt->execute([
            (string)$classNumber,
            'Class ' . $classNumber,
            $classNumber,
        ]);

        $section_map[(string)$classNumber] =
            $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $section_map[(string)$classNumber] = [];
    }
}

/*
|--------------------------------------------------------------------------
| Load allowed optional subjects for selected class/group
|--------------------------------------------------------------------------
*/
function loadOptionalSubjects(
    PDO $pdoResult,
    string $className,
    string $groupName
): array {
    $classNumber = optionalClassNumber($className);
    $allowedKeys = allowedOptionalKeys($groupName);

    if (
        !in_array($classNumber, [9, 10], true) ||
        !$allowedKeys
    ) {
        return [];
    }

    $stmt = $pdoResult->prepare(
        "SELECT id, subject_name
         FROM subjects
         WHERE
            (
                TRIM(class_name) = ?
                OR TRIM(class_name) = ?
                OR CAST(class_name AS UNSIGNED) = ?
            )
         ORDER BY id ASC"
    );

    $stmt->execute([
        (string)$classNumber,
        'Class ' . $classNumber,
        $classNumber,
    ]);

    $subjectRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $subjectsByKey = [];

    foreach ($subjectRows as $subjectRow) {
        $key = optionalSubjectKey(
            (string)$subjectRow['subject_name']
        );

        if (
            $key !== '' &&
            in_array($key, $allowedKeys, true) &&
            !isset($subjectsByKey[$key])
        ) {
            $subjectsByKey[$key] = [
                'id' => (int)$subjectRow['id'],
                'name' => trim(
                    (string)$subjectRow['subject_name']
                ),
                'key' => $key,
            ];
        }
    }

    $ordered = [];

    foreach ($allowedKeys as $allowedKey) {
        if (isset($subjectsByKey[$allowedKey])) {
            $ordered[] = $subjectsByKey[$allowedKey];
        }
    }

    return $ordered;
}

/*
|--------------------------------------------------------------------------
| Bulk save selected students
|--------------------------------------------------------------------------
*/
if (isset($_POST['save_optional_subjects'])) {
    try {
        verifyOptionalCsrf();

        $classNumber = optionalClassNumber(
            $selected_class
        );

        if (
            !in_array($classNumber, [9, 10], true) ||
            $selected_section === ''
        ) {
            throw new RuntimeException(
                'Class 9/10 এবং Section সঠিকভাবে নির্বাচন করুন।'
            );
        }

        $selected_group = getOptionalGroupForSection(
            $pdo_result,
            (string)$classNumber,
            $selected_section
        );

        if ($selected_group === '') {
            throw new RuntimeException(
                'এই Section-এর Group পাওয়া যায়নি। '
                . 'Assign Teacher page থেকে Science, Commerce অথবা Arts group সেট করুন।'
            );
        }

        $optional_subjects = loadOptionalSubjects(
            $pdo_result,
            (string)$classNumber,
            $selected_group
        );

        $allowedSubjectIds = [];

        foreach ($optional_subjects as $subject) {
            $allowedSubjectIds[(int)$subject['id']] = true;
        }

        $selectedStudentIds = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'intval',
                        (array)(
                            $_POST['selected_students'] ?? []
                        )
                    )
                )
            )
        );

        if (!$selectedStudentIds) {
            throw new RuntimeException(
                'কমপক্ষে একজন ছাত্র নির্বাচন করুন।'
            );
        }

        if ($bulk_optional_subject_id === '') {
            throw new RuntimeException(
                'প্রথমে একটি optional subject নির্বাচন করুন।'
            );
        }

        $subjectId = (int)$bulk_optional_subject_id;

        // 0 = selected students-এর optional subject remove
        if (
            $subjectId !== 0 &&
            !isset($allowedSubjectIds[$subjectId])
        ) {
            throw new RuntimeException(
                'অনুমোদিত optional subject ছাড়া অন্য subject save করা যাবে না।'
            );
        }

        $placeholders = implode(
            ',',
            array_fill(
                0,
                count($selectedStudentIds),
                '?'
            )
        );

        $studentCheck = $pdo_att->prepare(
            "SELECT id
             FROM students
             WHERE
                (
                    TRIM(class) = ?
                    OR TRIM(class) = ?
                    OR CAST(class AS UNSIGNED) = ?
                )
                AND TRIM(section) = ?
                AND id IN ($placeholders)"
        );

        $studentCheck->execute(
            array_merge(
                [
                    (string)$classNumber,
                    'Class ' . $classNumber,
                    $classNumber,
                    $selected_section,
                ],
                $selectedStudentIds
            )
        );

        $validStudentIds = array_map(
            'intval',
            $studentCheck->fetchAll(PDO::FETCH_COLUMN)
        );

        sort($validStudentIds);

        $requestedStudentIds = $selectedStudentIds;
        sort($requestedStudentIds);

        if ($validStudentIds !== $requestedStudentIds) {
            throw new RuntimeException(
                'কিছু ছাত্র নির্বাচিত Class/Section-এর অন্তর্ভুক্ত নয়।'
            );
        }

        $updateStmt = $pdo_att->prepare(
            "UPDATE students
             SET optional_subject_id = ?
             WHERE id = ?"
        );

        $updated = 0;

        $pdo_att->beginTransaction();

        foreach ($selectedStudentIds as $studentId) {
            $updateStmt->execute([
                $subjectId,
                $studentId,
            ]);

            $updated++;
        }

        $pdo_att->commit();

        $savedSubjectName = $subjectId === 0
            ? 'অপশনাল বাদ দেওয়া'
            : 'Optional Subject';

        foreach ($optional_subjects as $optionalSubject) {
            if ((int)$optionalSubject['id'] === $subjectId) {
                $savedSubjectName = (string)$optionalSubject['name'];
                break;
            }
        }

        $message =
            "<div class='alert alert-success shadow-sm'>
                <strong>{$updated}</strong> জন ছাত্রের optional subject
                <strong>" . optionalE($savedSubjectName) . "</strong>
                হিসেবে update হয়েছে।
            </div>";
    } catch (Throwable $e) {
        if (
            isset($pdo_att) &&
            $pdo_att instanceof PDO &&
            $pdo_att->inTransaction()
        ) {
            $pdo_att->rollBack();
        }

        $message =
            "<div class='alert alert-danger shadow-sm'>"
            . optionalE($e->getMessage())
            . "</div>";
    }
}

/*
|--------------------------------------------------------------------------
| Load students
|--------------------------------------------------------------------------
*/
$isLoadRequest =
    isset($_POST['load_students']) ||
    isset($_POST['save_optional_subjects']);

if (
    $isLoadRequest &&
    $selected_class !== '' &&
    $selected_section !== ''
) {
    try {
        $classNumber = optionalClassNumber(
            $selected_class
        );

        if (!in_array($classNumber, [9, 10], true)) {
            throw new RuntimeException(
                'শুধু Class 9 এবং Class 10 support করে।'
            );
        }

        $selected_class = (string)$classNumber;

        $selected_group = getOptionalGroupForSection(
            $pdo_result,
            $selected_class,
            $selected_section
        );

        if ($selected_group === '') {
            throw new RuntimeException(
                'এই Section-এর Group শনাক্ত করা যায়নি। '
                . 'Section নাম Science হলে SC-A1/SC-A2, '
                . 'Commerce হলে B.S-A/B.S-B এবং '
                . 'Arts হলে Hum-A/Hum-B অথবা Arts-A format ব্যবহার করুন।'
            );
        }

        $optional_subjects = loadOptionalSubjects(
            $pdo_result,
            $selected_class,
            $selected_group
        );

        if (!$optional_subjects) {
            throw new RuntimeException(
                'এই Class/Group-এর অনুমোদিত optional subject পাওয়া যায়নি। '
                . 'Subject Setup-এ Agri Studies, Higher Math অথবা Biology আছে কি না দেখুন।'
            );
        }

        $subjectStmt = $pdo_result->prepare(
            "SELECT id, subject_name
             FROM subjects
             WHERE
                (
                    TRIM(class_name) = ?
                    OR TRIM(class_name) = ?
                    OR CAST(class_name AS UNSIGNED) = ?
                )"
        );

        $subjectStmt->execute([
            $selected_class,
            'Class ' . $selected_class,
            (int)$selected_class,
        ]);

        foreach (
            $subjectStmt->fetchAll(PDO::FETCH_ASSOC)
            as $subjectRow
        ) {
            $subject_name_by_id[
                (int)$subjectRow['id']
            ] = trim(
                (string)$subjectRow['subject_name']
            );
        }

        $studentStmt = $pdo_att->prepare(
            "SELECT
                id,
                name,
                roll_number,
                optional_subject_id
             FROM students
             WHERE
                (
                    TRIM(class) = ?
                    OR TRIM(class) = ?
                    OR CAST(class AS UNSIGNED) = ?
                )
                AND TRIM(section) = ?
             ORDER BY
                CAST(roll_number AS UNSIGNED) ASC,
                roll_number ASC,
                id ASC"
        );

        $studentStmt->execute([
            $selected_class,
            'Class ' . $selected_class,
            (int)$selected_class,
            $selected_section,
        ]);

        $students =
            $studentStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $students = [];

        $message .=
            "<div class='alert alert-danger shadow-sm'>"
            . optionalE($e->getMessage())
            . "</div>";
    }
}

include __DIR__ . '/header.php';
?>

<style>
.optional-page-card {
    border: none;
    overflow: hidden;
}

.optional-table thead th {
    vertical-align: middle;
    white-space: nowrap;
}

.student-select-cell {
    width: 58px;
    text-align: center;
}

.student-check,
#allSelectStudents {
    width: 21px;
    height: 21px;
    cursor: pointer;
}

.optional-current-badge {
    display: inline-block;
    max-width: 220px;
    padding: 7px 12px;
    white-space: normal;
    word-break: break-word;
}

.optional-row-selected {
    background-color: #eef8ff !important;
}

.optional-save-bar {
    position: sticky;
    bottom: 0;
    z-index: 15;
    padding: 18px;
    border-top: 1px solid #ddd;
    background: rgba(255, 255, 255, 0.97);
    box-shadow: 0 -5px 15px rgba(0, 0, 0, 0.08);
}

.optional-group-rule {
    border-left: 5px solid #0d6efd;
}

@media (max-width: 767.98px) {
    .optional-save-bar {
        position: static;
    }
}
</style>

<div class="container mt-4 mb-5">
    <?= $message ?>

    <div class="card shadow optional-page-card">
        <div
            class="card-header bg-primary text-white
                   d-flex justify-content-between
                   align-items-center"
        >
            <h4 class="m-0 fw-bold">
                <i class="fas fa-book-reader"></i>
                অপশনাল সাবজেক্ট সেটআপ (Class 9-10)
            </h4>

            <a
                href="admin_dashboard.php"
                class="btn btn-light fw-bold"
            >
                ড্যাশবোর্ড
            </a>
        </div>

        <div class="card-body bg-light p-4">
            <form
                method="POST"
                class="row g-3 border bg-white
                       rounded shadow-sm p-3"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= optionalE($csrf_token) ?>"
                >

                <div class="col-md-4">
                    <label class="form-label fw-bold">
                        ক্লাস সিলেক্ট করুন
                    </label>

                    <select
                        name="class_name"
                        id="optionalClass"
                        class="form-select form-control"
                        required
                    >
                        <option value="">
                            Select Class
                        </option>

                        <option
                            value="9"
                            <?= $selected_class === '9'
                                ? 'selected'
                                : '' ?>
                        >
                            Class 9
                        </option>

                        <option
                            value="10"
                            <?= $selected_class === '10'
                                ? 'selected'
                                : '' ?>
                        >
                            Class 10
                        </option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-bold">
                        সেকশন নাম
                    </label>

                    <select
                        name="section_name"
                        id="optionalSection"
                        class="form-select form-control"
                        required
                    >
                        <option value="">
                            Select Class First
                        </option>
                    </select>
                </div>

                <div class="col-md-4 d-flex align-items-end">
                    <button
                        type="submit"
                        name="load_students"
                        class="btn btn-primary w-100 fw-bold py-2"
                    >
                        <i class="fas fa-search"></i>
                        ছাত্র লোড করুন
                    </button>
                </div>
            </form>

            <?php if ($students): ?>
                <div
                    class="alert alert-info optional-group-rule
                           mt-4 mb-3"
                >
                    <strong>
                        Class:
                        <?= optionalE($selected_class) ?>
                        |
                        Section:
                        <?= optionalE($selected_section) ?>
                        |
                        Group:
                        <?= optionalE($selected_group) ?>
                    </strong>

                    <br>

                    <?php if ($selected_group === 'Science'): ?>
                        অনুমোদিত Optional:
                        <b>Higher Math, Biology</b>
                    <?php elseif ($selected_group === 'Commerce'): ?>
                        অনুমোদিত Optional:
                        <b>Agri Studies</b>
                    <?php else: ?>
                        অনুমোদিত Optional:
                        <b>Agri Studies</b>
                    <?php endif; ?>
                </div>

                <form
                    method="POST"
                    id="optionalBulkForm"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= optionalE($csrf_token) ?>"
                    >

                    <input
                        type="hidden"
                        name="class_name"
                        value="<?= optionalE($selected_class) ?>"
                    >

                    <input
                        type="hidden"
                        name="section_name"
                        value="<?= optionalE($selected_section) ?>"
                    >

                    <div class="card border-primary shadow-sm mb-3">
                        <div class="card-body">
                            <div class="row align-items-end g-3">
                                <div class="col-md-8">
                                    <label
                                        for="bulkOptionalSubject"
                                        class="form-label fw-bold text-primary"
                                    >
                                        নির্বাচিত ছাত্রদের জন্য Optional Subject
                                    </label>

                                    <select
                                        name="bulk_optional_subject_id"
                                        id="bulkOptionalSubject"
                                        class="form-select form-select-lg"
                                        required
                                    >
                                        <option value="">
                                            একটি Optional Subject নির্বাচন করুন
                                        </option>

                                        <option
                                            value="0"
                                            <?= $bulk_optional_subject_id === '0'
                                                ? 'selected'
                                                : '' ?>
                                        >
                                            অপশনাল বাদ দিন
                                        </option>

                                        <?php foreach (
                                            $optional_subjects
                                            as $optionalSubject
                                        ): ?>
                                            <option
                                                value="<?= (int)$optionalSubject['id'] ?>"
                                                <?= (
                                                    (string)$bulk_optional_subject_id ===
                                                    (string)$optionalSubject['id']
                                                ) ? 'selected' : '' ?>
                                            >
                                                <?= optionalE(
                                                    $optionalSubject['name']
                                                ) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <div class="alert alert-warning mb-0 py-2">
                                        একবার subject নির্বাচন করে প্রয়োজনীয়
                                        ছাত্র tick করুন অথবা <b>All Select</b> করুন।
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="table-responsive card
                               shadow border-0 mb-0"
                    >
                        <table
                            class="table table-bordered
                                   align-middle mb-0
                                   optional-table"
                        >
                            <thead class="table-dark">
                                <tr>
                                    <th class="student-select-cell">
                                        <div
                                            class="d-flex flex-column
                                                   align-items-center"
                                        >
                                            <input
                                                type="checkbox"
                                                id="allSelectStudents"
                                                title="All Select"
                                            >

                                            <label
                                                for="allSelectStudents"
                                                class="small mt-1
                                                       text-white"
                                            >
                                                All Select
                                            </label>
                                        </div>
                                    </th>

                                    <th width="10%">
                                        রোল
                                    </th>

                                    <th width="30%">
                                        নাম ও আইডি
                                    </th>

                                    <th width="30%">
                                        বর্তমান অপশনাল
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($students as $student): ?>
                                    <?php
                                    $studentId =
                                        (int)$student['id'];

                                    $currentOptionalId =
                                        (int)(
                                            $student['optional_subject_id']
                                            ?? 0
                                        );

                                    $currentName =
                                        $subject_name_by_id[
                                            $currentOptionalId
                                        ]
                                        ?? '';

                                    $allowedCurrent = false;

                                    foreach (
                                        $optional_subjects
                                        as $allowedSubject
                                    ) {
                                        if (
                                            (int)$allowedSubject['id']
                                            === $currentOptionalId
                                        ) {
                                            $allowedCurrent = true;
                                            break;
                                        }
                                    }
                                    ?>

                                    <tr class="optional-student-row">
                                        <td
                                            class="student-select-cell"
                                        >
                                            <input
                                                type="checkbox"
                                                class="student-check"
                                                name="selected_students[]"
                                                value="<?= $studentId ?>"
                                                aria-label="Select student"
                                            >
                                        </td>

                                        <td class="text-center fw-bold">
                                            <?= optionalE(
                                                $student['roll_number']
                                            ) ?>
                                        </td>

                                        <td>
                                            <div class="fw-bold">
                                                <?= optionalE(
                                                    $student['name']
                                                ) ?>
                                            </div>

                                            <small class="text-muted">
                                                ID:
                                                <?= $studentId ?>
                                            </small>
                                        </td>

                                        <td class="text-center">
                                            <?php if (
                                                $currentOptionalId > 0
                                                && $currentName !== ''
                                            ): ?>
                                                <span
                                                    class="badge
                                                           <?= $allowedCurrent
                                                               ? 'bg-success'
                                                               : 'bg-warning text-dark' ?>
                                                           optional-current-badge"
                                                >
                                                    <?= optionalE(
                                                        $currentName
                                                    ) ?>
                                                </span>
                                            <?php else: ?>
                                                <span
                                                    class="badge bg-secondary"
                                                >
                                                    সেট করা নেই
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="optional-save-bar">
                            <div
                                class="d-flex flex-column
                                       flex-md-row
                                       justify-content-between
                                       align-items-md-center
                                       gap-3"
                            >
                                <div class="fw-bold text-muted">
                                    নির্বাচিত ছাত্র:
                                    <span
                                        id="selectedStudentCount"
                                        class="badge bg-primary"
                                    >
                                        0
                                    </span>
                                </div>

                                <button
                                    type="submit"
                                    name="save_optional_subjects"
                                    class="btn btn-success
                                           btn-lg px-5 fw-bold"
                                >
                                    <i class="fas fa-save"></i>
                                    সব পরিবর্তন সংরক্ষণ করুন
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
const optionalSectionMap =
    <?= json_encode(
        $section_map,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    ) ?>;

const selectedOptionalClass =
    <?= json_encode((string)$selected_class) ?>;

const selectedOptionalSection =
    <?= json_encode((string)$selected_section) ?>;

const classSelect =
    document.getElementById('optionalClass');

const sectionSelect =
    document.getElementById('optionalSection');

function fillOptionalSections(className) {
    sectionSelect.innerHTML =
        '<option value="">Select Section</option>';

    const sections =
        optionalSectionMap[String(className)] || [];

    sections.forEach(function (sectionName) {
        const option =
            document.createElement('option');

        option.value = sectionName;
        option.textContent = sectionName;

        option.selected =
            String(sectionName) ===
            String(selectedOptionalSection);

        sectionSelect.appendChild(option);
    });

    if (!sections.length) {
        sectionSelect.innerHTML =
            '<option value="">No Section Found</option>';
    }
}

classSelect.addEventListener(
    'change',
    function () {
        fillOptionalSections(this.value);
    }
);

if (selectedOptionalClass) {
    fillOptionalSections(
        selectedOptionalClass
    );
}

const allSelect =
    document.getElementById('allSelectStudents');

const studentChecks =
    Array.from(
        document.querySelectorAll('.student-check')
    );

const studentRows =
    Array.from(
        document.querySelectorAll(
            '.optional-student-row'
        )
    );

const bulkOptionalSubject =
    document.getElementById(
        'bulkOptionalSubject'
    );

const selectedCount =
    document.getElementById(
        'selectedStudentCount'
    );

function updateSelectedStudentState() {
    const checkedCount =
        studentChecks.filter(function (checkbox) {
            return checkbox.checked;
        }).length;

    if (selectedCount) {
        selectedCount.textContent =
            String(checkedCount);
    }

    studentChecks.forEach(
        function (checkbox, index) {
            if (studentRows[index]) {
                studentRows[index].classList.toggle(
                    'optional-row-selected',
                    checkbox.checked
                );
            }
        }
    );

    if (allSelect) {
        allSelect.checked =
            studentChecks.length > 0 &&
            checkedCount === studentChecks.length;

        allSelect.indeterminate =
            checkedCount > 0 &&
            checkedCount < studentChecks.length;
    }
}

if (allSelect) {
    allSelect.addEventListener(
        'change',
        function () {
            studentChecks.forEach(
                function (checkbox) {
                    checkbox.checked =
                        allSelect.checked;
                }
            );

            updateSelectedStudentState();
        }
    );
}

studentChecks.forEach(function (checkbox) {
    checkbox.addEventListener(
        'change',
        updateSelectedStudentState
    );
});

const optionalBulkForm =
    document.getElementById(
        'optionalBulkForm'
    );

if (optionalBulkForm) {
    optionalBulkForm.addEventListener(
        'submit',
        function (event) {
            const checkedCount =
                studentChecks.filter(
                    function (checkbox) {
                        return checkbox.checked;
                    }
                ).length;

            if (checkedCount === 0) {
                event.preventDefault();

                alert(
                    'কমপক্ষে একজন ছাত্র নির্বাচন করুন।'
                );

                return;
            }

            if (
                !bulkOptionalSubject ||
                bulkOptionalSubject.value === ''
            ) {
                event.preventDefault();

                alert(
                    'প্রথমে একটি optional subject নির্বাচন করুন।'
                );

                if (bulkOptionalSubject) {
                    bulkOptionalSubject.focus();
                }

                return;
            }

            const selectedSubjectText =
                bulkOptionalSubject.options[
                    bulkOptionalSubject.selectedIndex
                ].text.trim();

            if (
                !confirm(
                    checkedCount +
                    ' জন ছাত্রের Optional Subject "' +
                    selectedSubjectText +
                    '" হিসেবে সংরক্ষণ করবেন?'
                )
            ) {
                event.preventDefault();
            }
        }
    );
}

updateSelectedStudentState();
</script>

<?php include __DIR__ . '/footer.php'; ?>