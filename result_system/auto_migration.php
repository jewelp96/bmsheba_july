<?php
session_start();
require 'db_config.php'; 

// গ্রেড বের করার ফাংশন (যাতে ফেল চেক করা যায়)
function getGrade($mark) {
    if ($mark < 33) return 'F';
    if ($mark >= 80) return 'A+';
    if ($mark >= 70) return 'A';
    if ($mark >= 60) return 'A-';
    if ($mark >= 50) return 'B';
    if ($mark >= 40) return 'C';
    if ($mark >= 33) return 'D';
    return 'F';
}

$message = "";

if (isset($_POST['migrate_btn'])) {
    $current_year = $_POST['current_year']; 
    $from_class = $_POST['from_class'];     
    $from_section = $_POST['from_section']; 
    $to_class = $_POST['to_class'];         
    $to_section = $_POST['to_section'];     
    
    // দুটি পরীক্ষা নেওয়া হচ্ছে (Combined Result এর জন্য)
    $exam1_id = $_POST['exam1_id']; 
    $exam2_id = $_POST['exam2_id'];

    // ১. ছাত্রদের লিস্ট আনা
    $stmt = $pdo_att->prepare("SELECT * FROM students WHERE class = ? AND section = ?");
    $stmt->execute([$from_class, $from_section]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($students) > 0) {
        $student_list = [];

        // অপশনাল সাবজেক্ট লিস্ট (এগুলোতে ফেল করলে সমস্যা নেই)
        $optional_subjects = ['Physical Education', 'Agriculture', 'Arts and Crafts'];

        // ২. প্রতিটি ছাত্রের রেজাল্ট প্রসেস করা
        foreach ($students as $std) {
            $total_marks = 0;
            $fail_count = 0;
            
            // সব সাবজেক্ট আনা
            $sub_stmt = $pdo_result->prepare("SELECT * FROM subjects WHERE class_name = ?");
            $sub_stmt->execute([$from_class]);
            $subjects = $sub_stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($subjects as $sub) {
                // ১ম পরীক্ষার মার্ক
                $s1 = $pdo_result->prepare("SELECT total_mark FROM marks WHERE student_id=? AND exam_id=? AND subject_id=?");
                $s1->execute([$std['id'], $exam1_id, $sub['id']]);
                $m1 = $s1->fetchColumn() ?: 0;

                // ২য় পরীক্ষার মার্ক
                $s2 = $pdo_result->prepare("SELECT total_mark FROM marks WHERE student_id=? AND exam_id=? AND subject_id=?");
                $s2->execute([$std['id'], $exam2_id, $sub['id']]);
                $m2 = $s2->fetchColumn() ?: 0;

                // গড় মার্ক
                $avg = round(($m1 + $m2) / 2);
                $grade = getGrade($avg);

                // অপশনাল চেক
                $is_optional = false;
                foreach($optional_subjects as $opt) {
                    if (stripos($sub['subject_name'], $opt) !== false) {
                        $is_optional = true; break;
                    }
                }

                if (!$is_optional) {
                    $total_marks += $avg;
                    if ($grade == 'F') {
                        $fail_count++;
                    }
                }
            }

            // লিস্টে ডাটা সাজানো
            $std['obtained_mark'] = $total_marks;
            $std['fail_count'] = $fail_count;
            $std['result_status'] = ($fail_count > 0) ? 'Failed' : 'Passed';
            
            $student_list[] = $std;
        }

        // ৩. মেধা অনুসারে সাজানো (যার মার্ক বেশি এবং পাস করেছে সে উপরে)
        usort($student_list, function ($a, $b) {
            if ($a['fail_count'] != $b['fail_count']) {
                return $a['fail_count'] <=> $b['fail_count']; // যার ফেল কম সে আগে
            }
            return $b['obtained_mark'] <=> $a['obtained_mark']; // ফেল সমান হলে মার্ক বেশি যার সে আগে
        });

        // ৪. লুপ চালিয়ে মাইগ্রেশন এবং হিস্ট্রি সেভ
        $new_roll = 1;

        foreach ($student_list as $student) {
            // A. হিস্ট্রি টেবিলে বিস্তারিত সেভ করা
            $hist_sql = "INSERT INTO student_history 
                        (student_id, year, class, section, roll, total_mark, fail_count, result_status, exam_name) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $pdo_att->prepare($hist_sql)->execute([
                $student['student_id'], 
                $current_year, 
                $from_class, 
                $from_section, 
                $student['roll_number'], 
                $student['obtained_mark'],
                $student['fail_count'],      // নতুন: কত বিষয়ে ফেল
                $student['result_status'],   // নতুন: পাস না ফেল
                'Combined (Half+Annual)'     // পরীক্ষার নাম
            ]);

            // B. মেইন টেবিলে প্রমোশন
            // শুধু যারা পাস করেছে তাদের ক্লাস বাড়াবো? নাকি সবাইকেই?
            // আপাতত সবাইকেই নতুন ক্লাসে দিচ্ছি, আপনি চাইলে এখানে if($student['result_status'] == 'Passed') দিতে পারেন।
            
            $update_sql = "UPDATE students SET class = ?, section = ?, roll_number = ? WHERE id = ?";
            $pdo_att->prepare($update_sql)->execute([
                $to_class, 
                $to_section, 
                $new_roll, 
                $student['id']
            ]);

            $new_roll++; 
        }

        $message = "<div class='alert alert-success'>✅ সফল! {$new_roll} জন ছাত্রের Combined Result তৈরি করে মাইগ্রেট করা হয়েছে।</div>";

    } else {
        $message = "<div class='alert alert-danger'>কোনো ছাত্র পাওয়া যায়নি।</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Smart Auto Migration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5 mb-5">
    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white">
            <h4 class="m-0">🚀 অ্যাডভান্সড অটো মাইগ্রেশন (Combined Result)</h4>
        </div>
        <div class="card-body">
            <?= $message ?>
            
            <form method="POST">
                <div class="row mb-4">
                    <div class="col-md-4">
                        <label class="fw-bold">রেকর্ড সাল (Year)</label>
                        <input type="number" name="current_year" class="form-control" value="2025" required>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="fw-bold text-primary">১ম পরীক্ষা (Half Yearly)</label>
                        <select name="exam1_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php
                            $exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                            foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']}</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="fw-bold text-success">২য় পরীক্ষা (Annual)</label>
                        <select name="exam2_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php
                            foreach($exams as $ex) echo "<option value='{$ex['id']}'>{$ex['exam_name']}</option>";
                            ?>
                        </select>
                    </div>
                </div>

                <div class="row p-4 mb-4 border rounded bg-white shadow-sm">
                    <div class="col-md-6 border-end">
                        <h5 class="text-danger fw-bold border-bottom pb-2">📤 পুরাতন ক্লাস (From)</h5>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <label>ক্লাস</label>
                                <select name="from_class" class="form-control" required>
                                    <option value="6">Class 6</option>
                                    <option value="7">Class 7</option>
                                    <option value="8">Class 8</option>
                                    <option value="9">Class 9</option>
                                </select>
                            </div>
                            <div class="col-6 mb-2">
                                <label>সেকশন</label>
                                <select name="from_section" class="form-control" required>
                                    <option value="BELI">BELI</option>
                                    <option value="GOLAP">GOLAP</option>
                                    <option value="JOBA">JOBA</option>
                                    <option value="JUI">JUI</option>
                                    <option value="A">Section A</option>
                                    <option value="B">Section B</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <h5 class="text-success fw-bold border-bottom pb-2">📥 নতুন ক্লাস (To)</h5>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <label>পরবর্তী ক্লাস</label>
                                <select name="to_class" class="form-control" required>
                                    <option value="7">Class 7</option>
                                    <option value="8">Class 8</option>
                                    <option value="9">Class 9</option>
                                    <option value="10">Class 10</option>
                                </select>
                            </div>
                            <div class="col-6 mb-2">
                                <label>নতুন সেকশন</label>
                                <select name="to_section" class="form-control" required>
                                    <option value="A">Section A</option>
                                    <option value="B">Section B</option>
                                    <option value="Science">Science</option>
                                    <option value="Arts">Arts</option>
                                    <option value="Commerce">Commerce</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info small">
                    <i class="fas fa-info-circle"></i> নোট: এটি <b>Half Yearly</b> এবং <b>Annual</b> পরীক্ষার মার্ক গড় করে <b>Combined Result</b> তৈরি করবে। শারীরিক শিক্ষা বিষয় ফেল হিসেবে গণ্য হবে না। মেধা তালিকা অনুযায়ী অটোমেটিক রোল সেট হবে।
                </div>

                <div class="text-center">
                    <button type="submit" name="migrate_btn" class="btn btn-primary btn-lg px-5 fw-bold shadow" onclick="return confirm('সতর্কতা: এটি ছাত্রদের নতুন ক্লাসে প্রমোট করবে। আপনি কি নিশ্চিত?')">
                        🚀 প্রসেস শুরু করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>