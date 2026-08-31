<?php
// File: result_system/teacher_assignment_check.php
// Diagnostic page + SAFE single-assignment Fallback ID fix.
// Fix action changes ONLY subject_teachers.teacher_id for one exact assignment.
// Login/session/users.id/password/marks are NOT changed.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$role = strtolower(trim((string)(
    $_SESSION['user_type']
    ?? $_SESSION['role']
    ?? ''
)));

if (!in_array($role, ['admin', 'administrator'], true)) {
    http_response_code(403);
    exit('Access Denied');
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/db_config.php';

function tacE($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function tacClassNo(string $className): int
{
    return preg_match('/\d+/', $className, $m) ? (int)$m[0] : 0;
}

function tacSectionKey(string $section): string
{
    return strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', trim($section)));
}

// Mirrors the CURRENT Admin Monitor scope for diagnosis only.
function tacMonitorScopeAllowed(string $className, string $sectionName): bool
{
   {
    $classNo = tacClassNo($className);

    // Class 6-10:
    // subject_teachers-এ assignment থাকলে সব section Monitor scope-এ থাকবে।
    return in_array($classNo, [6, 7, 8, 9, 10], true);
}
}

function tacTableExists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$table]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function tacColumnExists(PDO $pdo, string $table, string $column): bool
{
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return false;
    }
}

function tacStudentIds(PDO $pdoAtt, string $className, string $sectionName): array
{
    $stmt = $pdoAtt->prepare(
        "SELECT id
         FROM students
         WHERE TRIM(CAST(class AS CHAR)) = TRIM(?)
           AND TRIM(CAST(section AS CHAR)) = TRIM(?)"
    );
    $stmt->execute([$className, $sectionName]);

    return array_values(array_unique(array_map(
        'intval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    )));
}

function tacMarkStats(PDO $pdoResult, int $examId, int $subjectId, array $studentIds): array
{
    $out = [
        'raw_rows' => 0,
        'students_with_rows' => 0,
        'submitted' => 0,
    ];

    if ($examId <= 0 || $subjectId <= 0 || !$studentIds) {
        return $out;
    }

    $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    $params = array_merge([$examId, $subjectId], $studentIds);

    $stmt = $pdoResult->prepare(
        "SELECT
            COUNT(*) AS raw_rows,
            COUNT(DISTINCT student_id) AS students_with_rows,
            COUNT(DISTINCT CASE
                WHEN (
                       COALESCE(mcq_mark, 0) <> 0
                    OR COALESCE(written_mark, 0) <> 0
                    OR COALESCE(practical_mark, 0) <> 0
                    OR COALESCE(total_mark, 0) <> 0
                ) THEN student_id
                ELSE NULL
            END) AS submitted
         FROM marks
         WHERE exam_id = ?
           AND subject_id = ?
           AND student_id IN ($placeholders)"
    );
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'raw_rows' => (int)($row['raw_rows'] ?? 0),
        'students_with_rows' => (int)($row['students_with_rows'] ?? 0),
        'submitted' => (int)($row['submitted'] ?? 0),
    ];
}

/*
|--------------------------------------------------------------------------
| SAFE FALLBACK ID FIX
|--------------------------------------------------------------------------
| Existing login/session/role logic above is unchanged.
| This action can update ONLY ONE exact subject_teachers row.
|--------------------------------------------------------------------------
*/

function tacLoadTeacherForFix(PDO $pdoResult, int $teacherId): ?array
{
    if ($teacherId <= 0) {
        return null;
    }

    $hasFullName = tacColumnExists($pdoResult, 'users', 'full_name');
    $hasEmail = tacColumnExists($pdoResult, 'users', 'email');
    $hasMobile = tacColumnExists($pdoResult, 'users', 'mobile');
    $hasRole = tacColumnExists($pdoResult, 'users', 'role');

    $sql = "SELECT id, username"
        . ($hasFullName ? ", full_name" : ", '' AS full_name")
        . ($hasEmail ? ", email" : ", '' AS email")
        . ($hasMobile ? ", mobile" : ", '' AS mobile")
        . ($hasRole ? ", role" : ", '' AS role")
        . " FROM users
            WHERE id = ?
            LIMIT 1";

    $stmt = $pdoResult->prepare($sql);
    $stmt->execute([$teacherId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function tacPossibleIdsForFix(
    PDO $pdoResult,
    PDO $pdoAtt,
    array $teacher
): array {
    $possibleIds = [];

    $currentId = (int)($teacher['id'] ?? 0);

    if ($currentId > 0) {
        $possibleIds[$currentId] = $currentId;
    }

    /*
     * Same fallback source already used by this diagnostic page:
     * attendance.teachers.id matched by username/full_name.
     */
    if (tacTableExists($pdoAtt, 'teachers')) {
        $names = array_values(array_unique(array_filter([
            trim((string)($teacher['username'] ?? '')),
            trim((string)($teacher['full_name'] ?? '')),
        ])));

        foreach ($names as $name) {
            try {
                $stmt = $pdoAtt->prepare(
                    "SELECT id
                     FROM teachers
                     WHERE TRIM(name) = TRIM(?)"
                );
                $stmt->execute([$name]);

                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
                    $id = (int)$id;

                    if ($id > 0) {
                        $possibleIds[$id] = $id;
                    }
                }
            } catch (Throwable $e) {
                // Ignore legacy table differences.
            }
        }
    }

    /*
     * Same duplicate/older users matching idea already used below
     * in the existing diagnostic section.
     */
    $conditions = [];
    $params = [];

    $matchFields = [
        'username' => trim((string)($teacher['username'] ?? '')),
        'full_name' => trim((string)($teacher['full_name'] ?? '')),
        'email' => trim((string)($teacher['email'] ?? '')),
        'mobile' => trim((string)($teacher['mobile'] ?? '')),
    ];

    foreach ($matchFields as $column => $value) {
        if (
            $value !== ''
            && tacColumnExists($pdoResult, 'users', $column)
        ) {
            $conditions[] =
                "LOWER(TRIM(CAST($column AS CHAR))) = LOWER(TRIM(?))";

            $params[] = $value;
        }
    }

    if ($conditions) {
        $stmt = $pdoResult->prepare(
            "SELECT id
             FROM users
             WHERE (" . implode(' OR ', $conditions) . ")"
        );
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (int)$id;

            if ($id > 0) {
                $possibleIds[$id] = $id;
            }
        }
    }

    return array_values($possibleIds);
}

if (empty($_SESSION['tac_fix_csrf'])) {
    $_SESSION['tac_fix_csrf'] = bin2hex(random_bytes(32));
}

$fixFlash = $_SESSION['tac_fix_flash'] ?? null;
unset($_SESSION['tac_fix_flash']);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && (string)($_POST['action'] ?? '') === 'fix_fallback_assignment'
) {
    $returnTeacherId =
        (int)($_POST['current_teacher_id'] ?? 0);

    $returnExamId =
        (int)($_POST['exam_id'] ?? 0);

    try {
        $postedToken =
            (string)($_POST['csrf_token'] ?? '');

        if (
            $postedToken === ''
            || !hash_equals(
                (string)$_SESSION['tac_fix_csrf'],
                $postedToken
            )
        ) {
            throw new RuntimeException(
                'Security token mismatch. Page reload করে আবার চেষ্টা করুন।'
            );
        }

        $assignmentId =
            (int)($_POST['assignment_id'] ?? 0);

        $oldTeacherId =
            (int)($_POST['old_teacher_id'] ?? 0);

        $currentTeacherId =
            (int)($_POST['current_teacher_id'] ?? 0);

        if (
            $assignmentId <= 0
            || $oldTeacherId <= 0
            || $currentTeacherId <= 0
        ) {
            throw new RuntimeException(
                'Invalid assignment/teacher information.'
            );
        }

        if ($oldTeacherId === $currentTeacherId) {
            throw new RuntimeException(
                'এই assignment ইতিমধ্যে Current Teacher ID-তে আছে।'
            );
        }

        /*
         * Server-side teacher verification.
         */
        $currentTeacher = tacLoadTeacherForFix(
            $pdo_result,
            $currentTeacherId
        );

        if (!$currentTeacher) {
            throw new RuntimeException(
                'Current Teacher account পাওয়া যায়নি।'
            );
        }

        /*
         * Important safety:
         * posted OLD ID must really be one of this teacher's
         * detected current/fallback IDs.
         */
        $safePossibleIds = tacPossibleIdsForFix(
            $pdo_result,
            $pdo_att,
            $currentTeacher
        );

        if (
            !in_array(
                $oldTeacherId,
                $safePossibleIds,
                true
            )
        ) {
            throw new RuntimeException(
                'Safety check failed: এই OLD ID selected Teacher-এর detected fallback ID নয়। কোনো change করা হয়নি।'
            );
        }

        $pdo_result->beginTransaction();

        /*
         * Lock + verify ONLY the exact Assignment ID.
         */
        $stmt = $pdo_result->prepare(
            "SELECT
                id,
                teacher_id,
                class_name,
                section_name,
                subject_id
             FROM subject_teachers
             WHERE id = ?
             LIMIT 1
             FOR UPDATE"
        );

        $stmt->execute([$assignmentId]);

        $assignment =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$assignment) {
            throw new RuntimeException(
                'Assignment row পাওয়া যায়নি।'
            );
        }

        if (
            (int)$assignment['teacher_id']
            !== $oldTeacherId
        ) {
            throw new RuntimeException(
                'Assignment-এর teacher_id ইতিমধ্যে পরিবর্তিত হয়েছে। Page reload করে আবার check করুন।'
            );
        }

        /*
         * Duplicate protection:
         * Current Teacher ID দিয়ে একই Class + Section + Subject
         * assignment আগে থেকে থাকলে automatic fix বন্ধ।
         */
        $duplicateStmt = $pdo_result->prepare(
            "SELECT id
             FROM subject_teachers
             WHERE teacher_id = ?
               AND TRIM(CAST(class_name AS CHAR))
                    = TRIM(CAST(? AS CHAR))
               AND TRIM(CAST(section_name AS CHAR))
                    = TRIM(CAST(? AS CHAR))
               AND subject_id = ?
               AND id <> ?
             LIMIT 1
             FOR UPDATE"
        );

        $duplicateStmt->execute([
            $currentTeacherId,
            (string)$assignment['class_name'],
            (string)$assignment['section_name'],
            (int)$assignment['subject_id'],
            $assignmentId,
        ]);

        $duplicateAssignmentId =
            (int)($duplicateStmt->fetchColumn() ?: 0);

        if ($duplicateAssignmentId > 0) {
            throw new RuntimeException(
                'Duplicate assignment পাওয়া গেছে (Assignment #'
                . $duplicateAssignmentId
                . '). Safety-এর জন্য fix করা হয়নি।'
            );
        }

        /*
         * THE ONLY UPDATE ON THIS PAGE.
         * users table / password / login / marks table untouched.
         */
        $updateStmt = $pdo_result->prepare(
            "UPDATE subject_teachers
             SET teacher_id = ?
             WHERE id = ?
               AND teacher_id = ?"
        );

        $updateStmt->execute([
            $currentTeacherId,
            $assignmentId,
            $oldTeacherId,
        ]);

        if ($updateStmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Assignment update হয়নি। কোনো change commit করা হয়নি।'
            );
        }

        $pdo_result->commit();

        $_SESSION['tac_fix_flash'] = [
            'type' => 'success',
            'text' =>
                'Assignment #'
                . $assignmentId
                . ' fixed successfully: Teacher ID '
                . $oldTeacherId
                . ' → '
                . $currentTeacherId
                . '. Login, users.id এবং marks অপরিবর্তিত আছে।',
        ];

    } catch (Throwable $e) {
        if ($pdo_result->inTransaction()) {
            $pdo_result->rollBack();
        }

        $_SESSION['tac_fix_flash'] = [
            'type' => 'danger',
            'text' => $e->getMessage(),
        ];

        error_log(
            'teacher_assignment_check fallback fix: '
            . $e->getMessage()
        );
    }

    header(
        'Location: teacher_assignment_check.php'
        . '?teacher_id=' . max(0, $returnTeacherId)
        . '&exam_id=' . max(0, $returnExamId)
    );
    exit;
}

$pageError = '';
$teachers = [];
$exams = [];
$teacher = null;
$assignments = [];
$possibleIds = [];
$possibleIdSources = [];
$diagnosis = [];

$selectedTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$selectedExamId = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

try {
    $hasFullName = tacColumnExists($pdo_result, 'users', 'full_name');
    $hasEmail = tacColumnExists($pdo_result, 'users', 'email');
    $hasMobile = tacColumnExists($pdo_result, 'users', 'mobile');
    $hasRole = tacColumnExists($pdo_result, 'users', 'role');

    $teacherSql = "SELECT id, username"
        . ($hasFullName ? ", full_name" : ", '' AS full_name")
        . ($hasEmail ? ", email" : ", '' AS email")
        . ($hasMobile ? ", mobile" : ", '' AS mobile")
        . ($hasRole ? ", role" : ", '' AS role")
        . " FROM users";

    if ($hasRole) {
        $teacherSql .= " WHERE LOWER(TRIM(role)) = 'teacher'";
    }

    $teacherSql .= " ORDER BY username ASC, id ASC";
    $teachers = $pdo_result->query($teacherSql)->fetchAll(PDO::FETCH_ASSOC);

    if ($selectedTeacherId <= 0 && $teachers) {
        $selectedTeacherId = (int)$teachers[0]['id'];
    }

    $hasSessionYear = tacColumnExists($pdo_result, 'exams', 'session_year');
    $examSql = "SELECT id, exam_name"
        . ($hasSessionYear ? ", session_year" : ", '' AS session_year")
        . " FROM exams ORDER BY id DESC";
    $exams = $pdo_result->query($examSql)->fetchAll(PDO::FETCH_ASSOC);

    if ($selectedExamId <= 0 && $exams) {
        $selectedExamId = (int)$exams[0]['id'];
    }

    if ($selectedTeacherId > 0) {
        $stmt = $pdo_result->prepare(
            "SELECT id, username"
            . ($hasFullName ? ", full_name" : ", '' AS full_name")
            . ($hasEmail ? ", email" : ", '' AS email")
            . ($hasMobile ? ", mobile" : ", '' AS mobile")
            . ($hasRole ? ", role" : ", '' AS role")
            . " FROM users WHERE id = ? LIMIT 1"
        );
        $stmt->execute([$selectedTeacherId]);
        $teacher = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if ($teacher) {
        $currentId = (int)$teacher['id'];
        $possibleIds[$currentId] = $currentId;
        $possibleIdSources[$currentId][] = 'Current users.id';

        // Same type of fallback ID used by teacher mark-entry page.
        if (tacTableExists($pdo_att, 'teachers')) {
            $names = array_values(array_unique(array_filter([
                trim((string)($teacher['username'] ?? '')),
                trim((string)($teacher['full_name'] ?? '')),
            ])));

            foreach ($names as $name) {
                try {
                    $stmt = $pdo_att->prepare(
                        "SELECT id, name FROM teachers WHERE TRIM(name) = TRIM(?)"
                    );
                    $stmt->execute([$name]);

                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $id = (int)$row['id'];
                        if ($id <= 0) continue;

                        $possibleIds[$id] = $id;
                        $possibleIdSources[$id][] =
                            'attendance.teachers.id (name: ' . $row['name'] . ')';
                    }
                } catch (Throwable $e) {
                    // Ignore legacy table differences.
                }
            }
        }

        // Find possible duplicate/older users rows sharing current profile values.
        $conditions = [];
        $params = [];
        $matchFields = [
            'username' => trim((string)($teacher['username'] ?? '')),
            'full_name' => trim((string)($teacher['full_name'] ?? '')),
            'email' => trim((string)($teacher['email'] ?? '')),
            'mobile' => trim((string)($teacher['mobile'] ?? '')),
        ];

        foreach ($matchFields as $column => $value) {
            if ($value !== '' && tacColumnExists($pdo_result, 'users', $column)) {
                $conditions[] = "LOWER(TRIM(CAST($column AS CHAR))) = LOWER(TRIM(?))";
                $params[] = $value;
            }
        }

        if ($conditions) {
            $stmt = $pdo_result->prepare(
                "SELECT id, username FROM users WHERE (" . implode(' OR ', $conditions) . ")"
            );
            $stmt->execute($params);

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id = (int)$row['id'];
                if ($id <= 0) continue;

                $possibleIds[$id] = $id;
                if ($id !== $currentId) {
                    $possibleIdSources[$id][] =
                        'Similar/duplicate users row (@' . $row['username'] . ')';
                }
            }
        }

        ksort($possibleIds);

        if ($possibleIds) {
            $idList = array_values($possibleIds);
            $placeholders = implode(',', array_fill(0, count($idList), '?'));

            $stmt = $pdo_result->prepare(
                "SELECT
                    st.id AS assignment_id,
                    st.teacher_id,
                    st.class_name,
                    st.section_name,
                    st.subject_id,
                    s.subject_name,
                    u.id AS linked_user_id,
                    u.username AS linked_username
                 FROM subject_teachers st
                 INNER JOIN subjects s ON s.id = st.subject_id
                 LEFT JOIN users u ON u.id = st.teacher_id
                 WHERE st.teacher_id IN ($placeholders)
                 ORDER BY
                    CAST(st.class_name AS UNSIGNED) ASC,
                    st.section_name ASC,
                    s.subject_name ASC,
                    st.id ASC"
            );
            $stmt->execute($idList);
            $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        foreach ($assignments as &$assignment) {
            $studentIds = tacStudentIds(
                $pdo_att,
                (string)$assignment['class_name'],
                (string)$assignment['section_name']
            );

            $stats = tacMarkStats(
                $pdo_result,
                $selectedExamId,
                (int)$assignment['subject_id'],
                $studentIds
            );

            $assignment['student_count'] = count($studentIds);
            $assignment['raw_rows'] = $stats['raw_rows'];
            $assignment['students_with_rows'] = $stats['students_with_rows'];
            $assignment['submitted'] = $stats['submitted'];
            $assignment['current_id_match'] =
                (int)$assignment['teacher_id'] === $currentId;
            $assignment['monitor_scope'] = tacMonitorScopeAllowed(
                (string)$assignment['class_name'],
                (string)$assignment['section_name']
            );
        }
        unset($assignment);

        $currentAssignments = array_filter(
            $assignments,
            static fn(array $a): bool => !empty($a['current_id_match'])
        );
        $legacyAssignments = array_filter(
            $assignments,
            static fn(array $a): bool => empty($a['current_id_match'])
        );

        if (!$assignments) {
            $diagnosis[] = [
                'type' => 'danger',
                'text' => 'Current ID বা detected fallback ID দিয়ে কোনো Subject Assignment পাওয়া যায়নি।',
            ];
        } else {
            if (!$currentAssignments && $legacyAssignments) {
                $diagnosis[] = [
                    'type' => 'danger',
                    'text' => 'Current users.id দিয়ে assignment নেই, কিন্তু পুরোনো/fallback ID দিয়ে assignment আছে — Teacher ID mismatch হওয়ার সম্ভাবনা খুব বেশি।',
                ];
            } elseif ($legacyAssignments) {
                $diagnosis[] = [
                    'type' => 'warning',
                    'text' => 'Current ID-এর পাশাপাশি অন্য/legacy ID দিয়েও assignment পাওয়া গেছে। নিচের table-এ OLD / OTHER row দেখুন।',
                ];
            } else {
                $diagnosis[] = [
                    'type' => 'success',
                    'text' => 'Detected assignment-গুলো Current users.id-এর সাথে match করছে।',
                ];
            }

            $scopeBlocked = array_filter(
                $assignments,
                static fn(array $a): bool => empty($a['monitor_scope'])
            );
            if ($scopeBlocked) {
                $diagnosis[] = [
                    'type' => 'warning',
                    'text' => 'কিছু assignment বর্তমান Admin Monitor section scope-এর বাইরে। ওই section-এর marks DB-তে থাকলেও Monitor page-এ row বাদ যেতে পারে।',
                ];
            }

            $marksFound = array_filter(
                $assignments,
                static fn(array $a): bool => (int)$a['submitted'] > 0
            );
            if ($marksFound) {
                $diagnosis[] = [
                    'type' => 'info',
                    'text' => 'Selected Exam-এ এই Teacher-এর অন্তত একটি assignment-এর marks database-এ পাওয়া গেছে।',
                ];
            }
        }
    }
} catch (Throwable $e) {
    $pageError = $e->getMessage();
    error_log('teacher_assignment_check.php: ' . $e->getMessage());
}

$selectedExamName = '';
foreach ($exams as $exam) {
    if ((int)$exam['id'] === $selectedExamId) {
        $selectedExamName = (string)$exam['exam_name'];
        if (!empty($exam['session_year'])) {
            $selectedExamName .= ' - ' . $exam['session_year'];
        }
        break;
    }
}

include __DIR__ . '/header.php';
?>

<style>
.tac-card { border: 0; border-radius: 15px; }
.tac-id { font-size: 28px; font-weight: 900; }
.tac-table { min-width: 1180px; }
.tac-small { font-size: 12px; }
.tac-source { line-height: 1.5; }
.tac-badge { min-width: 90px; }
</style>

<div class="container-fluid px-3 px-lg-4 mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="fas fa-user-check text-primary"></i>
                Teacher Assignment Diagnostic
            </h3>
            <div class="text-muted">
                Diagnostic check — Fix button শুধু exact assignment-এর teacher_id ঠিক করবে;
                Login / users.id / marks change করবে না।
            </div>
        </div>
        <a href="admin_dashboard.php" class="btn btn-dark">
            <i class="fas fa-arrow-left"></i> Dashboard
        </a>
    </div>

    <?php if ($fixFlash): ?>
        <div class="alert alert-<?= tacE($fixFlash['type'] ?? 'info') ?> alert-dismissible fade show">
            <strong>
                <?= ($fixFlash['type'] ?? '') === 'success'
                    ? 'Success:'
                    : 'Fix blocked:' ?>
            </strong>

            <?= tacE($fixFlash['text'] ?? '') ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>
        </div>
    <?php endif; ?>

    <?php if ($pageError !== ''): ?>
        <div class="alert alert-danger">
            <strong>Error:</strong> <?= tacE($pageError) ?>
        </div>
    <?php else: ?>

        <div class="card shadow-sm tac-card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-lg-6">
                        <label class="form-label fw-bold">Teacher</label>
                        <select name="teacher_id" class="form-select" required>
                            <?php foreach ($teachers as $t): ?>
                                <?php
                                $displayName = trim((string)($t['full_name'] ?? ''));
                                if ($displayName === '') $displayName = (string)$t['username'];
                                ?>
                                <option
                                    value="<?= (int)$t['id'] ?>"
                                    <?= (int)$t['id'] === $selectedTeacherId ? 'selected' : '' ?>
                                >
                                    <?= tacE($displayName) ?> — @<?= tacE($t['username']) ?> — ID <?= (int)$t['id'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Exam</label>
                        <select name="exam_id" class="form-select" required>
                            <?php foreach ($exams as $exam): ?>
                                <option
                                    value="<?= (int)$exam['id'] ?>"
                                    <?= (int)$exam['id'] === $selectedExamId ? 'selected' : '' ?>
                                >
                                    <?= tacE($exam['exam_name']) ?>
                                    <?php if (!empty($exam['session_year'])): ?>
                                        - <?= tacE($exam['session_year']) ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-lg-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Check
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($teacher): ?>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card shadow-sm tac-card h-100">
                        <div class="card-body">
                            <div class="text-muted small fw-bold">CURRENT users.id</div>
                            <div class="tac-id text-primary"><?= (int)$teacher['id'] ?></div>
                            <div class="fw-bold">
                                <?= tacE($teacher['full_name'] ?: $teacher['username']) ?>
                            </div>
                            <div class="text-muted">@<?= tacE($teacher['username']) ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm tac-card h-100">
                        <div class="card-body">
                            <div class="text-muted small fw-bold mb-2">PROFILE INFO</div>
                            <div><strong>Email:</strong> <?= tacE($teacher['email'] ?: '-') ?></div>
                            <div><strong>Mobile:</strong> <?= tacE($teacher['mobile'] ?: '-') ?></div>
                            <div><strong>Role:</strong> <?= tacE($teacher['role'] ?: '-') ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm tac-card h-100">
                        <div class="card-body">
                            <div class="text-muted small fw-bold mb-2">POSSIBLE / FALLBACK IDS</div>
                            <?php foreach ($possibleIds as $id): ?>
                                <div class="mb-2">
                                    <span class="badge bg-dark">ID <?= (int)$id ?></span>
                                    <?php if ((int)$id === (int)$teacher['id']): ?>
                                        <span class="badge bg-success">CURRENT</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">CHECK OLD ID</span>
                                    <?php endif; ?>
                                    <div class="tac-small text-muted tac-source">
                                        <?= tacE(implode(' | ', array_unique(
                                            $possibleIdSources[$id] ?? ['Detected ID']
                                        ))) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php foreach ($diagnosis as $item): ?>
                <div class="alert alert-<?= tacE($item['type']) ?>">
                    <?= tacE($item['text']) ?>
                </div>
            <?php endforeach; ?>

            <div class="card shadow-sm tac-card">
                <div class="card-header bg-dark text-white py-3">
                    <div class="d-flex justify-content-between flex-wrap gap-2">
                        <h5 class="mb-0 fw-bold">
                            <i class="fas fa-link"></i> Assignment + Marks Check
                        </h5>
                        <span>Exam: <strong><?= tacE($selectedExamName) ?></strong></span>
                    </div>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0 tac-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Assignment ID</th>
                                    <th>teacher_id</th>
                                    <th>ID Match</th>
                                    <th>Linked User</th>
                                    <th>Class</th>
                                    <th>Section</th>
                                    <th>Subject ID</th>
                                    <th>Subject</th>
                                    <th>Students</th>
                                    <th>Mark Rows</th>
                                    <th>Submitted</th>
                                    <th>Marks DB</th>
                                    <th>Admin Monitor Scope</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (!$assignments): ?>
                                <tr>
                                    <td colspan="14" class="text-center py-5 text-danger fw-bold">
                                        কোনো assignment পাওয়া যায়নি।
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($assignments as $a): ?>
                                    <tr class="<?= empty($a['current_id_match']) ? 'table-warning' : '' ?>">
                                        <td class="fw-bold"><?= (int)$a['assignment_id'] ?></td>
                                        <td><span class="badge bg-dark"><?= (int)$a['teacher_id'] ?></span></td>
                                        <td>
                                            <?php if ($a['current_id_match']): ?>
                                                <span class="badge bg-success tac-badge">MATCH</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger tac-badge">OLD / OTHER</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($a['linked_user_id'])): ?>
                                                <div class="fw-bold">@<?= tacE($a['linked_username']) ?></div>
                                                <div class="small text-muted">users.id = <?= (int)$a['linked_user_id'] ?></div>
                                            <?php else: ?>
                                                <span class="badge bg-danger">No users row</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold"><?= tacE($a['class_name']) ?></td>
                                        <td class="fw-bold"><?= tacE($a['section_name']) ?></td>
                                        <td><?= (int)$a['subject_id'] ?></td>
                                        <td class="fw-bold text-primary"><?= tacE($a['subject_name']) ?></td>
                                        <td class="text-center"><?= (int)$a['student_count'] ?></td>
                                        <td class="text-center"><?= (int)$a['raw_rows'] ?></td>
                                        <td class="text-center fw-bold"><?= (int)$a['submitted'] ?></td>
                                        <td>
                                            <?php if ((int)$a['submitted'] > 0): ?>
                                                <span class="badge bg-success">MARKS FOUND</span>
                                            <?php elseif ((int)$a['raw_rows'] > 0): ?>
                                                <span class="badge bg-warning text-dark">ZERO ROWS ONLY</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">NO MARKS</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($a['monitor_scope']): ?>
                                                <span class="badge bg-success">INCLUDED</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">EXCLUDED</span>
                                            <?php endif; ?>
                                        </td>

                                        <td style="min-width:210px;">
                                            <?php if ($a['current_id_match']): ?>

                                                <span class="badge bg-success">
                                                    No Action Needed
                                                </span>

                                            <?php else: ?>

                                                <form
                                                    method="POST"
                                                    class="tac-fix-form"
                                                    data-assignment="<?= (int)$a['assignment_id'] ?>"
                                                    data-old-id="<?= (int)$a['teacher_id'] ?>"
                                                    data-current-id="<?= (int)$teacher['id'] ?>"
                                                    data-class="<?= tacE($a['class_name']) ?>"
                                                    data-section="<?= tacE($a['section_name']) ?>"
                                                    data-subject="<?= tacE($a['subject_name']) ?>"
                                                >
                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="fix_fallback_assignment"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= tacE($_SESSION['tac_fix_csrf']) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="assignment_id"
                                                        value="<?= (int)$a['assignment_id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="old_teacher_id"
                                                        value="<?= (int)$a['teacher_id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="current_teacher_id"
                                                        value="<?= (int)$teacher['id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="exam_id"
                                                        value="<?= (int)$selectedExamId ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn btn-danger btn-sm fw-bold"
                                                    >
                                                        <i class="fas fa-wrench"></i>
                                                        Fix Fallback ID
                                                    </button>

                                                    <small class="text-muted d-block mt-1">
                                                        Assignment
                                                        #<?= (int)$a['assignment_id'] ?>
                                                        only
                                                    </small>
                                                </form>

                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="alert alert-light border mt-4">
                <strong>কীভাবে বুঝবে:</strong>
                <div class="mt-2"><span class="badge bg-success">MATCH</span> = assignment-এর teacher_id বর্তমান users.id-এর সাথে ঠিক আছে।</div>
                <div class="mt-2"><span class="badge bg-danger">OLD / OTHER</span> = assignment অন্য/fallback ID দিয়ে আছে।</div>
                <div class="mt-2"><span class="badge bg-success">MARKS FOUND</span> = selected exam + subject-এর marks database-এ আছে।</div>
                <div class="mt-2"><span class="badge bg-danger">EXCLUDED</span> = বর্তমান Admin Monitor scope ওই Class/Section row বাদ দিচ্ছে।</div>
                <div class="mt-2">
                    <span class="badge bg-danger">Fix Fallback ID</span>
                    = শুধু ওই exact Assignment-এর old teacher_id → Current users.id করবে।
                    Login/password/users.id/marks change করবে না।
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-warning">Teacher নির্বাচন করুন।</div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.tac-fix-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        const message =
            'এই ONE assignment-এর Fallback ID fix করবেন?\n\n'
            + 'Assignment ID: ' + (form.dataset.assignment || '') + '\n'
            + 'Old Teacher ID: ' + (form.dataset.oldId || '') + '\n'
            + 'Current Teacher ID: ' + (form.dataset.currentId || '') + '\n'
            + 'Class: ' + (form.dataset.class || '') + '\n'
            + 'Section: ' + (form.dataset.section || '') + '\n'
            + 'Subject: ' + (form.dataset.subject || '') + '\n\n'
            + 'শুধু subject_teachers.teacher_id change হবে.\n'
            + 'Login / password / users.id / marks change হবে না.';

        if (!window.confirm(message)) {
            event.preventDefault();
        }
    });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>