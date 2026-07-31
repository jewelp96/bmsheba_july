<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// এখন থেকে ৫ মিনিট আগে তৈরি হওয়া কিন্তু এখনো Approved না এমন আবেদন Reject হবে
$query = "
    UPDATE students 
    SET status = 'Rejected'
    WHERE status NOT IN ('Approved', 'Rejected')
    AND created_at < (NOW() - INTERVAL 2 MINUTE)
";

$stmt = $pdo->prepare($query);
$stmt->execute();

// ১. কমন হেডার যুক্ত করা হলো
require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">

<style>
    table img { max-width: 80px; height: auto; border-radius: 5px; }
</style>

<div class="container my-4">
    
    <div class="alert alert-info alert-dismissible fade show" role="alert">
        <i class="fas fa-info-circle"></i> Auto Rejection Check executed successfully.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="text-primary"><i class="fas fa-clipboard-list"></i> Applicants List</h2>
        <a href="lottery.php" class="btn btn-success">
            <i class="fas fa-dice"></i> Run Lottery
        </a>
    </div>

    <div class="card shadow">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover align-middle" id="applicantsTable">
                    <thead class="table-dark">
                        <tr>
                            <th>SL</th>
                            <th>Application No</th>
                            <th>Student Name</th>
                            <th>Father Name</th>
                            <th>Mother Name</th>
                            <th>Guardian Mobile</th>
                            <th>Photo</th>
                            <th>Documents</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $stmt = $pdo->query("SELECT * FROM students ORDER BY id DESC");
                    $applicants = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $sl = 1;
                    foreach($applicants as $app):
                    ?>
                        <tr id="row-<?= $app['id'] ?>">
                            <td><?= $sl++ ?></td>
                            <td class="fw-bold text-primary"><?= htmlspecialchars($app['application_no']) ?></td>
                            <td><?= htmlspecialchars($app['student_name_en']) ?></td>
                            <td><?= htmlspecialchars($app['father_name_en']) ?></td>
                            <td><?= htmlspecialchars($app['mother_name_en']) ?></td>
                            <td><?= htmlspecialchars($app['guardian_mobile']) ?></td>
                            <td class="text-center">
                                <?php if($app['photo'] && file_exists(__DIR__.'/../public/uploads/photos/'.$app['photo'])): ?>
                                    <img src="<?= '../public/uploads/photos/'.$app['photo'] ?>" alt="Photo">
                                <?php else: ?>
                                    <span class="text-muted">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if($app['documents'] && file_exists(__DIR__.'/../public/uploads/documents/'.$app['documents'])): ?>
                                    <a href="<?= '../public/uploads/documents/'.$app['documents'] ?>" target="_blank" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i> View</a>
                                <?php else: ?>
                                    <span class="text-muted">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td id="status-<?= $app['id'] ?>">
                                <?php if($app['status']=='Approved'): ?>
                                    <span class="badge bg-success">Approved</span>
                                <?php elseif($app['status']=='Rejected'): ?>
                                    <span class="badge bg-danger">Rejected</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group" role="group">
                                    <button class="btn btn-success btn-sm approve" data-id="<?= $app['id'] ?>" title="Approve"><i class="fas fa-check"></i></button>
                                    <button class="btn btn-danger btn-sm reject" data-id="<?= $app['id'] ?>" title="Reject"><i class="fas fa-times"></i></button>
                                    <button class="btn btn-warning btn-sm edit" data-id="<?= $app['id'] ?>" title="Edit"><i class="fas fa-edit"></i></button>
                                    <button class="btn btn-dark btn-sm delete" data-id="<?= $app['id'] ?>" title="Delete"><i class="fas fa-trash"></i></button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <form id="editForm" enctype="multipart/form-data">
        <div class="modal-header bg-primary text-white">
          <h5 class="modal-title">Edit Applicant</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="editBody">
          <div class="text-center py-5"><div class="spinner-border text-primary"></div></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" class="btn btn-primary">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

<script>
$(function(){
    // Datatable with Export buttons
    $('#applicantsTable').DataTable({
        dom: 'Bfrtip',
        paging: false,     // pagination off as per requirement
        scrollY: '500px',
        scrollCollapse: true,
        buttons: [
            { extend: 'excelHtml5', className: 'btn btn-success btn-sm', text: '<i class="fas fa-file-excel"></i> Excel' },
            { extend: 'pdfHtml5', className: 'btn btn-danger btn-sm', text: '<i class="fas fa-file-pdf"></i> PDF' },
            { extend: 'print', className: 'btn btn-dark btn-sm', text: '<i class="fas fa-print"></i> Print' }
        ]
    });

    // Approve
    $(document).on('click','.approve',function(){
        var id = $(this).data('id');
        if(!confirm('Confirm approve?')) return;
        $.post('ajax_update_status.php', {id:id,status:'Approved'}, function(res){
            $('#status-'+id).html('<span class="badge bg-success">Approved</span>');
            alert('Applicant Approved Successfully!');
        });
    });

    // Reject
    $(document).on('click','.reject',function(){
        var id = $(this).data('id');
        if(!confirm('Confirm reject?')) return;
        $.post('ajax_update_status.php', {id:id,status:'Rejected'}, function(res){
            $('#status-'+id).html('<span class="badge bg-danger">Rejected</span>');
            alert('Applicant Rejected!');
        });
    });

    // Delete
    $(document).on('click','.delete',function(){
        if(!confirm('Are you sure you want to delete this applicant?')) return;
        var id = $(this).data('id');
        $.post('ajax_delete_applicant.php', {id:id}, function(res){
            $('#row-'+id).fadeOut();
        });
    });

    // Edit Modal
    $(document).on('click','.edit',function(){
        var id = $(this).data('id');
        $('#editBody').html('<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>');
        var modal = new bootstrap.Modal(document.getElementById('editModal'));
        modal.show();
        
        $.get('ajax_edit_applicant.php', {id:id}, function(res){
            $('#editBody').html(res);
        });
    });

    // Submit Edit
    $('#editForm').submit(function(e){
        e.preventDefault();
        var formData = new FormData(this);
        $.ajax({
            url:'ajax_update_applicant.php',
            type:'POST',
            data:formData,
            contentType:false,
            processData:false,
            success:function(res){
                alert('Updated successfully!');
                location.reload();
            }
        });
    });
});
</script>

<?php 
// ২. কমন ফুটার যুক্ত করা হলো
require_once __DIR__ . '/../includes/footer.php'; 
?>