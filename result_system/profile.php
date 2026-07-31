<?php
// File: result_system/profile.php

declare(strict_types=1);

require_once __DIR__ . '/auth_helper.php';
authStartSession();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_config.php';

$userId = (int) $_SESSION['user_id'];
$role = (string) ($_SESSION['user_type'] ?? 'teacher');
$profileMessage = '';
$passwordMessage = '';

function profileLoadUser(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, full_name, username, email, mobile, password, role, status
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($user) ? $user : [];
}

$user = profileLoadUser($pdo_result, $userId);

if (!$user || (int) $user['status'] !== 1) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) {
        $profileMessage = '<div class="alert alert-danger">Security token invalid। Page reload করে আবার চেষ্টা করুন।</div>';
    } elseif (isset($_POST['update_profile'])) {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $mobile = authNormalizeMobile((string) ($_POST['mobile'] ?? ''));
        $currentPassword = (string) ($_POST['current_password'] ?? '');

        try {
            if ($fullName === '') {
                throw new RuntimeException('Full name লিখুন।');
            }

            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                throw new RuntimeException('Login ID ৩–৫০ অক্ষরের হবে এবং শুধু letter, number, dot, underscore, hyphen ব্যবহার করুন।');
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('সঠিক email address লিখুন।');
            }

            if (!authValidMobile($mobile)) {
                throw new RuntimeException('Mobile number ১০–১৫ digit হতে হবে। Country code ব্যবহার করা যাবে।');
            }

            if ($email === '' && $mobile === '') {
                throw new RuntimeException('Password recovery-এর জন্য অন্তত Email অথবা Mobile দিন।');
            }

            if (!authVerifyPassword($currentPassword, (string) $user['password'])) {
                throw new RuntimeException('বর্তমান password সঠিক নয়।');
            }

            $checkUsername = $pdo_result->prepare(
                'SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1'
            );
            $checkUsername->execute([$username, $userId]);
            if ($checkUsername->fetch()) {
                throw new RuntimeException('এই Login ID অন্য account ব্যবহার করছে।');
            }

            if ($email !== '') {
                $checkEmail = $pdo_result->prepare(
                    'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1'
                );
                $checkEmail->execute([$email, $userId]);
                if ($checkEmail->fetch()) {
                    throw new RuntimeException('এই Email অন্য account ব্যবহার করছে।');
                }
            }

            if ($mobile !== '') {
                $checkMobile = $pdo_result->prepare(
                    'SELECT id FROM users WHERE mobile = ? AND id <> ? LIMIT 1'
                );
                $checkMobile->execute([$mobile, $userId]);
                if ($checkMobile->fetch()) {
                    throw new RuntimeException('এই Mobile number অন্য account ব্যবহার করছে।');
                }
            }

            $stmt = $pdo_result->prepare(
                'UPDATE users
                 SET full_name = ?, username = ?, email = ?, mobile = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $fullName,
                $username,
                $email !== '' ? $email : null,
                $mobile !== '' ? $mobile : null,
                $userId,
            ]);

            authUpgradeLegacyPassword(
                $pdo_result,
                $userId,
                $currentPassword,
                (string) $user['password']
            );

            $_SESSION['username'] = $username;
            $_SESSION['full_name'] = $fullName;
            session_regenerate_id(true);

            $profileMessage = '<div class="alert alert-success">Profile সফলভাবে update হয়েছে।</div>';
            $user = profileLoadUser($pdo_result, $userId);
        } catch (Throwable $e) {
            $profileMessage = '<div class="alert alert-danger">' . authEscape($e->getMessage()) . '</div>';
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        try {
            if (!authVerifyPassword($currentPassword, (string) $user['password'])) {
                throw new RuntimeException('বর্তমান password সঠিক নয়।');
            }

            if (strlen($newPassword) < 8) {
                throw new RuntimeException('নতুন password কমপক্ষে ৮ অক্ষরের হতে হবে।');
            }

            if (!preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
                throw new RuntimeException('নতুন password-এ অন্তত একটি letter ও একটি number দিন।');
            }

            if ($newPassword !== $confirmPassword) {
                throw new RuntimeException('নতুন password এবং confirm password মিলছে না।');
            }

            if (authVerifyPassword($newPassword, (string) $user['password'])) {
                throw new RuntimeException('নতুন password পুরোনো password-এর মতো হতে পারবে না।');
            }

            $stmt = $pdo_result->prepare(
                'UPDATE users
                 SET password = ?, password_changed_at = NOW()
                 WHERE id = ?'
            );
            $stmt->execute([authHashPassword($newPassword), $userId]);

            $pdo_result->prepare(
                'UPDATE password_reset_codes SET used_at = NOW()
                 WHERE user_id = ? AND used_at IS NULL'
            )->execute([$userId]);

            session_regenerate_id(true);
            $passwordMessage = '<div class="alert alert-success">Password সফলভাবে পরিবর্তন হয়েছে।</div>';
            $user = profileLoadUser($pdo_result, $userId);
        } catch (Throwable $e) {
            $passwordMessage = '<div class="alert alert-danger">' . authEscape($e->getMessage()) . '</div>';
        }
    }
}

if ($role === 'admin') {
    require __DIR__ . '/header.php';
} else {
    require __DIR__ . '/header_teacher.php';
}
?>

<style>
.profile-hero {
    background: linear-gradient(135deg, #1a73e8, #4e73df);
    color: #fff;
    border-radius: 18px;
}
.profile-avatar {
    width: 86px;
    height: 86px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .2);
    display: grid;
    place-items: center;
    font-size: 38px;
    border: 2px solid rgba(255, 255, 255, .45);
}
.profile-card {
    border: 0;
    border-radius: 16px;
}
.readonly-id {
    background: #eef2f7 !important;
}
</style>

<div class="container py-4 mb-5">
    <div class="profile-hero shadow-sm p-4 mb-4">
        <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
            <div class="profile-avatar"><i class="fas fa-user"></i></div>
            <div>
                <h3 class="fw-bold mb-1"><?php echo authEscape($user['full_name'] ?: $user['username']); ?></h3>
                <div>Login ID: <strong><?php echo authEscape($user['username']); ?></strong></div>
                <small class="opacity-75">Role: <?php echo authEscape(ucfirst((string) $user['role'])); ?></small>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card profile-card shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="fas fa-id-card text-primary me-2"></i>Profile Information</h5>
                </div>
                <div class="card-body p-4">
                    <?php echo $profileMessage; ?>

                    <form method="post" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Account Number</label>
                            <input type="text" class="form-control readonly-id" value="<?php echo (int) $user['id']; ?>" readonly>
                            <small class="text-muted">এই database number পরিবর্তন করা যাবে না।</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Full Name</label>
                            <input type="text" name="full_name" class="form-control" maxlength="100" required
                                   value="<?php echo authEscape($user['full_name']); ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Login ID / Username</label>
                            <input type="text" name="username" class="form-control" maxlength="50" required
                                   value="<?php echo authEscape($user['username']); ?>">
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Email</label>
                                <input type="email" name="email" class="form-control" maxlength="190"
                                       value="<?php echo authEscape($user['email']); ?>"
                                       placeholder="teacher@example.com">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Mobile</label>
                                <input type="text" name="mobile" class="form-control" maxlength="20"
                                       value="<?php echo authEscape($user['mobile']); ?>"
                                       placeholder="017XXXXXXXX বা +88017XXXXXXXX">
                            </div>
                        </div>

                        <div class="mt-3 mb-3">
                            <label class="form-label fw-bold">বর্তমান Password</label>
                            <input type="password" name="current_password" class="form-control" required
                                   autocomplete="current-password"
                                   placeholder="Profile update নিশ্চিত করতে password দিন">
                        </div>

                        <button type="submit" name="update_profile" class="btn btn-primary fw-bold px-4">
                            <i class="fas fa-save me-1"></i> Profile Update
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card profile-card shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="fas fa-key text-warning me-2"></i>Change Password</h5>
                </div>
                <div class="card-body p-4">
                    <?php echo $passwordMessage; ?>

                    <form method="post" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?php echo authEscape(authCsrfToken()); ?>">

                        <div class="mb-3">
                            <label class="form-label fw-bold">বর্তমান Password</label>
                            <input type="password" name="current_password" class="form-control" required
                                   autocomplete="current-password">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">নতুন Password</label>
                            <input type="password" name="new_password" class="form-control" required minlength="8"
                                   autocomplete="new-password">
                            <small class="text-muted">কমপক্ষে ৮ অক্ষর; letter ও number থাকতে হবে।</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" required minlength="8"
                                   autocomplete="new-password">
                        </div>

                        <button type="submit" name="change_password" class="btn btn-warning fw-bold px-4">
                            <i class="fas fa-lock me-1"></i> Password Change
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
if ($role === 'admin') {
    require __DIR__ . '/footer.php';
} else {
    require __DIR__ . '/footer_teacher.php';
}
?>
