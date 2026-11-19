<?php
// File: result_system/blind_exam_helper.php
//
// FINAL SAFE BLIND EXAM HELPER
// ------------------------------------------------------------
// 1) S.C-A1 / SC-A1 / extra-space variants are treated as ONE section.
// 2) Rebuild processes each normalized section only once.
// 3) Within a normalized section, duplicate Roll records are reduced to ONE
//    active student record for Blind Mapping.
// 4) Admin can edit Code Number.
// 5) Admin can edit Actual Roll in Blind Manager.
//    Roll edit DOES NOT change attendance.students.roll_number.
//    It only changes which existing student_id the Blind Code points to.
// 6) Same Exam cannot use the same Code for two students.
// 7) Existing normal result/marksheet/attendance system is untouched.
// ------------------------------------------------------------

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

    function blindNormalizeRoll($roll): string
    {
        $roll = trim((string)$roll);

        if ($roll === '') {
            return '';
        }

        if (ctype_digit($roll)) {
            return (string)((int)$roll);
        }

        return strtoupper(
            preg_replace(
                '/\s+/',
                '',
                $roll
            )
        );
    }

    function blindCanonicalSectionMap(): array
    {
        return [
            'SCA1' => 'SC-A1',
            'SCA2' => 'SC-A2',
            'BSA'  => 'B.S-A',
            'BSB'  => 'B.S-B',
            'BSC'  => 'B.S-C',
            'HUMA' => 'Hum-A',
            'HUMB' => 'Hum-B',
            'HUMANITIESA' => 'Hum-A',
            'HUMANITIESB' => 'Hum-B',
            'ARTSA' => 'Hum-A',
            'ARTSB' => 'Hum-B',
        ];
    }

    function blindCanonicalSectionName($sectionName): string
    {
        $key = blindNormalizeSection($sectionName);
        $map = blindCanonicalSectionMap();

        return $map[$key] ?? trim((string)$sectionName);
    }

    function blindAllowedSection($sectionName): bool
    {
        $key = blindNormalizeSection($sectionName);

        return array_key_exists(
            $key,
            blindCanonicalSectionMap()
        );
    }

    function blindSectionOrder(): array
    {
        return [
            'SCA1' => 10,
            'SCA2' => 20,
            'BSA'  => 30,
            'BSB'  => 40,
            'BSC'  => 50,
            'HUMA' => 60,
            'HUMANITIESA' => 60,
            'ARTSA' => 60,
            'HUMB' => 70,
            'HUMANITIESB' => 70,
            'ARTSB' => 70,
        ];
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
            error_log(
                'Blind exam load: ' . $e->getMessage()
            );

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
            error_log(
                'Blind setting load: ' . $e->getMessage()
            );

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


    /*
    |--------------------------------------------------------------------------
    | CLASS 10 BLIND TEST - TEACHER RESULT PRIVACY
    |--------------------------------------------------------------------------
    | Default is LOCKED for safety.
    |
    | This setting controls whether non-admin users may view:
    | - Marksheet
    | - Result Sheet / Tabulation
    | - Merit List / Result Analysis
    |
    | IMPORTANT:
    | Old Name/Roll mark entry remains blocked whenever Blind Mode is enabled,
    | even if Teacher Result Access is temporarily allowed.
    |--------------------------------------------------------------------------
    */
    function blindTeacherResultLocked(
        PDO $pdoResult,
        int $examId,
        string $className
    ): bool {
        $setting = blindGetSetting(
            $pdoResult,
            $examId,
            trim($className)
        );

        if (!$setting) {
            return true;
        }

        /*
         * If the migration column has not been added yet,
         * stay locked by default.
         */
        if (
            !array_key_exists(
                'teacher_result_locked',
                $setting
            )
        ) {
            return true;
        }

        return (
            (int)$setting['teacher_result_locked']
            === 1
        );
    }

    function blindSetTeacherResultLocked(
        PDO $pdoResult,
        int $examId,
        string $className,
        bool $locked
    ): array {
        try {
            $className = trim($className);

            /*
             * Privacy button must NOT enable Blind Mode by itself.
             * First update the existing row.
             */
            $update = $pdoResult->prepare(
                "UPDATE exam_blind_settings
                 SET teacher_result_locked = ?
                 WHERE exam_id = ?
                   AND class_name = ?"
            );

            $update->execute([
                $locked ? 1 : 0,
                $examId,
                $className,
            ]);

            /*
             * If no settings row exists yet, create a disabled row.
             * Blind Mode can still be enabled separately by the Admin.
             */
            if ($update->rowCount() === 0) {
                $check = $pdoResult->prepare(
                    "SELECT id
                     FROM exam_blind_settings
                     WHERE exam_id = ?
                       AND class_name = ?
                     LIMIT 1"
                );

                $check->execute([
                    $examId,
                    $className,
                ]);

                if (!$check->fetchColumn()) {
                    $insert = $pdoResult->prepare(
                        "INSERT INTO exam_blind_settings
                        (
                            exam_id,
                            class_name,
                            enabled,
                            marks_locked,
                            teacher_result_locked
                        )
                        VALUES
                        (?, ?, 0, 0, ?)"
                    );

                    $insert->execute([
                        $examId,
                        $className,
                        $locked ? 1 : 0,
                    ]);
                }
            }

            return [
                'ok' => true,
                'message' => $locked
                    ? 'Teacher Result Access LOCKED.'
                    : 'Teacher Result Access ALLOWED.',
            ];

        } catch (Throwable $e) {
            error_log(
                'Blind teacher result privacy update: '
                . $e->getMessage()
            );

            return [
                'ok' => false,
                'message' =>
                    'Teacher Result Privacy save হয়নি। '
                    . 'blind_test_privacy_update_v2.sql একবার run করুন।',
            ];
        }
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
                (
                    exam_id,
                    class_name,
                    enabled,
                    marks_locked
                )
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
                (
                    exam_id,
                    class_name,
                    enabled,
                    marks_locked
                )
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

    /*
    |--------------------------------------------------------------------------
    | UNIQUE ACTIVE STUDENTS FOR ONE NORMALIZED SECTION
    |--------------------------------------------------------------------------
    | Example:
    | S.C-A1 and SC-A1 are one section (SCA1).
    |
    | If old duplicate student rows exist with the same Roll in that normalized
    | section, Blind Mapping keeps only one record for that Roll.
    |
    | Preference:
    | 1. Canonical section spelling (e.g. SC-A1)
    | 2. Higher student ID if the score is equal
    |--------------------------------------------------------------------------
    */
    function blindGetUniqueSectionStudents(
        PDO $pdoAtt,
        string $className,
        string $sectionName
    ): array {
        $className = trim($className);
        $wantedKey = blindNormalizeSection($sectionName);

        if (
            blindClassNumber($className) !== 10
            || !blindAllowedSection($sectionName)
        ) {
            return [];
        }

        $canonical = blindCanonicalSectionName(
            $sectionName
        );

        $stmt = $pdoAtt->prepare(
            "SELECT
                id,
                name,
                roll_number,
                class,
                section
             FROM students
             WHERE TRIM(class) = ?
             ORDER BY
                CAST(roll_number AS UNSIGNED) ASC,
                roll_number ASC,
                id ASC"
        );

        $stmt->execute([$className]);

        $byRoll = [];

        foreach (
            $stmt->fetchAll(PDO::FETCH_ASSOC)
            as $student
        ) {
            if (
                blindNormalizeSection(
                    $student['section'] ?? ''
                ) !== $wantedKey
            ) {
                continue;
            }

            $rollKey = blindNormalizeRoll(
                $student['roll_number'] ?? ''
            );

            if ($rollKey === '') {
                $rollKey = 'ID:' . (int)$student['id'];
            }

            $sectionValue = trim(
                (string)($student['section'] ?? '')
            );

            $score = 0;

            if (
                strcasecmp(
                    $sectionValue,
                    $canonical
                ) === 0
            ) {
                $score = 2;
            } elseif (
                blindNormalizeSection($sectionValue)
                === $wantedKey
            ) {
                $score = 1;
            }

            $student['_blind_score'] = $score;

            if (!isset($byRoll[$rollKey])) {
                $byRoll[$rollKey] = $student;
                continue;
            }

            $current = $byRoll[$rollKey];

            $replace = false;

            if (
                (int)$student['_blind_score']
                >
                (int)$current['_blind_score']
            ) {
                $replace = true;
            } elseif (
                (int)$student['_blind_score']
                ===
                (int)$current['_blind_score']
                &&
                (int)$student['id']
                >
                (int)$current['id']
            ) {
                $replace = true;
            }

            if ($replace) {
                $byRoll[$rollKey] = $student;
            }
        }

        $students = array_values($byRoll);

        usort(
            $students,
            static function ($a, $b) {
                $ra = trim(
                    (string)($a['roll_number'] ?? '')
                );

                $rb = trim(
                    (string)($b['roll_number'] ?? '')
                );

                if (
                    ctype_digit($ra)
                    && ctype_digit($rb)
                ) {
                    $cmp = (int)$ra <=> (int)$rb;

                    if ($cmp !== 0) {
                        return $cmp;
                    }
                }

                $cmp = strnatcasecmp($ra, $rb);

                if ($cmp !== 0) {
                    return $cmp;
                }

                return (int)$a['id']
                    <=> (int)$b['id'];
            }
        );

        foreach ($students as &$student) {
            unset($student['_blind_score']);

            // Manager/display always uses canonical section label.
            $student['blind_section'] = $canonical;
        }
        unset($student);

        return $students;
    }

    function blindGetAvailableSections(
        PDO $pdoAtt,
        string $className
    ): array {
        $stmt = $pdoAtt->prepare(
            "SELECT DISTINCT section
             FROM students
             WHERE TRIM(class) = ?"
        );

        $stmt->execute([
            trim($className),
        ]);

        $seen = [];
        $result = [];

        foreach (
            $stmt->fetchAll(PDO::FETCH_COLUMN)
            as $rawSection
        ) {
            if (!blindAllowedSection($rawSection)) {
                continue;
            }

            $key = blindNormalizeSection(
                $rawSection
            );

            // Humanities aliases collapse to HUMA/HUMB.
            $canonical =
                blindCanonicalSectionName(
                    $rawSection
                );

            $canonicalKey =
                blindNormalizeSection(
                    $canonical
                );

            if (isset($seen[$canonicalKey])) {
                continue;
            }

            $seen[$canonicalKey] = true;

            $result[] = [
                'key' => $canonicalKey,
                'name' => $canonical,
            ];
        }

        $order = blindSectionOrder();

        usort(
            $result,
            static function ($a, $b) use ($order) {
                $pa = $order[$a['key']] ?? 999;
                $pb = $order[$b['key']] ?? 999;

                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }

                return strnatcasecmp(
                    $a['name'],
                    $b['name']
                );
            }
        );

        return array_column(
            $result,
            'name'
        );
    }

    function blindResolveStudentByRoll(
        PDO $pdoAtt,
        string $className,
        string $sectionName,
        string $roll
    ): ?array {
        $wantedRoll =
            blindNormalizeRoll($roll);

        if ($wantedRoll === '') {
            return null;
        }

        foreach (
            blindGetUniqueSectionStudents(
                $pdoAtt,
                $className,
                $sectionName
            )
            as $student
        ) {
            if (
                blindNormalizeRoll(
                    $student['roll_number'] ?? ''
                ) === $wantedRoll
            ) {
                return $student;
            }
        }

        return null;
    }

    function blindGetExamMaxCode(
        PDO $pdoResult,
        int $examId
    ): int {
        try {
            $stmt = $pdoResult->prepare(
                "SELECT MAX(
                    CASE
                        WHEN code_number REGEXP '^[0-9]+$'
                        THEN CAST(code_number AS UNSIGNED)
                        ELSE 0
                    END
                 )
                 FROM exam_blind_codes
                 WHERE exam_id = ?"
            );

            $stmt->execute([$examId]);

            return (int)$stmt->fetchColumn();

        } catch (Throwable $e) {
            error_log(
                'Blind max code: ' . $e->getMessage()
            );

            return 0;
        }
    }

    function blindSecureShuffle(array &$values): void
    {
        for (
            $i = count($values) - 1;
            $i > 0;
            $i--
        ) {
            try {
                $j = random_int(0, $i);
            } catch (Throwable $e) {
                $j = mt_rand(0, $i);
            }

            if ($i !== $j) {
                $tmp = $values[$i];
                $values[$i] = $values[$j];
                $values[$j] = $tmp;
            }
        }
    }

    function blindCodeExistsInExam(
        PDO $pdoResult,
        int $examId,
        string $codeNumber,
        int $excludeRowId = 0
    ): bool {
        $sql =
            "SELECT id
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND code_number = ?";

        $params = [
            $examId,
            trim($codeNumber),
        ];

        if ($excludeRowId > 0) {
            $sql .= " AND id <> ?";
            $params[] = $excludeRowId;
        }

        $sql .= " LIMIT 1";

        $stmt = $pdoResult->prepare($sql);
        $stmt->execute($params);

        return (bool)$stmt->fetchColumn();
    }

    /*
    |--------------------------------------------------------------------------
    | GENERATE ONLY MISSING STUDENT CODES
    |--------------------------------------------------------------------------
    | Existing Code is preserved.
    | New students get Exam Highest Code + 1 onward.
    |--------------------------------------------------------------------------
    */
    function blindGenerateSectionCodes(
        PDO $pdoResult,
        PDO $pdoAtt,
        int $examId,
        string $className,
        string $sectionName
    ): int {
        $className = trim($className);
        $canonicalSection =
            blindCanonicalSectionName(
                $sectionName
            );

        if (
            $examId <= 0
            || blindClassNumber($className) !== 10
            || !blindAllowedSection($sectionName)
        ) {
            return 0;
        }

        $students =
            blindGetUniqueSectionStudents(
                $pdoAtt,
                $className,
                $canonicalSection
            );

        if (!$students) {
            return 0;
        }

        $findStmt = $pdoResult->prepare(
            "SELECT
                id,
                code_number
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND student_id = ?
             LIMIT 1"
        );

        $needsCode = [];

        foreach ($students as $student) {
            $studentId = (int)$student['id'];

            $findStmt->execute([
                $examId,
                $studentId,
            ]);

            $existing =
                $findStmt->fetch(
                    PDO::FETCH_ASSOC
                );

            if ($existing) {
                $existingCode = trim(
                    (string)(
                        $existing['code_number']
                        ?? ''
                    )
                );

                if (
                    ctype_digit($existingCode)
                    && (int)$existingCode > 0
                ) {
                    continue;
                }
            }

            $needsCode[] = $student;
        }

        $newCount = count($needsCode);

        if ($newCount === 0) {
            return 0;
        }

        $maxCode = blindGetExamMaxCode(
            $pdoResult,
            $examId
        );

        $codes = [];

        for ($i = 1; $i <= $newCount; $i++) {
            $codes[] = (string)($maxCode + $i);
        }

        blindSecureShuffle($codes);

        $insertStmt = $pdoResult->prepare(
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

        $updateStmt = $pdoResult->prepare(
            "UPDATE exam_blind_codes
             SET
                class_name = ?,
                section_name = ?,
                code_number = ?
             WHERE id = ?"
        );

        try {
            $pdoResult->beginTransaction();

            foreach ($needsCode as $index => $student) {
                $studentId = (int)$student['id'];
                $codeNumber = (string)$codes[$index];

                $findStmt->execute([
                    $examId,
                    $studentId,
                ]);

                $existing =
                    $findStmt->fetch(
                        PDO::FETCH_ASSOC
                    );

                if ($existing) {
                    $updateStmt->execute([
                        $className,
                        $canonicalSection,
                        $codeNumber,
                        (int)$existing['id'],
                    ]);
                } else {
                    $insertStmt->execute([
                        $examId,
                        $studentId,
                        $className,
                        $canonicalSection,
                        $codeNumber,
                    ]);
                }
            }

            $pdoResult->commit();

            return $newCount;

        } catch (Throwable $e) {
            if ($pdoResult->inTransaction()) {
                $pdoResult->rollBack();
            }

            error_log(
                'Blind missing code generation: '
                . $e->getMessage()
            );

            throw $e;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | OLD CODE-ONLY EDIT API - KEPT FOR COMPATIBILITY
    |--------------------------------------------------------------------------
    */
    function blindUpdateSectionCodes(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName,
        array $codes
    ): array {
        if (empty($codes)) {
            return [
                'ok' => false,
                'message' => 'No Code submitted.',
            ];
        }

        $canonical =
            blindCanonicalSectionName(
                $sectionName
            );

        $normalized = [];
        $seen = [];

        foreach ($codes as $studentId => $code) {
            $studentId = (int)$studentId;
            $code = trim((string)$code);

            if (
                $studentId <= 0
                || !ctype_digit($code)
                || (int)$code <= 0
            ) {
                return [
                    'ok' => false,
                    'message' =>
                        'Invalid Code Number.',
                ];
            }

            $code = (string)((int)$code);

            if (isset($seen[$code])) {
                return [
                    'ok' => false,
                    'message' =>
                        "Code {$code} duplicate.",
                ];
            }

            $seen[$code] = true;
            $normalized[$studentId] = $code;
        }

        try {
            $pdoResult->beginTransaction();

            $rows = [];

            $find = $pdoResult->prepare(
                "SELECT id, is_revealed
                 FROM exam_blind_codes
                 WHERE exam_id = ?
                   AND student_id = ?
                 LIMIT 1"
            );

            foreach ($normalized as $studentId => $code) {
                $find->execute([
                    $examId,
                    $studentId,
                ]);

                $row = $find->fetch(
                    PDO::FETCH_ASSOC
                );

                if (!$row) {
                    throw new RuntimeException(
                        'Mapping row not found.'
                    );
                }

                $rows[] = [
                    'row_id' => (int)$row['id'],
                    'student_id' => $studentId,
                    'code' => $code,
                    'is_revealed' =>
                        (int)$row['is_revealed'],
                ];
            }

            $rowIds = array_column(
                $rows,
                'row_id'
            );

            foreach ($rows as $row) {
                $dup = $pdoResult->prepare(
                    "SELECT id
                     FROM exam_blind_codes
                     WHERE exam_id = ?
                       AND code_number = ?
                     LIMIT 1"
                );

                $dup->execute([
                    $examId,
                    $row['code'],
                ]);

                $existingId =
                    (int)$dup->fetchColumn();

                if (
                    $existingId > 0
                    && !in_array(
                        $existingId,
                        $rowIds,
                        true
                    )
                ) {
                    throw new RuntimeException(
                        "Code {$row['code']} already used."
                    );
                }
            }

            if ($rowIds) {
                $ph = implode(
                    ',',
                    array_fill(
                        0,
                        count($rowIds),
                        '?'
                    )
                );

                $del = $pdoResult->prepare(
                    "DELETE FROM exam_blind_codes
                     WHERE id IN ({$ph})"
                );

                $del->execute($rowIds);
            }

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
                (?, ?, ?, ?, ?, ?)"
            );

            foreach ($rows as $row) {
                $insert->execute([
                    $examId,
                    $row['student_id'],
                    trim($className),
                    $canonical,
                    $row['code'],
                    $row['is_revealed'],
                ]);
            }

            $pdoResult->commit();

            return [
                'ok' => true,
                'message' =>
                    count($rows)
                    . 'টি Code update হয়েছে.',
            ];

        } catch (Throwable $e) {
            if ($pdoResult->inTransaction()) {
                $pdoResult->rollBack();
            }

            return [
                'ok' => false,
                'message' =>
                    'Code update হয়নি: '
                    . $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FINAL CODE + ACTUAL ROLL MAPPING EDIT
    |--------------------------------------------------------------------------
    | IMPORTANT:
    | - Does NOT update attendance.students roll/name/id.
    | - Roll is used to FIND the existing student.
    | - The Blind Code mapping is then pointed to that existing student_id.
    |--------------------------------------------------------------------------
    */
    function blindUpdateSectionMappings(
        PDO $pdoResult,
        PDO $pdoAtt,
        int $examId,
        string $className,
        string $sectionName,
        array $codes,
        array $rolls
    ): array {
        $className = trim($className);
        $canonicalSection =
            blindCanonicalSectionName(
                $sectionName
            );

        if (
            $examId <= 0
            || blindClassNumber($className) !== 10
            || !blindAllowedSection($sectionName)
        ) {
            return [
                'ok' => false,
                'message' =>
                    'Invalid Exam/Class/Section.',
            ];
        }

        if (empty($codes)) {
            return [
                'ok' => false,
                'message' => 'No mapping submitted.',
            ];
        }

        $submitted = [];
        $seenCodes = [];
        $seenStudents = [];

        $rowStmt = $pdoResult->prepare(
            "SELECT *
             FROM exam_blind_codes
             WHERE id = ?
               AND exam_id = ?
             LIMIT 1"
        );

        foreach ($codes as $mappingId => $code) {
            $mappingId = (int)$mappingId;
            $code = trim((string)$code);

            if (
                $mappingId <= 0
                || $code === ''
                || !ctype_digit($code)
                || (int)$code <= 0
                || (int)$code > 999999
            ) {
                return [
                    'ok' => false,
                    'message' =>
                        'Code Number 1 থেকে 999999-এর মধ্যে numeric হতে হবে.',
                ];
            }

            $code = (string)((int)$code);

            if (isset($seenCodes[$code])) {
                return [
                    'ok' => false,
                    'message' =>
                        "Code {$code} একই Section-এ দুইবার দেওয়া হয়েছে.",
                ];
            }

            $rowStmt->execute([
                $mappingId,
                $examId,
            ]);

            $current =
                $rowStmt->fetch(
                    PDO::FETCH_ASSOC
                );

            if (!$current) {
                return [
                    'ok' => false,
                    'message' =>
                        'Blind mapping row পাওয়া যায়নি.',
                ];
            }

            if (
                trim((string)$current['class_name'])
                !== $className
                ||
                blindNormalizeSection(
                    $current['section_name']
                    ?? ''
                )
                !==
                blindNormalizeSection(
                    $canonicalSection
                )
            ) {
                return [
                    'ok' => false,
                    'message' =>
                        'Submitted mapping অন্য Class/Section-এর.',
                ];
            }

            $targetStudentId =
                (int)$current['student_id'];

            $targetRoll = trim(
                (string)($rolls[$mappingId] ?? '')
            );

            if ($targetRoll !== '') {
                $student =
                    blindResolveStudentByRoll(
                        $pdoAtt,
                        $className,
                        $canonicalSection,
                        $targetRoll
                    );

                if (!$student) {
                    return [
                        'ok' => false,
                        'message' =>
                            "Roll {$targetRoll} এই Class/Section-এ পাওয়া যায়নি.",
                    ];
                }

                $targetStudentId =
                    (int)$student['id'];

                $targetRoll =
                    (string)$student['roll_number'];
            } else {
                // Hidden mode / code-only edit: preserve current student.
                $student = null;
            }

            if (isset($seenStudents[$targetStudentId])) {
                return [
                    'ok' => false,
                    'message' =>
                        "একই Student/Roll দুইটি Code-এর সাথে map করা যাবে না.",
                ];
            }

            $seenCodes[$code] = true;
            $seenStudents[$targetStudentId] = true;

            $submitted[] = [
                'mapping_id' => $mappingId,
                'code' => $code,
                'student_id' => $targetStudentId,
                'roll' => $targetRoll,
                'is_revealed' =>
                    (int)($current['is_revealed'] ?? 0),
            ];
        }

        $submittedRowIds =
            array_column(
                $submitted,
                'mapping_id'
            );

        try {
            // Global Code duplicate check outside submitted rows.
            $codeCheck = $pdoResult->prepare(
                "SELECT id
                 FROM exam_blind_codes
                 WHERE exam_id = ?
                   AND code_number = ?
                 LIMIT 1"
            );

            // Same student cannot be mapped elsewhere in same Exam.
            $studentCheck = $pdoResult->prepare(
                "SELECT id
                 FROM exam_blind_codes
                 WHERE exam_id = ?
                   AND student_id = ?
                 LIMIT 1"
            );

            foreach ($submitted as $item) {
                $codeCheck->execute([
                    $examId,
                    $item['code'],
                ]);

                $existingCodeRow =
                    (int)$codeCheck->fetchColumn();

                if (
                    $existingCodeRow > 0
                    &&
                    !in_array(
                        $existingCodeRow,
                        $submittedRowIds,
                        true
                    )
                ) {
                    return [
                        'ok' => false,
                        'message' =>
                            "Code {$item['code']} এই Test Exam-এ অন্য Student-এর জন্য ব্যবহার হয়েছে.",
                    ];
                }

                $studentCheck->execute([
                    $examId,
                    $item['student_id'],
                ]);

                $existingStudentRow =
                    (int)$studentCheck->fetchColumn();

                if (
                    $existingStudentRow > 0
                    &&
                    !in_array(
                        $existingStudentRow,
                        $submittedRowIds,
                        true
                    )
                ) {
                    return [
                        'ok' => false,
                        'message' =>
                            "Roll {$item['roll']} / Student ID {$item['student_id']} এই Test Exam-এ অন্য Code-এর সাথে আগে থেকেই mapped.",
                    ];
                }
            }

            $pdoResult->beginTransaction();

            /*
             * Delete submitted rows first.
             * This safely supports:
             * - code swapping
             * - roll/student mapping swapping
             * without temporary duplicate-key conflicts.
             */
            $ph = implode(
                ',',
                array_fill(
                    0,
                    count($submittedRowIds),
                    '?'
                )
            );

            $delete = $pdoResult->prepare(
                "DELETE FROM exam_blind_codes
                 WHERE id IN ({$ph})"
            );

            $delete->execute(
                $submittedRowIds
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
                (?, ?, ?, ?, ?, ?)"
            );

            foreach ($submitted as $item) {
                $insert->execute([
                    $examId,
                    $item['student_id'],
                    $className,
                    $canonicalSection,
                    $item['code'],
                    $item['is_revealed'],
                ]);
            }

            $pdoResult->commit();

            return [
                'ok' => true,
                'message' =>
                    count($submitted)
                    . 'টি Code + Roll Mapping save হয়েছে.',
            ];

        } catch (Throwable $e) {
            if ($pdoResult->inTransaction()) {
                $pdoResult->rollBack();
            }

            error_log(
                'Blind mapping update: '
                . $e->getMessage()
            );

            return [
                'ok' => false,
                'message' =>
                    'Mapping save হয়নি: '
                    . $e->getMessage(),
            ];
        }
    }

    function blindExamHasMarks(
        PDO $pdoResult,
        int $examId,
        string $className
    ): bool {
        try {
            $stmt = $pdoResult->prepare(
                "SELECT 1
                 FROM marks
                 WHERE exam_id = ?
                   AND TRIM(class_name) = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $examId,
                trim($className),
            ]);

            return (bool)$stmt->fetchColumn();

        } catch (Throwable $e) {
            error_log(
                'Blind marks check: '
                . $e->getMessage()
            );

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAFE REBUILD ALL EXAM CODES
    |--------------------------------------------------------------------------
    | Repeated Rebuild never APPENDS duplicate section rows.
    | It first deletes this Exam/Class Blind mapping and rebuilds from ONE
    | normalized section list.
    |
    | Section aliases:
    | S.C-A1 / SC-A1 => SC-A1
    |
    | Duplicate Roll inside the same normalized section => one student mapping.
    |--------------------------------------------------------------------------
    */
    function blindRebuildAllExamCodes(
        PDO $pdoResult,
        PDO $pdoAtt,
        int $examId,
        string $className
    ): array {
        $className = trim($className);

        if (
            $examId <= 0
            || blindClassNumber($className) !== 10
        ) {
            return [
                'ok' => false,
                'message' => 'Invalid Exam/Class.',
                'total' => 0,
                'ranges' => [],
            ];
        }

        if (
            blindExamHasMarks(
                $pdoResult,
                $examId,
                $className
            )
        ) {
            return [
                'ok' => false,
                'message' =>
                    'এই Exam-এ Marks Entry শুরু হয়েছে। Safety-এর জন্য Rebuild বন্ধ.',
                'total' => 0,
                'ranges' => [],
            ];
        }

        try {
            $sections =
                blindGetAvailableSections(
                    $pdoAtt,
                    $className
                );

            $deleteStmt = $pdoResult->prepare(
                "DELETE FROM exam_blind_codes
                 WHERE exam_id = ?
                   AND TRIM(class_name) = ?"
            );

            $insertStmt = $pdoResult->prepare(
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

            $pdoResult->beginTransaction();

            /*
             * CRITICAL:
             * Always clean existing mapping first.
             * So pressing Rebuild again cannot append/double a section.
             */
            $deleteStmt->execute([
                $examId,
                $className,
            ]);

            $nextCode = 1;
            $totalAssigned = 0;
            $ranges = [];

            foreach ($sections as $sectionName) {
                $canonical =
                    blindCanonicalSectionName(
                        $sectionName
                    );

                $students =
                    blindGetUniqueSectionStudents(
                        $pdoAtt,
                        $className,
                        $canonical
                    );

                $count = count($students);

                if ($count === 0) {
                    continue;
                }

                $start = $nextCode;
                $end = $nextCode + $count - 1;

                $codes = [];

                for ($code = $start; $code <= $end; $code++) {
                    $codes[] = (string)$code;
                }

                /*
                 * Initial mapping is anonymous/random.
                 * Admin may later correct Actual Roll according to exam papers.
                 */
                blindSecureShuffle($codes);

                foreach ($students as $index => $student) {
                    $insertStmt->execute([
                        $examId,
                        (int)$student['id'],
                        $className,
                        $canonical,
                        $codes[$index],
                    ]);
                }

                $ranges[] = [
                    'section' => $canonical,
                    'count' => $count,
                    'start' => $start,
                    'end' => $end,
                ];

                $totalAssigned += $count;
                $nextCode = $end + 1;
            }

            $pdoResult->commit();

            return [
                'ok' => true,
                'message' =>
                    $totalAssigned
                    . ' জন Student-এর Blind Code rebuild হয়েছে.',
                'total' => $totalAssigned,
                'ranges' => $ranges,
            ];

        } catch (Throwable $e) {
            if ($pdoResult->inTransaction()) {
                $pdoResult->rollBack();
            }

            error_log(
                'Blind rebuild: '
                . $e->getMessage()
            );

            return [
                'ok' => false,
                'message' =>
                    'Rebuild হয়নি: '
                    . $e->getMessage(),
                'total' => 0,
                'ranges' => [],
            ];
        }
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

        return trim(
            (string)$stmt->fetchColumn()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | BLIND MARK ENTRY RESOLVER
    |--------------------------------------------------------------------------
    | Code is global in one Exam, but section is normalized for safety.
    |--------------------------------------------------------------------------
    */
    function blindResolveStudentId(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName,
        string $codeNumber
    ): int {
        $stmt = $pdoResult->prepare(
            "SELECT
                student_id,
                class_name,
                section_name
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND code_number = ?"
        );

        $stmt->execute([
            $examId,
            trim($codeNumber),
        ]);

        $wantedSection =
            blindNormalizeSection(
                $sectionName
            );

        foreach (
            $stmt->fetchAll(PDO::FETCH_ASSOC)
            as $row
        ) {
            if (
                trim((string)$row['class_name'])
                === trim($className)
                &&
                blindNormalizeSection(
                    $row['section_name']
                    ?? ''
                ) === $wantedSection
            ) {
                return (int)$row['student_id'];
            }
        }

        return 0;
    }

    function blindGetCodeRows(
        PDO $pdoResult,
        int $examId,
        string $className,
        string $sectionName
    ): array {
        $stmt = $pdoResult->prepare(
            "SELECT
                id,
                student_id,
                class_name,
                section_name,
                code_number,
                is_revealed
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND TRIM(class_name) = ?
             ORDER BY
                CASE
                    WHEN code_number REGEXP '^[0-9]+$'
                    THEN 0
                    ELSE 1
                END ASC,
                CAST(code_number AS UNSIGNED) ASC,
                code_number ASC,
                id ASC"
        );

        $stmt->execute([
            $examId,
            trim($className),
        ]);

        $wanted =
            blindNormalizeSection(
                $sectionName
            );

        $rows = [];

        foreach (
            $stmt->fetchAll(PDO::FETCH_ASSOC)
            as $row
        ) {
            if (
                blindNormalizeSection(
                    $row['section_name']
                    ?? ''
                ) === $wanted
            ) {
                $rows[] = $row;
            }
        }

        return $rows;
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

            $student =
                $studentStmt->fetch(
                    PDO::FETCH_ASSOC
                );

            if (!$student) {
                continue;
            }

            $result[] = [
                'mapping_id' =>
                    (int)$code['id'],

                'code_number' =>
                    (string)$code['code_number'],

                'student_id' =>
                    (int)$student['id'],

                'roll_number' =>
                    (string)$student['roll_number'],

                'name' =>
                    (string)$student['name'],

                'class' =>
                    (string)$student['class'],

                'section' =>
                    (string)$student['section'],

                'is_revealed' =>
                    (int)$code['is_revealed'],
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
            "SELECT id, section_name
             FROM exam_blind_codes
             WHERE exam_id = ?
               AND TRIM(class_name) = ?"
        );

        $stmt->execute([
            $examId,
            trim($className),
        ]);

        $wanted =
            blindNormalizeSection(
                $sectionName
            );

        $ids = [];

        foreach (
            $stmt->fetchAll(PDO::FETCH_ASSOC)
            as $row
        ) {
            if (
                blindNormalizeSection(
                    $row['section_name']
                    ?? ''
                ) === $wanted
            ) {
                $ids[] = (int)$row['id'];
            }
        }

        if (!$ids) {
            return true;
        }

        $ph = implode(
            ',',
            array_fill(
                0,
                count($ids),
                '?'
            )
        );

        $update = $pdoResult->prepare(
            "UPDATE exam_blind_codes
             SET is_revealed = ?
             WHERE id IN ({$ph})"
        );

        return $update->execute(
            array_merge(
                [$revealed ? 1 : 0],
                $ids
            )
        );
    }
}
