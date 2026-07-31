<?php
// File: result_system/auth_helper.php

declare(strict_types=1);

function authStartSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function authCsrfToken(): string
{
    authStartSession();

    if (empty($_SESSION['auth_csrf_token'])) {
        $_SESSION['auth_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['auth_csrf_token'];
}

function authVerifyCsrf(?string $token): bool
{
    authStartSession();

    return is_string($token)
        && !empty($_SESSION['auth_csrf_token'])
        && hash_equals($_SESSION['auth_csrf_token'], $token);
}

function authPasswordIsHash(string $storedPassword): bool
{
    $info = password_get_info($storedPassword);
    return isset($info['algoName']) && $info['algoName'] !== 'unknown';
}

function authVerifyPassword(string $plainPassword, string $storedPassword): bool
{
    if (authPasswordIsHash($storedPassword)) {
        return password_verify($plainPassword, $storedPassword);
    }

    // পুরোনো plain-text password account-এর backward compatibility।
    return hash_equals($storedPassword, $plainPassword);
}

function authHashPassword(string $plainPassword): string
{
    return password_hash($plainPassword, PASSWORD_DEFAULT);
}

function authUpgradeLegacyPassword(
    PDO $pdo,
    int $userId,
    string $plainPassword,
    string $storedPassword
): void {
    if (authPasswordIsHash($storedPassword)) {
        if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
            $stmt = $pdo->prepare(
                'UPDATE users SET password = ?, password_changed_at = NOW() WHERE id = ?'
            );
            $stmt->execute([authHashPassword($plainPassword), $userId]);
        }
        return;
    }

    $stmt = $pdo->prepare(
        'UPDATE users SET password = ?, password_changed_at = NOW() WHERE id = ?'
    );
    $stmt->execute([authHashPassword($plainPassword), $userId]);
}

function authNormalizeMobile(string $mobile): string
{
    $mobile = trim($mobile);
    $hasPlus = str_starts_with($mobile, '+');
    $digits = preg_replace('/\D+/', '', $mobile) ?? '';

    if ($digits === '') {
        return '';
    }

    return $hasPlus ? '+' . $digits : $digits;
}

function authValidMobile(string $mobile): bool
{
    if ($mobile === '') {
        return true;
    }

    return (bool) preg_match('/^\+?[0-9]{10,15}$/', $mobile);
}

function authMaskEmail(string $email): string
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return '';
    }

    [$name, $domain] = explode('@', $email, 2);
    $visible = mb_substr($name, 0, min(2, mb_strlen($name)));

    return $visible . str_repeat('*', max(2, mb_strlen($name) - 2)) . '@' . $domain;
}

function authMaskMobile(string $mobile): string
{
    $mobile = authNormalizeMobile($mobile);
    $length = strlen($mobile);

    if ($length <= 4) {
        return str_repeat('*', $length);
    }

    return str_repeat('*', max(0, $length - 4)) . substr($mobile, -4);
}

function authClientIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function authIsLocalhost(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $host = explode(':', $host)[0];

    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function authEscape(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
