<?php
// File: result_system/print_merit_list_ct.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';

$teacher_id = (int) ($_SESSION['user_id'] ?? 0);
$username = (string) ($_SESSION['username'] ?? '');

$assigned_class = '';
$assigned_section = '';
$assigned_group = 'Common';
$scope_sections = [];
$scope_type = 'section';
$exams = [];
$page_error = '';

function meritPanelE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function meritPanelClassNumber(string $className): int
{
    return preg_match('/\d+/', $className, $match)
        ? (int) $match[0]
        : 0;
}

function normalizeMeritPanelGroup(string $groupName): string
{
    $groupName = strtolower(trim($groupName));

    if (in_array($groupName, ['science', 'sci'], true)) {
        return 'Science';
    }

    if (in_array(
        $groupName,
        ['commerce', 'business studies', 'business', 'com'],
        true
    )) {
        return 'Commerce';
    }

    if (in_array(
        $groupName,
        ['arts', 'humanities', 'humanity'],
        true
    )) {
        return 'Arts';
    }

    return 'Common';
}


function normalizeMeritPanelSection(string $sectionName): string
{
    return strtoupper((string) preg_replace(
        '/[^A-Z0-9]/i',
        '',
        trim($sectionName)
    ));
}

function isMeritLeadSectionPanel(
    string $groupName,
    string $sectionName
): bool {
    $groupName = normalizeMeritPanelGroup($groupName);
    $sectionKey = normalizeMeritPanelSection($sectionName);

    if ($groupName === 'Science') {
        return in_array(
            $sectionKey,
            ['SCA1', 'SCIENCEA1'],
            true
        );
    }

    if ($groupName === 'Commerce') {
        return in_array(
            $sectionKey,
            ['BSA', 'COMMERCEA', 'BUSINESSSTUDIESA'],
            true
        );
    }

    if ($groupName === 'Arts') {
        return in_array(
            $sectionKey,
            [
                'A',
                'HUMA',
                'ARTSA',
                'HUMANITIESA',
                'HUMANITYA',
            ],
            true
        );
    }

    return false;
}

function meritPanelSameClass(
    string $leftClass,
    string $rightClass
): bool {
    $leftClass = trim($leftClass);
    $rightClass = trim($rightClass);

    if (
        strcasecmp($leftClass, $rightClass) === 0
    ) {
        return true;
    }

    $leftNumber =
        meritPanelClassNumber($leftClass);

    $rightNumber =
        meritPanelClassNumber($rightClass);

    return (
        $leftNumber > 0 &&
        $leftNumber === $rightNumber
    );
}

function meritPanelSectionMatchesGroup(
    string $sectionName,
    string $groupName,
    array $assignmentGroupMap = []
): bool {
    $sectionKey =
        normalizeMeritPanelSection(
            $sectionName
        );

    $groupName =
        normalizeMeritPanelGroup(
            $groupName
        );

    if (
        isset($assignmentGroupMap[$sectionKey]) &&
        normalizeMeritPanelGroup(
            $assignmentGroupMap[$sectionKey]
        ) === $groupName
    ) {
        return true;
    }

    if ($groupName === 'Science') {
        return (
            strpos($sectionKey, 'SC') === 0 ||
            strpos($sectionKey, 'SCIENCE') !== false
        );
    }

    if ($groupName === 'Commerce') {
        return (
            strpos($sectionKey, 'BS') === 0 ||
            strpos($sectionKey, 'COMMERCE') !== false ||
            strpos($sectionKey, 'BUSINESS') !== false
        );
    }

    if ($groupName === 'Arts') {
        return (
            strpos($sectionKey, 'HUM') === 0 ||
            strpos($sectionKey, 'ART') === 0 ||
            strpos($sectionKey, 'HUMAN') === 0
        );
    }

    return false;
}

function loadActualMeritSections(
    PDO $pdoResult,
    PDO $pdoAttendance,
    string $className,
    string $groupName = '',
    bool $filterByGroup = false
): array {
    $assignmentGroupMap = [];
    $assignmentSections = [];

    $assignmentStmt = $pdoResult->prepare(
        "SELECT
            section_name,
            COALESCE(group_name, 'Common') AS group_name
         FROM class_teachers
         WHERE
            TRIM(CAST(class_name AS CHAR)) = TRIM(?)
         ORDER BY section_name ASC"
    );

    $assignmentStmt->execute([$className]);

    foreach (
        $assignmentStmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        $sectionName =
            trim((string)$row['section_name']);

        if ($sectionName === '') {
            continue;
        }

        $sectionKey =
            normalizeMeritPanelSection(
                $sectionName
            );

        $assignmentGroupMap[$sectionKey] =
            (string)$row['group_name'];

        $assignmentSections[] =
            $sectionName;
    }

    /*
     * আসল Section attendance.students থেকে নেওয়া হবে।
     * এতে কোনো Section-এর Class Teacher assignment না থাকলেও
     * Lead Teacher সেই Section-এর ছাত্রদের Merit List দেখতে পারবেন।
     */
    $studentSectionStmt =
        $pdoAttendance->query(
            "SELECT DISTINCT
                class,
                section
             FROM students
             WHERE
                section IS NOT NULL
                AND TRIM(CAST(section AS CHAR)) <> ''
             ORDER BY section ASC"
        );

    $actualSections = [];

    foreach (
        $studentSectionStmt->fetchAll(PDO::FETCH_ASSOC)
        as $row
    ) {
        if (
            !meritPanelSameClass(
                (string)$row['class'],
                $className
            )
        ) {
            continue;
        }

        $sectionName =
            trim((string)$row['section']);

        if ($sectionName === '') {
            continue;
        }

        if (
            $filterByGroup &&
            !meritPanelSectionMatchesGroup(
                $sectionName,
                $groupName,
                $assignmentGroupMap
            )
        ) {
            continue;
        }

        $actualSections[] =
            $sectionName;
    }

    /*
     * Attendance DB-তে matching section না থাকলে
     * class_teachers rows fallback হিসেবে থাকবে।
     */
    if (!$actualSections) {
        foreach (
            $assignmentSections
            as $sectionName
        ) {
            if (
                $filterByGroup &&
                !meritPanelSectionMatchesGroup(
                    $sectionName,
                    $groupName,
                    $assignmentGroupMap
                )
            ) {
                continue;
            }

            $actualSections[] =
                $sectionName;
        }
    }

    $unique = [];

    foreach ($actualSections as $sectionName) {
        $key =
            normalizeMeritPanelSection(
                $sectionName
            );

        if (
            $key !== '' &&
            !isset($unique[$key])
        ) {
            $unique[$key] =
                $sectionName;
        }
    }

    return array_values($unique);
}


try {
    $assignmentStmt = $pdo_result->prepare(
        "SELECT
            class_name,
            section_name,
            COALESCE(group_name, 'Common') AS group_name
         FROM class_teachers
         WHERE teacher_id = ?
         ORDER BY id DESC
         LIMIT 1"
    );
    $assignmentStmt->execute([$teacher_id]);
    $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);

    // পুরোনো assignment-এ teacher_id হিসেবে username থাকলে fallback।
    if (!$assignment && $username !== '') {
        $legacyStmt = $pdo_result->prepare(
            "SELECT
                class_name,
                section_name,
                COALESCE(group_name, 'Common') AS group_name
             FROM class_teachers
             WHERE CAST(teacher_id AS CHAR) = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $legacyStmt->execute([$username]);
        $assignment = $legacyStmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$assignment) {
        throw new RuntimeException(
            'আপনি কোনো Class-এর শ্রেণি শিক্ষক হিসেবে নিযুক্ত নন।'
        );
    }

    $assigned_class = trim((string) $assignment['class_name']);
    $assigned_section = trim((string) $assignment['section_name']);
    $assigned_group = normalizeMeritPanelGroup(
        (string) ($assignment['group_name'] ?? 'Common')
    );

    $scope_sections = [$assigned_section];
    $class_number = meritPanelClassNumber(
        $assigned_class
    );

    /*
     * Class 9–10 Lead Section:
     * Science  SC-A1 → SC-A1, SC-A2...
     * Commerce B.S-A → B.S-A, B.S-B, B.S-C...
     * Arts     Hum-A/A → Arts/Humanities-এর সব Section
     *
     * অন্য Section Teacher শুধু নিজের Section দেখবেন।
     */
    if (
        in_array(
            $class_number,
            [9, 10],
            true
        ) &&
        in_array(
            $assigned_group,
            ['Science', 'Commerce', 'Arts'],
            true
        ) &&
        isMeritLeadSectionPanel(
            $assigned_group,
            $assigned_section
        )
    ) {
        $groupSections =
            loadActualMeritSections(
                $pdo_result,
                $pdo_att,
                $assigned_class,
                $assigned_group,
                true
            );

        if ($groupSections) {
            $scope_sections =
                $groupSections;
        }

        $scope_type = 'group';
    }

    /*
     * Class 8:
     * Section A-এর Class Teacher ওই Class-এর
     * সব Section একসঙ্গে দেখতে পারবেন।
     * Class 6 বর্তমানে আগের মতো নিজের Section-এ থাকবে।
     */
    if (
        $class_number === 8 &&
        normalizeMeritPanelSection(
            $assigned_section
        ) === 'A'
    ) {
        $classSections =
            loadActualMeritSections(
                $pdo_result,
                $pdo_att,
                $assigned_class
            );

        if ($classSections) {
            $scope_sections =
                $classSections;
        }

        $scope_type = 'class';
    }

    $examStmt = $pdo_result->query(
        "SELECT id, exam_name, session_year
         FROM exams
         ORDER BY id DESC"
    );
    $exams = $examStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('print_merit_list_ct.php: ' . $e->getMessage());
    $page_error = $e->getMessage();
}

include __DIR__ . '/header_teacher.php';
?>

<div class="container mt-5 mb-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="card shadow border-0">
                <div class="card-header bg-primary text-white text-center py-3">
                    <h4 class="m-0">
                        <i class="fas fa-trophy"></i>
                        মেধা তালিকা প্রিন্ট প্যানেল
                    </h4>
                    <small>শ্রেণি শিক্ষকের ড্যাশবোর্ড</small>
                </div>

                <div class="card-body p-4">
                    <?php if ($page_error !== ''): ?>
                        <div class="alert alert-danger text-center">
                            <h5 class="fw-bold">
                                <i class="fas fa-exclamation-circle"></i>
                                অ্যাক্সেস ডিনাইড
                            </h5>
                            <p class="mb-0">
                                <?= meritPanelE($page_error) ?>
                            </p>
                        </div>

                    <?php elseif (!$exams): ?>
                        <div class="alert alert-warning text-center">
                            কোনো Exam পাওয়া যায়নি।
                        </div>

                    <?php else: ?>
                        <div class="text-center mb-4">
                            <h5 class="text-dark fw-bold">
                                স্বাগতম, <?= meritPanelE($username) ?>!
                            </h5>

                            <div class="badge bg-info text-dark fs-6 p-2">
                                Class:
                                <?= meritPanelE($assigned_class) ?>

                                <?php if ($scope_type === 'group'): ?>
                                    | Group:
                                    <?= meritPanelE($assigned_group) ?>

                                    | Sections:
                                    <?= meritPanelE(
                                        implode(', ', $scope_sections)
                                    ) ?>

                                <?php elseif ($scope_type === 'class'): ?>
                                    | Lead Section:
                                    <?= meritPanelE($assigned_section) ?>

                                    | Sections:
                                    <?= meritPanelE(
                                        implode(', ', $scope_sections)
                                    ) ?>

                                <?php else: ?>
                                    | Section:
                                    <?= meritPanelE($assigned_section) ?>
                                <?php endif; ?>
                            </div>

                            <?php if ($scope_type === 'group'): ?>
                                <div class="alert alert-success mt-3 mb-0">
                                    আপনি Lead Section Teacher। একই Group-এর
                                    সব Section-এর ছাত্র একসঙ্গে Rank করা হবে।
                                </div>

                            <?php elseif ($scope_type === 'class'): ?>
                                <div class="alert alert-success mt-3 mb-0">
                                    আপনি Section-A Lead Teacher। এই Class-এর
                                    সব Section-এর ছাত্র একসঙ্গে Rank করা হবে।
                                </div>

                            <?php else: ?>
                                <div class="alert alert-secondary mt-3 mb-0">
                                    শুধু আপনার assigned Section-এর
                                    Merit List দেখানো হবে।
                                </div>
                            <?php endif; ?>
                        </div>

                        <form
                            action="class_merit_list.php"
                            method="POST"
                            target="_blank"
                        >
                            <input
                                type="hidden"
                                name="teacher_merit_request"
                                value="1"
                            >

                            <div class="mb-3">
                                <label class="form-label fw-bold">
                                    ফলাফলের ধরন
                                </label>

                                <select
                                    name="result_type"
                                    id="res_type"
                                    class="form-control form-select"
                                    onchange="togglePreviousMeritExam()"
                                    required
                                >
                                    <option value="single">
                                        Single Exam
                                    </option>

                                    <option value="grand_final">
                                        Grand Final (Average)
                                    </option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold">
                                    বর্তমান পরীক্ষা
                                </label>

                                <select
                                    name="exam_id"
                                    class="form-control form-select"
                                    required
                                >
                                    <option value="">
                                        Select Exam
                                    </option>

                                    <?php foreach ($exams as $exam): ?>
                                        <option
                                            value="<?= meritPanelE($exam['id']) ?>"
                                        >
                                            <?= meritPanelE($exam['exam_name']) ?>

                                            <?php if (
                                                !empty($exam['session_year'])
                                            ): ?>
                                                (<?= meritPanelE(
                                                    $exam['session_year']
                                                ) ?>)
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div
                                class="mb-4"
                                id="prev_exam_div"
                                style="display:none;"
                            >
                                <label class="form-label fw-bold text-danger">
                                    পূর্বের পরীক্ষা (For Average)
                                </label>

                                <select
                                    name="prev_exam_id"
                                    id="prev_exam_select"
                                    class="form-control form-select"
                                >
                                    <option value="">
                                        Select Previous Exam
                                    </option>

                                    <?php foreach ($exams as $exam): ?>
                                        <option
                                            value="<?= meritPanelE($exam['id']) ?>"
                                        >
                                            <?= meritPanelE($exam['exam_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="d-grid">
                                <button
                                    type="submit"
                                    name="show_list"
                                    class="btn btn-primary fw-bold py-2"
                                >
                                    <i class="fas fa-list-ol"></i>
                                    মেধা তালিকা তৈরি করুন
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function togglePreviousMeritExam() {
    const resultType = document.getElementById('res_type');
    const previousDiv = document.getElementById('prev_exam_div');
    const previousSelect = document.getElementById('prev_exam_select');

    if (!resultType || !previousDiv || !previousSelect) {
        return;
    }

    if (resultType.value === 'grand_final') {
        previousDiv.style.display = 'block';
        previousSelect.required = true;
    } else {
        previousDiv.style.display = 'none';
        previousSelect.required = false;
        previousSelect.value = '';
    }
}

document.addEventListener(
    'DOMContentLoaded',
    togglePreviousMeritExam
);
</script>

<?php include __DIR__ . '/footer_teacher.php'; ?>