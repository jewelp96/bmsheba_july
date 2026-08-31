<?php
// File: result_system/teacher_presence_ping.php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/db_config.php';

function tpText($value, int $max = 190): string
{
    $value = trim((string)$value);

    if (function_exists('mb_substr')) {
        return mb_substr(
            $value,
            0,
            $max,
            'UTF-8'
        );
    }

    return substr(
        $value,
        0,
        $max
    );
}

function tpEnsureTable(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS teacher_presence (
            user_id INT NOT NULL,
            username VARCHAR(100) DEFAULT NULL,
            full_name VARCHAR(190) DEFAULT NULL,
            current_page VARCHAR(190) DEFAULT NULL,
            page_label VARCHAR(190) DEFAULT NULL,
            exam_name VARCHAR(190) DEFAULT NULL,
            class_name VARCHAR(100) DEFAULT NULL,
            section_name VARCHAR(100) DEFAULT NULL,
            subject_name VARCHAR(190) DEFAULT NULL,
            ip_address VARCHAR(64) DEFAULT NULL,
            last_seen DATETIME NOT NULL,
            first_seen DATETIME NOT NULL,
            PRIMARY KEY (user_id),
            KEY idx_teacher_presence_last_seen (last_seen)
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci"
    );
}

function tpResolveTeacher(PDO $pdo): ?array
{
    /*
     * 1) USERNAME FIRST
     */
    $username =
        trim(
            (string)(
                $_SESSION['username']
                ?? ''
            )
        );

    if ($username !== '') {
        $stmt =
            $pdo->prepare(
                "SELECT
                    id,
                    username,
                    full_name,
                    role,
                    status
                 FROM users
                 WHERE LOWER(TRIM(username))
                     = LOWER(TRIM(?))
                 LIMIT 1"
            );

        $stmt->execute([
            $username
        ]);

        $user =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );

        if ($user) {
            return $user;
        }
    }

    /*
     * 2) TEACHER_ID SECOND
     */
    if (
        isset($_SESSION['teacher_id'])
        && is_numeric($_SESSION['teacher_id'])
        && (int)$_SESSION['teacher_id'] > 0
    ) {
        $stmt =
            $pdo->prepare(
                "SELECT
                    id,
                    username,
                    full_name,
                    role,
                    status
                 FROM users
                 WHERE id = ?
                 LIMIT 1"
            );

        $stmt->execute([
            (int)$_SESSION['teacher_id']
        ]);

        $user =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );

        if ($user) {
            return $user;
        }
    }

    /*
     * 3) USER_ID LAST FALLBACK
     */
    if (
        isset($_SESSION['user_id'])
        && is_numeric($_SESSION['user_id'])
        && (int)$_SESSION['user_id'] > 0
    ) {
        $stmt =
            $pdo->prepare(
                "SELECT
                    id,
                    username,
                    full_name,
                    role,
                    status
                 FROM users
                 WHERE id = ?
                 LIMIT 1"
            );

        $stmt->execute([
            (int)$_SESSION['user_id']
        ]);

        $user =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );

        if ($user) {
            return $user;
        }
    }

    return null;
}

try {
    $allowedPages = [
        'mark_entry_subject.php',
        'mark_entry_class_teacher.php'
    ];

    $currentPage =
        strtolower(
            trim(
                (string)(
                    $_POST['current_page']
                    ?? ''
                )
            )
        );

    if (
        !in_array(
            $currentPage,
            $allowedPages,
            true
        )
    ) {
        echo json_encode([
            'ok' => true,
            'tracked' => false,
            'reason' => 'Not a teacher mark-entry page',
            'current_page' => $currentPage
        ]);

        exit;
    }

    tpEnsureTable(
        $pdo_result
    );

    $teacher =
        tpResolveTeacher(
            $pdo_result
        );

    if (!$teacher) {
        echo json_encode([
            'ok' => true,
            'tracked' => false,
            'reason' =>
                'teacher_id / username could not be matched to a teacher account',
            'session_summary' => [
                'user_id' =>
                    $_SESSION['user_id']
                    ?? null,

                'teacher_id' =>
                    $_SESSION['teacher_id']
                    ?? null,

                'username' =>
                    $_SESSION['username']
                    ?? null,

                'full_name' =>
                    $_SESSION['full_name']
                    ?? null,

                'user_type' =>
                    $_SESSION['user_type']
                    ?? null
            ]
        ]);

        exit;
    }

    $sql =
        "INSERT INTO teacher_presence
        (
            user_id,
            username,
            full_name,
            current_page,
            page_label,
            exam_name,
            class_name,
            section_name,
            subject_name,
            ip_address,
            last_seen,
            first_seen
        )
        VALUES
        (
            :user_id,
            :username,
            :full_name,
            :current_page,
            :page_label,
            :exam_name,
            :class_name,
            :section_name,
            :subject_name,
            :ip_address,
            NOW(),
            NOW()
        )
        ON DUPLICATE KEY UPDATE
            username = VALUES(username),
            full_name = VALUES(full_name),
            current_page = VALUES(current_page),
            page_label = VALUES(page_label),
            exam_name = VALUES(exam_name),
            class_name = VALUES(class_name),
            section_name = VALUES(section_name),
            subject_name = VALUES(subject_name),
            ip_address = VALUES(ip_address),
            last_seen = NOW()";

    $stmt =
        $pdo_result->prepare(
            $sql
        );

    $stmt->execute([
        ':user_id' =>
            (int)$teacher['id'],

        ':username' =>
            tpText(
                $teacher['username']
                ?? '',
                100
            ) ?: null,

        ':full_name' =>
            tpText(
                $teacher['full_name']
                ?? '',
                190
            ) ?: null,

        ':current_page' =>
            tpText(
                $_POST['current_page']
                ?? '',
                190
            ) ?: null,

        ':page_label' =>
            tpText(
                $_POST['page_label']
                ?? '',
                190
            ) ?: null,

        ':exam_name' =>
            tpText(
                $_POST['exam_name']
                ?? '',
                190
            ) ?: null,

        ':class_name' =>
            tpText(
                $_POST['class_name']
                ?? '',
                100
            ) ?: null,

        ':section_name' =>
            tpText(
                $_POST['section_name']
                ?? '',
                100
            ) ?: null,

        ':subject_name' =>
            tpText(
                $_POST['subject_name']
                ?? '',
                190
            ) ?: null,

        ':ip_address' =>
            tpText(
                $_SERVER['REMOTE_ADDR']
                ?? '',
                64
            ) ?: null,
    ]);

    echo json_encode([
        'ok' => true,
        'tracked' => true,
        'teacher_id' =>
            (int)$teacher['id'],
        'username' =>
            (string)(
                $teacher['username']
                ?? ''
            ),
        'current_page' =>
            (string)(
                $_POST['current_page']
                ?? ''
            ),
        'last_seen' =>
            date(
                'Y-m-d H:i:s'
            )
    ]);

} catch (Throwable $e) {
    http_response_code(500);

    error_log(
        'Teacher Presence Error: '
        . $e->getMessage()
    );

    echo json_encode([
        'ok' => false,
        'tracked' => false,
        'message' =>
            $e->getMessage()
    ]);
}
