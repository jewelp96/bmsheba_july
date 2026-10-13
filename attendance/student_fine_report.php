<?php
/**
 * attendance/student_fine_report.php
 * Date Range Student Fine Report
 *
 * UPDATE:
 * 1) আগের Class 7/8 fine fallback logic সম্পূর্ণ রাখা হয়েছে।
 * 2) From Date -> To Date range report করা যাবে।
 * 3) monthly_fine_overrides আগের মতো মাসভিত্তিক apply হবে।
 * 4) Print / PDF চাপলে pagination বাদ দিয়ে filtered সব student একসাথে print হবে।
 * 5) A4 Landscape standard print, repeated table header এবং clean multi-page layout।
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

require '../config.php';


// ============================================================
// ADMIN + TEACHER ACCESS
// ============================================================
if (
    !isset($_SESSION['user_id']) ||
    !in_array(
        $_SESSION['role'] ?? '',
        ['admin', 'teacher'],
        true
    )
) {
    header('Location: ../login.php');
    exit;
}


$page_title = 'জরিমানা রিপোর্ট';


// ============================================================
// FILTERS
// ============================================================

// পুরোনো ?month=2026-08 URL থাকলেও কাজ করবে
$legacyMonth = trim(
    (string)(
        $_GET['month']
        ?? date('Y-m')
    )
);


// পুরোনো from_month / to_month support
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


// নতুন Date Filter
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

$roll = trim(
    (string)(
        $_GET['roll']
        ?? ''
    )
);


// ============================================================
// DEFAULT FROM DATE
// ============================================================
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


// ============================================================
// DEFAULT TO DATE
// ============================================================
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
$fromDateObject =
    DateTime::createFromFormat(
        'Y-m-d',
        $from_date
    );

$toDateObject =
    DateTime::createFromFormat(
        'Y-m-d',
        $to_date
    );


if (
    !$fromDateObject ||
    $fromDateObject->format('Y-m-d')
    !== $from_date
) {

    $from_date =
        date('Y-m-01');
}


if (
    !$toDateObject ||
    $toDateObject->format('Y-m-d')
    !== $to_date
) {

    $to_date =
        date('Y-m-t');
}


// ============================================================
// FROM DATE > TO DATE হলে AUTOMATIC SWAP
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
// MONTH VALUES
// Monthly override-এর existing logic-এর জন্য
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
// RANGE LABEL
// ============================================================
$range_label =
    ($from_date === $to_date)

    ? date(
        'd F Y',
        strtotime($from_date)
    )

    : date(
        'd F Y',
        strtotime($from_date)
    )
    .
    ' - '
    .
    date(
        'd F Y',
        strtotime($to_date)
    );


// ============================================================
// PRINT / PAGINATION
// ============================================================
$print_mode =
    isset($_GET['print']) &&
    (string)$_GET['print'] === '1';


$limit = 20;

$page =
    isset($_GET['page'])
    ? max(1, (int)$_GET['page'])
    : 1;


// ============================================================
// HELPERS
// ============================================================
function normText($value): string
{
    $value =
        trim(
            (string)$value
        );

    $value =
        preg_replace(
            '/\s+/',
            '',
            $value
        );

    $value =
        str_replace(
            ['_', '–', '—'],
            ['-', '-', '-'],
            $value
        );

    return strtoupper(
        $value
    );
}


/**
 * Fine rule priority:
 * 1. Exact class+section group, e.g. 7-A / 7A / CLASS7-A
 * 2. Descriptive section rule, e.g. SSC-A3 / SCIENCE-A1
 * 3. Exact numeric class, e.g. 7
 * 4. Numeric class range, e.g. 6-8
 * 5. Legacy simple section-only rule, e.g. A
 */
function getFineRates(
    $studentClass,
    $studentSection,
    array $rules
): array {

    $classRaw =
        trim(
            (string)$studentClass
        );

    $sectionRaw =
        trim(
            (string)$studentSection
        );


    $classNorm =
        normText(
            $classRaw
        );

    $sectionNorm =
        normText(
            $sectionRaw
        );


    $comboCandidates =
        array_unique([

            normText(
                $classRaw
                . '-'
                . $sectionRaw
            ),

            normText(
                $classRaw
                . $sectionRaw
            ),

            normText(
                'CLASS'
                . $classRaw
                . '-'
                . $sectionRaw
            ),

            normText(
                'CLASS'
                . $classRaw
                . $sectionRaw
            ),
        ]);


    // --------------------------------------------------------
    // 1. Exact class + section
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $group =
            normText(
                $rule['class_group']
                ?? ''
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
    // 2. Descriptive section-specific group
    // --------------------------------------------------------
    $isSimpleSection =
        (bool)preg_match(
            '/^[A-Z0-9]{1,2}$/',
            $sectionNorm
        );


    if (
        !$isSimpleSection &&
        $sectionNorm !== ''
    ) {

        foreach ($rules as $rule) {

            if (
                normText(
                    $rule['class_group']
                    ?? ''
                )
                ===
                $sectionNorm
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
    // 3. Exact numeric class
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $groupRaw =
            trim(
                (string)(
                    $rule['class_group']
                    ?? ''
                )
            );


        if (
            preg_match(
                '/^\d+$/',
                $groupRaw
            )
            &&
            (int)$groupRaw
            ===
            (int)$classRaw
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
    // 4. Numeric range
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $groupRaw =
            trim(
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

            $from =
                (int)$m[1];

            $to =
                (int)$m[2];

            $c =
                (int)$classRaw;


            if (
                $c >= min($from, $to)
                &&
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
    // 5. Legacy section-only fallback
    // --------------------------------------------------------
    if ($sectionNorm !== '') {

        foreach ($rules as $rule) {

            if (
                normText(
                    $rule['class_group']
                    ?? ''
                )
                ===
                $sectionNorm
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
// SESSION KEY
// ============================================================
function sessionKey($session): string
{
    $s =
        strtolower(
            trim(
                (string)$session
            )
        );


    if (
        $s === 'morning' ||
        $s === 'সকাল'
    ) {

        return 'morning';
    }


    if (
        $s === 'afternoon' ||
        $s === 'টিফিন-পর' ||
        $s === 'টিফিন পর' ||
        $s === ''
    ) {

        return 'afternoon';
    }


    return $s;
}


// ============================================================
// STATUS KEY
// ============================================================
function statusKey($status): string
{
    return strtolower(
        trim(
            (string)$status
        )
    );
}


// ============================================================
// ROLL SORT
// ============================================================
function rollSortValue($roll): array
{
    $r =
        trim(
            (string)$roll
        );


    if (is_numeric($r)) {

        return [
            0,
            (int)$r,
            ''
        ];
    }


    return [
        1,
        0,
        strtolower($r)
    ];
}


// ============================================================
// FINE SETTINGS
// ============================================================
$fine_rules = [];


try {

    $stmtRules =
        $pdo->query(
            'SELECT * FROM fine_setting ORDER BY id ASC'
        );


    $fine_rules =
        $stmtRules->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (Throwable $e) {

    $fine_rules = [];
}


// ============================================================
// STUDENTS
// ============================================================
$studentWhere = [
    '1=1'
];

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


if ($roll !== '') {

    $studentWhere[] =
        'roll_number = :roll';

    $studentParams[':roll'] =
        $roll;
}


$studentSql = '

    SELECT
        id,
        name,
        roll_number,
        class,
        section

    FROM students

    WHERE '
    .
    implode(
        ' AND ',
        $studentWhere
    )
    .
    '
';


$studentStmt =
    $pdo->prepare(
        $studentSql
    );


$studentStmt->execute(
    $studentParams
);


$students =
    $studentStmt->fetchAll(
        PDO::FETCH_ASSOC
    );


// ============================================================
// STUDENT ID MAP
// ============================================================
$studentById = [];

$studentIds = [];


foreach ($students as $st) {

    $sid =
        (int)$st['id'];

    $studentById[$sid] =
        $st;

    $studentIds[] =
        $sid;
}


// ============================================================
// DATA CONTAINERS
// ============================================================
$attendanceDays = [];

$manualFines = [];

$overrides = [];


// ============================================================
// LOAD DATA
// ============================================================
if (!empty($studentIds)) {

    $idPlaceholders =
        implode(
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


    $attParams =
        array_merge(
            $studentIds,
            [
                $start_date,
                $end_date
            ]
        );


    $attStmt =
        $pdo->prepare(
            $attSql
        );


    $attStmt->execute(
        $attParams
    );


    while (
        $a =
        $attStmt->fetch(
            PDO::FETCH_ASSOC
        )
    ) {

        $sid =
            (int)$a['student_id'];

        $date =
            $a['attendance_date'];

        $sess =
            sessionKey(
                $a['attendance_session']
                ?? ''
            );

        $stat =
            statusKey(
                $a['status']
                ?? ''
            );

        $fine =
            (float)(
                $a['fine_amount']
                ?? 0
            );


        if (
            !isset(
                $attendanceDays[$sid][$date]
            )
        ) {

            $attendanceDays[$sid][$date] = [

                'morning' =>
                    null,

                'afternoon' =>
                    null,

                'stored_positive_fine' =>
                    0.0,

                'fine_statuses' =>
                    [],
            ];
        }


        if (
            $sess === 'morning' ||
            $sess === 'afternoon'
        ) {

            $attendanceDays[$sid][$date][$sess]
                =
                $stat;
        }


        // Historical positive saved fine trusted
        if (
            $stat === 'absent'
            &&
            $fine > 0
        ) {

            $attendanceDays[$sid][$date]
            ['stored_positive_fine']
                +=
                $fine;
        }


        $fs =
            strtolower(
                trim(
                    (string)(
                        $a['fine_status']
                        ?? ''
                    )
                )
            );


        if ($fs !== '') {

            $attendanceDays[$sid][$date]
            ['fine_statuses'][]
                =
                $fs;
        }
    }


    // ========================================================
    // DAILY MANUAL / ADMIN FINE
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


        $fineParams =
            array_merge(
                $studentIds,
                [
                    $start_date,
                    $end_date
                ]
            );


        $fineStmt =
            $pdo->prepare(
                $fineSql
            );


        $fineStmt->execute(
            $fineParams
        );


        while (
            $f =
            $fineStmt->fetch(
                PDO::FETCH_ASSOC
            )
        ) {

            $sid =
                (int)$f['student_id'];

            $amt =
                (float)$f['amount'];


            if ($amt > 0) {

                $manualFines[$sid]
                [$f['fine_date']]
                    =
                    $amt;
            }
        }

    } catch (Throwable $e) {

        // fines table unavailable হলেও report চলবে
    }


    // ========================================================
    // MONTHLY OVERRIDES
    // ========================================================
    try {

        $ovSql = "

            SELECT
                id,
                student_id,
                month,
                final_amount,
                reason

            FROM monthly_fine_overrides

            WHERE
                student_id
                IN ($idPlaceholders)

                AND month
                BETWEEN ? AND ?

            ORDER BY
                student_id,
                month
        ";


        $ovParams =
            array_merge(
                $studentIds,
                [
                    $from_month,
                    $to_month
                ]
            );


        $ovStmt =
            $pdo->prepare(
                $ovSql
            );


        $ovStmt->execute(
            $ovParams
        );


        while (
            $o =
            $ovStmt->fetch(
                PDO::FETCH_ASSOC
            )
        ) {

            $sid =
                (int)$o['student_id'];

            $m =
                trim(
                    (string)$o['month']
                );


            $overrides[$sid][$m]
                =
                $o;
        }

    } catch (Throwable $e) {

        // Report can still work without monthly override table
    }
}


// ============================================================
// CALCULATE STUDENT TOTALS
// ============================================================
$allRows = [];

$summaryMap = [];


foreach ($students as $st) {

    $sid =
        (int)$st['id'];


    [
        $morningRate,
        $afternoonRate,
        $matchedRule
    ] =
        getFineRates(

            $st['class'],

            $st['section'],

            $fine_rules
        );


    $dates = [];


    if (
        !empty(
            $attendanceDays[$sid]
        )
    ) {

        $dates =
            array_keys(
                $attendanceDays[$sid]
            );
    }


    if (
        !empty(
            $manualFines[$sid]
        )
    ) {

        $dates =
            array_unique(
                array_merge(

                    $dates,

                    array_keys(
                        $manualFines[$sid]
                    )
                )
            );
    }


    // Daily fine -> month group
    $systemByMonth = [];

    $hasUnpaid =
        false;


    foreach ($dates as $date) {

        $monthKey =
            substr(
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


        $dailyAmount =
            0.0;


        // ====================================================
        // 1. MANUAL FINE
        // ====================================================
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

            $hasUnpaid =
                true;

        } else {

            $day =
                $attendanceDays[$sid][$date]
                ?? null;


            if ($day) {

                // ============================================
                // 2. SAVED FINE
                // ============================================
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

                        $hasUnpaid =
                            true;
                    }

                } else {

                    // ========================================
                    // 3. ATTENDANCE STATUS FALLBACK
                    // ========================================
                    $morningStatus =
                        $day['morning'];

                    $afternoonStatus =
                        $day['afternoon'];


                    if (
                        $morningStatus
                        ===
                        'absent'
                    ) {

                        $dailyAmount =
                            $morningRate;

                    } elseif (
                        $morningStatus
                        ===
                        'present'
                        &&
                        $afternoonStatus
                        ===
                        'absent'
                    ) {

                        $dailyAmount =
                            $afternoonRate;
                    }


                    if (
                        $dailyAmount > 0
                    ) {

                        $hasUnpaid =
                            true;
                    }
                }
            }
        }


        if (
            $dailyAmount > 0
        ) {

            if (
                !isset(
                    $systemByMonth[$monthKey]
                )
            ) {

                $systemByMonth[$monthKey]
                    =
                    0.0;
            }


            $systemByMonth[$monthKey]
                +=
                $dailyAmount;
        }
    }


    // ========================================================
    // MONTHLY OVERRIDES
    // ========================================================
    $studentOverrides =
        $overrides[$sid]
        ?? [];


    $months =
        array_unique(
            array_merge(

                array_keys(
                    $systemByMonth
                ),

                array_keys(
                    $studentOverrides
                )
            )
        );


    sort($months);


    $systemTotal =
        0.0;

    $finalTotal =
        0.0;

    $hasOverride =
        false;

    $reasonParts =
        [];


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

            $hasOverride =
                true;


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


            // Existing monthly override logic unchanged
            if (
                $overrideAmount !== null
                &&
                (float)$overrideAmount == 0.0
                &&
                $overrideReason !== ''
            ) {

                $monthFinal =
                    0.0;

            } elseif (
                $overrideAmount !== null
                &&
                (float)$overrideAmount == 0.0
                &&
                $overrideReason === ''
            ) {

                $monthFinal =
                    $monthSystem;

            } elseif (
                $overrideAmount !== null
            ) {

                $monthFinal =
                    (float)$overrideAmount;
            }


            if (
                $overrideReason !== ''
            ) {

                if (
                    $from_month
                    ===
                    $to_month
                ) {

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
                        .
                        ': '
                        .
                        $overrideReason;
                }
            }
        }


        $finalTotal +=
            $monthFinal;
    }


    $overrideReasonText =
        implode(
            ' | ',
            $reasonParts
        );


    // ========================================================
    // CLASS SUMMARY
    // ========================================================
    $classKey =
        (string)$st['class'];


    if (
        !isset(
            $summaryMap[$classKey]
        )
    ) {

        $summaryMap[$classKey]
            =
            0.0;
    }


    $summaryMap[$classKey]
        +=
        $finalTotal;


    // ========================================================
    // MAIN STUDENT LIST
    // ========================================================
    if (
        $systemTotal > 0
        ||
        $hasOverride
    ) {

        $allRows[] = [

            'student_id' =>
                $sid,

            'name' =>
                $st['name'],

            'roll_number' =>
                $st['roll_number'],

            'class' =>
                $st['class'],

            'section' =>
                $st['section'],

            'system_total' =>
                $systemTotal,

            'override_reason' =>
                $overrideReasonText,

            'final_total' =>
                $finalTotal,

            'has_override' =>
                $hasOverride,

            'fine_status' =>
                (
                    $finalTotal > 0
                    &&
                    $hasUnpaid
                )
                ? 'unpaid'
                : (
                    ($finalTotal > 0)
                    ? 'unpaid'
                    : 'paid'
                ),

            '_matched_rule' =>
                $matchedRule,

            '_morning_rate' =>
                $morningRate,

            '_afternoon_rate' =>
                $afternoonRate,
        ];
    }
}


// ============================================================
// STUDENT SORT
// ============================================================
usort(
    $allRows,
    function ($a, $b) {

        $ca =
            is_numeric(
                $a['class']
            )
            ? (int)$a['class']
            : 9999;


        $cb =
            is_numeric(
                $b['class']
            )
            ? (int)$b['class']
            : 9999;


        if ($ca !== $cb) {

            return
                $ca
                <=>
                $cb;
        }


        $cmpSec =
            strnatcasecmp(
                (string)$a['section'],
                (string)$b['section']
            );


        if ($cmpSec !== 0) {

            return
                $cmpSec;
        }


        $ra =
            rollSortValue(
                $a['roll_number']
            );

        $rb =
            rollSortValue(
                $b['roll_number']
            );


        if (
            $ra[0]
            !==
            $rb[0]
        ) {

            return
                $ra[0]
                <=>
                $rb[0];
        }


        if (
            $ra[1]
            !==
            $rb[1]
        ) {

            return
                $ra[1]
                <=>
                $rb[1];
        }


        return strcmp(
            $ra[2],
            $rb[2]
        );
    }
);


// ============================================================
// CLASS SUMMARY SORT
// ============================================================
uksort(
    $summaryMap,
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


        return
            strnatcasecmp(
                (string)$a,
                (string)$b
            );
    }
);


// ============================================================
// SUMMARY ROWS
// ============================================================
$summary_rows = [];


foreach (
    $summaryMap
    as
    $className => $classTotal
) {

    $summary_rows[] = [

        'class' =>
            $className,

        'class_total_final' =>
            $classTotal,
    ];
}


// ============================================================
// PAGINATION
// ============================================================
$total_records =
    count(
        $allRows
    );


$total_pages =
    max(
        1,
        (int)ceil(
            $total_records
            /
            $limit
        )
    );


if (
    $page
    >
    $total_pages
) {

    $page =
        $total_pages;
}


$start_from =
    ($page - 1)
    *
    $limit;


$rows =
    $print_mode

    ? $allRows

    : array_slice(
        $allRows,
        $start_from,
        $limit
    );


// ============================================================
// HEADER
// ============================================================
if (
    $_SESSION['role']
    ===
    'admin'
) {

    require '../admin/header_admin.php';

} else {

    require '../header.php';
}

?>


<style>

/* -------------------- Screen -------------------- */

.report-card {
    border: 1px solid #e8e8e8;
    border-radius: 12px;
    overflow: hidden;
}

.report-title {
    font-weight: 800;
    letter-spacing: .2px;
}

.small-muted {
    color: #6c757d;
    font-size: 12px;
}

.print-header,
.print-footer {
    display: none;
}


/* -------------------- Standard Multi-page Print -------------------- */

@media print {

    @page {
        size: A4 landscape;
        margin: 10mm 8mm 12mm 8mm;
    }

    html,
    body {
        background: #fff !important;
        font-family: Arial, "Noto Sans Bengali", sans-serif !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    header,
    footer,
    nav,
    .navbar,
    .sidebar,
    .topbar,
    .no-print {
        display: none !important;
    }

    .container {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .print-header {
        display: block !important;
        margin-bottom: 5mm;
    }

    .print-footer {
        display: block !important;
        position: static !important;
        margin-top: 8mm;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }

    .report-card {
        border: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    .print-summary {
        width: 55% !important;
        max-width: 55% !important;
        margin-bottom: 5mm !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }

    .table-responsive {
        overflow: visible !important;
    }

    table {
        width: 100% !important;
        border-collapse: collapse !important;
        table-layout: auto !important;
        font-size: 9.5pt !important;
        margin: 0 !important;
    }

    thead {
        display: table-header-group !important;
    }

    tfoot {
        display: table-footer-group !important;
    }

    th,
    td {
        border: 1px solid #222 !important;
        padding: 4px 5px !important;
        vertical-align: middle !important;
        color: #000 !important;
        background: #fff !important;
    }

    thead th {
        font-weight: 700 !important;
        background: #ececec !important;
    }

    tr,
    td,
    th {
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }

    .main-report-table th:nth-child(1),
    .main-report-table td:nth-child(1) {
        width: 7%;
    }

    .main-report-table th:nth-child(2),
    .main-report-table td:nth-child(2) {
        width: 24%;
    }

    .main-report-table th:nth-child(3),
    .main-report-table td:nth-child(3) {
        width: 11%;
    }

    .main-report-table th:nth-child(4),
    .main-report-table td:nth-child(4),
    .main-report-table th:nth-child(5),
    .main-report-table td:nth-child(5) {
        width: 13%;
        white-space: nowrap;
    }

    .main-report-table th:nth-child(6),
    .main-report-table td:nth-child(6) {
        width: 22%;
    }

    .main-report-table th:nth-child(7),
    .main-report-table td:nth-child(7) {
        width: 10%;
        white-space: nowrap;
    }

    .badge {
        border: 1px solid #444 !important;
        color: #000 !important;
        background: #fff !important;
        padding: 2px 5px !important;
    }

    .no-print-badge {
        display: none !important;
    }

    .signature-box {
        display: flex !important;
        justify-content: space-between !important;
        gap: 20px !important;
    }

    .signature {
        width: 30% !important;
        text-align: center !important;
    }

    .signature .sig-line {
        border-top: 1px solid #222 !important;
        margin-top: 20px !important;
    }
}


.signature-box {
    display: flex;
    justify-content: space-between;
    gap: 20px;
}

.signature {
    width: 32%;
    text-align: center;
}

.signature .sig-line {
    border-top: 1px solid #222;
    margin-top: 24px;
}

</style>


<div class="container mt-4">


    <!-- =====================================================
         PRINT HEADER
    ====================================================== -->
    <div class="print-header">

        <div style="text-align:center;">

            <div
                style="
                    font-size:18px;
                    font-weight:800;
                "
            >
                Digital Attendance System
            </div>


            <div
                style="
                    font-size:14px;
                    font-weight:700;
                    margin-top:2px;
                "
            >
                Student Fine Report
            </div>


            <div
                style="
                    font-size:11px;
                    margin-top:4px;
                "
            >

                Period:
                <?= htmlspecialchars(
                    $range_label
                ) ?>


                <?php
                if ($class) {
                    echo
                        " | Class: "
                        .
                        htmlspecialchars(
                            $class
                        );
                }
                ?>


                <?php
                if ($section) {
                    echo
                        " | Section: "
                        .
                        htmlspecialchars(
                            $section
                        );
                }
                ?>


                <?php
                if ($roll) {
                    echo
                        " | Roll: "
                        .
                        htmlspecialchars(
                            $roll
                        );
                }
                ?>


                | Total Students:
                <?= (int)$total_records ?>

            </div>


            <hr
                style="
                    border-top:1px solid #222;
                    margin:8px 0 0;
                "
            >

        </div>

    </div>



    <!-- =====================================================
         TITLE + PRINT BUTTON
    ====================================================== -->
    <div
        class="
            d-flex
            justify-content-between
            align-items-center
            mb-3
            no-print
        "
    >

        <div>

            <h3
                class="
                    text-primary
                    mb-0
                    report-title
                "
            >

                <i class="fas fa-file-invoice-dollar"></i>

                জরিমানা রিপোর্ট

            </h3>


            <div class="small-muted">

                System Total
                (Saved Fine + Attendance Status Fallback)
                +
                Final Total
                (Override হলে Edited)

            </div>

        </div>


        <a
            href="?<?= htmlspecialchars(
                http_build_query([
                    'from_date' => $from_date,
                    'to_date'   => $to_date,
                    'class'     => $class,
                    'section'   => $section,
                    'roll'      => $roll,
                    'print'     => 1,
                ])
            ) ?>"
            target="_blank"
            class="btn btn-outline-dark"
        >

            প্রিন্ট / PDF (সব)

        </a>

    </div>



    <!-- =====================================================
         FILTER FORM
    ====================================================== -->
    <form
        method="get"
        class="
            row
            g-2
            no-print
            shadow-sm
            p-3
            bg-white
            rounded
            border
            mb-4
        "
    >


        <!-- FROM DATE -->
        <div class="col-md-2">

            <label
                class="
                    small
                    fw-bold
                "
            >
                তারিখ থেকে
            </label>


            <input
                type="date"
                name="from_date"
                value="<?= htmlspecialchars(
                    $from_date
                ) ?>"
                class="form-control"
                required
            >

        </div>



        <!-- TO DATE -->
        <div class="col-md-2">

            <label
                class="
                    small
                    fw-bold
                "
            >
                তারিখ পর্যন্ত
            </label>


            <input
                type="date"
                name="to_date"
                value="<?= htmlspecialchars(
                    $to_date
                ) ?>"
                class="form-control"
                required
            >

        </div>



        <!-- CLASS -->
        <div class="col-md-2">

            <label
                class="
                    small
                    fw-bold
                "
            >
                ক্লাস
            </label>


            <select
                name="class"
                id="classSelect"
                class="form-select"
                onchange="fetchSections(this.value)"
            >

                <option value="">
                    সকল ক্লাস
                </option>


                <?php for ($i = 6; $i <= 12; $i++): ?>

                    <option
                        value="<?= $i ?>"
                        <?= (
                            (string)$class
                            ===
                            (string)$i
                        )
                        ? 'selected'
                        : ''
                        ?>
                    >

                        Class
                        <?= $i ?>

                    </option>

                <?php endfor; ?>

            </select>

        </div>



        <!-- SECTION -->
        <div class="col-md-2">

            <label
                class="
                    small
                    fw-bold
                "
            >
                সেকশন
            </label>


            <select
                name="section"
                id="sectionSelect"
                class="form-select"
            >

                <option value="">
                    সকল সেকশন
                </option>


                <?php if ($section): ?>

                    <option
                        value="<?= htmlspecialchars(
                            $section
                        ) ?>"
                        selected
                    >

                        <?= htmlspecialchars(
                            $section
                        ) ?>

                    </option>

                <?php endif; ?>

            </select>

        </div>



        <!-- ROLL -->
        <div class="col-md-2">

            <label
                class="
                    small
                    fw-bold
                "
            >
                রোল
            </label>


            <input
                type="text"
                name="roll"
                value="<?= htmlspecialchars(
                    $roll
                ) ?>"
                class="form-control"
                placeholder="রোল"
            >

        </div>



        <!-- SEARCH BUTTON -->
        <div
            class="
                col-md-2
                d-grid
            "
        >

            <label>&nbsp;</label>


            <button
                type="submit"
                class="
                    btn
                    btn-primary
                    fw-bold
                "
            >

                অনুসন্ধান

            </button>

        </div>

    </form>



    <!-- =====================================================
         SUMMARY
    ====================================================== -->
    <?php if (!empty($summary_rows)): ?>

        <div class="row mb-4">

            <div
                class="
                    col-md-6
                    print-summary
                "
            >

                <div
                    class="
                        report-card
                        bg-white
                        shadow-sm
                    "
                >

                    <div
                        class="
                            p-3
                            border-bottom
                        "
                    >

                        <div class="fw-bold">

                            ক্লাসওয়াইজ মোট জরিমানা (Final)

                        </div>


                        <div class="small-muted">

                            Saved fine না থাকলে
                            attendance status + fine setting
                            থেকে হিসাব করা হয়েছে

                        </div>

                    </div>



                    <div class="table-responsive">

                        <table
                            class="
                                table
                                table-sm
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

                            $grand_total = 0;


                            foreach (
                                $summary_rows
                                as
                                $sum
                            ):

                                $grand_total +=
                                    (float)
                                    $sum[
                                        'class_total_final'
                                    ];

                            ?>


                                <tr>

                                    <td>

                                        Class
                                        <?= htmlspecialchars(
                                            $sum['class']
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
                                            (float)
                                            $sum[
                                                'class_total_final'
                                            ],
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
                                            $grand_total,
                                            2
                                        ) ?>

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

        </div>

    <?php endif; ?>



    <!-- =====================================================
         MAIN TABLE
    ====================================================== -->
    <div
        class="
            report-card
            bg-white
            shadow-sm
            mb-3
        "
    >

        <div
            class="
                p-3
                border-bottom
                d-flex
                justify-content-between
                align-items-center
            "
        >

            <div class="fw-bold">

                Student-wise Fine List

            </div>


            <div class="small-muted">

                <?php if ($print_mode): ?>

                    Total
                    <?= $total_records ?>
                    students

                <?php else: ?>

                    Showing
                    <?= count($rows) ?>
                    rows

                    |

                    Page
                    <?= $page ?>
                    /
                    <?= $total_pages ?>

                <?php endif; ?>

            </div>

        </div>



        <div class="table-responsive">

            <table
                class="
                    table
                    table-hover
                    align-middle
                    mb-0
                    main-report-table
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
                            Roll
                        </th>

                        <th class="text-start">
                            Name
                        </th>

                        <th>
                            Class & Sec
                        </th>

                        <th>
                            System Total
                        </th>

                        <th>
                            Final Total
                        </th>

                        <th class="text-start">
                            Reason
                        </th>

                        <th>
                            Fine Status
                        </th>

                    </tr>

                </thead>



                <tbody class="text-center">


                <?php if ($rows): ?>


                    <?php foreach ($rows as $r): ?>


                        <?php

                        $system =
                            (float)
                            $r['system_total'];


                        $reason =
                            trim(
                                (string)(
                                    $r[
                                        'override_reason'
                                    ]
                                    ?? ''
                                )
                            );


                        $edited =
                            !empty(
                                $r['has_override']
                            )
                            &&
                            (
                                abs(
                                    (float)
                                    $r['final_total']
                                    -
                                    $system
                                )
                                >
                                0.0001
                                ||
                                $reason !== ''
                            );

                        ?>


                        <tr>


                            <td>

                                <?= htmlspecialchars(
                                    $r['roll_number']
                                ) ?>

                            </td>


                            <td class="text-start">

                                <?= htmlspecialchars(
                                    $r['name']
                                ) ?>

                            </td>


                            <td>

                                <?= htmlspecialchars(
                                    $r['class']
                                ) ?>

                                -

                                <?= htmlspecialchars(
                                    $r['section']
                                ) ?>

                            </td>


                            <td class="fw-bold">

                                ৳
                                <?= number_format(
                                    $system,
                                    2
                                ) ?>

                            </td>


                            <td
                                class="
                                    fw-bold
                                    text-danger
                                "
                            >

                                ৳
                                <?= number_format(
                                    (float)
                                    $r['final_total'],
                                    2
                                ) ?>


                                <?php if ($edited): ?>

                                    <span
                                        class="
                                            badge
                                            bg-warning
                                            text-dark
                                            ms-1
                                            no-print-badge
                                        "
                                    >

                                        Edited

                                    </span>

                                <?php endif; ?>

                            </td>


                            <td class="text-start">

                                <?= htmlspecialchars(
                                    $r[
                                        'override_reason'
                                    ]
                                    ?? ''
                                ) ?>

                            </td>


                            <td>

                                <?php

                                $status =
                                    strtolower(
                                        trim(
                                            (string)(
                                                $r[
                                                    'fine_status'
                                                ]
                                                ?? ''
                                            )
                                        )
                                    );


                                if ($status === '') {

                                    $status =
                                        (
                                            (float)
                                            $r['final_total']
                                            >
                                            0
                                        )
                                        ? 'unpaid'
                                        : 'paid';
                                }

                                ?>


                                <span class="badge bg-info">

                                    <?= strtoupper(
                                        htmlspecialchars(
                                            $status
                                        )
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
                                py-4
                                text-muted
                            "
                        >

                            কোনো তথ্য পাওয়া যায়নি।

                        </td>

                    </tr>


                <?php endif; ?>


                </tbody>

            </table>

        </div>

    </div>



    <!-- =====================================================
         PAGINATION
    ====================================================== -->
    <?php if (
        !$print_mode
        &&
        $total_pages > 1
    ): ?>

        <nav
            aria-label="Page navigation"
            class="no-print"
        >

            <ul
                class="
                    pagination
                    justify-content-center
                "
            >


                <li
                    class="
                        page-item
                        <?= (
                            $page <= 1
                        )
                        ? 'disabled'
                        : ''
                        ?>
                    "
                >

                    <a
                        class="page-link"
                        href="?<?= http_build_query(
                            array_merge(
                                $_GET,
                                [
                                    'page' =>
                                        $page - 1
                                ]
                            )
                        ) ?>"
                    >

                        Previous

                    </a>

                </li>


                <?php

                $range = 2;


                for (
                    $i = 1;
                    $i <= $total_pages;
                    $i++
                ):

                    if (
                        $i == 1
                        ||
                        $i == $total_pages
                        ||
                        (
                            $i >= $page - $range
                            &&
                            $i <= $page + $range
                        )
                    ):

                ?>


                    <li
                        class="
                            page-item
                            <?= (
                                $i == $page
                            )
                            ? 'active'
                            : ''
                            ?>
                        "
                    >

                        <a
                            class="page-link"
                            href="?<?= http_build_query(
                                array_merge(
                                    $_GET,
                                    [
                                        'page' =>
                                            $i
                                    ]
                                )
                            ) ?>"
                        >

                            <?= $i ?>

                        </a>

                    </li>


                <?php

                    elseif (
                        $i
                        ==
                        $page
                        -
                        $range
                        -
                        1
                        ||
                        $i
                        ==
                        $page
                        +
                        $range
                        +
                        1
                    ):

                ?>


                    <li
                        class="
                            page-item
                            disabled
                        "
                    >

                        <span class="page-link">
                            ...
                        </span>

                    </li>


                <?php

                    endif;

                endfor;

                ?>


                <li
                    class="
                        page-item
                        <?= (
                            $page
                            >=
                            $total_pages
                        )
                        ? 'disabled'
                        : ''
                        ?>
                    "
                >

                    <a
                        class="page-link"
                        href="?<?= http_build_query(
                            array_merge(
                                $_GET,
                                [
                                    'page' =>
                                        $page + 1
                                ]
                            )
                        ) ?>"
                    >

                        Next

                    </a>

                </li>

            </ul>


            <p
                class="
                    text-center
                    text-muted
                    small
                    mb-0
                "
            >

                Showing page
                <?= $page ?>

                of
                <?= $total_pages ?>

                (Total
                <?= $total_records ?>
                students)

            </p>

        </nav>

    <?php endif; ?>



    <!-- =====================================================
         PRINT FOOTER / SIGNATURE
    ====================================================== -->
    <div class="print-footer">

        <div class="line"></div>


        <div
            class="signature-box"
            style="margin-top:10px;"
        >


            <div class="signature">

                <div class="sig-line"></div>

                <div
                    style="
                        font-size:12px;
                    "
                >
                    Prepared By
                </div>

            </div>



            <div class="signature">

                <div class="sig-line"></div>

                <div
                    style="
                        font-size:12px;
                    "
                >
                    Checked By
                </div>

            </div>



            <div class="signature">

                <div class="sig-line"></div>

                <div
                    style="
                        font-size:12px;
                    "
                >
                    Principal / Head
                </div>

            </div>


        </div>

    </div>

</div>



<script>

// ============================================================
// SECTION AJAX
// ============================================================
function fetchSections(className) {

    const sectionDropdown =
        document.getElementById(
            'sectionSelect'
        );


    if (!sectionDropdown) {
        return;
    }


    if (!className) {

        sectionDropdown.innerHTML =
            '<option value="">সকল সেকশন</option>';

        return;
    }


    sectionDropdown.innerHTML =
        '<option value="">লোডিং...</option>';


    fetch(
        '../admin/get_sections_ajax.php?class='
        +
        encodeURIComponent(
            className
        )
    )

    .then(
        res =>
            res.json()
    )

    .then(
        data => {

            sectionDropdown.innerHTML =
                '<option value="">সকল সেকশন</option>';


            data.forEach(
                sec => {

                    sectionDropdown.innerHTML +=
                        `<option value="${sec}">${sec}</option>`;
                }
            );
        }
    )

    .catch(
        err => {

            console.error(
                'Error fetching sections:',
                err
            );


            sectionDropdown.innerHTML =
                '<option value="">সকল সেকশন</option>';
        }
    );
}


// ============================================================
// PAGE LOAD
// ============================================================
window.onload = function() {

    const classSelect =
        document.getElementById(
            'classSelect'
        );


    const sectionSelect =
        document.getElementById(
            'sectionSelect'
        );


    if (
        !classSelect
        ||
        !sectionSelect
    ) {
        return;
    }


    const currentClass =
        classSelect.value;


    if (
        currentClass
        &&
        sectionSelect.value === ''
    ) {

        fetchSections(
            currentClass
        );
    }
};

</script>



<?php if ($print_mode): ?>

<script>

window.addEventListener(
    'load',
    function () {

        setTimeout(
            function () {

                window.print();

            },
            350
        );
    }
);

</script>

<?php endif; ?>



<?php

// ============================================================
// FOOTER
// ============================================================
if (
    $_SESSION['role']
    ===
    'admin'
) {

    require '../admin/footer_admin.php';

} else {

    require '../footer.php';
}

?>