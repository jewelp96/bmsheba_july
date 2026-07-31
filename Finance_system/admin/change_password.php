<?php require '../header01.php'; ?>

<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-4">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-4 text-center text-primary">পাসওয়ার্ড পরিবর্তন করুন</h5>
                    
                    <?php if(isset($_GET['success'])): ?>
                        <div class="alert alert-success small py-2 text-center">পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে!</div>
                    <?php endif; ?>
                    
                    <?php if(isset($_GET['error'])): ?>
                        <div class="alert alert-danger small py-2 text-center">বর্তমান পাসওয়ার্ডটি সঠিক নয়।</div>
                    <?php endif; ?>

                    <form action="update_password_logic.php" method="POST">
                        <div class="mb-3">
                            <label class="small fw-bold mb-1">বর্তমান পাসওয়ার্ড</label>
                            <input type="password" name="old_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="small fw-bold mb-1">নতুন পাসওয়ার্ড</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-bold py-2 mt-2">আপডেট করুন</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require '../footer_dash.php'; ?>