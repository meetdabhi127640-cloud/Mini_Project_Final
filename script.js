/* ============================================
   script.js - SkillHub jQuery & JavaScript
   ============================================
   Contains:
   1. Password visibility toggle (login.php, register.php)
   2. Live search for freelancers on home page
   3. Sidebar link active state highlighting
   4. Form validation helpers
   5. Auto dismiss alerts
   6. Confirmation dialogs for delete actions
   ============================================ */

$(document).ready(function() {

    // ---------- 1. PASSWORD VISIBILITY TOGGLE (login.php) ----------
    // Click eye icon to show/hide password
    $('#togglePass').click(function() {
        const passwordField = $('#password');
        const icon = $(this).find('i');
        if (passwordField.attr('type') === 'password') {
            passwordField.attr('type', 'text');
            icon.removeClass('bi-eye').addClass('bi-eye-slash');
        } else {
            passwordField.attr('type', 'password');
            icon.removeClass('bi-eye-slash').addClass('bi-eye');
        }
    });

    // ---------- 2. FORM VALIDATION - Login Form ----------
    $('#loginForm').submit(function(e) {
        const email = $('#email').val().trim();
        const password = $('#password').val();
        const userType = $('input[name="user_type"]:checked').val();
        let valid = true;

        if (email === '') {
            alert('Please enter your email or username.');
            valid = false;
        } else if (userType !== 'admin' && !isValidEmail(email)) {
            alert('Please enter a valid email address.');
            valid = false;
        } else if (password.length < 1) {
            alert('Please enter your password.');
            valid = false;
        }
        return valid;
    });

    // ---------- 3. LIVE SEARCH FOR FREELANCERS (index.php) ----------
    // Auto submit search form when typing (with small delay)
    let typeTimer;
    $('input[name="search"]').keyup(function() {
        clearTimeout(typeTimer);
        const searchVal = $(this).val();
        if (searchVal.length >= 2 || searchVal.length === 0) {
            typeTimer = setTimeout(() => {
                $(this).closest('form').submit();
            }, 500);
        }
    });

    // When category dropdown changes, auto submit the search form
    $('select[name="category"]').change(function() {
        $(this).closest('form').submit();
    });

    // ---------- 4. SIDEBAR ACTIVE LINK HIGHLIGHTING ----------
    // Click a sidebar link, mark it as active
    $('.side-link').click(function(e) {
        const href = $(this).attr('href');
        // Only handle same-page anchors
        if (href && href.startsWith('#')) {
            e.preventDefault();
            $('.side-link').removeClass('active');
            $(this).addClass('active');
            // Smooth scroll to section
            const target = $(href);
            if (target.length) {
                $('html, body').animate({
                    scrollTop: target.offset().top - 20
                }, 400);
            }
        }
    });

    // Update active sidebar link on scroll
    $(window).scroll(function() {
        const scrollPos = $(window).scrollTop() + 100;
        $('section[id]').each(function() {
            const top = $(this).offset().top;
            const bottom = top + $(this).outerHeight();
            const id = $(this).attr('id');
            if (scrollPos >= top && scrollPos <= bottom) {
                $('.side-link').removeClass('active');
                $('.side-link[href="#' + id + '"]').addClass('active');
            }
        });
    });

    // ---------- 5. AUTO DISMISS FLASH ALERTS (after 5 seconds) ----------
    setTimeout(function() {
        $('.alert.alert-success, .alert.alert-info').alert('close');
    }, 5000);

    // ---------- 6. CONFIRM BEFORE DELETE (used in admin & project forms) ----------
    $('form').has('button:contains("Delete")').submit(function(e) {
        // For forms already having onsubmit confirm, skip
        if (typeof $(this).attr('onsubmit') === 'undefined' || $(this).attr('onsubmit') === '') {
            if (!confirm('Are you sure you want to delete this item? This cannot be undone.')) {
                e.preventDefault();
                return false;
            }
        }
    });

    // ---------- 7. FORM VALIDATION HELPER: Email Check ----------
    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }

    // Expose for external use
    window.isValidEmail = isValidEmail;

    // ---------- 8. LIVE REVIEW PREVIEW (dashboard.php modals) ----------
    // Show stars preview as user selects rating dropdown
    $('select[name="rating"]').change(function() {
        const rating = parseInt($(this).val());
        const modal = $(this).closest('.modal');
        // Visual feedback can be added here if needed
    });

    // ---------- 9. FILE UPLOAD PREVIEW (for profile images) ----------
    $('input[type="file"][name="profile_image"]').change(function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(ev) {
                // Replace the default profile icon with actual image preview
                const profileImg = $('.profile-img-xl:first');
                if (profileImg.length) {
                    profileImg.css({
                        'background-image': 'url(' + ev.target.result + ')',
                        'background-size': 'cover',
                        'background-position': 'center'
                    }).find('i').hide();
                }
            };
            reader.readAsDataURL(file);
        }
    });

    // ---------- 10. TOOLTIP ENABLE (Bootstrap 5) ----------
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(tip) {
            new bootstrap.Tooltip(tip);
        });
    }

    // ---------- 11. PREVENT MULTIPLE FORM SUBMITS ----------
    // IMPORTANT: Do NOT disable button BEFORE submit - it removes name/value from POST
    // Instead mark form as submitted and use CSS feedback
    $('form').submit(function(e) {
        const form = this;
        if ($(form).data('submitted')) {
            // Already submitted once - block second submit
            e.preventDefault();
            return false;
        }
        $(form).data('submitted', true);
        const submitBtn = $(this).find('button[type="submit"]');
        if (!submitBtn.hasClass('no-disable')) {
            // Change text only (keep button enabled so name/value POSTs)
            const origText = submitBtn.html();
            submitBtn.html(origText + ' <span class="spinner-border spinner-border-sm" role="status"></span>');
            submitBtn.css('opacity', 0.7);
        }
        return true;
    });

    console.log('%c SkillHub Marketplace Loaded! ',
        'background: linear-gradient(90deg,#0d6efd,#6f42c1); color:white; padding:8px 16px; border-radius:6px; font-weight:bold;');
});
