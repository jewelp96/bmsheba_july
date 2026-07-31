</div> 
</div> <footer class="text-center py-4 text-muted border-top bg-white mt-auto">
    <div class="container">
        <p class="mb-0 small">&copy; <?php echo date('Y'); ?> <b>স্মার্ট স্কুল ম্যানেজমেন্ট সিস্টেম</b> | ভার্সন ২.০</p>
        <p class="mb-0 x-small text-uppercase">Developed for Excellence</p>
    </div>
</footer>

<script src="https://code.jquery.com/jquery-3.7.0.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    // বর্তমান পেজ অনুযায়ী সাইডবার মেনু 'Active' করা
    var currentUrl = window.location.pathname.split("/").pop();
    $('.sidebar .nav-link').each(function() {
        var linkUrl = $(this).attr('href');
        if (linkUrl == currentUrl) {
            $(this).addClass('active');
        }
    });

    // সাইডবার টগল করার অপশন (যদি ভবিষ্যতে মোবাইল ভিউ এর জন্য প্রয়োজন হয়)
    // আপনি চাইলে এখানে আরও গ্লোবাল স্ক্রিপ্ট রাখতে পারেন
});
</script>

</body>
</html>