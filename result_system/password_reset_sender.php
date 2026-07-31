<?php
// File: result_system/password_reset_sender.php

declare(strict_types=1);

require_once __DIR__ . '/sms_gateway_helper.php';

/**
 * Password reset code পাঠায়।
 *
 * Return:
 * [
 *   'success' => bool,
 *   'message' => string,
 *   'debug_code' => string|null
 * ]
 */
function sendPasswordResetCode(
    string $channel,
    string $destination,
    string $username,
    string $code
): array {
    $validMinutes = 10;

    // ASCII ও সংক্ষিপ্ত রাখা হয়েছে।
    $message = "BMUSC OTP: {$code}. "
        . "Login ID: {$username}. "
        . "Valid {$validMinutes} minutes. "
        . "Do not share.";

    /*
     * Local/XAMPP testing:
     * real SMS charge হবে না; OTP screen-এ দেখাবে।
     */
    if (
        function_exists('authIsLocalhost') &&
        authIsLocalhost()
    ) {
        return [
            'success' => true,
            'message' =>
                'Local testing mode: reset code তৈরি হয়েছে।',
            'debug_code' => $code,
        ];
    }

    if ($channel === 'email') {
        $subject =
            'BM Union School Password Reset Code';

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'From: BM Union School Result System '
                . '<no-reply@bmusc.edu.bd>',
        ];

        $sent = @mail(
            $destination,
            $subject,
            $message,
            implode("\r\n", $headers)
        );

        return [
            'success' => $sent,
            'message' => $sent
                ? 'Reset code email-এ পাঠানো হয়েছে।'
                : 'Email পাঠানো যায়নি। '
                    . 'cPanel mail configuration পরীক্ষা করুন।',
            'debug_code' => null,
        ];
    }

    if ($channel === 'mobile') {
        global $pdo_result;

        if (
            !isset($pdo_result) ||
            !($pdo_result instanceof PDO)
        ) {
            return [
                'success' => false,
                'message' =>
                    'SMS database connection পাওয়া যায়নি।',
                'debug_code' => null,
            ];
        }

        smsGatewayEnsureTables($pdo_result);

        $sendResult = automasSendSms(
            $pdo_result,
            $destination,
            $message,
            'password_reset'
        );

        return [
            'success' =>
                !empty($sendResult['success']),
            'message' =>
                !empty($sendResult['success'])
                    ? 'OTP registered mobile-এ পাঠানো হয়েছে।'
                    : (string)(
                        $sendResult['message']
                        ?? 'OTP পাঠানো যায়নি।'
                    ),
            'debug_code' => null,
        ];
    }

    return [
        'success' => false,
        'message' =>
            'Invalid delivery channel.',
        'debug_code' => null,
    ];
}
