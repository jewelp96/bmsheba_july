<?php
// File: result_system/assign_teacher.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db_config.php';

$message = '';
$edit_data = null;
$edit_type = '';

if (!empty($_SESSION['assign_teacher_flash'])) {
    $message = (string) $_SESSION['assign_teacher_flash'];
    unset($_SESSION['assign_teacher_flash']);
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizeGroup(string $group): string
{
    $group = strtolower(trim($group));

    if (in_array($group, ['science', 'sci'], true)) {
        return 'Science';
    }

    if (in_array($group, ['commerce', 'business studies', 'business', 'com'], true)) {
        return 'Commerce';
    }

    if (in_array($group, ['arts', 'humanities', 'humanity'], true)) {
        return 'Arts';
    }

    return 'Common';
}

function classNumber(string $className): int
{
    return preg_match('/\d+/', $className, $match) ? (int)$match[0] : 0;
}

// Delete assignment
if (isset($_GET['delete_id'], $_GET['type'])) {
    $id = (int)$_GET['delete_id'];
    $type = (string)$_GET['type'];

    try {
        if ($id < 1) {
            throw new RuntimeException('Invalid assignment ID.');
        }

        if ($type === 'class') {
            $pdo_result->prepare('DELETE FROM class_teachers WHERE id = ?')->execute([$id]);
        } elseif ($type === 'subject') {
            $pdo_result->prepare('DELETE FROM subject_teachers WHERE id = ?')->execute([$id]);
        } else {
            throw new RuntimeException('Invalid assignment type.');
        }

        $_SESSION['assign_teacher_flash'] =
            "<div class='alert alert-success'>Assignment deleted successfully.</div>";

        header('Location: assign_teacher.php');
        exit;
    } catch (Throwable $e) {
        $message = "<div class='alert alert-danger'>Delete Failed: " . e($e->getMessage()) . '</div>';
    }
}

// Load edit data
if (isset($_GET['edit_id'], $_GET['type'])) {
    $id = (int)$_GET['edit_id'];
    $edit_type = (string)$_GET['type'];

    try {
        if ($edit_type === 'class') {
            $stmt = $pdo_result->prepare('SELECT * FROM class_teachers WHERE id = ?');
        } else {
            $stmt = $pdo_result->prepare('SELECT * FROM subject_teachers WHERE id = ?');
        }

        $stmt->execute([$id]);
        $edit_data = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $message = "<div class='alert alert-danger'>Edit data load failed.</div>";
    }
}

// Save assignment
if (isset($_POST['save_assignment'])) {
    try {
        $success_message = '';
        $assign_type = (string)($_POST['assign_type'] ?? '');
        $teacher_id = (int)($_POST['teacher_id'] ?? 0);
        $class_name = trim((string)($_POST['class_name'] ?? ''));
        $section_name = trim((string)($_POST['section_name'] ?? ''));
        $subject_id = (int)($_POST['subject_id'] ?? 0);
        $update_id = (int)($_POST['update_id'] ?? 0);
        $group_name = normalizeGroup((string)($_POST['group_name'] ?? 'Common'));

        if (!in_array($assign_type, ['class', 'subject'], true)) {
            throw new RuntimeException('Assignment type নির্বাচন করুন।');
        }

        if ($teacher_id < 1 || $class_name === '' || $section_name === '') {
            throw new RuntimeException('Teacher, class এবং section নির্বাচন করুন।');
        }

        $class_number = classNumber($class_name);

        if ($assign_type === 'class') {
            if (in_array($class_number, [9, 10], true)) {
                if (!in_array($group_name, ['Science', 'Commerce', 'Arts'], true)) {
                    throw new RuntimeException('Class 9–10-এর জন্য Science, Commerce অথবা Arts group নির্বাচন করুন।');
                }
            } else {
                $group_name = 'Common';
            }

            if ($update_id > 0) {
                $stmt = $pdo_result->prepare(
                    'UPDATE class_teachers
                     SET teacher_id = ?, class_name = ?, section_name = ?, group_name = ?
                     WHERE id = ?'
                );
                $stmt->execute([$teacher_id, $class_name, $section_name, $group_name, $update_id]);
                $success_message = "<div class='alert alert-success'>Class Teacher Updated Successfully!</div>";
            } else {
                $stmt = $pdo_result->prepare(
                    'INSERT INTO class_teachers (teacher_id, class_name, section_name, group_name)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$teacher_id, $class_name, $section_name, $group_name]);
                $success_message = "<div class='alert alert-success'>Class Teacher Assigned Successfully!</div>";
            }
        } else {
            if ($subject_id < 1) {
                throw new RuntimeException('Subject নির্বাচন করুন।');
            }

            if ($update_id > 0) {
                $stmt = $pdo_result->prepare(
                    'UPDATE subject_teachers
                     SET teacher_id = ?, class_name = ?, section_name = ?, subject_id = ?
                     WHERE id = ?'
                );
                $stmt->execute([$teacher_id, $class_name, $section_name, $subject_id, $update_id]);
                $success_message = "<div class='alert alert-success'>Subject Teacher Updated Successfully!</div>";
            } else {
                $stmt = $pdo_result->prepare(
                    'INSERT INTO subject_teachers (teacher_id, class_name, section_name, subject_id)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$teacher_id, $class_name, $section_name, $subject_id]);
                $success_message = "<div class='alert alert-success'>Subject Teacher Assigned Successfully!</div>";
            }
        }

        $_SESSION['assign_teacher_flash'] = $success_message;
        header('Location: assign_teacher.php');
        exit;
    } catch (Throwable $e) {
        $message = "<div class='alert alert-danger'>" . e($e->getMessage()) . '</div>';
    }
}

// Teachers
$teachers = [];
try {
    $stmt = $pdo_result->query("SELECT id, username FROM users WHERE role = 'teacher' ORDER BY username ASC");
    $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $teachers = $pdo_result->query('SELECT id, username FROM users ORDER BY username ASC')->fetchAll(PDO::FETCH_ASSOC);
}

$teacher_map = [];
foreach ($teachers as $teacher) {
    $teacher_map[(int)$teacher['id']] = $teacher['username'];
}

$classes = $pdo_att->query(
    'SELECT DISTINCT class FROM students WHERE class IS NOT NULL AND class <> "" ORDER BY CAST(class AS UNSIGNED), class'
)->fetchAll(PDO::FETCH_ASSOC);

$sections = $pdo_att->query(
    'SELECT DISTINCT section FROM students WHERE section IS NOT NULL AND section <> "" ORDER BY section'
)->fetchAll(PDO::FETCH_ASSOC);

$subjects = $pdo_result->query(
    'SELECT id, class_name, subject_name FROM subjects ORDER BY CAST(class_name AS UNSIGNED), id'
)->fetchAll(PDO::FETCH_ASSOC);

$selected_assignment_type = $edit_type !== '' ? $edit_type : (string)($_POST['assign_type'] ?? 'subject');
$selected_teacher = (string)($edit_data['teacher_id'] ?? $_POST['teacher_id'] ?? '');
$selected_class = (string)($edit_data['class_name'] ?? $_POST['class_name'] ?? '');
$selected_section = (string)($edit_data['section_name'] ?? $_POST['section_name'] ?? '');
$selected_subject = (string)($edit_data['subject_id'] ?? $_POST['subject_id'] ?? '');
$selected_group = normalizeGroup((string)($edit_data['group_name'] ?? $_POST['group_name'] ?? 'Common'));

// সব redirect/process শেষ হওয়ার পর header include করা হবে।
include __DIR__ . '/header.php';
?>

<div class="container mt-4 mb-5">
    <h3 class="text-gray-800 mb-4">শিক্ষক নিয়োগ প্যানেল</h3>
    <?= $message ?>

    <div class="card shadow">
        <div class="card-body bg-light">
            <form method="POST">
                <input type="hidden" name="update_id" value="<?= e($edit_data['id'] ?? '') ?>">

                <div class="mb-3">
                    <label class="form-label">নিয়োগের ধরন</label>
                    <select name="assign_type" id="assignment_type" class="form-control" required>
                        <option value="subject" <?= $selected_assignment_type === 'subject' ? 'selected' : '' ?>>Subject Teacher</option>
                        <option value="class" <?= $selected_assignment_type === 'class' ? 'selected' : '' ?>>Class Teacher</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">শিক্ষক নির্বাচন (Login ID সহ)</label>
                    <select name="teacher_id" class="form-control" required>
                        <option value="">Select Teacher</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?= e($teacher['id']) ?>" <?= $selected_teacher === (string)$teacher['id'] ? 'selected' : '' ?>>
                                <?= e($teacher['username']) ?> (Login ID: <?= e($teacher['id']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">ক্লাস</label>
                        <select name="class_name" id="class_name" class="form-control" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $classRow): ?>
                                <option value="<?= e($classRow['class']) ?>" <?= $selected_class === (string)$classRow['class'] ? 'selected' : '' ?>>
                                    <?= e($classRow['class']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">সেকশন</label>
                        <select name="section_name" class="form-control" required>
                            <option value="">Select Section</option>
                            <?php foreach ($sections as $sectionRow): ?>
                                <option value="<?= e($sectionRow['section']) ?>" <?= $selected_section === (string)$sectionRow['section'] ? 'selected' : '' ?>>
                                    <?= e($sectionRow['section']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3" id="group_div">
                    <label class="form-label">Class Group</label>
                    <select name="group_name" id="group_name" class="form-control">
                        <option value="Common" <?= $selected_group === 'Common' ? 'selected' : '' ?>>Common (Class 6–8)</option>
                        <option value="Science" <?= $selected_group === 'Science' ? 'selected' : '' ?>>Science</option>
                        <option value="Commerce" <?= $selected_group === 'Commerce' ? 'selected' : '' ?>>Commerce</option>
                        <option value="Arts" <?= $selected_group === 'Arts' ? 'selected' : '' ?>>Arts</option>
                    </select>
                    <small class="text-muted">Class 9–10-এর Class Teacher-এর জন্য group অবশ্যই নির্বাচন করুন।</small>
                </div>

                <div class="mb-3" id="subject_div">
                    <label class="form-label">বিষয়</label>
                    <select name="subject_id" class="form-control">
                        <option value="">Select Subject</option>
                        <?php foreach ($subjects as $subject): ?>
                            <option value="<?= e($subject['id']) ?>" <?= $selected_subject === (string)$subject['id'] ? 'selected' : '' ?>>
                                <?= e($subject['subject_name']) ?> (Class <?= e($subject['class_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" name="save_assignment" class="btn btn-primary w-100">Save</button>
            </form>
        </div>
    </div>

    <div class="card mt-4 shadow">
        <div class="card-header d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <span class="fw-bold">অ্যাসাইন করা শিক্ষকদের তালিকা</span>

            <div class="assignment-search-wrap">
                <div class="input-group">
                    <span class="input-group-text">🔎</span>
                    <input
                        type="search"
                        id="assignmentSearch"
                        class="form-control"
                        placeholder="Teacher, Login ID, Class, Section, Group বা Subject লিখুন"
                        autocomplete="off"
                    >
                    <button type="button" id="clearAssignmentSearch" class="btn btn-outline-secondary">
                        Clear
                    </button>
                </div>
                <small class="text-muted d-block mt-1">
                    পাওয়া গেছে: <strong id="assignmentResultCount">0</strong>টি assignment
                </small>
            </div>
        </div>

        <div class="card-body table-responsive">
            <table id="assignmentTable" class="table table-bordered text-center align-middle mb-0">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Teacher (Login ID)</th>
                        <th>Class</th>
                        <th>Sec</th>
                        <th>Group</th>
                        <th>Sub</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $class_teachers = $pdo_result->query(
                        'SELECT * FROM class_teachers ORDER BY id DESC'
                    )->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($class_teachers as $classTeacher):
                        $teacherName = $teacher_map[(int)$classTeacher['teacher_id']] ?? ('Unknown ID: ' . $classTeacher['teacher_id']);
                    ?>
                        <tr>
                            <td><span class="badge bg-success">CT</span></td>
                            <td><?= e($teacherName) ?></td>
                            <td><?= e($classTeacher['class_name']) ?></td>
                            <td><?= e($classTeacher['section_name']) ?></td>
                            <td><strong><?= e($classTeacher['group_name'] ?? 'Common') ?></strong></td>
                            <td>-</td>
                            <td>
                                <a href="assign_teacher.php?edit_id=<?= e($classTeacher['id']) ?>&type=class" class="btn btn-sm btn-warning me-1">Edit</a>
                                <a href="assign_teacher.php?delete_id=<?= e($classTeacher['id']) ?>&type=class" class="btn btn-sm btn-danger" onclick="return confirm('Delete this assignment?')">X</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php
                    $subject_teachers = $pdo_result->query(
                        'SELECT st.*, s.subject_name
                         FROM subject_teachers st
                         INNER JOIN subjects s ON st.subject_id = s.id
                         ORDER BY st.id DESC'
                    )->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($subject_teachers as $subjectTeacher):
                        $teacherName = $teacher_map[(int)$subjectTeacher['teacher_id']] ?? ('Unknown ID: ' . $subjectTeacher['teacher_id']);
                    ?>
                        <tr>
                            <td><span class="badge bg-primary">ST</span></td>
                            <td><?= e($teacherName) ?></td>
                            <td><?= e($subjectTeacher['class_name']) ?></td>
                            <td><?= e($subjectTeacher['section_name']) ?></td>
                            <td>-</td>
                            <td><?= e($subjectTeacher['subject_name']) ?></td>
                            <td>
                                <a href="assign_teacher.php?edit_id=<?= e($subjectTeacher['id']) ?>&type=subject" class="btn btn-sm btn-warning me-1">Edit</a>
                                <a href="assign_teacher.php?delete_id=<?= e($subjectTeacher['id']) ?>&type=subject" class="btn btn-sm btn-danger" onclick="return confirm('Delete this assignment?')">X</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <tr id="assignmentNoResultRow" style="display:none;">
                        <td colspan="7" class="py-4 text-muted">
                            কোনো assignment পাওয়া যায়নি।
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.assignment-search-wrap {
    width: min(100%, 650px);
}

#assignmentSearch {
    min-width: 280px;
}

.assignment-search-match {
    background-color: #fff8d6 !important;
}

@media (max-width: 767.98px) {
    .assignment-search-wrap,
    #assignmentSearch {
        width: 100%;
        min-width: 0;
    }
}
</style>

<script>
const assignmentType = document.getElementById('assignment_type');
const classSelect = document.getElementById('class_name');
const subjectDiv = document.getElementById('subject_div');
const groupDiv = document.getElementById('group_div');
const groupSelect = document.getElementById('group_name');

function getClassNumber(value) {
    const match = String(value || '').match(/\d+/);
    return match ? Number(match[0]) : 0;
}

function updateAssignmentFields() {
    const type = assignmentType.value;
    const classNumber = getClassNumber(classSelect.value);
    const isSeniorClassTeacher = type === 'class' && (classNumber === 9 || classNumber === 10);

    subjectDiv.style.display = type === 'subject' ? 'block' : 'none';
    groupDiv.style.display = type === 'class' ? 'block' : 'none';

    if (type === 'class' && !isSeniorClassTeacher) {
        groupSelect.value = 'Common';
    }
}

assignmentType.addEventListener('change', updateAssignmentFields);
classSelect.addEventListener('change', updateAssignmentFields);

// Assigned teacher list search
const assignmentSearch = document.getElementById('assignmentSearch');
const clearAssignmentSearch = document.getElementById('clearAssignmentSearch');
const assignmentResultCount = document.getElementById('assignmentResultCount');
const assignmentNoResultRow = document.getElementById('assignmentNoResultRow');
const assignmentRows = Array.from(
    document.querySelectorAll('#assignmentTable tbody tr')
).filter(row => row.id !== 'assignmentNoResultRow');

function normalizeSearchText(value) {
    return String(value || '')
        .toLocaleLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

function filterAssignments() {
    const query = normalizeSearchText(assignmentSearch.value);
    let visibleCount = 0;

    assignmentRows.forEach(row => {
        const rowText = normalizeSearchText(row.textContent);
        const matches = query === '' || rowText.includes(query);

        row.style.display = matches ? '' : 'none';
        row.classList.toggle('assignment-search-match', matches && query !== '');

        if (matches) {
            visibleCount++;
        }
    });

    assignmentResultCount.textContent = String(visibleCount);
    assignmentNoResultRow.style.display = visibleCount === 0 ? '' : 'none';
}

assignmentSearch.addEventListener('input', filterAssignments);

clearAssignmentSearch.addEventListener('click', function () {
    assignmentSearch.value = '';
    assignmentSearch.focus();
    filterAssignments();
});

window.addEventListener('load', function () {
    updateAssignmentFields();
    filterAssignments();
});
</script>

<?php include __DIR__ . '/footer.php'; ?>