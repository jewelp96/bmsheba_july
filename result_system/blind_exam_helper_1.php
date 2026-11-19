<?php
// File: result_system/blind_exam_helper.php

if (!function_exists('blindClassNumber')) {

    function blindClassNumber($className): int
    {
        return preg_match('/\d+/', (string)$className, $m)
            ? (int)$m[0]
            : 0;
    }

    function blindNormalizeSection($sectionName): string
    {
        return strtoupper(
            preg_replace(
                '/[^A-Z0-9]/i',
                '',
                trim((string)$sectionName)
            )
        );
    }

    function blindAllowedSection($sectionName): bool
    {
        return in_array(
            blindNormalizeSection($sectionName),
            [
                'SCA1',
                'SCA2',
                'BSA',
                'BSB',
                'BSC',
                'HUMA',
                'HUMB',
                'HUMANITIESA',
                'HUMANITIESB',
                'ARTSA',
                'ARTSB',
            ],
            true
        );
    }

    function blindGetExam(PDO $pdoResult, int $examId): ?array
    {
        if ($examId < 1) {
            return null;
        }

        try {
            $stmt = $pdoResult->prepare(
                "SELECT *
                 FROM exams
                 WHERE id = ?
                 LIMIT 1"
            );
            $stmt->execute([$examId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ?: null;
        } catch (Throwable $e) {
            error_log('Blind exam load: ' . $e->getMessage());
            return null;
        }
    }

    function blindGetSetting(
        PDO $pdoResult,
        int $examId,
        string $className
    ): ?array {
        try {
            $stmt = $pdoResult->prepare(
                "SELECT *
                 FROM exam_blind_settings
                 WHERE exam_id = ?
                   AND class_name = ?
                 LIMIT 1"
            );
            $stmt->execute([
                $examId,
                trim($className),
            ]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('Blind setting load: ' . $e->getMessage());
            return null;
        }
    }

    function blindExamEnabled(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName = ''
    ): bool {
        if (blindClassNumber($className) !== 10) {
            return false;
        }

        if (
            $sectionName !== ''
            && !blindAllowedSection($sectionName)
        ) {
            return false;
        }

        $setting = blindGetSetting(
            $pdoResult,
            $examId,
            trim($className)
        );

        return (
            $setting
            && (int)($setting['enabled'] ?? 0) === 1
        );
    }

    function blindMarksLocked(
        PDO $pdoResult,
        int $examId,
        string $className
    ): bool {
        $setting = blindGetSetting(
            $pdoResult,
            $examId,
            trim($className)
        );

        return (
            $setting
            && (int)($setting['marks_locked'] ?? 0) === 1
        );
    }

    function blindSetEnabled(
        PDO $pdoResult,
        int $examId,
        string $className,
        bool $enabled
    ): bool {
        $stmt = $pdoResult->prepare(
            "INSERT INTO exam_blind_settings
                (exam_id, class_name, enabled, marks_locked)
             VALUES
                (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled)"
        );

        return $stmt->execute([
            $examId,
            trim($className),
            $enabled ? 1 : 0,
        ]);
    }

    function blindSetLocked(
        PDO $pdoResult,
        int $examId,
        string $className,
        bool $locked
    ): bool {
        $stmt = $pdoResult->prepare(
            "INSERT INTO exam_blind_settings
                (exam_id, class_name, enabled, marks_locked)
             VALUES
                (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
                marks_locked = VALUES(marks_locked)"
        );

        return $stmt->execute([
            $examId,
            trim($className),
            $locked ? 1 : 0,
        ]);
    }

    function blindRandomCode(PDO $pdoResult, int $examId): string
    {
        do {
            try {
                $code = (string)random_int(10000, 99999);
            } catch (Throwable $e) {
                $code = (string)mt_rand(10000, 99999);
            }

            $stmt = $pdoResult->prepare(
                "SELECT COUNT(*)
                 FROM exam_blind_codes
                 WHERE exam_id = ?
                   AND code_number = ?"
            );
            $stmt->execute([$examId, $code]);
        } while ((int)$stmt->fetchColumn() > 0);

        return $code;
    }

    function blindGenerateSectionCodes(
        PDO $pdoResult,
        PDO $pdoAtt,
        int $examId,
        string $className,
        string $sectionName
    ): int {
        if (
            blindClassNumber($className) !== 10
            || !blindAllowedSection($sectionName)
        ) {
            return 0;
        }

        $stmt = $pdoAtt->prepare(
            "SELECT id
             FROM students
             WHERE TRIM(class) = ?
               AND TRIM(section) = ?
             ORDER BY CAST(roll_number AS UNSIGNED) ASC,
                      roll_number ASC"
        );
        $stmt->execute([
            trim($className),
            trim($sectionName),
        ]);

        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $created = 0;

        foreach ($students as $student) {
            $studentId = (int)$student['id'];

            $check = $pdoResult->prepare(
                "SELECT id
                 FROM exam_blind_codes
                 WHERE exam_id = ?
                   AND student_id = ?
                 LIMIT 1"
            );
            $check->execute([
                $examId,
                $studentId,
            ]);

            if ($check->fetchColumn()) {
                continue;
            }

            $code = blindRandomCode(
                $pdoResult,
                $examId
            );

            $insert = $pdoResult->prepare(
                "INSERT INTO exam_blind_codes
                    (
                        exam_id,
                        student_id,
                        class_name,
                        section_name,
                        code_number,
                        is_revealed
                    )
                 VALUES
                    (?, ?, ?, ?, ?, 0)"
            );

            $insert->execute([
                $examId,
                $studentId,
                trim($className),
                trim($sectionName),
                $code,
            ]);

            $created++;
        }

        return $created;
    }

    function blindGetStudentCode(
        PDO $pdoResult,
        int $examId,
        int $studentId
    ): string {
        $stmt = $pdoResult->prepare(
            "SELECT code_number
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND student_id = ?
             LIMIT 1"
        );
        $stmt->execute([
            $examId,
            $studentId,
        ]);

        return trim((string)$stmt->fetchColumn());
    }

    function blindResolveStudentId(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName,
        string $codeNumber
    ): int {
        $stmt = $pdoResult->prepare(
            "SELECT student_id
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND class_name = ?
               AND section_name = ?
               AND code_number = ?
             LIMIT 1"
        );
        $stmt->execute([
            $examId,
            trim($className),
            trim($sectionName),
            trim($codeNumber),
        ]);

        return (int)$stmt->fetchColumn();
    }

    function blindGetCodeRows(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName
    ): array {
        $stmt = $pdoResult->prepare(
            "SELECT
                student_id,
                code_number,
                is_revealed
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND class_name = ?
               AND section_name = ?
             ORDER BY CAST(code_number AS UNSIGNED) ASC,
                      code_number ASC"
        );
        $stmt->execute([
            $examId,
            trim($className),
            trim($sectionName),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    function blindGetAdminMapping(
        PDO $pdoResult,
        PDO $pdoAtt,
        int $examId,
        string $className,
        string $sectionName
    ): array {
        $codes = blindGetCodeRows(
            $pdoResult,
            $examId,
            $className,
            $sectionName
        );

        if (!$codes) {
            return [];
        }

        $result = [];

        $studentStmt = $pdoAtt->prepare(
            "SELECT
                id,
                name,
                roll_number,
                class,
                section
             FROM students
             WHERE id = ?
             LIMIT 1"
        );

        foreach ($codes as $code) {
            $studentStmt->execute([
                (int)$code['student_id'],
            ]);

            $student = $studentStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$student) {
                continue;
            }

            $result[] = [
                'code_number' => $code['code_number'],
                'student_id' => (int)$student['id'],
                'roll_number' => $student['roll_number'],
                'name' => $student['name'],
                'class' => $student['class'],
                'section' => $student['section'],
                'is_revealed' => (int)$code['is_revealed'],
            ];
        }

        return $result;
    }

    function blindSetSectionReveal(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName,
        bool $revealed
    ): bool {
        $stmt = $pdoResult->prepare(
            "UPDATE exam_blind_codes
             SET is_revealed = ?
             WHERE exam_id = ?
               AND class_name = ?
               AND section_name = ?"
        );

        return $stmt->execute([
            $revealed ? 1 : 0,
            $examId,
            trim($className),
            trim($sectionName),
        ]);
    }
}
