<?php
session_start();
require_once __DIR__ . "/../config/database.php";

// Check if teacher is logged in
if (!isset($_SESSION['teacher_logged_in']) || !isset($_SESSION['teacher_id'])) {
    header("Location: teacher_login.php");
    exit;
}

// Fetch teacher info from users table
$teacher_id = $_SESSION['teacher_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'Teacher'");
$stmt->execute([$teacher_id]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    die("Teacher not found!");
}

// Fetch approved students
$students_stmt = $pdo->query("SELECT * FROM students WHERE status='Approved' ORDER BY created_at DESC");
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Teacher Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<style>
body { background:#f4f6f9; }
.sidebar {
    height:100vh;
    position:fixed;
    left:0;
    top:0;
    width:240px;
    background:#343a40;
    color:#fff;
    padding-top:20px;
}
.sidebar a { color:#ddd; text-decoration:none; display:block; padding:10px 20px; }
.sidebar a:hover { background:#495057; color:#fff; }
.content { margin-left:250px; padding:20px; }
footer { background:#343a40; color:#fff; text-align:center; padding:10px; margin-top:30px; }
@media(max-width:768px){ .sidebar { position:relative; height:auto; width:100%; } .content { margin-left:0; } }
.profile-card{background:#fff;padding:20px;border-radius:10px;box-shadow:0 4px 8px rgba(0,0,0,0.1);}
.student-photo{width:50px;height:auto;border-radius:5px;cursor:pointer;}
.modal-photo{width:100%;height:auto;}
.table-responsive{overflow-x:auto;}
</style>
</head>
<body>

<div class="sidebar">
    <h4 class="text-center">Teacher Panel</h4>
    <a href="dashboard.php">🏠 Dashboard</a>
    <a href="../admin/dashboard_data.php">👩‍🎓 Total Admission</a>
    <a href="teacher_logout.php">🚪 Logout</a>
</div>

<div class="content">
    <h2 class="mb-4">Welcome, <?= htmlspecialchars($teacher['name']) ?></h2>

    <div class="row">
        <div class="col-lg-3 col-md-4 col-sm-12 mb-3">
            <div class="profile-card text-center">
                <h5>My Profile</h5>
                <hr>
                <p><strong>ID:</strong> <?= $teacher['id'] ?></p>
                <p><strong>Name:</strong> <?= htmlspecialchars($teacher['name']) ?></p>
                <p><strong>Email:</strong> <?= htmlspecialchars($teacher['email']) ?></p>
            </div>
        </div>

        <div class="col-lg-9 col-md-8 col-sm-12">
            <div class="card p-3">
                <h5>Approved Students</h5>
                <hr>
                <div class="table-responsive">
                    <?php if(count($students) > 0): ?>
                    <table class="table table-bordered table-striped table-hover align-middle" id="studentsTable">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Application No</th>
                                <th>Name (EN)</th>
                                <th>Father</th>
                                <th>Mother</th>
                                <th>Guardian Mobile</th>
                                <th>Photo</th>
                                <th>Documents</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach($students as $s): ?>
                            <tr>
                                <td><?= $s['id'] ?></td>
                                <td><?= htmlspecialchars($s['application_no']) ?></td>
                                <td><?= htmlspecialchars($s['student_name_en']) ?></td>
                                <td><?= htmlspecialchars($s['father_name_en'] ?? '') ?></td>
                                <td><?= htmlspecialchars($s['mother_name_en'] ?? '') ?></td>
                                <td><?= htmlspecialchars($s['guardian_mobile'] ?? '') ?></td>
                                <td>
                                    <?php if(!empty($s['photo']) && file_exists(__DIR__.'/../public/uploads/photos/'.$s['photo'])): ?>
                                        <img src="../public/uploads/photos/<?= htmlspecialchars($s['photo']) ?>" class="student-photo" data-bs-toggle="modal" data-bs-target="#photoModal" data-photo="../public/uploads/photos/<?= htmlspecialchars($s['photo']) ?>">
                                    <?php else: ?> N/A <?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($s['documents']) && file_exists(__DIR__.'/../public/uploads/documents/'.$s['documents'])): ?>
                                        <button class="btn btn-link p-0 document-btn" data-bs-toggle="modal" data-bs-target="#documentModal" data-doc="../public/uploads/documents/<?= htmlspecialchars($s['documents']) ?>">View Document</button>
                                    <?php else: ?> N/A <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                        <p>No approved students found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Photo Modal -->
<div class="modal fade" id="photoModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-body text-center p-0">
        <img src="" class="modal-photo" id="modalPhoto">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Document Modal -->
<div class="modal fade" id="documentModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content">
      <div class="modal-body">
        <iframe src="" id="modalDoc" style="width:100%;height:600px;" frameborder="0"></iframe>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<footer>
  <p>© <?= date("Y") ?> School Admission System - All Rights Reserved.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap5.min.js"></script>
<script>
$(document).ready(function(){
    $('#studentsTable').DataTable({
        dom: 'Bfrtip',
        buttons: ['copy', 'excel', 'csv', 'pdf', 'print'],
        paging: true,
        searching: true
    });

    $('.student-photo').click(function(){
        var src = $(this).data('photo');
        $('#modalPhoto').attr('src', src);
    });

    $('.document-btn').click(function(){
        var doc = $(this).data('doc');
        $('#modalDoc').attr('src', doc);
    });
});
</script>

<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
</body>
</html>
