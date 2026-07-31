<?php
// File: result_system/manage_teachers.php

declare(strict_types=1);

require_once __DIR__ . '/auth_helper.php';
authStartSession();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['user_type'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access Denied');
}

require_once __DIR__ . '/db_config.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Security token invalid। Page reload করে আবার চেষ্টা করুন।');
        }

        if (isset($_POST['save_teacher'])) {
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $mobile = authNormalizeMobile((string) ($_POST['mobile'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if ($fullName === '') {
                throw new RuntimeException('Full name লিখুন।');
            }

            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                throw new RuntimeException('Login ID ৩–৫০ অক্ষরের হবে এবং শুধু letter, number, dot, underscore, hyphen ব্যবহার করুন।');
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('সঠিক email লিখুন।');
            }

            if (!authValidMobile($mobile)) {
                throw new RuntimeException('Mobile number ১০–১৫ digit হতে হবে।');
            }

            $check = $pdo_result->prepare(
                'SELECT id FROM users
                 WHERE id <> ?
                   AND (username = ?
                        OR (? <> "" AND email = ?)
                        OR (? <> "" AND mobile = ?))
                 LIMIT 1'
            );
            $check->execute([
                $teacherId,
                $username,
                $email,
                $email,
                $mobile,
                $mobile,
            ]);

            if ($check->fetch()) {
                throw new RuntimeException('Login ID, Email অথবা Mobile অন্য account ব্যবহার করছে।');
            }

            if ($teacherId === 0) {
                if (strlen($password) < 8) {
                    throw new RuntimeException('নতুন teacher-এর password কমপক্ষে ৮ অক্ষরের হতে হবে।');
                }

                if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
                    throw new RuntimeException('Password-এ অন্তত একটি letter ও একটি number দিন।');
                }

                $stmt = $pdo_result->prepare(
                    "INSERT INTO users
                     (full_name, username, email, mobile, password, password_changed_at, role, teacher_id, status)
                     VALUES (?, ?, ?, ?, ?, NOW(), 'teacher', 0, 1)"
                );
                $stmt->execute([
                    $fullName,
                    $username,
                    $email !== '' ? $email : null,
                    $mobile !== '' ? $mobile : null,
                    authHashPassword($password),
                ]);

                $message = '<div class="alert alert-success">নতুন teacher account তৈরি হয়েছে।</div>';
            } else {
                $existing = $pdo_result->prepare(
                    "SELECT id FROM users WHERE id = ? AND role = 'teacher' LIMIT 1"
                );
                $existing->execute([$teacherId]);
                if (!$existing->fetch()) {
                    throw new RuntimeException('Teacher account পাওয়া যায়নি।');
                }

                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new RuntimeException('নতুন password কমপক্ষে ৮ অক্ষরের হতে হবে।');
                    }

                    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
                        throw new RuntimeException('Password-এ অন্তত একটি letter ও একটি number দিন।');
                    }

                    $stmt = $pdo_result->prepare(
                        'UPDATE users
                         SET full_name = ?, username = ?, email = ?, mobile = ?,
                             password = ?, password_changed_at = NOW()
                         WHERE id = ? AND role = "teacher"'
                    );
                    $stmt->execute([
                        $fullName,
                        $username,
                        $email !== '' ? $email : null,
                        $mobile !== '' ? $mobile : null,
                        authHashPassword($password),
                        $teacherId,
                    ]);
                } else {
                    $stmt = $pdo_result->prepare(
                        'UPDATE users
                         SET full_name = ?, username = ?, email = ?, mobile = ?
                         WHERE id = ? AND role = "teacher"'
                    );
                    $stmt->execute([
                        $fullName,
                        $username,
                        $email !== '' ? $email : null,
                        $mobile !== '' ? $mobile : null,
                        $teacherId,
                    ]);
                }

                $message = '<div class="alert alert-success">Teacher information update হয়েছে।</div>';
            }
        } elseif (isset($_POST['toggle_status'])) {
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $status = (int) ($_POST['status'] ?? 0) === 1 ? 1 : 0;

            $stmt = $pdo_result->prepare(
                "UPDATE users SET status = ? WHERE id = ? AND role = 'teacher'"
            );
            $stmt->execute([$status, $teacherId]);
            $message = '<div class="alert alert-info">Teacher status পরিবর্তন হয়েছে।</div>';
        } elseif (isset($_POST['delete_teacher'])) {
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);

            $assignmentCheck = $pdo_result->prepare(
                'SELECT
                    (SELECT COUNT(*) FROM class_teachers WHERE teacher_id = ?) +
                    (SELECT COUNT(*) FROM subject_teachers WHERE teacher_id = ?) AS total_assignments'
            );
            $assignmentCheck->execute([$teacherId, $teacherId]);

            if ((int) $assignmentCheck->fetchColumn() > 0) {
                throw new RuntimeException('এই teacher-এর assignment আছে। আগে assignment delete করুন।');
            }

            $stmt = $pdo_result->prepare(
                "DELETE FROM users WHERE id = ? AND role = 'teacher'"
            );
            $stmt->execute([$teacherId]);
            $message = '<div class="alert alert-warning">Teacher account delete হয়েছে।</div>';
        }
    } catch (Throwable $e) {
        $message = '<div class="alert alert-danger">' . authEscape($e->getMessage()) . '</div>';
    }
}

$stmt = $pdo_result->query(
    "SELECT id, full_name, username, email, mobile, status
     FROM users
     WHERE role = 'teacher'
     ORDER BY id DESC"
);
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/header.php';
?>

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="text-primary"><i class="fas fa-chalkboard-teacher me-2"></i>Teacher Management</h3>
        <button class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#teacherModal" onclick="clearTeacherForm()">
            <i class="fas fa-plus-circle me-1"></i> New Teacher
        </button>
    </div>

    <?php echo $message; ?>

    <div class="card shadow border-0">
        <div class="card-body">
            <div class="mb-3">
                <input type="search" id="teacherSearch" class="form-control"
                       placeholder="Name, Login ID, Email অথবা Mobile দিয়ে search করুন">
            </div>

            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle text-center" id="teacherTable">
                    <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Login ID</th>
                        <th>Email</th>
                        <th>Mobile</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$teachers): ?>
                        <tr><td colspan="7" class="text-danger fw-bold">কোনো teacher পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>

                    <?php foreach ($teachers as $teacher): ?>
                        <tr>
                            <td><?php echo (int) $teacher['id']; ?></td>
                            <td class="fw-bold text-start"><?php echo authEscape($teacher['full_name']); ?></td>
                            <td><?php echo authEscape($teacher['username']); ?></td>
                            <td><?php echo authEscape($teacher['email'] ?: '-'); ?></td>
                            <td><?php echo authEscape($teacher['mobile'] ?: '-'); ?></td>
                            <td>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">
                                    <input type="hidden" name="teacher_id" value="<?php echo (int) $teacher['id']; ?>">
                                    <input type="hidden" name="status" value="<?php echo ((int) $teacher['status'] === 1) ? 0 : 1; ?>">
                                    <button type="submit" name="toggle_status"
                                            class="badge border-0 <?php echo ((int) $teacher['status'] === 1) ? 'bg-success' : 'bg-secondary'; ?>">
                                        <?php echo ((int) $teacher['status'] === 1) ? 'Active' : 'Inactive'; ?>
                                    </button>
                                </form>
                            </td>
                            <td class="text-nowrap">
                                <button class="btn btn-sm btn-info text-white"
                                        data-id="<?php echo (int) $teacher['id']; ?>"
                                        data-name="<?php echo authEscape($teacher['full_name']); ?>"
                                        data-username="<?php echo authEscape($teacher['username']); ?>"
                                        data-email="<?php echo authEscape($teacher['email']); ?>"
                                        data-mobile="<?php echo authEscape($teacher['mobile']); ?>"
                                        onclick="editTeacher(this)">
                                    <i class="fas fa-edit"></i>
                                </button>

                                <form method="post" class="d-inline" onsubmit="return confirm('Teacher account delete করবেন?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">
                                    <input type="hidden" name="teacher_id" value="<?php echo (int) $teacher['id']; ?>">
                                    <button type="submit" name="delete_teacher" class="btn btn-sm btn-danger">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="teacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">
            <input type="hidden" name="teacher_id" id="teacher_id">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="modalTitle">New Teacher</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Full Name</label>
                        <input type="text" name="full_name" id="full_name" class="form-control" maxlength="100" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Login ID / Username</label>
                        <input type="text" name="username" id="username" class="form-control" maxlength="50" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Email</label>
                        <input type="email" name="email" id="email" class="form-control" maxlength="190">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Mobile</label>
                        <input type="text" name="mobile" id="mobile" class="form-control" maxlength="20">
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-bold">Password</label>
                        <input type="password" name="password" id="password" class="form-control" minlength="8" autocomplete="new-password">
                        <small id="passwordHelp" class="text-muted">New teacher-এর জন্য password required। Edit করলে blank রাখলে password পরিবর্তন হবে না।</small>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" name="save_teacher" class="btn btn-success fw-bold">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function clearTeacherForm() {
    document.getElementById('teacher_id').value = '';
    document.getElementById('full_name').value = '';
    document.getElementById('username').value = '';
    document.getElementById('email').value = '';
    document.getElementById('mobile').value = '';
    document.getElementById('password').value = '';
    document.getElementById('password').required = true;
    document.getElementById('modalTitle').textContent = 'New Teacher';
}

function editTeacher(button) {
    document.getElementById('teacher_id').value = button.dataset.id || '';
    document.getElementById('full_name').value = button.dataset.name || '';
    document.getElementById('username').value = button.dataset.username || '';
    document.getElementById('email').value = button.dataset.email || '';
    document.getElementById('mobile').value = button.dataset.mobile || '';
    document.getElementById('password').value = '';
    document.getElementById('password').required = false;
    document.getElementById('modalTitle').textContent = 'Edit Teacher';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('teacherModal')).show();
}

document.getElementById('teacherSearch').addEventListener('input', function () {
    const query = this.value.toLowerCase().trim();
    document.querySelectorAll('#teacherTable tbody tr').forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
});
</script>

<?php require __DIR__ . '/footer.php'; ?>
