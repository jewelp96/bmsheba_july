<?php
// File: result_system/sms_gateway_helper.php

declare(strict_types=1);

require_once __DIR__ . '/sms_gateway_secret.php';

if (!function_exists('smsGatewayEscape')) {
    function smsGatewayEscape($value): string
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('smsGatewayTextLength')) {
    function smsGatewayTextLength(string $text): int
    {
        return function_exists('mb_strlen')
            ? (int)mb_strlen($text, 'UTF-8')
            : strlen($text);
    }
}

if (!function_exists('smsGatewayEnsureTables')) {
    function smsGatewayEnsureTables(PDO $pdoResult): bool
    {
        try {
            $pdoResult->exec(
                "CREATE TABLE IF NOT EXISTS sms_gateway_settings (
                    id TINYINT UNSIGNED NOT NULL,
                    provider_name VARCHAR(80)
                        NOT NULL DEFAULT 'Automas',
                    api_url VARCHAR(255) NOT NULL
                        DEFAULT 'https://api.automas.com.bd/smsapiv3',
                    api_key_encrypted TEXT NULL,
                    sender_id VARCHAR(80) NOT NULL DEFAULT '',
                    is_active TINYINT(1) NOT NULL DEFAULT 0,
                    updated_by BIGINT UNSIGNED NULL,
                    updated_at TIMESTAMP NOT NULL
                        DEFAULT CURRENT_TIMESTAMP
                        ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id)
                ) ENGINE=InnoDB
                  DEFAULT CHARSET=utf8mb4
                  COLLATE=utf8mb4_unicode_ci"
            );

            $pdoResult->exec(
                "INSERT INTO sms_gateway_settings
                    (
                        id,
                        provider_name,
                        api_url,
                        sender_id,
                        is_active
                    )
                 VALUES
                    (
                        1,
                        'Automas',
                        'https://api.automas.com.bd/smsapiv3',
                        '',
                        0
                    )
                 ON DUPLICATE KEY UPDATE
                    id = VALUES(id)"
            );

            $pdoResult->exec(
                "CREATE TABLE IF NOT EXISTS sms_gateway_logs (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    purpose VARCHAR(50)
                        NOT NULL DEFAULT 'general',
                    recipient_masked VARCHAR(1000)
                        NOT NULL DEFAULT '',
                    message_type VARCHAR(20)
                        NOT NULL DEFAULT 'ascii',
                    is_long TINYINT(1)
                        NOT NULL DEFAULT 0,
                    provider_status INT NULL,
                    provider_sms_id VARCHAR(100) NULL,
                    provider_message VARCHAR(255) NULL,
                    http_code SMALLINT UNSIGNED NULL,
                    success TINYINT(1)
                        NOT NULL DEFAULT 0,
                    created_at TIMESTAMP NOT NULL
                        DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_sms_gateway_logs_created
                        (created_at),
                    KEY idx_sms_gateway_logs_success
                        (success)
                ) ENGINE=InnoDB
                  DEFAULT CHARSET=utf8mb4
                  COLLATE=utf8mb4_unicode_ci"
            );

            return true;
        } catch (Throwable $e) {
            error_log(
                'SMS gateway table error: ' .
                $e->getMessage()
            );

            return false;
        }
    }
}

if (!function_exists('smsGatewayEncryptionKeys')) {
    function smsGatewayEncryptionKeys(): array
    {
        $secretHex = defined('AUTOMAS_SMS_SECRET_HEX')
            ? (string)AUTOMAS_SMS_SECRET_HEX
            : '';

        if (
            strlen($secretHex) !== 64 ||
            !ctype_xdigit($secretHex)
        ) {
            throw new RuntimeException(
                'sms_gateway_secret.php secret invalid.'
            );
        }

        $secret = hex2bin($secretHex);

        return [
            hash('sha256', $secret . 'enc', true),
            hash('sha256', $secret . 'mac', true),
        ];
    }
}

if (!function_exists('smsGatewayEncrypt')) {
    function smsGatewayEncrypt(string $plainText): string
    {
        if ($plainText === '') {
            return '';
        }

        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException(
                'PHP OpenSSL extension disabled.'
            );
        }

        list($encryptionKey, $macKey) =
            smsGatewayEncryptionKeys();

        $iv = random_bytes(16);

        $cipherText = openssl_encrypt(
            $plainText,
            'AES-256-CBC',
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($cipherText === false) {
            throw new RuntimeException(
                'API key encrypt করা যায়নি।'
            );
        }

        $mac = hash_hmac(
            'sha256',
            $iv . $cipherText,
            $macKey,
            true
        );

        return base64_encode(
            $iv . $mac . $cipherText
        );
    }
}

if (!function_exists('smsGatewayDecrypt')) {
    function smsGatewayDecrypt(string $encoded): string
    {
        if ($encoded === '') {
            return '';
        }

        $raw = base64_decode($encoded, true);

        if (
            $raw === false ||
            strlen($raw) < 49
        ) {
            return '';
        }

        list($encryptionKey, $macKey) =
            smsGatewayEncryptionKeys();

        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipherText = substr($raw, 48);

        $calculatedMac = hash_hmac(
            'sha256',
            $iv . $cipherText,
            $macKey,
            true
        );

        if (!hash_equals($mac, $calculatedMac)) {
            return '';
        }

        $plainText = openssl_decrypt(
            $cipherText,
            'AES-256-CBC',
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv
        );

        return $plainText === false
            ? ''
            : $plainText;
    }
}

if (!function_exists('smsGatewayLoadSettings')) {
    function smsGatewayLoadSettings(
        PDO $pdoResult,
        bool $withApiKey = true
    ): array {
        $default = [
            'provider_name' => 'Automas',
            'api_url' => 'https://api.automas.com.bd/smsapiv3',
            'api_key' => '',
            'api_key_encrypted' => '',
            'sender_id' => '',
            'is_active' => 0,
        ];

        try {
            $stmt = $pdoResult->query(
                "SELECT *
                 FROM sms_gateway_settings
                 WHERE id = 1
                 LIMIT 1"
            );

            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return $default;
            }

            $settings = array_merge($default, $row);

            if ($withApiKey) {
                $settings['api_key'] =
                    smsGatewayDecrypt(
                        (string)(
                            $row['api_key_encrypted']
                            ?? ''
                        )
                    );
            }

            return $settings;
        } catch (Throwable $e) {
            error_log(
                'SMS settings load error: ' .
                $e->getMessage()
            );

            return $default;
        }
    }
}

if (!function_exists('smsGatewayNormalizeMobile')) {
    function smsGatewayNormalizeMobile(
        string $mobile
    ): string {
        $digits = preg_replace(
            '/\D+/',
            '',
            $mobile
        );

        $digits = $digits === null
            ? ''
            : $digits;

        if (
            strlen($digits) === 13 &&
            strpos($digits, '8801') === 0
        ) {
            return $digits;
        }

        if (
            strlen($digits) === 11 &&
            strpos($digits, '01') === 0
        ) {
            return $digits;
        }

        if (
            strlen($digits) === 10 &&
            strpos($digits, '1') === 0
        ) {
            return '0' . $digits;
        }

        return '';
    }
}

if (!function_exists('smsGatewayNormalizeContacts')) {
    function smsGatewayNormalizeContacts(
        string $contacts,
        int $maximum = 100
    ): array {
        $parts = preg_split(
            '/[\s,;+]+/',
            trim($contacts)
        );

        $normalized = [];

        foreach ((array)$parts as $part) {
            if ($part === '') {
                continue;
            }

            $mobile = smsGatewayNormalizeMobile($part);

            if (
                $mobile !== '' &&
                !in_array($mobile, $normalized, true)
            ) {
                $normalized[] = $mobile;
            }

            if (count($normalized) >= $maximum) {
                break;
            }
        }

        return $normalized;
    }
}

if (!function_exists('smsGatewayMaskMobile')) {
    function smsGatewayMaskMobile(
        string $mobile
    ): string {
        $length = strlen($mobile);

        if ($length < 7) {
            return '***';
        }

        return substr($mobile, 0, 4)
            . str_repeat('*', max(3, $length - 7))
            . substr($mobile, -3);
    }
}

if (!function_exists('smsGatewayIsUnicode')) {
    function smsGatewayIsUnicode(
        string $message
    ): bool {
        return (bool)preg_match(
            '/[^\x00-\x7F]/',
            $message
        );
    }
}

if (!function_exists('smsGatewayStatusMessage')) {
    function smsGatewayStatusMessage(
        ?int $status
    ): string {
        $messages = [
            0 => 'Success',
            101 => 'Invalid Message Length',
            102 => 'Sender Not Valid',
            103 => 'Authentication Failed',
            104 => 'Invalid User',
            105 => 'Invalid MSISDN',
            106 => 'Incorrect API Key',
            107 => 'User Account Suspended',
            108 => 'IP Address Not Allowed',
            109 => 'API Access Not Allowed',
            110 => 'Do Not Disturb (DND)',
            111 => 'Spam Word Detected',
            1000 => 'Insufficient Balance',
            2000 => 'Destination Provider Unavailable',
            2300 => 'Destination Route Issue',
            2400 => 'Destination Route Not Permitted',
            3000 => 'Destination Provider Unavailable',
            3300 => 'System Error',
            4000 => 'Destination Provider Unavailable',
        ];

        if (
            $status !== null &&
            isset($messages[$status])
        ) {
            return $messages[$status];
        }

        return 'Unknown Gateway Response';
    }
}

if (!function_exists('smsGatewayLog')) {
    function smsGatewayLog(
        PDO $pdoResult,
        array $data
    ): void {
        try {
            $stmt = $pdoResult->prepare(
                "INSERT INTO sms_gateway_logs
                    (
                        purpose,
                        recipient_masked,
                        message_type,
                        is_long,
                        provider_status,
                        provider_sms_id,
                        provider_message,
                        http_code,
                        success
                    )
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                (string)($data['purpose'] ?? 'general'),
                (string)($data['recipient_masked'] ?? ''),
                (string)($data['message_type'] ?? 'ascii'),
                !empty($data['is_long']) ? 1 : 0,
                $data['provider_status'] ?? null,
                $data['provider_sms_id'] ?? null,
                substr(
                    (string)(
                        $data['provider_message']
                        ?? ''
                    ),
                    0,
                    255
                ),
                $data['http_code'] ?? null,
                !empty($data['success']) ? 1 : 0,
            ]);
        } catch (Throwable $e) {
            error_log(
                'SMS log error: ' .
                $e->getMessage()
            );
        }
    }
}

if (!function_exists('automasSendSms')) {
    function automasSendSms(
        PDO $pdoResult,
        string $contacts,
        string $message,
        string $purpose = 'general'
    ): array {
        $result = [
            'success' => false,
            'message' => 'SMS পাঠানো যায়নি।',
            'status' => null,
            'sms_id' => null,
            'http_code' => null,
            'response' => null,
        ];

        $settings = smsGatewayLoadSettings(
            $pdoResult,
            true
        );

        if ((int)$settings['is_active'] !== 1) {
            $result['message'] =
                'SMS gateway বর্তমানে inactive।';

            return $result;
        }

        $apiUrl = trim(
            (string)$settings['api_url']
        );

        $apiKey = trim(
            (string)$settings['api_key']
        );

        $senderId = trim(
            (string)$settings['sender_id']
        );

        if (
            $apiUrl === '' ||
            $apiKey === '' ||
            $senderId === ''
        ) {
            $result['message'] =
                'API URL, API Key অথবা Sender ID সেট করা নেই।';

            return $result;
        }

        if (
            stripos(
                $apiUrl,
                'https://api.automas.com.bd/'
            ) !== 0
        ) {
            $result['message'] =
                'Automas API URL সঠিক নয়।';

            return $result;
        }

        $numbers = smsGatewayNormalizeContacts(
            $contacts
        );

        if (!$numbers) {
            $result['message'] =
                'Valid mobile number পাওয়া যায়নি।';

            return $result;
        }

        $message = trim($message);

        if ($message === '') {
            $result['message'] =
                'SMS message খালি হতে পারবে না।';

            return $result;
        }

        $isUnicode = smsGatewayIsUnicode(
            $message
        );

        $messageLength = smsGatewayTextLength(
            $message
        );

        $singleLimit = $isUnicode ? 70 : 160;
        $isLong = $messageLength > $singleLimit;

        $postData = [
            'apikey' => $apiKey,
            'sender' => $senderId,
            'msisdn' => implode(',', $numbers),
            'smstext' => $message,
        ];

        if ($isLong) {
            $postData['type'] = 'long';
        }

        if ($isUnicode) {
            $postData['smsformat'] = '8';
        }

        if (!function_exists('curl_init')) {
            $result['message'] =
                'PHP cURL extension disabled।';

            return $result;
        }

        $curl = curl_init();

        if ($curl === false) {
            $result['message'] =
                'cURL initialize করা যায়নি।';

            return $result;
        }

        curl_setopt_array($curl, [
            CURLOPT_URL => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS =>
                http_build_query(
                    $postData,
                    '',
                    '&',
                    PHP_QUERY_RFC3986
                ),
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_TIMEOUT => 35,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);

        $rawResponse = curl_exec($curl);
        $curlError = curl_error($curl);

        $httpCode = (int)curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        curl_close($curl);

        $result['http_code'] = $httpCode;
        $result['response'] = $rawResponse;

        $masked = implode(
            ', ',
            array_map(
                'smsGatewayMaskMobile',
                $numbers
            )
        );

        $logBase = [
            'purpose' => $purpose,
            'recipient_masked' => $masked,
            'message_type' =>
                $isUnicode ? 'unicode' : 'ascii',
            'is_long' => $isLong,
            'http_code' => $httpCode,
        ];

        if (
            $rawResponse === false ||
            $curlError !== ''
        ) {
            $result['message'] =
                'SMS API connection error: '
                . $curlError;

            smsGatewayLog(
                $pdoResult,
                array_merge(
                    $logBase,
                    [
                        'success' => false,
                        'provider_message' =>
                            $result['message'],
                    ]
                )
            );

            return $result;
        }

        $decoded = json_decode(
            (string)$rawResponse,
            true
        );

        $firstResponse = null;

        if (
            is_array($decoded) &&
            isset($decoded['response']) &&
            is_array($decoded['response']) &&
            isset($decoded['response'][0])
        ) {
            $firstResponse =
                $decoded['response'][0];
        }

        if (!is_array($firstResponse)) {
            $result['message'] =
                'Gateway থেকে valid JSON response পাওয়া যায়নি।';

            smsGatewayLog(
                $pdoResult,
                array_merge(
                    $logBase,
                    [
                        'success' => false,
                        'provider_message' =>
                            $result['message'],
                    ]
                )
            );

            return $result;
        }

        $status = isset($firstResponse['status'])
            ? (int)$firstResponse['status']
            : null;

        $smsId = isset($firstResponse['id'])
            ? (string)$firstResponse['id']
            : null;

        $statusMessage =
            smsGatewayStatusMessage($status);

        $allSuccess = true;

        foreach (
            (array)$decoded['response']
            as $responseItem
        ) {
            if (
                !is_array($responseItem) ||
                !isset($responseItem['status']) ||
                (int)$responseItem['status'] !== 0
            ) {
                $allSuccess = false;
                break;
            }
        }

        $success =
            $httpCode >= 200 &&
            $httpCode < 300 &&
            $allSuccess &&
            $status === 0;

        $result['success'] = $success;
        $result['status'] = $status;
        $result['sms_id'] = $smsId;
        $result['message'] = $success
            ? 'SMS সফলভাবে পাঠানো হয়েছে।'
            : 'SMS failed: ' . $statusMessage;

        smsGatewayLog(
            $pdoResult,
            array_merge(
                $logBase,
                [
                    'success' => $success,
                    'provider_status' => $status,
                    'provider_sms_id' => $smsId,
                    'provider_message' =>
                        $statusMessage,
                ]
            )
        );

        return $result;
    }
}
