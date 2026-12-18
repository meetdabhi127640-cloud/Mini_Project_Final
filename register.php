<?php
/**
 * ============================================
 * register.php - Registration Page
 * ============================================
 * Handles registration for:
 * 1. Regular User (Client) - simple registration
 * 2. Freelancer - detailed registration with skills, rate, etc.
 * 
 * Security: Password Hashing (PASSWORD_BCRYPT),
 *           Form validation, Email uniqueness check
 * ============================================
 */

require_once 'config.php';

if (isLoggedIn()) {
    if ($_SESSION['user_type'] === 'admin') redirect('admin.php');
    elseif ($_SESSION['user_type'] === 'freelancer') redirect('freelancer_dashboard.php');
    else redirect('user_dashboard.php');
}

$error = '';
$success = '';

// --- Fetch Categories for Freelancer dropdown ---
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// --- Process Registration Form ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'do_register') {

    $user_type = sanitize($_POST['user_type']);
    $name = sanitize($_POST['name']);
    $email = sanitize($_POST['email']);
    $phone = sanitize($_POST['phone'] ?? '');
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // Step 1: Basic validation
    if (empty($name) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = "Please fill all required fields.";
    } elseif (strlen($name) < 3) {
        $error = "Name must be at least 3 characters.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        // Step 2: Hash password (BCRYPT - very secure, one-way hashing)
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        try {
            if ($user_type === 'user') {
                // --- Register as Regular User (Client) ---
                $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $check->execute([$email]);
                if ($check->rowCount() > 0) {
                    $error = "This email is already registered. Please login.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO users (name, email, phone, password) VALUES (?, ?, ?, ?)");
                    if ($stmt->execute([$name, $email, $phone, $hashed_password])) {
                        @ob_end_clean();
                        redirect('login.php', 'Registration successful! Please login.');
                        exit;
                    } else {
                        $error = "Registration failed. Please try again.";
                    }
                }
            } else {
                // --- Register as Freelancer ---
                $title = sanitize($_POST['title'] ?? '');
                $skills = sanitize($_POST['skills'] ?? '');
                $category_id = (int)($_POST['category_id'] ?? 0);
                $hourly_rate = (float)($_POST['hourly_rate'] ?? 0);
                $bio = sanitize($_POST['bio'] ?? '');
                $portfolio = sanitize($_POST['portfolio'] ?? '');

                if (empty($title)) { $error = "Please enter your professional title."; }
                elseif (empty($skills)) { $error = "Please enter your skills."; }
                else {
                    $check = $pdo->prepare("SELECT id FROM freelancers WHERE email = ?");
                    $check->execute([$email]);
                    if ($check->rowCount() > 0) {
                        $error = "This email is already registered. Please login.";
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO freelancers 
                            (name, email, phone, password, title, skills, category_id, hourly_rate, portfolio, bio)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        if ($stmt->execute([$name, $email, $phone, $hashed_password, $title, $skills, ($category_id ?: NULL), $hourly_rate, $portfolio, $bio])) {
                            @ob_end_clean();
                            redirect('login.php', 'Freelancer registration successful! Please login.');
                            exit;
                        } else {
                            $error = "Registration failed. Please try again.";
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - SkillHub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <!-- Logo -->
            <div class="text-center mb-4">
                <a href="index.php" class="text-decoration-none">
                    <h2 class="fw-bold text-primary"><i class="bi bi-briefcase-fill me-2"></i>SkillHub</h2>
                </a>
                <p class="text-muted">Create your account to get started</p>
            </div>

            <!-- Registration Card -->
            <div class="card border-0 shadow-lg p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <div><?= $error ?></div>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success d-flex align-items-center" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <div><?= $success ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" id="registerForm" novalidate>
                    <input type="hidden" name="action" value="do_register">
                    <!-- User Type Selection -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold">I am a</label>
                        <div class="d-flex gap-2">
                            <input type="radio" class="btn-check" name="user_type" id="typeUserReg" value="user" checked>
                            <label class="btn btn-outline-primary flex-fill rounded-pill py-2" for="typeUserReg">
                                <i class="bi bi-person me-1"></i> Client
                            </label>
                            <input type="radio" class="btn-check" name="user_type" id="typeFreeReg" value="freelancer">
                            <label class="btn btn-outline-primary flex-fill rounded-pill py-2" for="typeFreeReg">
                                <i class="bi bi-briefcase me-1"></i> Freelancer
                            </label>
                        </div>
                        <div class="form-text">Clients post projects, Freelancers do the work.</div>
                    </div>

                    <!-- Basic Info Section -->
                    <div class="row g-3 mb-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" name="name" class="form-control" placeholder="John Doe" minlength="3" required>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" name="email" class="form-control" placeholder="you@example.com" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Phone</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-phone"></i></span>
                                <input type="tel" name="phone" class="form-control" placeholder="9876543210">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input type="password" name="password" class="form-control" id="password" placeholder="Min 6 chars" minlength="6" required>
                                <button type="button" class="btn btn-outline-secondary toggle-pass"><i class="bi bi-eye"></i></button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                                <input type="password" name="confirm_password" class="form-control" id="confirm_password" placeholder="Same as password" minlength="6" required>
                                <button type="button" class="btn btn-outline-secondary toggle-pass"><i class="bi bi-eye"></i></button>
                            </div>
                        </div>
                    </div>

                    <!-- Freelancer Extra Fields (hidden by default) -->
                    <div id="freelancerFields" class="border-top pt-3" style="display:none;">
                        <h6 class="fw-bold text-primary mb-3"><i class="bi bi-briefcase"></i> Freelancer Details</h6>
                        <div class="row g-3 mb-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold">Professional Title <span class="text-danger">*</span></label>
                                <input type="text" name="title" class="form-control" placeholder="e.g., Full Stack Web Developer">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Category</label>
                                <select name="category_id" class="form-select">
                                    <option value="0">Select Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>"><?= sanitize($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Hourly Rate (₹)</label>
                                <input type="number" name="hourly_rate" class="form-control" placeholder="500" min="0" step="10">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Your Skills <span class="text-danger">*</span></label>
                                <input type="text" name="skills" class="form-control" placeholder="PHP, MySQL, HTML, CSS, JavaScript (comma separated)">
                                <div class="form-text">Separate multiple skills with comma</div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Portfolio Links</label>
                                <input type="text" name="portfolio" class="form-control" placeholder="e.g., myportfolio.com, github.com/me">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Short Bio</label>
                                <textarea name="bio" class="form-control" rows="3" placeholder="Tell clients about yourself, your experience..."></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Submit -->
                    <button type="submit" class="btn btn-primary w-100 py-2 rounded-pill fw-semibold mt-3 no-disable">
                        <i class="bi bi-person-plus me-2"></i> Create Account
                    </button>
                </form>

                <hr class="my-4">
                <p class="text-center text-muted mb-0">
                    Already have an account? <a href="login.php" class="text-primary fw-semibold text-decoration-none">Login</a>
                </p>
            </div>

            <p class="text-center text-muted small mt-4">
                <a href="index.php" class="text-decoration-none text-muted"><i class="bi bi-arrow-left"></i> Back to Home</a>
            </p>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// --- Toggle Freelancer fields based on type selection ---
$(document).ready(function() {
    $('input[name="user_type"]').change(function() {
        if ($(this).val() === 'freelancer') {
            $('#freelancerFields').slideDown();
        } else {
            $('#freelancerFields').slideUp();
        }
    });

    // Toggle password visibility
    $('.toggle-pass').click(function() {
        var input = $(this).closest('.input-group').find('input');
        var icon = $(this).find('i');
        if (input.attr('type') === 'password') {
            input.attr('type', 'text');
            icon.removeClass('bi-eye').addClass('bi-eye-slash');
        } else {
            input.attr('type', 'password');
            icon.removeClass('bi-eye-slash').addClass('bi-eye');
        }
    });

    // Password match validation
    $('#registerForm').submit(function(e) {
        if ($('#password').val() !== $('#confirm_password').val()) {
            e.preventDefault();
            alert('Passwords do not match!');
            return false;
        }
    });
});
</script>
</body>
</html>
