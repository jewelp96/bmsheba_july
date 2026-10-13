<?php
/**
 * admin/fine_report_view.php
 *
 * Admin Fine Report
 *
 * Features:
 * - From Date -> To Date
 * - Class Filter
 * - Section Filter
 * - Attendance + Fine Setting fallback
 * - Saved Fine
 * - Manual Fine
 * - Monthly Override
 * - Class-wise Final Fine Summary
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

require '../config.php';


// ============================================================
// ADMIN CHECK
// ============================================================
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: ../login.php');
    exit;
}


// ============================================================
// FILTER
// ============================================================

// ------------------------------------------------------------
// পুরোনো ?month=2026-10 URL থাকলেও কাজ করবে
// ------------------------------------------------------------
$legacyMonth = trim(
    (string)(
        $_GET['month']
        ?? date('Y-m')
    )
);


// পুরোনো from_month / to_month থাকলেও কাজ করবে
$legacyFromMonth = trim(
    (string)(
        $_GET['from_month']
        ?? $legacyMonth
    )
);

$legacyToMonth = trim(
    (string)(
        $_GET['to_month']
        ?? $legacyMonth
    )
);


// ------------------------------------------------------------
// নতুন Date Filter
// ------------------------------------------------------------
$from_date = trim(
    (string)(
        $_GET['from_date']
        ?? ''
    )
);

$to_date = trim(
    (string)(
        $_GET['to_date']
        ?? ''
    )
);


$class = trim(
    (string)(
        $_GET['class']
        ?? ''
    )
);

$section = trim(
    (string)(
        $_GET['section']
        ?? ''
    )
);


// ============================================================
// DEFAULT DATE
// ============================================================

// From date না থাকলে selected month-এর প্রথম দিন
if ($from_date === '') {

    if (
        preg_match(
            '/^\d{4}-\d{2}$/',
            $legacyFromMonth
        )
    ) {

        $from_date =
            $legacyFromMonth . '-01';

    } else {

        $from_date =
            date('Y-m-01');
    }
}


// To date না থাকলে selected month-এর শেষ দিন
if ($to_date === '') {

    if (
        preg_match(
            '/^\d{4}-\d{2}$/',
            $legacyToMonth
        )
    ) {

        $to_date = date(
            'Y-m-t',
            strtotime(
                $legacyToMonth . '-01'
            )
        );

    } else {

        $to_date =
            date('Y-m-t');
    }
}


// ============================================================
// DATE VALIDATION
// ============================================================
$fromDateObj =
    DateTime::createFromFormat(
        'Y-m-d',
        $from_date
    );

$toDateObj =
    DateTime::createFromFormat(
        'Y-m-d',
        $to_date
    );


// Invalid From Date
if (
    !$fromDateObj ||
    $fromDateObj->format('Y-m-d')
    !== $from_date
) {

    $from_date =
        date('Y-m-01');

    $fromDateObj =
        DateTime::createFromFormat(
            'Y-m-d',
            $from_date
        );
}


// Invalid To Date
if (
    !$toDateObj ||
    $toDateObj->format('Y-m-d')
    !== $to_date
) {

    $to_date =
        date('Y-m-t');

    $toDateObj =
        DateTime::createFromFormat(
            'Y-m-d',
            $to_date
        );
}


// ============================================================
// যদি FROM DATE > TO DATE হয়
// তাহলে automatic swap হবে
// ============================================================
if (
    strtotime($from_date)
    >
    strtotime($to_date)
) {

    [$from_date, $to_date] =
        [$to_date, $from_date];
}


// ============================================================
// EXACT DATE RANGE
// ============================================================
$start_date =
    $from_date;

$end_date =
    $to_date;


// ============================================================
// MONTH RANGE
// Monthly Override-এর existing system ঠিক রাখার জন্য
// ============================================================
$from_month = substr(
    $from_date,
    0,
    7
);

$to_month = substr(
    $to_date,
    0,
    7
);


// ============================================================
// REPORT LABEL
// ============================================================
if ($from_date === $to_date) {

    $range_label = date(
        'd F Y',
        strtotime(
            $from_date
        )
    );

} else {

    $range_label =
        date(
            'd F Y',
            strtotime(
                $from_date
            )
        )
        .
        ' - '
        .
        date(
            'd F Y',
            strtotime(
                $to_date
            )
        );
}


// ============================================================
// HELPER: NORMALIZE TEXT
// ============================================================
function adminFineNormText($value): string
{
    $value = trim(
        (string)$value
    );

    $value = preg_replace(
        '/\s+/',
        '',
        $value
    );

    $value = str_replace(
        ['_', '–', '—'],
        ['-', '-', '-'],
        $value
    );

    return strtoupper(
        $value
    );
}


// ============================================================
// HELPER: GET FINE RATE
// ============================================================
function adminGetFineRates(
    $studentClass,
    $studentSection,
    array $rules
): array {

    $classRaw = trim(
        (string)$studentClass
    );

    $sectionRaw = trim(
        (string)$studentSection
    );

    $sectionNorm = adminFineNormText(
        $sectionRaw
    );


    $comboCandidates = array_unique([

        adminFineNormText(
            $classRaw . '-' . $sectionRaw
        ),

        adminFineNormText(
            $classRaw . $sectionRaw
        ),

        adminFineNormText(
            'CLASS' . $classRaw . '-' . $sectionRaw
        ),

        adminFineNormText(
            'CLASS' . $classRaw . $sectionRaw
        ),
    ]);


    // --------------------------------------------------------
    // 1. Exact Class + Section
    // Example: 7-A / 7A / CLASS7-A
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $group = adminFineNormText(
            $rule['class_group'] ?? ''
        );

        if (
            $group !== '' &&
            in_array(
                $group,
                $comboCandidates,
                true
            )
        ) {

            return [

                (float)(
                    $rule['morning_fine']
                    ?? 0
                ),

                (float)(
                    $rule['afternoon_fine']
                    ?? $rule['after_tiffin_fine']
                    ?? 0
                ),

                $rule['class_group']
                ?? ''
            ];
        }
    }


    // --------------------------------------------------------
    // 2. Descriptive Section
    // Example: SSC-A3 / SCIENCE-A1
    // --------------------------------------------------------
    $isSimpleSection = (bool)preg_match(
        '/^[A-Z0-9]{1,2}$/',
        $sectionNorm
    );


    if (
        !$isSimpleSection &&
        $sectionNorm !== ''
    ) {

        foreach ($rules as $rule) {

            if (
                adminFineNormText(
                    $rule['class_group'] ?? ''
                ) === $sectionNorm
            ) {

                return [

                    (float)(
                        $rule['morning_fine']
                        ?? 0
                    ),

                    (float)(
                        $rule['afternoon_fine']
                        ?? $rule['after_tiffin_fine']
                        ?? 0
                    ),

                    $rule['class_group']
                    ?? ''
                ];
            }
        }
    }


    // --------------------------------------------------------
    // 3. Exact Numeric Class
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $groupRaw = trim(
            (string)(
                $rule['class_group']
                ?? ''
            )
        );

        if (
            preg_match('/^\d+$/', $groupRaw) &&
            (int)$groupRaw === (int)$classRaw
        ) {

            return [

                (float)(
                    $rule['morning_fine']
                    ?? 0
                ),

                (float)(
                    $rule['afternoon_fine']
                    ?? $rule['after_tiffin_fine']
                    ?? 0
                ),

                $rule['class_group']
                ?? ''
            ];
        }
    }


    // --------------------------------------------------------
    // 4. Numeric Range
    // Example: 6-8
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $groupRaw = trim(
            (string)(
                $rule['class_group']
                ?? ''
            )
        );

        if (
            preg_match(
                '/^(\d+)\s*-\s*(\d+)$/',
                $groupRaw,
                $m
            )
        ) {

            $from = (int)$m[1];
            $to   = (int)$m[2];
            $c    = (int)$classRaw;

            if (
                $c >= min($from, $to) &&
                $c <= max($from, $to)
            ) {

                return [

                    (float)(
                        $rule['morning_fine']
                        ?? 0
                    ),

                    (float)(
                        $rule['afternoon_fine']
                        ?? $rule['after_tiffin_fine']
                        ?? 0
                    ),

                    $rule['class_group']
                    ?? ''
                ];
            }
        }
    }


    // --------------------------------------------------------
    // 5. Section-only fallback
    // --------------------------------------------------------
    if ($sectionNorm !== '') {

        foreach ($rules as $rule) {

            if (
                adminFineNormText(
                    $rule['class_group'] ?? ''
                ) === $sectionNorm
            ) {

                return [

                    (float)(
                        $rule['morning_fine']
                        ?? 0
                    ),

                    (float)(
                        $rule['afternoon_fine']
                        ?? $rule['after_tiffin_fine']
                        ?? 0
                    ),

                    $rule['class_group']
                    ?? ''
                ];
            }
        }
    }


    return [
        0.0,
        0.0,
        ''
    ];
}


// ============================================================
// SESSION NORMALIZE
// ============================================================
function adminFineSessionKey($session): string
{
    $session = strtolower(
        trim((string)$session)
    );

    if (
        $session === 'morning' ||
        $session === 'সকাল'
    ) {
        return 'morning';
    }

    if (
        $session === 'afternoon' ||
        $session === 'টিফিন-পর' ||
        $session === 'টিফিন পর' ||
        $session === ''
    ) {
        return 'afternoon';
    }

    return $session;
}


// ============================================================
// STATUS NORMALIZE
// ============================================================
function adminFineStatusKey($status): string
{
    return strtolower(
        trim((string)$status)
    );
}


// ============================================================
// ROLL SORT
// ============================================================
function adminFineRollSort($roll): array
{
    $roll = trim(
        (string)$roll
    );

    if (is_numeric($roll)) {

        return [
            0,
            (int)$roll,
            ''
        ];
    }

    return [
        1,
        0,
        strtolower($roll)
    ];
}


// ============================================================
// FINE SETTINGS
// ============================================================
$fine_rules = [];

try {

    $stmtRules = $pdo->query("
        SELECT *
        FROM fine_setting
        ORDER BY id ASC
    ");

    $fine_rules = $stmtRules->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (Throwable $e) {

    $fine_rules = [];
}


// ============================================================
// STUDENTS
// ============================================================
$studentWhere = ['1=1'];

$studentParams = [];


if ($class !== '') {

    $studentWhere[] =
        'class = :class';

    $studentParams[':class'] =
        $class;
}


if ($section !== '') {

    $studentWhere[] =
        'section = :section';

    $studentParams[':section'] =
        $section;
}


$studentSql = "

    SELECT
        id,
        name,
        roll_number,
        class,
        section

    FROM students

    WHERE " . implode(
        ' AND ',
        $studentWhere
    ) . "

";


$studentStmt = $pdo->prepare(
    $studentSql
);

$studentStmt->execute(
    $studentParams
);


$students = $studentStmt->fetchAll(
    PDO::FETCH_ASSOC
);


// ============================================================
// STUDENT IDs
// ============================================================
$studentIds = [];

foreach ($students as $student) {

    $studentIds[] =
        (int)$student['id'];
}


// ============================================================
// DATA CONTAINERS
// ============================================================
$attendanceDays = [];

/*
[student_id][date]
*/

$manualFines = [];

/*
[student_id][date]
*/

$overrides = [];

/*
[student_id][YYYY-MM]
*/


// ============================================================
// LOAD DATA
// ============================================================
if (!empty($studentIds)) {

    $idPlaceholders = implode(
        ',',
        array_fill(
            0,
            count($studentIds),
            '?'
        )
    );


    // ========================================================
    // ATTENDANCE
    // ========================================================
    $attSql = "

        SELECT
            student_id,
            attendance_date,
            attendance_session,
            status,
            COALESCE(
                fine_amount,
                0
            ) AS fine_amount,
            fine_status

        FROM attendance

        WHERE
            student_id
            IN ($idPlaceholders)

            AND attendance_date
            BETWEEN ? AND ?

        ORDER BY
            student_id,
            attendance_date

    ";


    $attParams = array_merge(
        $studentIds,
        [
            $start_date,
            $end_date
        ]
    );


    $attStmt = $pdo->prepare(
        $attSql
    );

    $attStmt->execute(
        $attParams
    );


    while (
        $a = $attStmt->fetch(
            PDO::FETCH_ASSOC
        )
    ) {

        $sid =
            (int)$a['student_id'];

        $date =
            $a['attendance_date'];


        $sess = adminFineSessionKey(
            $a['attendance_session']
            ?? ''
        );


        $stat = adminFineStatusKey(
            $a['status']
            ?? ''
        );


        $fine = (float)(
            $a['fine_amount']
            ?? 0
        );


        if (
            !isset(
                $attendanceDays[$sid][$date]
            )
        ) {

            $attendanceDays[$sid][$date] = [

                'morning' => null,

                'afternoon' => null,

                'stored_positive_fine' => 0.0,

                'fine_statuses' => []
            ];
        }


        if (
            $sess === 'morning' ||
            $sess === 'afternoon'
        ) {

            $attendanceDays[$sid][$date][$sess]
                = $stat;
        }


        // Saved positive fine preserve
        if (
            $stat === 'absent' &&
            $fine > 0
        ) {

            $attendanceDays[$sid][$date]
            ['stored_positive_fine']
                += $fine;
        }


        $fineStatus = strtolower(
            trim(
                (string)(
                    $a['fine_status']
                    ?? ''
                )
            )
        );


        if ($fineStatus !== '') {

            $attendanceDays[$sid][$date]
            ['fine_statuses'][]
                = $fineStatus;
        }
    }


    // ========================================================
    // MANUAL / DAILY FINES
    // ========================================================
    try {

        $fineSql = "

            SELECT
                student_id,
                fine_date,
                MAX(
                    COALESCE(
                        amount,
                        0
                    )
                ) AS amount

            FROM fines

            WHERE
                student_id
                IN ($idPlaceholders)

                AND fine_date
                BETWEEN ? AND ?

            GROUP BY
                student_id,
                fine_date

        ";


        $fineParams = array_merge(
            $studentIds,
            [
                $start_date,
                $end_date
            ]
        );


        $fineStmt = $pdo->prepare(
            $fineSql
        );

        $fineStmt->execute(
            $fineParams
        );


        while (
            $f = $fineStmt->fetch(
                PDO::FETCH_ASSOC
            )
        ) {

            $sid =
                (int)$f['student_id'];

            $amount =
                (float)$f['amount'];


            if ($amount > 0) {

                $manualFines[$sid]
                [$f['fine_date']]
                    = $amount;
            }
        }

    } catch (Throwable $e) {

        // fines table না থাকলেও report চলবে
    }


    // ========================================================
    // MONTHLY OVERRIDES
    // ========================================================
    try {

        $overrideSql = "

            SELECT
                mfo.id,
                mfo.student_id,
                mfo.month,
                mfo.final_amount,
                mfo.reason,
                mfo.updated_by,
                u.username AS updated_by_name

            FROM monthly_fine_overrides mfo

            LEFT JOIN users u
                ON u.id = mfo.updated_by

            WHERE
                mfo.student_id
                IN ($idPlaceholders)

                AND mfo.month
                BETWEEN ? AND ?

            ORDER BY
                mfo.student_id,
                mfo.month

        ";


        $overrideParams = array_merge(
            $studentIds,
            [
                $from_month,
                $to_month
            ]
        );


        $overrideStmt = $pdo->prepare(
            $overrideSql
        );

        $overrideStmt->execute(
            $overrideParams
        );


        while (
            $o = $overrideStmt->fetch(
                PDO::FETCH_ASSOC
            )
        ) {

            $sid =
                (int)$o['student_id'];

            $overrideMonth =
                trim(
                    (string)$o['month']
                );


            $overrides[$sid][$overrideMonth]
                = $o;
        }

    } catch (Throwable $e) {

        $overrides = [];
    }
}


// ============================================================
// CALCULATE REPORT
// ============================================================
$reports = [];

$classSummary = [];


foreach ($students as $student) {

    $sid =
        (int)$student['id'];


    [
        $morningRate,
        $afternoonRate,
        $matchedRule
    ] = adminGetFineRates(

        $student['class'],

        $student['section'],

        $fine_rules
    );


    // ========================================================
    // GET ATTENDANCE / FINE DATES
    // ========================================================
    $dates = [];


    if (
        !empty(
            $attendanceDays[$sid]
        )
    ) {

        $dates = array_keys(
            $attendanceDays[$sid]
        );
    }


    if (
        !empty(
            $manualFines[$sid]
        )
    ) {

        $dates = array_unique(
            array_merge(

                $dates,

                array_keys(
                    $manualFines[$sid]
                )
            )
        );
    }


    // ========================================================
    // SYSTEM TOTAL BY MONTH
    // ========================================================
    $systemByMonth = [];

    $hasUnpaid = false;


    foreach ($dates as $date) {

        $monthKey = substr(
            (string)$date,
            0,
            7
        );


        if (
            !preg_match(
                '/^\d{4}-\d{2}$/',
                $monthKey
            )
        ) {
            continue;
        }


        $dailyAmount = 0.0;


        // ----------------------------------------------------
        // 1. Manual Fine
        // ----------------------------------------------------
        if (
            isset(
                $manualFines[$sid][$date]
            )
            &&
            $manualFines[$sid][$date] > 0
        ) {

            $dailyAmount =
                (float)
                $manualFines[$sid][$date];

            $hasUnpaid = true;
        }

        else {

            $day =
                $attendanceDays[$sid][$date]
                ?? null;


            if ($day) {

                // ------------------------------------------------
                // 2. Saved Fine
                // ------------------------------------------------
                if (
                    (float)
                    $day['stored_positive_fine']
                    > 0
                ) {

                    $dailyAmount =
                        (float)
                        $day['stored_positive_fine'];


                    if (
                        in_array(
                            'unpaid',
                            $day['fine_statuses'],
                            true
                        )
                    ) {

                        $hasUnpaid = true;
                    }
                }

                else {

                    // --------------------------------------------
                    // 3. Attendance Status Fallback
                    // --------------------------------------------
                    $morningStatus =
                        $day['morning'];

                    $afternoonStatus =
                        $day['afternoon'];


                    if (
                        $morningStatus
                        === 'absent'
                    ) {

                        $dailyAmount =
                            $morningRate;
                    }

                    elseif (
                        $morningStatus
                        === 'present'
                        &&
                        $afternoonStatus
                        === 'absent'
                    ) {

                        $dailyAmount =
                            $afternoonRate;
                    }


                    if ($dailyAmount > 0) {

                        $hasUnpaid = true;
                    }
                }
            }
        }


        // ----------------------------------------------------
        // ADD TO CORRECT MONTH
        // ----------------------------------------------------
        if ($dailyAmount > 0) {

            if (
                !isset(
                    $systemByMonth[$monthKey]
                )
            ) {

                $systemByMonth[$monthKey]
                    = 0.0;
            }


            $systemByMonth[$monthKey]
                += $dailyAmount;
        }
    }


    // ========================================================
    // MONTHLY OVERRIDES FOR THIS STUDENT
    // ========================================================
    $studentOverrides =
        $overrides[$sid]
        ?? [];


    /*
     * Fine আছে এমন মাস
     * +
     * Override আছে এমন মাস
     */
    $months = array_unique(
        array_merge(
            array_keys($systemByMonth),
            array_keys($studentOverrides)
        )
    );


    sort($months);


    // ========================================================
    // CALCULATE RANGE TOTAL
    // ========================================================
    $systemTotal = 0.0;

    $finalAmount = 0.0;

    $hasOverride = false;

    $reasonParts = [];

    $operatorParts = [];


    foreach ($months as $monthKey) {

        $monthSystem =
            (float)(
                $systemByMonth[$monthKey]
                ?? 0
            );


        $monthFinal =
            $monthSystem;


        $systemTotal +=
            $monthSystem;


        $override =
            $studentOverrides[$monthKey]
            ?? null;


        if ($override !== null) {

            $hasOverride = true;


            $overrideAmount =
                $override['final_amount']
                ?? null;


            $overrideReason =
                trim(
                    (string)(
                        $override['reason']
                        ?? ''
                    )
                );


            // ------------------------------------------------
            // Final 0 + Reason আছে
            // ------------------------------------------------
            if (
                $overrideAmount !== null
                &&
                (float)$overrideAmount == 0.0
                &&
                $overrideReason !== ''
            ) {

                $monthFinal = 0.0;
            }


            // ------------------------------------------------
            // Final 0 + Reason নেই
            // System total থাকবে
            // ------------------------------------------------
            elseif (
                $overrideAmount !== null
                &&
                (float)$overrideAmount == 0.0
                &&
                $overrideReason === ''
            ) {

                $monthFinal =
                    $monthSystem;
            }


            // ------------------------------------------------
            // Edited Final
            // ------------------------------------------------
            elseif (
                $overrideAmount !== null
            ) {

                $monthFinal =
                    (float)$overrideAmount;
            }


            // Reason
            if ($overrideReason !== '') {

                if ($from_month === $to_month) {

                    $reasonParts[] =
                        $overrideReason;

                } else {

                    $reasonParts[] =
                        date(
                            'M Y',
                            strtotime(
                                $monthKey . '-01'
                            )
                        )
                        . ': '
                        . $overrideReason;
                }
            }


            // Operator
            $operatorName = trim(
                (string)(
                    $override['updated_by_name']
                    ?? ''
                )
            );


            if ($operatorName !== '') {

                $operatorParts[] =
                    $operatorName;
            }
        }


        $finalAmount +=
            $monthFinal;
    }


    // Unique operator
    $operatorParts =
        array_unique(
            $operatorParts
        );


    $updatedByName =
        !empty($operatorParts)
        ? implode(', ', $operatorParts)
        : 'System';


    $reasonText =
        implode(
            ' | ',
            $reasonParts
        );


    // ========================================================
    // CLASS SUMMARY
    // ========================================================
    $classKey =
        (string)$student['class'];


    if (
        !isset(
            $classSummary[$classKey]
        )
    ) {

        $classSummary[$classKey] =
            0.0;
    }


    $classSummary[$classKey]
        += $finalAmount;


    // ========================================================
    // REPORT ROW
    // ========================================================
    if (
        $systemTotal > 0
        ||
        $hasOverride
    ) {

        $reports[] = [

            'student_id' =>
                $sid,

            'real_name' =>
                $student['name'],

            'real_roll' =>
                $student['roll_number'],

            'real_class' =>
                $student['class'],

            'real_section' =>
                $student['section'],

            'system_total' =>
                $systemTotal,

            'final_amount' =>
                $finalAmount,

            'reason' =>
                $reasonText,

            'updated_by_name' =>
                $updatedByName,

            'has_override' =>
                $hasOverride,

            'fine_status' =>
                (
                    $finalAmount > 0
                    &&
                    $hasUnpaid
                )
                ? 'unpaid'
                : (
                    $finalAmount > 0
                    ? 'unpaid'
                    : 'paid'
                ),

            'matched_rule' =>
                $matchedRule
        ];
    }
}


// ============================================================
// SORT STUDENTS
// ============================================================
usort(
    $reports,
    function ($a, $b) {

        $classA =
            is_numeric(
                $a['real_class']
            )
            ? (int)$a['real_class']
            : 9999;


        $classB =
            is_numeric(
                $b['real_class']
            )
            ? (int)$b['real_class']
            : 9999;


        if ($classA !== $classB) {

            return
                $classA
                <=>
                $classB;
        }


        $sectionCompare =
            strnatcasecmp(

                (string)
                $a['real_section'],

                (string)
                $b['real_section']
            );


        if ($sectionCompare !== 0) {

            return
                $sectionCompare;
        }


        $rollA =
            adminFineRollSort(
                $a['real_roll']
            );


        $rollB =
            adminFineRollSort(
                $b['real_roll']
            );


        if ($rollA[0] !== $rollB[0]) {

            return
                $rollA[0]
                <=>
                $rollB[0];
        }


        if ($rollA[1] !== $rollB[1]) {

            return
                $rollA[1]
                <=>
                $rollB[1];
        }


        return strcmp(
            $rollA[2],
            $rollB[2]
        );
    }
);


// ============================================================
// SORT CLASS SUMMARY
// ============================================================
uksort(
    $classSummary,
    function ($a, $b) {

        if (
            is_numeric($a)
            &&
            is_numeric($b)
        ) {

            return
                (int)$a
                <=>
                (int)$b;
        }


        return strnatcasecmp(
            (string)$a,
            (string)$b
        );
    }
);


// ============================================================
// TOTAL
// ============================================================
$total_students =
    count($reports);


$total_fine =
    0.0;


foreach ($reports as $report) {

    $total_fine +=
        (float)
        $report['final_amount'];
}


// ============================================================
// CLASS DROPDOWN
// ============================================================
try {

    $class_stmt = $pdo->query("

        SELECT DISTINCT
            class_name

        FROM class_section

        ORDER BY
            CAST(
                class_name AS UNSIGNED
            ) ASC

    ");


    $classes =
        $class_stmt->fetchAll(
            PDO::FETCH_COLUMN
        );

} catch (Throwable $e) {

    $fallbackStmt = $pdo->query("

        SELECT DISTINCT
            class

        FROM students

        ORDER BY
            CAST(
                class AS UNSIGNED
            ) ASC

    ");


    $classes =
        $fallbackStmt->fetchAll(
            PDO::FETCH_COLUMN
        );
}


// ============================================================
// HEADER
// ============================================================
require 'header_admin.php';

?>


<style>

.admin-fine-page {
    padding-bottom: 30px;
}

.filter-card {
    border: 0;
    border-radius: 10px;
}

.summary-box {
    border-radius: 8px;
    min-height: 105px;
}

.class-summary-card {
    max-width: 650px;
}

.class-summary-card table th,
.class-summary-card table td {
    vertical-align: middle;
}

.fine-report-table th {
    white-space: nowrap;
}

.fine-report-table td {
    vertical-align: middle;
}


@media print {

    header,
    footer,
    nav,
    .navbar,
    .sidebar,
    .topbar,
    .d-print-none {
        display: none !important;
    }

    body {
        background: #fff !important;
    }

    .container {
        width: 100% !important;
        max-width: 100% !important;
    }

    .card {
        box-shadow: none !important;
    }

    table {
        font-size: 11px;
    }

    th,
    td {
        border: 1px solid #333 !important;
    }
}

</style>


<div class="container my-4 admin-fine-page">


    <!-- =====================================================
         TITLE
    ====================================================== -->
    <div
        class="
            d-flex
            justify-content-between
            align-items-center
            mb-4
        "
    >

        <div>

            <h3
                class="
                    text-primary
                    mb-1
                    fw-bold
                "
            >

                <i class="fas fa-file-invoice-dollar me-2"></i>

                জরিমানা রিপোর্ট ফিল্টার

            </h3>


            <div class="text-muted small">

                রিপোর্ট সময়কাল:

                <strong>
                    <?= htmlspecialchars(
                        $range_label
                    ) ?>
                </strong>

            </div>

        </div>


        <div class="d-print-none">

            <button
                type="button"
                onclick="window.print()"
                class="
                    btn
                    btn-dark
                    shadow-sm
                "
            >

                <i class="fas fa-print"></i>

                প্রিন্ট

            </button>


            <a
                href="manage_fine.php"
                class="
                    btn
                    btn-outline-primary
                    shadow-sm
                "
            >

                <i class="fas fa-edit"></i>

                এডিট মোড

            </a>

        </div>

    </div>



    <!-- =====================================================
         FILTER
    ====================================================== -->
    <div
        class="
            card
            shadow-sm
            mb-4
            bg-white
            filter-card
            d-print-none
        "
    >

        <div class="card-body p-4">

            <form
                method="GET"
                class="row g-3"
            >


                <!-- FROM DATE -->
                <div class="col-md-2">

                    <label
                        class="
                            form-label
                            small
                            fw-bold
                        "
                    >

                        তারিখ থেকে

                    </label>


                    <input
                        type="date"
                        name="from_date"
                        value="<?= htmlspecialchars($from_date) ?>"
                        class="
                            form-control
                            shadow-sm
                        "
                        required
                    >

                </div>



                <!-- TO DATE -->
                <div class="col-md-2">

                    <label
                        class="
                            form-label
                            small
                            fw-bold
                        "
                    >

                        তারিখ পর্যন্ত

                    </label>


                    <input
                        type="date"
                        name="to_date"
                        value="<?= htmlspecialchars($to_date) ?>"
                        class="
                            form-control
                            shadow-sm
                        "
                        required
                    >

                </div>



                <!-- CLASS -->
                <div class="col-md-3">

                    <label
                        class="
                            form-label
                            small
                            fw-bold
                        "
                    >

                        ক্লাস

                    </label>


                    <select
                        name="class"
                        id="class_select"
                        class="
                            form-select
                            shadow-sm
                        "
                    >

                        <option value="">
                            সকল ক্লাস
                        </option>


                        <?php foreach ($classes as $c): ?>

                            <option
                                value="<?= htmlspecialchars($c) ?>"
                                <?= (
                                    (string)$class
                                    ===
                                    (string)$c
                                )
                                ? 'selected'
                                : ''
                                ?>
                            >

                                Class
                                <?= htmlspecialchars($c) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>



                <!-- SECTION -->
                <div class="col-md-2">

                    <label
                        class="
                            form-label
                            small
                            fw-bold
                        "
                    >

                        সেকশন

                    </label>


                    <select
                        name="section"
                        id="section_select"
                        class="
                            form-select
                            shadow-sm
                        "
                    >

                        <option value="">
                            সকল সেকশন
                        </option>

                    </select>

                </div>



                <!-- BUTTON -->
                <div
                    class="
                        col-md-3
                        d-flex
                        align-items-end
                    "
                >

                    <button
                        type="submit"
                        class="
                            btn
                            btn-primary
                            w-100
                            shadow-sm
                            fw-bold
                        "
                    >

                        <i class="fas fa-search me-1"></i>

                        রিপোর্ট লোড করুন

                    </button>

                </div>

            </form>

        </div>

    </div>



    <!-- =====================================================
         TOP SUMMARY
    ====================================================== -->
    <div class="row mb-4">


        <!-- TOTAL STUDENTS -->
        <div class="col-6 col-md-3">

            <div
                class="
                    card
                    border-0
                    shadow-sm
                    bg-primary
                    text-white
                    summary-box
                "
            >

                <div
                    class="
                        card-body
                        text-center
                        d-flex
                        flex-column
                        justify-content-center
                    "
                >

                    <div
                        class="
                            small
                            opacity-75
                            mb-1
                        "
                    >

                        মোট শিক্ষার্থী

                    </div>


                    <h4
                        class="
                            mb-0
                            fw-bold
                        "
                    >

                        <?= $total_students ?> জন

                    </h4>

                </div>

            </div>

        </div>



        <!-- TOTAL FINE -->
        <div class="col-6 col-md-3">

            <div
                class="
                    card
                    border-0
                    shadow-sm
                    bg-success
                    text-white
                    summary-box
                "
            >

                <div
                    class="
                        card-body
                        text-center
                        d-flex
                        flex-column
                        justify-content-center
                    "
                >

                    <div
                        class="
                            small
                            opacity-75
                            mb-1
                        "
                    >

                        মোট জরিমানা

                    </div>


                    <h4
                        class="
                            mb-0
                            fw-bold
                        "
                    >

                        ৳
                        <?= number_format(
                            $total_fine,
                            2
                        ) ?>

                    </h4>

                </div>

            </div>

        </div>

    </div>



    <!-- =====================================================
         CLASS-WISE SUMMARY
    ====================================================== -->
    <?php if (!empty($classSummary)): ?>

        <div
            class="
                card
                shadow-sm
                border-0
                mb-4
                class-summary-card
            "
        >

            <div
                class="
                    card-header
                    bg-white
                    p-3
                "
            >

                <div
                    class="
                        fw-bold
                        fs-5
                    "
                >

                    ক্লাসওয়াইজ মোট জরিমানা (Final)

                </div>


                <div
                    class="
                        text-muted
                        small
                    "
                >

                    <?= htmlspecialchars(
                        $range_label
                    ) ?>

                    —

                    Saved Fine না থাকলে Attendance Status +
                    Fine Setting থেকে হিসাব করা হয়েছে

                </div>

            </div>



            <div class="table-responsive">

                <table
                    class="
                        table
                        table-bordered
                        mb-0
                    "
                >

                    <thead class="table-light">

                        <tr>

                            <th>
                                ক্লাস
                            </th>

                            <th class="text-end">
                                মোট জরিমানা
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php

                    $grandTotal = 0.0;

                    foreach (
                        $classSummary
                        as
                        $className => $classTotal
                    ):

                        $grandTotal +=
                            (float)$classTotal;

                    ?>

                        <tr>

                            <td>

                                Class
                                <?= htmlspecialchars(
                                    $className
                                ) ?>

                            </td>


                            <td
                                class="
                                    text-end
                                    fw-bold
                                "
                            >

                                ৳
                                <?= number_format(
                                    $classTotal,
                                    2
                                ) ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>


                        <tr
                            class="
                                table-info
                                fw-bold
                            "
                        >

                            <td>
                                সর্বমোট
                            </td>


                            <td class="text-end">

                                ৳
                                <?= number_format(
                                    $grandTotal,
                                    2
                                ) ?>

                            </td>

                        </tr>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>



    <!-- =====================================================
         STUDENT LIST
    ====================================================== -->
    <div
        class="
            card
            shadow
            border-0
            overflow-hidden
        "
    >

        <div
            class="
                card-header
                bg-white
                py-3
            "
        >

            <div
                class="
                    d-flex
                    justify-content-between
                    align-items-center
                "
            >

                <div class="fw-bold">

                    Student-wise Fine List

                </div>


                <small class="text-muted">

                    Total:
                    <?= $total_students ?>
                    students

                </small>

            </div>

        </div>



        <div class="table-responsive">

            <table
                class="
                    table
                    table-hover
                    mb-0
                    align-middle
                    fine-report-table
                "
            >

                <thead
                    class="
                        table-dark
                        text-center
                    "
                >

                    <tr>

                        <th>
                            রোল
                        </th>

                        <th class="text-start">
                            শিক্ষার্থীর নাম
                        </th>

                        <th>
                            শ্রেণী ও শাখা
                        </th>

                        <th>
                            System Total
                        </th>

                        <th>
                            Final Total
                        </th>

                        <th class="text-start">
                            সংশোধনের কারণ
                        </th>

                        <th class="d-print-none">
                            অপারেটর
                        </th>

                    </tr>

                </thead>



                <tbody class="text-center">


                <?php if (!empty($reports)): ?>


                    <?php foreach ($reports as $row): ?>


                        <?php

                        $systemTotal =
                            (float)
                            $row['system_total'];


                        $finalAmount =
                            (float)
                            $row['final_amount'];


                        $reason = trim(
                            (string)(
                                $row['reason']
                                ?? ''
                            )
                        );


                        $edited =
                            !empty(
                                $row['has_override']
                            )
                            &&
                            (
                                abs(
                                    $finalAmount
                                    -
                                    $systemTotal
                                ) > 0.0001
                                ||
                                $reason !== ''
                            );

                        ?>


                        <tr>


                            <!-- ROLL -->
                            <td class="fw-bold">

                                <?= htmlspecialchars(
                                    $row['real_roll']
                                ) ?>

                            </td>



                            <!-- NAME -->
                            <td class="text-start">

                                <span
                                    class="
                                        fw-bold
                                        d-block
                                        text-dark
                                    "
                                >

                                    <?= htmlspecialchars(
                                        $row['real_name']
                                    ) ?>

                                </span>


                                <small class="text-muted">

                                    ID:
                                    <?= htmlspecialchars(
                                        $row['student_id']
                                    ) ?>

                                </small>

                            </td>



                            <!-- CLASS / SECTION -->
                            <td>

                                <span
                                    class="
                                        badge
                                        bg-info
                                        text-dark
                                    "
                                >

                                    Class:
                                    <?= htmlspecialchars(
                                        $row['real_class']
                                    ) ?>

                                    -

                                    Sec:
                                    <?= htmlspecialchars(
                                        $row['real_section']
                                    ) ?>

                                </span>

                            </td>



                            <!-- SYSTEM TOTAL -->
                            <td class="fw-bold">

                                ৳
                                <?= number_format(
                                    $systemTotal,
                                    2
                                ) ?>

                            </td>



                            <!-- FINAL -->
                            <td>

                                <span
                                    class="
                                        fw-bold
                                        text-danger
                                    "
                                >

                                    ৳
                                    <?= number_format(
                                        $finalAmount,
                                        2
                                    ) ?>

                                </span>


                                <?php if ($edited): ?>

                                    <span
                                        class="
                                            badge
                                            bg-warning
                                            text-dark
                                            ms-1
                                            d-print-none
                                        "
                                    >

                                        Edited

                                    </span>

                                <?php endif; ?>

                            </td>



                            <!-- REASON -->
                            <td class="text-start">

                                <?= htmlspecialchars(
                                    $reason !== ''
                                    ? $reason
                                    : '-'
                                ) ?>

                            </td>



                            <!-- OPERATOR -->
                            <td class="d-print-none">

                                <span
                                    class="
                                        badge
                                        bg-light
                                        text-dark
                                        border
                                    "
                                >

                                    <?= htmlspecialchars(
                                        $row[
                                            'updated_by_name'
                                        ]
                                    ) ?>

                                </span>

                            </td>

                        </tr>


                    <?php endforeach; ?>


                <?php else: ?>


                    <tr>

                        <td
                            colspan="7"
                            class="
                                py-5
                                text-center
                                text-muted
                            "
                        >

                            কোনো জরিমানার রেকর্ড পাওয়া যায়নি।

                        </td>

                    </tr>


                <?php endif; ?>


                </tbody>

            </table>

        </div>

    </div>

</div>


<!-- =========================================================
     SECTION AJAX
========================================================= -->
<script>

document.addEventListener(
    'DOMContentLoaded',
    function () {

        const classSelect =
            document.getElementById(
                'class_select'
            );

        const sectionSelect =
            document.getElementById(
                'section_select'
            );


        if (
            !classSelect ||
            !sectionSelect
        ) {
            return;
        }


        function loadSections(
            className,
            selectedSection = ''
        ) {

            if (!className) {

                sectionSelect.innerHTML =
                    '<option value="">সকল সেকশন</option>';

                return;
            }


            sectionSelect.innerHTML =
                '<option value="">লোড হচ্ছে...</option>';


            fetch(
                'get_sections_ajax.php'
                +
                '?class='
                +
                encodeURIComponent(
                    className
                )
                +
                '&format=html'
            )

            .then(function (response) {

                if (!response.ok) {

                    throw new Error(
                        'Section request failed'
                    );
                }

                return response.text();
            })

            .then(function (html) {

                sectionSelect.innerHTML =
                    html;


                const allOption =
                    sectionSelect.querySelector(
                        'option[value=""]'
                    );


                if (!allOption) {

                    sectionSelect.insertAdjacentHTML(
                        'afterbegin',
                        '<option value="">সকল সেকশন</option>'
                    );
                }


                if (selectedSection !== '') {

                    sectionSelect.value =
                        selectedSection;
                }
            })

            .catch(function (error) {

                console.error(
                    'Section Load Error:',
                    error
                );


                sectionSelect.innerHTML =
                    '<option value="">সকল সেকশন</option>';
            });
        }


        // Class change
        classSelect.addEventListener(
            'change',
            function () {

                loadSections(
                    this.value,
                    ''
                );
            }
        );


        // Previous selection restore
        const currentClass =
            <?= json_encode($class) ?>;


        const currentSection =
            <?= json_encode($section) ?>;


        if (currentClass !== '') {

            loadSections(
                currentClass,
                currentSection
            );
        }

    }
);

</script>


<?php
require 'footer_admin.php';
?>