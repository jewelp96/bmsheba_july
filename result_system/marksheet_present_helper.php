<?php
// File: result_system/marksheet_present_helper.php
// Exam + Class + Section based extra Present days for marksheets.
// Supports both old column: extra_days and current column: extra_present_days.

if (!function_exists('markSheetPresentAdjustmentColumn')) {
    function markSheetPresentAdjustmentColumn(PDO $pdoResult): string
    {
        static $column = null;

        if ($column !== null) {
            return $column;
        }

        try {
            $columns = $pdoResult->query("SHOW COLUMNS FROM marksheet_present_adjustments")
                ->fetchAll(PDO::FETCH_COLUMN, 0);

            if (in_array('extra_present_days', $columns, true)) {
                $column = 'extra_present_days';
                return $column;
            }

            if (in_array('extra_days', $columns, true)) {
                $column = 'extra_days';
                return $column;
            }
        } catch (Throwable $e) {
            error_log('Marksheet present column detect: ' . $e->getMessage());
        }

        // Current/final schema default.
        $column = 'extra_present_days';
        return $column;
    }
}

if (!function_exists('ensureMarksheetPresentAdjustmentTable')) {
    function ensureMarksheetPresentAdjustmentTable(PDO $pdoResult): void
    {
        static $done = false;

        if ($done) {
            return;
        }

        $pdoResult->exec(
            "CREATE TABLE IF NOT EXISTS marksheet_present_adjustments (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                exam_id INT NOT NULL,
                class_name VARCHAR(50) NOT NULL,
                section_name VARCHAR(100) NOT NULL,
                extra_present_days INT NOT NULL DEFAULT 0,
                updated_by INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_exam_class_section (exam_id, class_name, section_name),
                KEY idx_exam_id (exam_id),
                KEY idx_class_section (class_name, section_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $done = true;
    }
}

if (!function_exists('getMarksheetExtraPresentDays')) {
    function getMarksheetExtraPresentDays(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName
    ): int {
        if ($examId <= 0 || trim($className) === '' || trim($sectionName) === '') {
            return 0;
        }

        try {
            ensureMarksheetPresentAdjustmentTable($pdoResult);
            $column = markSheetPresentAdjustmentColumn($pdoResult);

            $stmt = $pdoResult->prepare(
                "SELECT {$column}
                 FROM marksheet_present_adjustments
                 WHERE exam_id = ?
                   AND TRIM(class_name) = TRIM(?)
                   AND TRIM(section_name) = TRIM(?)
                 LIMIT 1"
            );

            $stmt->execute([
                $examId,
                trim($className),
                trim($sectionName),
            ]);

            $days = $stmt->fetchColumn();

            if ($days === false || $days === null || $days === '') {
                return 0;
            }

            return max(0, (int)$days);
        } catch (Throwable $e) {
            error_log('Marksheet extra present read: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('saveMarksheetExtraPresentDays')) {
    function saveMarksheetExtraPresentDays(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName,
        int $extraDays,
        int $updatedBy = 0
    ): void {
        ensureMarksheetPresentAdjustmentTable($pdoResult);
        $column = markSheetPresentAdjustmentColumn($pdoResult);

        $extraDays = max(0, $extraDays);

        $stmt = $pdoResult->prepare(
            "INSERT INTO marksheet_present_adjustments
                (exam_id, class_name, section_name, {$column}, updated_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                {$column} = VALUES({$column}),
                updated_by = VALUES(updated_by),
                updated_at = CURRENT_TIMESTAMP"
        );

        $stmt->execute([
            $examId,
            trim($className),
            trim($sectionName),
            $extraDays,
            $updatedBy > 0 ? $updatedBy : null,
        ]);
    }
}
