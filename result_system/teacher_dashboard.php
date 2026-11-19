<?php

// File: result_system/teacher_dashboard.php



if (session_status() === PHP_SESSION_NONE) {

    session_start();

}



if (!isset($_SESSION['user_id'])) {

    header('Location: login.php');

    exit;

}



if (

    strtolower((string)($_SESSION['user_type'] ?? 'teacher'))

    === 'admin'

) {

    header('Location: admin_dashboard.php');

    exit;

}



error_reporting(0);

ini_set('display_errors', '0');



require_once __DIR__ . '/db_config.php';



$username = (string)($_SESSION['username'] ?? '');

$my_id = (int)$_SESSION['user_id'];



$ct_class = '';

$ct_section = '';

$ct_group = 'Common';

$is_ct = false;



$total_students = 0;

$total_examinees = 0;

$total_pass = 0;

$total_fail = 0;

$exam_name = 'N/A';



try {

    $stmt_ct = $pdo_result->prepare(

        "SELECT

            class_name,

            section_name,

            COALESCE(group_name, 'Common') AS group_name

         FROM class_teachers

         WHERE teacher_id = ?

         ORDER BY id DESC

         LIMIT 1"

    );



    $stmt_ct->execute([$my_id]);

    $ct_row = $stmt_ct->fetch(PDO::FETCH_ASSOC);



    // পুরোনো data-তে username save থাকলে fallback।

    if (!$ct_row && $username !== '') {

        $legacy_stmt = $pdo_result->prepare(

            "SELECT

                class_name,

                section_name,

                COALESCE(group_name, 'Common') AS group_name

             FROM class_teachers

             WHERE CAST(teacher_id AS CHAR) = ?

             ORDER BY id DESC

             LIMIT 1"

        );



        $legacy_stmt->execute([$username]);

        $ct_row = $legacy_stmt->fetch(PDO::FETCH_ASSOC);

    }



    if ($ct_row) {

        $ct_class = trim((string)$ct_row['class_name']);

        $ct_section = trim((string)$ct_row['section_name']);

        $ct_group = trim((string)$ct_row['group_name']);

        $is_ct = true;



        $student_stmt = $pdo_att->prepare(

            "SELECT id

             FROM students

             WHERE class = ? AND section = ?"

        );



        $student_stmt->execute([

            $ct_class,

            $ct_section,

        ]);



        $student_ids = array_map(

            'intval',

            $student_stmt->fetchAll(PDO::FETCH_COLUMN)

        );



        $total_students = count($student_ids);



        $latest_exam = $pdo_result->query(

            "SELECT id, exam_name

             FROM exams

             ORDER BY id DESC

             LIMIT 1"

        )->fetch(PDO::FETCH_ASSOC);



        if ($latest_exam && $student_ids) {

            $exam_id = (int)$latest_exam['id'];

            $exam_name = (string)$latest_exam['exam_name'];



            $placeholders = implode(

                ',',

                array_fill(0, count($student_ids), '?')

            );



            $exam_params = array_merge(

                [$exam_id],

                $student_ids

            );



            $exam_stmt = $pdo_result->prepare(

                "SELECT COUNT(DISTINCT student_id)

                 FROM marks

                 WHERE exam_id = ?

                   AND student_id IN ($placeholders)"

            );



            $exam_stmt->execute($exam_params);

            $total_examinees = (int)$exam_stmt->fetchColumn();



            $fail_stmt = $pdo_result->prepare(

                "SELECT COUNT(DISTINCT student_id)

                 FROM marks

                 WHERE exam_id = ?

                   AND letter_grade = 'F'

                   AND student_id IN ($placeholders)"

            );



            $fail_stmt->execute($exam_params);

            $total_fail = (int)$fail_stmt->fetchColumn();



            $total_pass = max(

                0,

                $total_examinees - $total_fail

            );

        }

    }

} catch (Throwable $e) {

    error_log('Teacher dashboard stats: ' . $e->getMessage());

}



include __DIR__ . '/header_teacher.php';

?>



<div class="container mt-4 mb-5">

    <?php include __DIR__ . '/teacher_notice_bar.php'; ?>



    <div

        class="alert alert-success shadow

               d-flex flex-column flex-md-row

               justify-content-between align-items-md-center

               gap-3 mb-4"

    >

        <h4 class="mb-0">

            <i class="fas fa-chalkboard-teacher"></i>

            শিক্ষক ড্যাশবোর্ড

        </h4>



        <div>

            <span class="me-3">

                স্বাগতম,

                <b><?= htmlspecialchars(

                    $username,

                    ENT_QUOTES,

                    'UTF-8'

                ) ?></b>

            </span>



            <a

                href="logout.php"

                class="btn btn-danger btn-sm"

            >

                লগআউট

            </a>

        </div>

    </div>



    <?php if ($is_ct): ?>

        <div class="row g-3 mb-4">

            <div class="col-12">

                <h6 class="text-secondary border-bottom pb-2">

                    <i class="fas fa-chart-pie"></i>

                    আপনার ক্লাসের সারাংশ



                    <span class="badge bg-primary ms-2">

                        Class:

                        <?= htmlspecialchars(

                            $ct_class,

                            ENT_QUOTES,

                            'UTF-8'

                        ) ?>



                        | Sec:

                        <?= htmlspecialchars(

                            $ct_section,

                            ENT_QUOTES,

                            'UTF-8'

                        ) ?>



                        <?php if (

                            $ct_group !== '' &&

                            strcasecmp($ct_group, 'Common') !== 0

                        ): ?>

                            | Group:

                            <?= htmlspecialchars(

                                $ct_group,

                                ENT_QUOTES,

                                'UTF-8'

                            ) ?>

                        <?php endif; ?>

                    </span>

                </h6>

            </div>



            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100 bg-primary text-white">

                    <div class="card-body d-flex justify-content-between align-items-center">

                        <div>

                            <h6 class="text-uppercase small mb-1">

                                মোট ছাত্র

                            </h6>



                            <h3 class="m-0 fw-bold">

                                <?= (int)$total_students ?>

                            </h3>

                        </div>



                        <i class="fas fa-users fa-2x opacity-50"></i>

                    </div>

                </div>

            </div>



            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100 bg-info text-white">

                    <div class="card-body d-flex justify-content-between align-items-center">

                        <div>

                            <h6 class="text-uppercase small mb-1">

                                পরীক্ষার্থী

                                (<?= htmlspecialchars(

                                    $exam_name,

                                    ENT_QUOTES,

                                    'UTF-8'

                                ) ?>)

                            </h6>



                            <h3 class="m-0 fw-bold">

                                <?= (int)$total_examinees ?>

                            </h3>

                        </div>



                        <i class="fas fa-pen-alt fa-2x opacity-50"></i>

                    </div>

                </div>

            </div>



            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100 bg-success text-white">

                    <div class="card-body d-flex justify-content-between align-items-center">

                        <div>

                            <h6 class="text-uppercase small mb-1">

                                পাস করেছে

                            </h6>



                            <h3 class="m-0 fw-bold">

                                <?= (int)$total_pass ?>

                            </h3>

                        </div>



                        <i class="fas fa-check-circle fa-2x opacity-50"></i>

                    </div>

                </div>

            </div>



            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100 bg-danger text-white">

                    <div class="card-body d-flex justify-content-between align-items-center">

                        <div>

                            <h6 class="text-uppercase small mb-1">

                                ফেল করেছে

                            </h6>



                            <h3 class="m-0 fw-bold">

                                <?= (int)$total_fail ?>

                            </h3>

                        </div>



                        <i class="fas fa-times-circle fa-2x opacity-50"></i>

                    </div>

                </div>

            </div>

        </div>

    <?php endif; ?>



    <div class="row g-4">

        <div class="col-md-4">

            <a

                href="mark_entry_class_teacher.php"

                class="text-decoration-none"

            >

                <div class="card shadow border-0 h-100 py-4 bg-success text-white text-center hover-scale">

                    <div class="card-body">

                        <i class="fas fa-user-tie fa-3x mb-3"></i>



                        <h5 class="fw-bold">

                            শ্রেণি শিক্ষকের প্যানেল

                        </h5>



                        <p class="small">

                            আপনার ক্লাসের সকল বিষয়ের নম্বর

                            এন্ট্রি ও এডিট করুন

                        </p>

                    </div>

                </div>

            </a>

        </div>



        <div class="col-md-4">

            <a

                href="mark_entry_subject.php"

                class="text-decoration-none"

            >

                <div class="card shadow border-0 h-100 py-4 bg-primary text-white text-center hover-scale">

                    <div class="card-body">

                        <i class="fas fa-book-open fa-3x mb-3"></i>



                        <h5 class="fw-bold">

                            বিষয়ভিত্তিক প্যানেল

                        </h5>



                        <p class="small">

                            আপনার নির্ধারিত বিষয়ের নম্বর এন্ট্রি দিন

                        </p>

                    </div>

                </div>

            </a>

        </div>



        <div class="col-md-4">

            <a

                href="print_marksheet_ct.php"

                class="text-decoration-none"

            >

                <div class="card shadow border-0 h-100 py-4 bg-info text-white text-center hover-scale">

                    <div class="card-body">

                        <i class="fas fa-file-alt fa-3x mb-3"></i>



                        <h5 class="fw-bold">

                            মার্কশিট প্রিন্ট

                        </h5>



                        <p class="small">

                            ছাত্রদের ব্যক্তিগত মার্কশিট জেনারেট করুন

                        </p>

                    </div>

                </div>

            </a>

        </div>



        <div class="col-md-6">

            <a

                href="print_tabulation_ct.php"

                class="text-decoration-none"

            >

                <div class="card shadow border-0 h-100 py-4 bg-warning text-dark text-center hover-scale">

                    <div class="card-body">

                        <i class="fas fa-table fa-3x mb-3"></i>



                        <h5 class="fw-bold">

                            ট্যাবুলেশন শিট

                        </h5>



                        <p class="small">

                            সম্পূর্ণ ক্লাসের ফলাফলের তালিকা

                        </p>

                    </div>

                </div>

            </a>

        </div>



        <div class="col-md-6">

            <a

                href="print_merit_list_ct.php"

                class="text-decoration-none"

            >

                <div class="card shadow border-0 h-100 py-4 bg-danger text-white text-center hover-scale">

                    <div class="card-body">

                        <i class="fas fa-trophy fa-3x mb-3"></i>



                        <h5 class="fw-bold">

                            মেধা তালিকা

                        </h5>



                        <p class="small">

                            জিপিএ এবং নম্বরের ভিত্তিতে র‍্যাঙ্কিং দেখুন

                        </p>

                    </div>

                </div>

            </a>

        </div>

       <div class="col-md-6">

            <a

                 <a href="result_overview.php" class="text-decoration-none">

            >

                <div class="card shadow border-0 h-100 py-4 bg-danger text-white text-center hover-scale">

                    <div class="card-body">

                         <i class="fas fa-chart-pie card-icon"></i>



                        <h5 class="fw-bold">

                            Result Overview

                        </h5>



                        <p class="small">

                            Show your class result summary

                        </p>

                    </div>

                </div>

            </a>

        </div>



        <div class="col-md-6">

            <a

                href="marksheet_present_adjustment.php"

                class="text-decoration-none"

            >

                <div class="card shadow border-0 h-100 py-4 bg-info text-white text-center hover-scale">

                    <div class="card-body">

                        <i class="fas fa-calendar-plus fa-3x mb-3"></i>

                        <h5 class="fw-bold">

                            Extra Present Days

                        </h5>

                        <p class="small">

                            Marksheet-এর Present-এর সঙ্গে exam/extra days যোগ করুন

                        </p>

                    </div>

                </div>

            </a>

        </div>



    </div>

</div>



<style>

.hover-scale {

    transition: transform 0.3s, box-shadow 0.3s;

}



.hover-scale:hover {

    transform: translateY(-5px);

    box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2) !important;

}

</style>



<?php include __DIR__ . '/footer_teacher.php'; ?>
