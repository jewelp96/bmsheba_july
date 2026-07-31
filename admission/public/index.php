<?php
require_once __DIR__ . '/../config/database.php';

include __DIR__ . '/../includes/header.php';

// Fetch all notices (latest first)
$stmt = $pdo->query("SELECT * FROM notices ORDER BY created_at DESC");
$notices = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>BM Union School & College - Admission System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
/* Hero Section */
.hero {
    background: #3498db url('banner.jpg') center/cover no-repeat;
    color: white;
    padding: 100px 0;
    text-shadow: 1px 1px 4px rgba(0,0,0,0.6);
}
.hero h1 { font-size: 3rem; }
.hero p.lead { font-size: 1.25rem; }

/* Notice Board */
.notice-board {
    max-height: 300px;
    overflow: hidden;
    position: relative;
    background: #fff3cd;
    border: 1px solid #ffeeba;
    padding: 10px;
    border-radius: 5px;
}
.notice-item {
    padding: 10px;
    border-bottom: 1px solid #ffeeba;
}
.notice-item:last-child { border-bottom: none; }
</style>
</head>
<body class="bg-light">

<!-- Hero Section -->
<div class="hero text-center">
    <div class="container">
        <h1>Welcome to BM Union School & College</h1>
        <p class="lead">Online Admission & Notice Management System</p>
        <div class="mt-4">
            <a href="../admin/login.php" class="btn btn-primary m-2">Admin Login</a>
            <a href="../teacher/teacher_login.php" class="btn btn-success m-2">Teacher Login</a>
            <a href="../user/login.php" class="btn btn-success m-2">User Login</a>
            <a href="application_form.php" class="btn btn-info m-2">Apply Now</a>
        </div>
    </div>
</div>

<!-- Main Content -->
<div class="container my-5">
    <div class="row">

        <!-- Notice Board -->
        <div class="col-lg-4 mb-4">
            <div class="card shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0">📢 Notice Board</h5>
                </div>
                <div class="card-body notice-board" id="notice-board">
                    <?php if(empty($notices)): ?>
                        <p class="text-center">No notices found.</p>
                    <?php else: ?>
                        <?php foreach($notices as $notice): ?>
                        <div class="notice-item">
                            <h6><?= htmlspecialchars($notice['title']) ?></h6>
                            <p><?= nl2br(htmlspecialchars($notice['description'])) ?></p>
                            <small class="text-muted"><?= date('d M Y, h:i A', strtotime($notice['created_at'])) ?></small>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Info / Welcome Section -->
        <div class="col-lg-8">
            <div class="card shadow-sm p-4">
                <h3>About the Admission System</h3>
                <p>This is a professional and user-friendly online admission system for BM Union School & College. Students can apply online, teachers can review applications, and admins can manage notices and admissions efficiently.</p>
                <p>Click on <strong>Apply Now</strong> to submit your application, or check the <strong>Notice Board</strong> for important updates.</p>
                <img src="school_building.jpg" alt="School" class="img-fluid rounded mt-3">
            </div>
        </div>

    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>

<!-- Continuous Auto-Scroll Notice -->
<script>
$(document).ready(function(){
    let board = $('#notice-board');
    let scrollSpeed = 50; // lower = faster
    let step = 1;         // scroll step in px
    let pause = false;

    function scrollNotices() {
        if(!pause){
            board.scrollTop(board.scrollTop() + step);
            if(board.scrollTop() >= board[0].scrollHeight - board.outerHeight()){
                board.scrollTop(0);
            }
        }
    }

    let interval = setInterval(scrollNotices, scrollSpeed);

    // pause on hover
    board.hover(
        function(){ pause = true; },
        function(){ pause = false; }
    );
});
</script>

</body>
</html>
