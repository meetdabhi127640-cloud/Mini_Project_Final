<?php
/**
 * ============================================
 * index.php - Home Page (Landing Page)
 * ============================================
 * Features:
 * 1. Navigation bar with login/register links
 * 2. Hero section with search box for freelancers
 * 3. Categories showcase
 * 4. Featured freelancers listing
 * 5. How it works section
 * 6. Footer
 * ============================================
 */

// Include database config and functions
require_once 'config.php';

// --- Handle Category Filter ---
$category_filter = isset($_GET['category']) ? (int)$_GET['category'] : 0;

// --- Fetch Categories for dropdown ---
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// --- Fetch Freelancers (with optional category filter) ---
$sql = "SELECT f.*, c.name as category_name FROM freelancers f 
        LEFT JOIN categories c ON f.category_id = c.id WHERE 1=1";
$params = [];

if ($category_filter > 0) {
    $sql .= " AND f.category_id = ?";
    $params[] = $category_filter;
}
$sql .= " ORDER BY f.rating DESC LIMIT 12";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$freelancers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get Statistics
$total_freelancers = $pdo->query("SELECT COUNT(*) FROM freelancers")->fetchColumn();
$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_projects = $pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
$total_completed = $pdo->query("SELECT COUNT(*) FROM projects WHERE status='completed'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SkillHub - Find & Hire Expert Freelancers</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="style.css">
</head>
<body>

<!-- ============ NAVIGATION BAR ============ -->
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top">
    <div class="container">
        <!-- Logo -->
        <a class="navbar-brand fw-bold text-primary" href="index.php">
            <i class="bi bi-briefcase-fill me-2"></i>SkillHub
        </a>
        <!-- Mobile Toggle Button -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <!-- Navigation Links -->
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link active" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="#freelancers">Freelancers</a></li>
                <li class="nav-item"><a class="nav-link" href="#categories">Categories</a></li>
                <?php if (isLoggedIn()): ?>
                    <li class="nav-item">
                        <?php 
                        $dash_link = 'user_dashboard.php';
                        if ($_SESSION['user_type'] === 'admin') $dash_link = 'admin.php';
                        elseif ($_SESSION['user_type'] === 'freelancer') $dash_link = 'freelancer_dashboard.php';
                        ?>
                        <a class="nav-link btn btn-outline-primary rounded-pill px-3 ms-lg-2" href="<?= $dash_link ?>">
                            <i class="bi bi-speedometer2"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn btn-secondary text-white rounded-pill px-3 ms-lg-2" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link btn btn-outline-primary rounded-pill px-3 ms-lg-2" href="login.php">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn btn-primary text-white rounded-pill px-3 ms-lg-2" href="register.php">Sign Up</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- Flash Message -->
<?php if ($flash = showFlash()): ?>
<div class="alert alert-info alert-dismissible fade show mx-4 mt-3" role="alert">
    <?= $flash ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- ============ HERO SECTION with SEARCH ============ -->
<section class="hero-section py-5">
    <div class="container">
        <div class="row align-items-center py-5">
            <div class="col-lg-6 mb-4 mb-lg-0">
                <h1 class="display-4 fw-bold mb-3">Hire the <span class="text-primary">Best</span><br>Freelancers</h1>
                <p class="lead text-muted mb-4">Connect with talented professionals worldwide. Post your project and get quality work done quickly.</p>

                <!-- Category Filter Only -->
                <form method="GET" action="index.php" class="search-box p-2 rounded-pill bg-white shadow-lg">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-9">
                            <select name="category" class="form-select border-0 bg-light rounded-pill">
                                <option value="0">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= ($category_filter == $cat['id']) ? 'selected' : '' ?>>
                                        <?= sanitize($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-2"><i class="bi bi-funnel me-1"></i> Filter</button>
                        </div>
                    </div>
                </form>

                <!-- Quick Stats -->
                <div class="row mt-5 text-center">
                    <div class="col-3"><h3 class="fw-bold text-primary"><?= $total_freelancers ?></h3><small class="text-muted">Freelancers</small></div>
                    <div class="col-3"><h3 class="fw-bold text-primary"><?= $total_users ?></h3><small class="text-muted">Clients</small></div>
                    <div class="col-3"><h3 class="fw-bold text-primary"><?= $total_projects ?></h3><small class="text-muted">Projects</small></div>
                    <div class="col-3"><h3 class="fw-bold text-primary"><?= $total_completed ?></h3><small class="text-muted">Completed</small></div>
                </div>
            </div>

            <div class="col-lg-6 text-center">
                <div class="hero-image p-4">
                    <i class="bi bi-people-fill display-1 text-primary opacity-75"></i>
                    <div class="d-flex justify-content-around mt-4">
                        <div class="icon-bubble bg-primary text-white rounded-circle p-4"><i class="bi bi-code-slash fs-3"></i></div>
                        <div class="icon-bubble bg-success text-white rounded-circle p-4"><i class="bi bi-palette fs-3"></i></div>
                        <div class="icon-bubble bg-warning text-white rounded-circle p-4"><i class="bi bi-pencil fs-3"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============ CATEGORIES SECTION ============ -->
<section id="categories" class="py-5 bg-light">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold mb-2">Browse Categories</h2>
            <p class="text-muted">Find the right expert for your project</p>
        </div>
        <div class="row g-4">
            <?php
            $cat_icons = ['bi-code-slash','bi-palette','bi-pencil','bi-phone','bi-megaphone','bi-film',
                          'bi-keyboard','bi-search','bi-brush','bi-share','bi-camera','bi-translate',
                          'bi-chat-left-quote','bi-controller','bi-cloud','bi-play-btn'];
            foreach ($categories as $idx => $cat): ?>
            <div class="col-lg-4 col-md-6">
                <a href="index.php?category=<?= $cat['id'] ?>" class="text-decoration-none">
                    <div class="card category-card h-100 border-0 shadow-sm hover-shadow">
                        <div class="card-body text-center p-4">
                            <div class="category-icon bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width:70px;height:70px;">
                                <i class="bi <?= $cat_icons[$idx % 6] ?> fs-2"></i>
                            </div>
                            <h5 class="fw-bold mb-2 text-dark"><?= sanitize($cat['name']) ?></h5>
                            <p class="text-muted small mb-0"><?= sanitize($cat['description']) ?></p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ FEATURED FREELANCERS SECTION ============ -->
<section id="freelancers" class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold mb-2">Top Rated Freelancers</h2>
            <p class="text-muted">Highly skilled professionals ready to work</p>
        </div>
        <div class="row g-4">
            <?php if (count($freelancers) == 0): ?>
                <div class="col-12 text-center py-5">
                    <i class="bi bi-search display-1 text-muted opacity-50"></i>
                    <h4 class="mt-3 text-muted">No freelancers found</h4>
                    <p>Try a different search term</p>
                </div>
            <?php else: ?>
                <?php foreach ($freelancers as $f): ?>
                    <div class="col-lg-4 col-md-6">
                        <div class="card freelancer-card border-0 shadow-sm hover-shadow h-100">
                            <div class="card-body p-4">
                                <div class="d-flex align-items-center mb-3">
                                    <div class="profile-img-lg bg-primary bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center me-3" style="width:65px;height:65px;">
                                        <i class="bi bi-person-badge-fill text-primary fs-2"></i>
                                    </div>
                                    <div>
                                        <h5 class="fw-bold mb-0"><?= sanitize($f['name']) ?></h5>
                                        <small class="text-primary"><?= sanitize($f['category_name'] ?? 'General') ?></small>
                                    </div>
                                </div>
                                <h6 class="fw-semibold text-muted mb-2"><?= sanitize($f['title'] ?? 'Freelancer') ?></h6>
                                <p class="text-muted small mb-3" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                    <?= sanitize($f['bio'] ?? 'Professional freelancer with expertise in various fields.') ?>
                                </p>
                                <!-- Skills Tags -->
                                <div class="mb-3">
                                    <?php
                                    $skills = array_slice(explode(',', $f['skills'] ?? ''), 0, 3);
                                    foreach ($skills as $skill):
                                        $skill = trim($skill);
                                        if ($skill): ?>
                                            <span class="badge bg-light text-secondary rounded-pill me-1 mb-1"><?= sanitize($skill) ?></span>
                                    <?php endif; endforeach; ?>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                    <div>
                                        <span class="fw-bold text-primary">₹<?= number_format($f['hourly_rate'], 0) ?></span>
                                        <small class="text-muted">/hr</small>
                                    </div>
                                    <div class="text-warning">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="bi bi-star<?= ($i <= round($f['rating'])) ? '-fill' : '' ?>"></i>
                                        <?php endfor; ?>
                                        <small class="text-muted ms-1">(<?= $f['total_reviews'] ?>)</small>
                                    </div>
                                </div>
                                <?php if (isLoggedIn() && $_SESSION['user_type'] == 'user'): ?>
                                    <a href="user_dashboard.php?hire=<?= $f['id'] ?>" class="btn btn-outline-primary w-100 mt-3 rounded-pill">
                                        <i class="bi bi-briefcase me-1"></i> Hire Now
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ============ HOW IT WORKS ============ -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold mb-2">How It Works</h2>
            <p class="text-muted">Simple 3 step process</p>
        </div>
        <div class="row g-4 text-center">
            <div class="col-md-4">
                <div class="card border-0 bg-white shadow-sm p-4 h-100">
                    <div class="step-number bg-primary text-white rounded-circle mx-auto d-flex align-items-center justify-content-center mb-3" style="width:50px;height:50px;font-size:22px;">1</div>
                    <i class="bi bi-pencil-square text-primary fs-1 mb-3"></i>
                    <h5 class="fw-bold mb-2">Post Project</h5>
                    <p class="text-muted mb-0">Create your project with details and budget. It's free to post.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 bg-white shadow-sm p-4 h-100">
                    <div class="step-number bg-primary text-white rounded-circle mx-auto d-flex align-items-center justify-content-center mb-3" style="width:50px;height:50px;font-size:22px;">2</div>
                    <i class="bi bi-people text-primary fs-1 mb-3"></i>
                    <h5 class="fw-bold mb-2">Hire Freelancer</h5>
                    <p class="text-muted mb-0">Browse freelancer profiles, read reviews, select the best match.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 bg-white shadow-sm p-4 h-100">
                    <div class="step-number bg-primary text-white rounded-circle mx-auto d-flex align-items-center justify-content-center mb-3" style="width:50px;height:50px;font-size:22px;">3</div>
                    <i class="bi bi-check2-circle text-primary fs-1 mb-3"></i>
                    <h5 class="fw-bold mb-2">Get Work Done</h5>
                    <p class="text-muted mb-0">Collaborate, track progress, pay securely when satisfied.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============ FOOTER ============ -->
<footer class="bg-dark text-white pt-5 pb-3">
    <div class="container">
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-briefcase-fill me-2 text-primary"></i>SkillHub</h5>
                <p class="text-secondary small">The best platform to connect clients with talented freelancers. Quality work, quick delivery, fair prices.</p>
            </div>
            <div class="col-md-2">
                <h6 class="fw-bold mb-3">For Clients</h6>
                <ul class="list-unstyled small">
                    <li><a href="index.php" class="text-secondary text-decoration-none">Find Freelancers</a></li>
                    <li><a href="register.php" class="text-secondary text-decoration-none">Create Account</a></li>
                    <li><a href="#" class="text-secondary text-decoration-none">Post Project</a></li>
                </ul>
            </div>
            <div class="col-md-2">
                <h6 class="fw-bold mb-3">For Freelancers</h6>
                <ul class="list-unstyled small">
                    <li><a href="register.php" class="text-secondary text-decoration-none">Join Free</a></li>
                    <li><a href="#" class="text-secondary text-decoration-none">Browse Projects</a></li>
                    <li><a href="#" class="text-secondary text-decoration-none">Build Portfolio</a></li>
                </ul>
            </div>
            <div class="col-md-4">
                <h6 class="fw-bold mb-3">Contact Us</h6>
                <ul class="list-unstyled small text-secondary">
                    <li><i class="bi bi-envelope me-2"></i> support@skillhub.com</li>
                    <li><i class="bi bi-phone me-2"></i> +91 98765 43210</li>
                    <li><i class="bi bi-geo-alt me-2"></i> India</li>
                </ul>
            </div>
        </div>
        <div class="border-top border-secondary pt-3 text-center small text-secondary">
            © <?= date('Y') ?> SkillHub. BCA Student Project. All rights reserved.
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS and jQuery -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="script.js"></script>
</body>
</html>
