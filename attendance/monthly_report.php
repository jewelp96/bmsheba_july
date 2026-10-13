<?php
session_start();
require '../config.php';


// ============================================================
// 1. LOGIN CHECK
// ============================================================
if (
    !isset($_SESSION['user_id']) ||
    !in_array(
        $_SESSION['role'] ?? '',
        ['teacher', 'admin'],
        true
    )
) {
    header('Location: ../login.php');
    exit;
}


$page_title = 'Attendance Report (Custom Date)';


// ============================================================
// 2. LOAD CLASS + SECTION
// ============================================================
$class_sections_map = [];

try {

    $stmt_sec = $pdo->query("
        SELECT
            class_name,
            section_name
        FROM class_section
        ORDER BY
            (class_name + 0) ASC,
            section_name ASC
    ");

    $all_data = $stmt_sec->fetchAll(
        PDO::FETCH_ASSOC
    );


    foreach ($all_data as $row) {

        $class_sections_map[
            $row['class_name']
        ][] = $row['section_name'];
    }

} catch (PDOException $e) {

    die(
        "DB Error: "
        . $e->getMessage()
    );
}


// ============================================================
// FILTERS
// ============================================================
$class =
    $_GET['class']
    ?? '';

$section =
    $_GET['section']
    ?? '';

$from_date =
    $_GET['from_date']
    ?? date('Y-m-01');

$to_date =
    $_GET['to_date']
    ?? date('Y-m-d');


$data = [];

$msg = '';


// ============================================================
// FINE HELPER
// ============================================================
function monthlyFineNormText($value): string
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
// GET FINE RATE
// Same priority used in Fine Report
// ============================================================
function monthlyGetFineRates(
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

    $sectionNorm =
        monthlyFineNormText(
            $sectionRaw
        );


    $comboCandidates =
        array_unique([

            monthlyFineNormText(
                $classRaw
                . '-'
                . $sectionRaw
            ),

            monthlyFineNormText(
                $classRaw
                . $sectionRaw
            ),

            monthlyFineNormText(
                'CLASS'
                . $classRaw
                . '-'
                . $sectionRaw
            ),

            monthlyFineNormText(
                'CLASS'
                . $classRaw
                . $sectionRaw
            ),
        ]);


    // --------------------------------------------------------
    // 1. Exact Class + Section
    // --------------------------------------------------------
    foreach ($rules as $rule) {

        $group =
            monthlyFineNormText(
                $rule['class_group']
                ?? ''
            );


        if (
            $group !== ''
            &&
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
                )
            ];
        }
    }


    // --------------------------------------------------------
    // 2. Descriptive Section
    // --------------------------------------------------------
    $isSimpleSection =
        (bool)preg_match(
            '/^[A-Z0-9]{1,2}$/',
            $sectionNorm
        );


    if (
        !$isSimpleSection
        &&
        $sectionNorm !== ''
    ) {

        foreach ($rules as $rule) {

            if (
                monthlyFineNormText(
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
                    )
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
                )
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
                    )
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
                monthlyFineNormText(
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
                    )
                ];
            }
        }
    }


    return [
        0.0,
        0.0
    ];
}


// ============================================================
// LOAD FINE SETTINGS
// ============================================================
$fine_rules = [];

try {

    $fineStmt = $pdo->query("
        SELECT *
        FROM fine_setting
        ORDER BY id ASC
    ");

    $fine_rules =
        $fineStmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (Throwable $e) {

    $fine_rules = [];
}


// ============================================================
// REPORT
// ============================================================
if (
    $class
    &&
    $section
    &&
    $from_date
    &&
    $to_date
) {

    // --------------------------------------------------------
    // Students
    // --------------------------------------------------------
    $stu = $pdo->prepare("
        SELECT
            id,
            name,
            roll_number
        FROM students
        WHERE
            class = ?
            AND section = ?
        ORDER BY roll_number
    ");


    $stu->execute([
        $class,
        $section
    ]);


    $students =
        $stu->fetchAll(
            PDO::FETCH_ASSOC
        );


    if (!$students) {

        $msg =
            "কোনো শিক্ষার্থী পাওয়া যায়নি";

    } else {


        // ----------------------------------------------------
        // Fine rate for selected Class + Section
        // ----------------------------------------------------
        [
            $morningFineRate,
            $afternoonFineRate
        ] = monthlyGetFineRates(
            $class,
            $section,
            $fine_rules
        );


        foreach ($students as $s) {


            // =================================================
            // MORNING PRESENT
            // =================================================
            $mp = $pdo->prepare("
                SELECT COUNT(*)
                FROM attendance
                WHERE
                    student_id = ?
                    AND attendance_session = 'morning'
                    AND status = 'present'
                    AND attendance_date
                        BETWEEN ? AND ?
            ");


            $mp->execute([
                $s['id'],
                $from_date,
                $to_date
            ]);


            $morning_present =
                $mp->fetchColumn();


            // =================================================
            // MORNING ABSENT
            // =================================================
            $ma = $pdo->prepare("
                SELECT COUNT(*)
                FROM attendance
                WHERE
                    student_id = ?
                    AND attendance_session = 'morning'
                    AND status = 'absent'
                    AND attendance_date
                        BETWEEN ? AND ?
            ");


            $ma->execute([
                $s['id'],
                $from_date,
                $to_date
            ]);


            $morning_absent =
                $ma->fetchColumn();


            // =================================================
            // AFTERNOON ABSENT
            // =================================================
            $aa = $pdo->prepare("
                SELECT COUNT(*)
                FROM attendance
                WHERE
                    student_id = ?
                    AND attendance_session = 'afternoon'
                    AND status = 'absent'
                    AND attendance_date
                        BETWEEN ? AND ?
            ");


            $aa->execute([
                $s['id'],
                $from_date,
                $to_date
            ]);


            $afternoon_absent =
                $aa->fetchColumn();


            // =================================================
            // TOTAL FINE
            // =================================================
            $total_fine =
                0.0;


            // Attendance records date-wise
            $attFineStmt =
                $pdo->prepare("
                    SELECT
                        attendance_date,
                        attendance_session,
                        status,
                        COALESCE(
                            fine_amount,
                            0
                        ) AS fine_amount
                    FROM attendance
                    WHERE
                        student_id = ?
                        AND attendance_date
                            BETWEEN ? AND ?
                    ORDER BY
                        attendance_date ASC
                ");


            $attFineStmt->execute([
                $s['id'],
                $from_date,
                $to_date
            ]);


            $fineAttendanceDays =
                [];


            while (
                $attRow =
                $attFineStmt->fetch(
                    PDO::FETCH_ASSOC
                )
            ) {

                $date =
                    $attRow['attendance_date'];


                if (
                    !isset(
                        $fineAttendanceDays[$date]
                    )
                ) {

                    $fineAttendanceDays[$date] = [

                        'morning' =>
                            null,

                        'afternoon' =>
                            null,

                        'saved_fine' =>
                            0.0
                    ];
                }


                $sessionName =
                    strtolower(
                        trim(
                            (string)
                            $attRow[
                                'attendance_session'
                            ]
                        )
                    );


                $statusName =
                    strtolower(
                        trim(
                            (string)
                            $attRow['status']
                        )
                    );


                if (
                    $sessionName
                    ===
                    'morning'
                ) {

                    $fineAttendanceDays[$date]
                    ['morning']
                        =
                        $statusName;
                }


                if (
                    $sessionName
                    ===
                    'afternoon'
                ) {

                    $fineAttendanceDays[$date]
                    ['afternoon']
                        =
                        $statusName;
                }


                // Existing saved positive fine
                if (
                    $statusName === 'absent'
                    &&
                    (float)
                    $attRow['fine_amount']
                    > 0
                ) {

                    $fineAttendanceDays[$date]
                    ['saved_fine']
                        +=
                        (float)
                        $attRow[
                            'fine_amount'
                        ];
                }
            }


            // =================================================
            // MANUAL FINES
            // =================================================
            $manualFineDays =
                [];


            try {

                $manualStmt =
                    $pdo->prepare("
                        SELECT
                            fine_date,
                            MAX(
                                COALESCE(
                                    amount,
                                    0
                                )
                            ) AS amount
                        FROM fines
                        WHERE
                            student_id = ?
                            AND fine_date
                                BETWEEN ? AND ?
                        GROUP BY
                            fine_date
                    ");


                $manualStmt->execute([
                    $s['id'],
                    $from_date,
                    $to_date
                ]);


                while (
                    $manualRow =
                    $manualStmt->fetch(
                        PDO::FETCH_ASSOC
                    )
                ) {

                    if (
                        (float)
                        $manualRow['amount']
                        > 0
                    ) {

                        $manualFineDays[
                            $manualRow['fine_date']
                        ] =
                            (float)
                            $manualRow['amount'];
                    }
                }

            } catch (Throwable $e) {

                // fines table না থাকলেও report চলবে
            }


            // =================================================
            // ALL FINE DATES
            // =================================================
            $fineDates =
                array_unique(
                    array_merge(

                        array_keys(
                            $fineAttendanceDays
                        ),

                        array_keys(
                            $manualFineDays
                        )
                    )
                );


            foreach (
                $fineDates
                as
                $fineDate
            ) {

                $dailyFine =
                    0.0;


                // ---------------------------------------------
                // 1. Manual Fine Priority
                // ---------------------------------------------
                if (
                    isset(
                        $manualFineDays[
                            $fineDate
                        ]
                    )
                    &&
                    $manualFineDays[
                        $fineDate
                    ] > 0
                ) {

                    $dailyFine =
                        (float)
                        $manualFineDays[
                            $fineDate
                        ];

                } else {


                    $fineDay =
                        $fineAttendanceDays[
                            $fineDate
                        ]
                        ?? null;


                    if ($fineDay) {


                        // -------------------------------------
                        // 2. Saved Fine
                        // -------------------------------------
                        if (
                            (float)
                            $fineDay[
                                'saved_fine'
                            ]
                            > 0
                        ) {

                            $dailyFine =
                                (float)
                                $fineDay[
                                    'saved_fine'
                                ];

                        } else {


                            // ---------------------------------
                            // 3. Attendance Status Fallback
                            // ---------------------------------
                            $morningStatus =
                                $fineDay[
                                    'morning'
                                ];

                            $afternoonStatus =
                                $fineDay[
                                    'afternoon'
                                ];


                            if (
                                $morningStatus
                                ===
                                'absent'
                            ) {

                                $dailyFine =
                                    $morningFineRate;

                            } elseif (
                                $morningStatus
                                ===
                                'present'
                                &&
                                $afternoonStatus
                                ===
                                'absent'
                            ) {

                                $dailyFine =
                                    $afternoonFineRate;
                            }
                        }
                    }
                }


                $total_fine +=
                    $dailyFine;
            }


            // =================================================
            // DATA ROW
            // =================================================
            $data[] = [

                'roll' =>
                    $s['roll_number'],

                'name' =>
                    $s['name'],

                'mp' =>
                    $morning_present,

                'ma' =>
                    $morning_absent,

                'aa' =>
                    $afternoon_absent,

                'total_fine' =>
                    $total_fine
            ];
        }
    }
}


// ============================================================
// HEADER
// ============================================================
require '../header.php';

?>


<div class="container mt-4 main-content">

    <div
        class="
            bg-white
            p-4
            shadow
            rounded
            border
        "
    >

        <h3
            class="
                mb-4
                text-primary
                font-weight-bold
            "
        >
            📅 Date-wise Attendance Report
        </h3>


        <!-- =================================================
             FILTER
        ================================================== -->
        <form
            method="get"
            class="
                row
                g-3
                mb-4
                no-print
            "
        >


            <!-- CLASS -->
            <div class="col-md-2">

                <label
                    class="
                        form-label
                        fw-bold
                    "
                >
                    Class
                </label>


                <select
                    name="class"
                    id="classSelect"
                    class="form-select"
                    onchange="updateSections()"
                    required
                >

                    <option value="">
                        Choose Class
                    </option>


                    <?php

                    foreach (
                        $class_sections_map
                        as
                        $cls => $secs
                    ) {

                        $selected =
                            (
                                $class
                                ==
                                $cls
                            )
                            ? 'selected'
                            : '';


                        echo
                            "<option value=\""
                            .
                            htmlspecialchars(
                                $cls
                            )
                            .
                            "\" $selected>"
                            .
                            "Class "
                            .
                            htmlspecialchars(
                                $cls
                            )
                            .
                            "</option>";
                    }

                    ?>

                </select>

            </div>



            <!-- SECTION -->
            <div class="col-md-2">

                <label
                    class="
                        form-label
                        fw-bold
                    "
                >
                    Section
                </label>


                <select
                    name="section"
                    id="sectionSelect"
                    class="form-select"
                    required
                >

                    <option value="">
                        Choose Section
                    </option>

                </select>

            </div>



            <!-- FROM DATE -->
            <div class="col-md-3">

                <label
                    class="
                        form-label
                        fw-bold
                    "
                >
                    From Date
                </label>


                <input
                    type="date"
                    name="from_date"
                    class="form-control"
                    value="<?= htmlspecialchars(
                        $from_date
                    ) ?>"
                    required
                >

            </div>



            <!-- TO DATE -->
            <div class="col-md-3">

                <label
                    class="
                        form-label
                        fw-bold
                    "
                >
                    To Date
                </label>


                <input
                    type="date"
                    name="to_date"
                    class="form-control"
                    value="<?= htmlspecialchars(
                        $to_date
                    ) ?>"
                    required
                >

            </div>



            <!-- BUTTON -->
            <div
                class="
                    col-md-2
                    d-flex
                    align-items-end
                "
            >

                <button
                    class="
                        btn
                        btn-primary
                        w-100
                        shadow-sm
                    "
                >
                    Show Report
                </button>

            </div>

        </form>



        <?php if ($msg): ?>

            <div
                class="
                    alert
                    alert-warning
                    border-0
                    shadow-sm
                "
            >
                <?= htmlspecialchars(
                    $msg
                ) ?>
            </div>

        <?php endif; ?>



        <?php if ($data): ?>


            <!-- =============================================
                 REPORT PERIOD
            ============================================== -->
            <div
                class="
                    d-flex
                    justify-content-between
                    mb-2
                "
            >

                <h5>

                    Report Period:

                    <span class="text-secondary">

                        <?= date(
                            'd M Y',
                            strtotime(
                                $from_date
                            )
                        ) ?>

                        to

                        <?= date(
                            'd M Y',
                            strtotime(
                                $to_date
                            )
                        ) ?>

                    </span>

                </h5>


                <button
                    onclick="window.print()"
                    class="
                        btn
                        btn-sm
                        btn-outline-secondary
                        no-print
                    "
                >
                    Print Report
                </button>

            </div>



            <!-- =============================================
                 TABLE
            ============================================== -->
            <div class="table-responsive">

                <table
                    class="
                        table
                        table-bordered
                        table-hover
                        align-middle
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

                            <th>
                                Name
                            </th>

                            <th>
                                Morning Present
                            </th>

                            <th>
                                Morning Absent
                            </th>

                            <th>
                                Afternoon Absent
                            </th>

                            <!-- NEW COLUMN -->
                            <th>
                                Total Fine
                            </th>

                        </tr>

                    </thead>



                    <tbody class="text-center">


                    <?php foreach ($data as $r): ?>


                        <tr>


                            <td class="fw-bold">

                                <?= htmlspecialchars(
                                    $r['roll']
                                ) ?>

                            </td>


                            <td class="text-start">

                                <?= htmlspecialchars(
                                    $r['name']
                                ) ?>

                            </td>


                            <td
                                class="
                                    text-success
                                    fw-bold
                                "
                            >

                                <?= (int)$r['mp'] ?>
                                Days

                            </td>


                            <td
                                class="
                                    text-danger
                                    fw-bold
                                "
                            >

                                <?= (int)$r['ma'] ?>
                                Days

                            </td>


                            <td
                                class="
                                    text-warning
                                    fw-bold
                                "
                            >

                                <?= (int)$r['aa'] ?>
                                Days

                            </td>


                            <!-- NEW TOTAL FINE COLUMN -->
                            <td
                                class="
                                    text-primary
                                    fw-bold
                                "
                            >

                                ৳
                                <?= number_format(
                                    (float)
                                    $r['total_fine'],
                                    2
                                ) ?>

                            </td>


                        </tr>


                    <?php endforeach; ?>


                    </tbody>

                </table>

            </div>


        <?php endif; ?>


    </div>

</div>



<script>

// ============================================================
// PHP CLASS / SECTION DATA
// ============================================================
const sectionsByClass =
    <?= json_encode(
        $class_sections_map
    ) ?>;


function updateSections() {

    const classVal =
        document.getElementById(
            'classSelect'
        ).value;


    const sectionSelect =
        document.getElementById(
            'sectionSelect'
        );


    const currentSection =
        <?= json_encode(
            $section
        ) ?>;


    sectionSelect.innerHTML =
        '<option value="">Choose Section</option>';


    if (
        classVal
        &&
        sectionsByClass[classVal]
    ) {

        sectionsByClass[
            classVal
        ].forEach(
            sec => {

                const option =
                    document.createElement(
                        'option'
                    );


                option.value =
                    sec;

                option.textContent =
                    sec;


                if (
                    sec ===
                    currentSection
                ) {

                    option.selected =
                        true;
                }


                sectionSelect.appendChild(
                    option
                );
            }
        );
    }
}


// Page load
window.onload =
    updateSections;

</script>


<?php
require '../footer.php';
?>