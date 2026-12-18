<?php
/**
 * ============================================
 * login.php - Login Page
 * ============================================
 * Handles login for 3 user types:
 * 1. Regular User (Client)
 * 2. Freelancer
 * 3. Admin
 * 
 * Security: Password verify, Session, Form validation
 * ============================================
 */

require_once 'config.php';

// If already logged in, send to correct page
if (isLoggedIn()) {
    if ($_SESSION['user_type'] === 'admin') redirect('admin.php');
    elseif ($_SESSION['user_type'] === 'freelancer') redirect('freelancer_dashboard.php');
    else redirect('user_dashboard.php');
}

$error = '';
$success = showFlash();

// --- Process Login Form Submission ---
// Check BOTH POST method AND hidden "action" field (more reliable than button name)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'do_login') {

    // Step 1: Get and sanitize form data
    $email = sanitize($_POST['email']);
    $password = $_POST['password']; // Don't sanitize password (special chars allowed)
    $user_type = sanitize($_POST['user_type']);

    // Debug: Show posted data if error occurs
    $debug = '';
    $debug .= "| POST received: action=" . ($_POST['action'] ?? 'NA') . ", type=$user_type, email=$email, pass_len=" . strlen($password);

    // Step 2: Basic validation
    if (empty($email) || empty($password) || empty($user_type)) {
        $error = "Please fill in all fields." . " <!-- $debug -->";
    }
    // Admin can login with username OR email, so skip email validation for Admin
    elseif ($user_type !== 'admin' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } else {
        // Step 3: Check credentials based on user type
        try {
            if ($user_type === 'admin') {
                // Admin login - match by email or username
                $stmt = $pdo->prepare("SELECT * FROM admin WHERE email = ? OR username = ?");
                $stmt->execute([$email, $email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $user_type_final = 'admin';
            } elseif ($user_type === 'freelancer') {
                // Freelancer login
                $stmt = $pdo->prepare("SELECT * FROM freelancers WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $user_type_final = 'freelancer';
            } else {
                // Regular User login
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $user_type_final = 'user';
            }

            if (!$user) {
                $error = "No account found with these credentials." . " <!-- $debug, rowcount=" . ($stmt->rowCount() ?? 'NA') . " -->";
            }
            // Step 4: Verify password (password_hash BCRYPT was used at registration)
            elseif (!password_verify($password, $user['password'])) {
                $error = "Invalid email or password." . " <!-- $debug, pw_verify_failed, hash_len=" . strlen($user['password']) . " -->";
            } else {
                // Login SUCCESS - Store user info in SESSION
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'] ?? $user['username'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_type'] = $user_type_final;
                $_SESSION['user_image'] = $user['profile_image'] ?? 'default.png';
                $_SESSION['login_time'] = date('Y-m-d H:i:s');

                // Prevent session fixation attack
                session_regenerate_id(true);

                // Flush output buffer to fix "headers already sent" issues
                @ob_end_clean();

                // Redirect based on type
                if ($user_type_final === 'admin') {
                    redirect('admin.php', 'Welcome Admin!');
                } elseif ($user_type_final === 'freelancer') {
                    redirect('freelancer_dashboard.php', 'Login successful! Welcome ' . $_SESSION['user_name']);
                } else {
                    redirect('user_dashboard.php', 'Login successful! Welcome ' . $_SESSION['user_name']);
                }
                exit;
            }
        } catch (PDOException $e) {
            $error = "Login error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SkillHub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7">
            <!-- Logo -->
            <div class="text-center mb-4">
                <a href="index.php" class="text-decoration-none">
                    <h2 class="fw-bold text-primary"><i class="bi bi-briefcase-fill me-2"></i>SkillHub</h2>
                </a>
                <p class="text-muted">Welcome back! Please login to continue.</p>
            </div>

            <!-- Login Card -->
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

                <form method="POST" id="loginForm" novalidate>
                    <!-- HIDDEN ACTION FIELD: This always posts, even if button is disabled by JS -->
                    <input type="hidden" name="action" value="do_login">

                    <!-- User Type Selection -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Login as</label>
                        <div class="d-flex gap-2">
                            <input type="radio" class="btn-check" name="user_type" id="typeUser" value="user" checked>
                            <label class="btn btn-outline-primary flex-fill rounded-pill py-2" for="typeUser">
                                <i class="bi bi-person me-1"></i> User
                            </label>
                            <input type="radio" class="btn-check" name="user_type" id="typeFree" value="freelancer">
                            <label class="btn btn-outline-primary flex-fill rounded-pill py-2" for="typeFree">
                                <i class="bi bi-briefcase me-1"></i> Freelancer
                            </label>
                            <input type="radio" class="btn-check" name="user_type" id="typeAdmin" value="admin">
                            <label class="btn btn-outline-primary flex-fill rounded-pill py-2" for="typeAdmin">
                                <i class="bi bi-shield-lock me-1"></i> Admin
                            </label>
                        </div>
                    </div>

                    <!-- Email -->
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Email / Username (Admin)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="text" name="email" id="email" class="form-control" placeholder="you@example.com" required autocomplete="username">
                        </div>
                    </div>

                    <!-- Password -->
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" name="password" id="password" class="form-control" placeholder="Enter password" required autocomplete="current-password">
                            <button type="button" class="btn btn-outline-secondary" id="togglePass">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Submit Button - keep name for backwards compat, but hidden input handles it -->
                    <button type="submit" class="btn btn-primary w-100 py-2 rounded-pill fw-semibold mt-2 no-disable">
                        <i class="bi bi-box-arrow-in-right me-2"></i> Login
                    </button>
                </form>

                

                <hr class="my-4">
                <p class="text-center text-muted mb-0">
                    Don't have an account? <a href="register.php" class="text-primary fw-semibold text-decoration-none">Register Now</a>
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
<script src="script.js"></script>
</body>
</html>
