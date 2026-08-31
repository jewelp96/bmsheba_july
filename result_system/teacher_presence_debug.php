<?php
// File: result_system/teacher_presence_debug.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db_config.php';

function dbgEsc($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$sessionValues = [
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
        ?? null,
];

$dbName =
    (string)$pdo_result
        ->query(
            "SELECT DATABASE()"
        )
        ->fetchColumn();

$idMatches = [];

foreach (
    [
        'user_id',
        'teacher_id'
    ] as $key
) {
    if (
        isset($_SESSION[$key])
        && is_numeric($_SESSION[$key])
    ) {
        $stmt =
            $pdo_result->prepare(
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
            (int)$_SESSION[$key]
        ]);

        $idMatches[$key] =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            )
            ?: 'NO MATCH';
    }
}

$usernameMatch =
    'NO MATCH';

if (!empty($_SESSION['username'])) {
    $stmt =
        $pdo_result->prepare(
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
        (string)$_SESSION['username']
    ]);

    $usernameMatch =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        )
        ?: 'NO MATCH';
}
?>

<!doctype html>
<html lang="bn">

<head>
    <meta charset="utf-8">
    <title>Teacher Presence Debug V5</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f5f7fb;
            padding: 30px;
        }

        .box {
            max-width: 900px;
            margin: auto;
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            box-shadow:
                0 3px 15px
                rgba(0,0,0,.1);
        }

        pre {
            background: #111;
            color: #7CFC00;
            padding: 15px;
            border-radius: 8px;
            overflow: auto;
        }

        button {
            padding: 11px 20px;
            border: 0;
            background: #198754;
            color: #fff;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }
    </style>
</head>

<body>

<div class="box">

    <h2>
        Teacher Presence Debug V5
    </h2>

    <p>
        Result Database:
        <strong><?php echo dbgEsc($dbName); ?></strong>
    </p>

    <h3>Session Values</h3>

    <pre><?php
echo dbgEsc(
    print_r(
        $sessionValues,
        true
    )
);
?></pre>

    <h3>users.id Match</h3>

    <pre><?php
echo dbgEsc(
    print_r(
        $idMatches,
        true
    )
);
?></pre>

    <h3>users.username Match</h3>

    <pre><?php
echo dbgEsc(
    print_r(
        $usernameMatch,
        true
    )
);
?></pre>

    <button onclick="testHeartbeat()">
        Test Heartbeat
    </button>

    <pre id="result">
Waiting...
    </pre>

</div>

<script>
async function testHeartbeat() {
    const result =
        document.getElementById(
            'result'
        );

    result.textContent =
        'Testing...';

    try {
        const response =
            await fetch(
                'teacher_presence_ping.php',
                {
                    method:
                        'POST',

                    credentials:
                        'same-origin',

                    headers: {
                        'Content-Type':
                            'application/x-www-form-urlencoded; charset=UTF-8'
                    },

                    body:
                        new URLSearchParams({
                            current_page:
                                'mark_entry_subject.php',

                            page_label:
                                'Subject Teacher Mark Entry',

                            class_name:
                                'TEST',

                            section_name:
                                'TEST',

                            subject_name:
                                'TEST'
                        }).toString()
                }
            );

        result.textContent =
            await response.text();

    } catch (error) {
        result.textContent =
            String(error);
    }
}
</script>

</body>
</html>