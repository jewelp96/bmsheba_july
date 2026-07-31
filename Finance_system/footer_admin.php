<footer class="bg-white py-4 mt-5 border-top">
    <div class="container text-center">
        <p class="text-muted mb-0 small">
            &copy; <?php echo date('Y'); ?> <strong>School Finance System</strong>. All Rights Reserved.
        </p>
        <div class="mt-2">
            <span class="badge bg-light text-dark border">Version 2.1.0</span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        // ৫ সেকেন্ড পর এলার্ট অটো হাইড হবে
        setTimeout(function() {
            let alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                let bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    });
</script>

</body>
</html>