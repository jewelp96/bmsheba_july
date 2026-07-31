<?php
// File: result_system/result_global_lock.php

if (!function_exists('getResultGlobalControl')) {
    function getResultGlobalControl(PDO $pdoResult): array
    {
        $default = [
            'ct_status'   => 'open',
            'st_status'   => 'open',
            'lock_message' => 'Time is over. Please contact your admin.',
        ];

        try {
            $stmt = $pdoResult->query(
                "SELECT ct_status, st_status, lock_message
                 FROM result_global_control
                 WHERE id = 1
                 LIMIT 1"
            );

            $control = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$control) {
                return $default;
            }

            return [
                'ct_status' => in_array(
                    $control['ct_status'] ?? '',
                    ['open', 'closed'],
                    true
                ) ? $control['ct_status'] : 'open',

                'st_status' => in_array(
                    $control['st_status'] ?? '',
                    ['open', 'closed'],
                    true
                ) ? $control['st_status'] : 'open',

                'lock_message' => trim(
                    (string)($control['lock_message'] ?? '')
                ) !== ''
                    ? trim((string)$control['lock_message'])
                    : $default['lock_message'],
            ];
        } catch (Throwable $e) {
            error_log(
                'Global result control error: ' . $e->getMessage()
            );

            return $default;
        }
    }
}

if (!function_exists('renderGlobalMarkLock')) {
    function renderGlobalMarkLock(
        string $message,
        string $panelName
    ): string {
        $safeMessage = htmlspecialchars(
            $message,
            ENT_QUOTES,
            'UTF-8'
        );

        $safePanel = htmlspecialchars(
            $panelName,
            ENT_QUOTES,
            'UTF-8'
        );

        return "
            <div class='container mt-5 mb-5'>
                <div class='alert alert-danger text-center shadow p-5'>
                    <h2 class='text-danger fw-bold'>
                        <i class='fas fa-lock'></i>
                        Mark Entry Closed
                    </h2>

                    <p class='lead mb-2'>
                        {$safeMessage}
                    </p>

                    <p class='mb-4 text-muted'>
                        {$safePanel} is currently locked by admin.
                    </p>

                    <a
                        href='teacher_dashboard.php'
                        class='btn btn-dark'
                    >
                        ড্যাশবোর্ড
                    </a>
                </div>
            </div>
        ";
    }
}