<?php
/**
 * ============================================
 * freelancer_dashboard.php - User & Freelancer Dashboard
 * ============================================
 * This single page works for BOTH Users and Freelancers.
 * We detect user_type from session and show different sections.
 *
 * USER (Client) Features:
 * - View profile, edit profile, upload image
 * - Post new project / send project request to freelancer
 * - View my projects (posted)
 * - Hire freelancers
 * - Give rating and review on completed projects
 *
 * FREELANCER Features:
 * - View/edit profile, skills, hourly rate, portfolio
 * - Upload profile image
 * - View project requests received
 * - Accept/reject projects
 * - Update project status
 * ============================================
 */

require_once 'config.php';
requireLogin(); // Must be logged in

if ($_SESSION['user_type'] !== 'freelancer') {
    redirect('user_freelancer_dashboard.php');
}
$user_type = 'freelancer';
$user_id = $_SESSION['user_id'];
$flash = showFlash();

// --- Fetch current user data ---
if ($user_type === 'freelancer') {
    $stmt = $pdo->prepare("SELECT f.*, c.name as cat_name FROM freelancers f LEFT JOIN categories c ON f.category_id=c.id WHERE f.id = ?");
} else {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
}
$stmt->execute([$user_id]);
$me = $stmt->fetch(PDO::FETCH_ASSOC);

// --- Check for ?hire=freelancer_id (from index.php Hire Now button) ---
$hire_freelancer_id = isset($_GET['hire']) ? (int)$_GET['hire'] : 0;
$hire_freelancer = null;
if ($hire_freelancer_id > 0 && $user_type === 'user') {
    $hs = $pdo->prepare("SELECT * FROM freelancers WHERE id = ?");
    $hs->execute([$hire_freelancer_id]);
    $hire_freelancer = $hs->fetch(PDO::FETCH_ASSOC);
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$page = $_GET['page'] ?? 'overview';
$allowed_pages = ['overview','profile','projects','browse','requests','my_work','my_services','add_service'];
if (!in_array($page, $allowed_pages)) $page = 'overview';
function dashActive($p, $cur) { return $p === $cur ? 'active' : ''; }
function dashQ($extra = []) {
    $q = array_merge($_GET, $extra);
    return '?' . http_build_query($q);
}

// ==============================================
// ======= PROCESS ALL POST ACTIONS =============
// ==============================================
$action = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action) {

    // 1. UPDATE PROFILE (both user and freelancer)
    if ($action === 'update_profile') {
        $name = sanitize($_POST['name']);
        $phone = sanitize($_POST['phone'] ?? '');

        // Handle profile image upload
        $image_sql = '';
        $image_params = [];
        if (!empty($_FILES['profile_image']['name'])) {
            $img_name = time() . '_' . basename($_FILES['profile_image']['name']);
            $img_path = dirname(__FILE__) . '/uploads/';
            if (!is_dir($img_path)) mkdir($img_path, 0755, true);
            move_uploaded_file($_FILES['profile_image']['tmp_name'], $img_path . $img_name);
            $image_sql = ", profile_image = ?";
            $image_params[] = $img_name;
        }

        if ($user_type === 'user') {
            $sql = "UPDATE users SET name=?, phone=? $image_sql WHERE id=?";
            $params = array_merge([$name, $phone], $image_params, [$user_id]);
        } else {
            // Freelancer extra fields
            $title = sanitize($_POST['title'] ?? '');
            $skills = sanitize($_POST['skills'] ?? '');
            $category_id = (int)($_POST['category_id'] ?? 0);
            $hourly_rate = (float)($_POST['hourly_rate'] ?? 0);
            $bio = sanitize($_POST['bio'] ?? '');
            $portfolio = sanitize($_POST['portfolio'] ?? '');
            $sql = "UPDATE freelancers SET name=?, phone=?, title=?, skills=?, category_id=?, hourly_rate=?, portfolio=?, bio=? $image_sql WHERE id=?";
            $params = array_merge([$name, $phone, $title, $skills, $category_id, $hourly_rate, $portfolio, $bio], $image_params, [$user_id]);
        }
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute($params)) {
            redirect('freelancer_dashboard.php?page=profile', 'Profile updated successfully!');
        }
    }

    // 2. USER: POST NEW PROJECT
    if ($action === 'post_project' && $user_type === 'user') {
        $title = sanitize($_POST['title']);
        $description = sanitize($_POST['description']);
        $budget = (float)$_POST['budget'];
        $category_id = (int)$_POST['category_id'];
        $freelancer_id = (int)($_POST['freelancer_id'] ?? 0);
        $deadline = sanitize($_POST['deadline'] ?? '');
        $status = $freelancer_id > 0 ? 'pending' : 'pending';

        $stmt = $pdo->prepare("INSERT INTO projects (title, description, budget, user_id, freelancer_id, category_id, deadline, status) VALUES (?,?,?,?,?,?,?,?)");
        if ($stmt->execute([$title, $description, $budget, $user_id, ($freelancer_id ?: NULL), ($category_id ?: NULL), ($deadline ?: NULL), $status])) {
            $msg = $freelancer_id > 0 ? "Project request sent to freelancer!" : "Project posted successfully!";
            redirect('freelancer_dashboard.php?page=projects', $msg);
        }
    }

    // 3. FREELANCER: ACCEPT or REJECT PROJECT
    if ($action === 'project_action' && $user_type === 'freelancer') {
        $project_id = (int)$_POST['project_id'];
        $decision = sanitize($_POST['decision']);
        if ($decision === 'accepted') $status = 'accepted';
        elseif ($decision === 'rejected') $status = 'rejected';
        else $status = 'pending';

        $stmt = $pdo->prepare("UPDATE projects SET status=? WHERE id=? AND freelancer_id=?");
        if ($stmt->execute([$status, $project_id, $user_id])) {
            $target = $status === 'accepted' ? 'my_work' : 'requests';
            redirect("freelancer_dashboard.php?page=$target", "Project $decision successfully!");
        }
    }

    // 4. FREELANCER: TAKE A PUBLIC PROJECT (unassigned project)
    if ($action === 'take_project' && $user_type === 'freelancer') {
        $project_id = (int)$_POST['project_id'];
        // Check project is still unassigned and pending
        $chk = $pdo->prepare("SELECT * FROM projects WHERE id=? AND freelancer_id IS NULL AND status='pending'");
        $chk->execute([$project_id]);
        $proj = $chk->fetch(PDO::FETCH_ASSOC);
        if ($proj) {
            $stmt = $pdo->prepare("UPDATE projects SET freelancer_id=?, status='accepted' WHERE id=?");
            if ($stmt->execute([$user_id, $project_id])) {
                redirect('freelancer_dashboard.php?page=my_work', "Congratulations! You have taken the project: {$proj['title']}. Client notified.");
            }
        } else {
            redirect('freelancer_dashboard.php?page=browse', "Sorry, this project is no longer available.");
        }
    }

    // 5. FREELANCER: UPDATE PROJECT STATUS
    if ($action === 'update_project_status' && $user_type === 'freelancer') {
        $project_id = (int)$_POST['project_id'];
        $status = sanitize($_POST['status']);
        $stmt = $pdo->prepare("UPDATE projects SET status=? WHERE id=? AND freelancer_id=?");
        if ($stmt->execute([$status, $project_id, $user_id])) {
            $target = ($status === 'in_progress' || $status === 'accepted') ? 'my_work' : 'projects';
            redirect("freelancer_dashboard.php?page=$target", "Project status updated! Client has been notified.");
        }
    }

    // 6. USER: GIVE RATING & REVIEW (rates the freelancer)
    if ($action === 'add_review' && $user_type === 'user') {
        $project_id = (int)$_POST['project_id'];
        $freelancer_id = (int)$_POST['freelancer_id'];
        $rating = (int)$_POST['rating'];
        $comment = sanitize($_POST['comment']);

        // Check if review row exists
        $check = $pdo->prepare("SELECT * FROM reviews WHERE project_id=?");
        $check->execute([$project_id]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            $stmt = $pdo->prepare("INSERT INTO reviews (project_id, user_id, freelancer_id, rating, comment, freelancer_rating, freelancer_comment, user_rating, user_comment) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$project_id, $user_id, $freelancer_id, $rating, $comment, $rating, $comment, 0, '']);
        } else {
            $stmt = $pdo->prepare("UPDATE reviews SET freelancer_rating=?, freelancer_comment=?, rating=?, comment=? WHERE id=?");
            $stmt->execute([$rating, $comment, $rating, $comment, $existing['id']]);
        }

        // Update freelancer average rating
        $avgStmt = $pdo->prepare("SELECT AVG(CASE WHEN freelancer_rating>0 THEN freelancer_rating ELSE rating END) avg_r, COUNT(*) cnt FROM reviews WHERE freelancer_id=? AND (freelancer_rating>0 OR rating>0)");
        $avgStmt->execute([$freelancer_id]);
        $avg = $avgStmt->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare("UPDATE freelancers SET rating=?, total_reviews=? WHERE id=?")->execute([$avg['avg_r'] ?? 0, $avg['cnt'] ?? 0, $freelancer_id]);

        redirect('freelancer_dashboard.php?page=projects', "Thank you for your review! Freelancer has been rated.");
    }

    // 7. FREELANCER: RATE THE USER (client) on completed project
    if ($action === 'rate_user' && $user_type === 'freelancer') {
        $project_id = (int)$_POST['project_id'];
        $user_id_rated = (int)$_POST['user_id'];
        $rating = (int)$_POST['rating'];
        $comment = sanitize($_POST['comment']);

        $check = $pdo->prepare("SELECT * FROM reviews WHERE project_id=?");
        $check->execute([$project_id]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            $stmt = $pdo->prepare("INSERT INTO reviews (project_id, user_id, freelancer_id, rating, comment, freelancer_rating, freelancer_comment, user_rating, user_comment) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$project_id, $user_id_rated, $user_id, $rating, '', 0, '', $rating, $comment]);
        } else {
            $stmt = $pdo->prepare("UPDATE reviews SET user_rating=?, user_comment=? WHERE id=?");
            $stmt->execute([$rating, $comment, $existing['id']]);
        }

        // Update user (client) average rating from freelancer reviews
        $avgStmt = $pdo->prepare("SELECT AVG(user_rating) avg_r, COUNT(*) cnt FROM reviews WHERE user_id=? AND user_rating>0");
        $avgStmt->execute([$user_id_rated]);
        $avg = $avgStmt->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare("UPDATE users SET rating=?, total_reviews=? WHERE id=?")->execute([$avg['avg_r'] ?? 0, $avg['cnt'] ?? 0, $user_id_rated]);

        redirect('freelancer_dashboard.php?page=projects', "Thanks! Your rating for client has been saved.");
    }

    // 8. FREELANCER: POST THEIR OWN PROJECT / SERVICE / GIG (add unlimited)
    if ($action === 'add_freelancer_project' && $user_type === 'freelancer') {
        $title = sanitize($_POST['title']);
        $description = sanitize($_POST['description']);
        $category_id = (int)($_POST['category_id'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);
        $delivery_days = (int)($_POST['delivery_days'] ?? 0);
        $tags = sanitize($_POST['tags'] ?? '');

        // Handle image upload
        $project_image = '';
        if (!empty($_FILES['project_image']['name'])) {
            $img_name = time() . '_' . basename($_FILES['project_image']['name']);
            $img_path = dirname(__FILE__) . '/uploads/';
            if (!is_dir($img_path)) mkdir($img_path, 0755, true);
            move_uploaded_file($_FILES['project_image']['tmp_name'], $img_path . $img_name);
            $project_image = $img_name;
        }

        $stmt = $pdo->prepare("INSERT INTO freelancer_projects (freelancer_id, title, description, category_id, price, delivery_days, tags, project_image) VALUES (?,?,?,?,?,?,?,?)");
        if ($stmt->execute([$user_id, $title, $description, ($category_id ?: NULL), $price, $delivery_days, $tags, $project_image])) {
            redirect('freelancer_dashboard.php?page=my_services', "New Project Added Successfully! You can add more projects.");
        }
    }

    // 9. FREELANCER: DELETE their own posted project
    if ($action === 'delete_freelancer_project' && $user_type === 'freelancer') {
        $fp_id = (int)$_POST['fp_id'];
        $stmt = $pdo->prepare("DELETE FROM freelancer_projects WHERE id=? AND freelancer_id=?");
        if ($stmt->execute([$fp_id, $user_id])) {
            redirect('freelancer_dashboard.php?page=my_services', "Project deleted!");
        }
    }

    // 10. FREELANCER: TOGGLE STATUS of their posted project
    if ($action === 'toggle_fp_status' && $user_type === 'freelancer') {
        $fp_id = (int)$_POST['fp_id'];
        $new_status = sanitize($_POST['new_status']);
        $stmt = $pdo->prepare("UPDATE freelancer_projects SET status=? WHERE id=? AND freelancer_id=?");
        if ($stmt->execute([$new_status, $fp_id, $user_id])) {
            redirect('freelancer_dashboard.php?page=my_services', "Project status updated!");
        }
    }
}

// ==============================================
// ======= CATEGORY FILTER GET PARAMS ===========
// ==============================================
$browse_cat = isset($_GET['browse_cat']) ? (int)$_GET['browse_cat'] : 0;
$history_cat = isset($_GET['history_cat']) ? (int)$_GET['history_cat'] : 0;
$user_work_cat = isset($_GET['user_work_cat']) ? (int)$_GET['user_work_cat'] : 0;

// --- GET DATA FOR DASHBOARD ---
// Get project lists + notifications
if ($user_type === 'user') {
    // User's own projects (posted by me)
    $stmt = $pdo->prepare("SELECT p.*, f.name as fname, f.email as femail, c.name as cname, f.phone as fphone
        FROM projects p LEFT JOIN freelancers f ON p.freelancer_id=f.id LEFT JOIN categories c ON p.category_id=c.id 
        WHERE p.user_id=? ORDER BY p.created_at DESC");
    $stmt->execute([$user_id]);
    $my_projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // For stats
    $total_mine = count($my_projects);
    $completed_mine = count(array_filter($my_projects, fn($p) => $p['status'] === 'completed'));
    $pending_mine = count(array_filter($my_projects, fn($p) => $p['status'] === 'pending'));
    $inprogress_mine = count(array_filter($my_projects, fn($p) => $p['status'] === 'in_progress' || $p['status'] === 'accepted'));

    // USER NOTIFICATIONS: Projects recently accepted by freelancer
    $notifications = array_values(array_filter($my_projects, fn($p) => $p['status'] === 'accepted' || $p['status'] === 'in_progress'));
} else {
    // Freelancer: projects assigned to me
    $stmt = $pdo->prepare("SELECT p.*, u.name as uname, u.email as uemail, c.name as cname, u.phone as uphone
        FROM projects p LEFT JOIN users u ON p.user_id=u.id LEFT JOIN categories c ON p.category_id=c.id 
        WHERE p.freelancer_id=? ORDER BY p.created_at DESC");
    $stmt->execute([$user_id]);
    $my_projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_mine = count($my_projects);
    $total_pending_req = count(array_filter($my_projects, fn($p) => $p['status'] === 'pending'));
    $completed_mine = count(array_filter($my_projects, fn($p) => $p['status'] === 'completed'));
    $inprogress_mine = count(array_filter($my_projects, fn($p) => $p['status'] === 'in_progress' || $p['status'] === 'accepted'));

    // FREELANCER: Browse all available public projects (unassigned + pending)
    $availSql = "SELECT p.*, u.name as uname, u.email as uemail, c.name as cname, u.phone as uphone
        FROM projects p LEFT JOIN users u ON p.user_id=u.id LEFT JOIN categories c ON p.category_id=c.id 
        WHERE p.freelancer_id IS NULL AND p.status='pending'";
    $availParams = [];
    if ($browse_cat > 0) { $availSql .= " AND p.category_id = ?"; $availParams[] = $browse_cat; }
    $availSql .= " ORDER BY p.created_at DESC";
    $availStmt = $pdo->prepare($availSql);
    $availStmt->execute($availParams);
    $available_projects = $availStmt->fetchAll(PDO::FETCH_ASSOC);

    // FREELANCER NOTIFICATIONS: Projects assigned/accepted (someone gave work)
    $notifications = array_values(array_filter($my_projects, fn($p) => $p['status'] === 'accepted'));

    // FREELANCER: Fetch projects POSTED BY ME (My Services / Gigs) - UNLIMITED
    $fpStmt = $pdo->prepare("SELECT fp.*, c.name as cname FROM freelancer_projects fp
        LEFT JOIN categories c ON fp.category_id=c.id WHERE fp.freelancer_id=? ORDER BY fp.created_at DESC");
    $fpStmt->execute([$user_id]);
    $my_posted_projects = $fpStmt->fetchAll(PDO::FETCH_ASSOC);
    $total_posted_projects = count($my_posted_projects);
}

// APPLY CATEGORY FILTERS TO PHP ARRAYS (post-fetch, so My Work & My History and User projects all filter)
if ($history_cat > 0) {
    $my_projects = array_values(array_filter($my_projects, fn($p) => (int)$p['category_id'] === $history_cat));
}
if ($user_type === 'user' && $user_work_cat > 0) {
    $my_projects = array_values(array_filter($my_projects, fn($p) => (int)$p['category_id'] === $user_work_cat));
}
// Recount stats after filters for display only (keep original totals)
$total_mine_orig = $total_mine;
$completed_mine_orig = $completed_mine;
$pending_mine_orig = $pending_mine ?? 0;
$inprogress_mine_orig = $inprogress_mine;
$total_pending_req_orig = $total_pending_req ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - SkillHub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<!-- ====== TOP NAVBAR ====== -->
<nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-briefcase-fill me-2"></i>SkillHub</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#dashNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="dashNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle text-white d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle me-2" style="font-size:1.4rem;"></i>
                        <div class="text-start">
                            <div class="fw-semibold small"><?= sanitize($_SESSION['user_name']) ?></div>
                            <div class="small opacity-75 text-uppercase"><?= $user_type ?></div>
                        </div>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="freelancer_dashboard.php?page=profile"><i class="bi bi-person me-2"></i>Profile</a></li>
                        <li><a class="dropdown-item" href="freelancer_dashboard.php?page=projects"><i class="bi bi-folder me-2"></i>Projects</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <!-- ====== SIDEBAR MENU ====== -->
        <div class="col-lg-2 col-md-3 bg-white border-end vh-100 position-sticky top-0 pt-4 sidebar-menu">
            <div class="d-flex flex-column">
                <h6 class="text-muted text-uppercase small px-3 mb-3">Menu</h6>
                <a href="<?= dashQ(['page'=>'overview']) ?>" class="side-link <?= dashActive('overview',$page) ?>"><i class="bi bi-speedometer2 me-2"></i> Overview</a>
                <a href="<?= dashQ(['page'=>'profile']) ?>" class="side-link <?= dashActive('profile',$page) ?>"><i class="bi bi-person-gear me-2"></i> My Profile</a>
                <a href="<?= dashQ(['page'=>'projects']) ?>" class="side-link <?= dashActive('projects',$page) ?>"><i class="bi bi-folder2-open me-2"></i> Projects</a>
                <?php if ($user_type === 'user'): ?>
                    <a href="<?= dashQ(['page'=>'post_project']) ?>" class="side-link <?= dashActive('post_project',$page) ?>"><i class="bi bi-plus-square me-2"></i> Post Project</a>
                    <a href="index.php#freelancers" class="side-link"><i class="bi bi-search me-2"></i> Find Freelancers</a>
                <?php endif; ?>
                <?php if ($user_type === 'freelancer'): ?>
                    <a href="<?= dashQ(['page'=>'browse']) ?>" class="side-link <?= dashActive('browse',$page) ?>"><i class="bi bi-search me-2"></i> Browse Projects (<?= count($available_projects ?? []) ?>)</a>
                    <a href="<?= dashQ(['page'=>'requests']) ?>" class="side-link <?= dashActive('requests',$page) ?>"><i class="bi bi-inbox me-2"></i> Direct Requests (<?= $total_pending_req ?? 0 ?>)</a>
                    <a href="<?= dashQ(['page'=>'my_work']) ?>" class="side-link <?= dashActive('my_work',$page) ?>"><i class="bi bi-folder-check me-2"></i> My Work (<?= $inprogress_mine ?>)</a>
                    <a href="<?= dashQ(['page'=>'my_services']) ?>" class="side-link <?= dashActive('my_services',$page) ?>"><i class="bi bi-collection me-2"></i> My Services (<?= $total_posted_projects ?? 0 ?>)</a>
                    <a href="<?= dashQ(['page'=>'add_service']) ?>" class="side-link <?= dashActive('add_service',$page) ?>"><i class="bi bi-plus-circle me-2"></i> + Add New Service</a>
                <?php endif; ?>
                <hr class="my-2 mx-3">
                <a href="index.php" class="side-link text-muted"><i class="bi bi-house me-2"></i> Home Page</a>
                <a href="logout.php" class="side-link text-danger"><i class="bi bi-box-arrow-right me-2"></i> Logout</a>
            </div>
        </div>

        <!-- ====== MAIN CONTENT ====== -->
        <div class="col-lg-10 col-md-9 p-4 main-content">

            <?php if ($flash): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?= $flash ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- ========== PAGE: OVERVIEW / STATISTICS ========== -->
            <?php if ($page === 'overview'): ?>
            <section id="overview" class="mb-5">
                <h3 class="fw-bold mb-4">Dashboard Overview</h3>
                <div class="row g-4 mb-4">
                    <?php if ($user_type === 'user'): ?>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-primary text-white p-4 rounded shadow"><div class="small opacity-75">Total Projects</div><h2 class="fw-bold mt-2"><?= $total_mine ?></h2><i class="bi bi-folder fs-4 opacity-50"></i></div></div>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-warning text-white p-4 rounded shadow"><div class="small opacity-75">Pending</div><h2 class="fw-bold mt-2"><?= $pending_mine ?></h2><i class="bi bi-clock fs-4 opacity-50"></i></div></div>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-info text-white p-4 rounded shadow"><div class="small opacity-75">In Progress</div><h2 class="fw-bold mt-2"><?= $inprogress_mine ?></h2><i class="bi bi-play fs-4 opacity-50"></i></div></div>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-success text-white p-4 rounded shadow"><div class="small opacity-75">Completed</div><h2 class="fw-bold mt-2"><?= $completed_mine ?></h2><i class="bi bi-check2-circle fs-4 opacity-50"></i></div></div>
                    <?php else: ?>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-primary text-white p-4 rounded shadow"><div class="small opacity-75">My Projects</div><h2 class="fw-bold mt-2"><?= $total_mine ?></h2><i class="bi bi-folder fs-4 opacity-50"></i></div></div>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-warning text-white p-4 rounded shadow"><div class="small opacity-75">Direct Requests</div><h2 class="fw-bold mt-2"><?= $total_pending_req ?></h2><i class="bi bi-inbox fs-4 opacity-50"></i></div></div>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-info text-white p-4 rounded shadow"><div class="small opacity-75">My Active Work</div><h2 class="fw-bold mt-2"><?= $inprogress_mine ?></h2><i class="bi bi-play fs-4 opacity-50"></i></div></div>
                        <div class="col-lg-3 col-md-6"><div class="stat-card bg-success text-white p-4 rounded shadow"><div class="small opacity-75">Completed</div><h2 class="fw-bold mt-2"><?= $completed_mine ?></h2><i class="bi bi-check2-circle fs-4 opacity-50"></i></div></div>
                    <?php endif; ?>
                </div>

                <?php if ($user_type === 'freelancer'): ?>
                <div class="row g-3 mb-4">
                    <div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><div class="d-flex align-items-center gap-3"><div class="fs-4 text-success"><i class="bi bi-collection"></i></div><div><div class="small text-muted">My Posted Services</div><h4 class="fw-bold mb-0"><?= $total_posted_projects ?></h4></div><a href="<?= dashQ(['page'=>'my_services']) ?>" class="btn btn-outline-primary btn-sm rounded-pill ms-auto">Manage</a></div></div></div></div>
                    <div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><div class="d-flex align-items-center gap-3"><div class="fs-4 text-warning"><i class="bi bi-globe"></i></div><div><div class="small text-muted">Browse Available</div><h4 class="fw-bold mb-0"><?= count($available_projects ?? []) ?></h4></div><a href="<?= dashQ(['page'=>'browse']) ?>" class="btn btn-outline-primary btn-sm rounded-pill ms-auto">Browse</a></div></div></div></div>
                </div>
                <?php endif; ?>
            </section>

            <!-- ========== NOTIFICATIONS / ALERTS ========== -->
            <section class="mb-5">
                <?php if ($user_type === 'user' && count($notifications) > 0): ?>
                    <div class="card border-0 shadow-sm mb-3 border-start border-4 border-info">
                        <div class="card-body p-4">
                            <h6 class="fw-bold text-info mb-3"><i class="bi bi-bell-fill me-2"></i> NOTIFICATIONS FOR YOU (Client)</h6>
                            <?php foreach ($notifications as $n): ?>
                                <div class="alert alert-info mb-2 py-2 small" role="alert">
                                    <i class="bi bi-person-check-fill me-2"></i>
                                    <strong><?= sanitize($n['fname'] ?? 'A freelancer') ?></strong> has <?= $n['status'] === 'in_progress' ? 'started working on' : 'accepted' ?> your project 
                                    <strong>"<?= sanitize($n['title']) ?>"</strong>.
                                    <?php if (!empty($n['fphone'])): ?><br><small class="opacity-75"><i class="bi bi-telephone"></i> Contact: <?= sanitize($n['fphone']) ?> / <?= sanitize($n['femail']) ?></small><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($user_type === 'freelancer' && count($notifications) > 0): ?>
                    <div class="card border-0 shadow-sm mb-3 border-start border-4 border-success">
                        <div class="card-body p-4">
                            <h6 class="fw-bold text-success mb-3"><i class="bi bi-bell-fill me-2"></i> WORK NOTIFICATIONS</h6>
                            <?php foreach ($notifications as $n): ?>
                                <div class="alert alert-success mb-2 py-2 small" role="alert">
                                    <i class="bi bi-briefcase-fill me-2"></i>
                                    Client <strong><?= sanitize($n['uname']) ?></strong> has you on the project 
                                    <strong>"<?= sanitize($n['title']) ?>"</strong> (Status: <strong><?= ucwords($n['status']) ?></strong>).
                                    This project is yours - you can start working! Budget: <strong>₹<?= number_format($n['budget'],0) ?></strong>.
                                    <?php if (!empty($n['uphone'])): ?><br><small class="opacity-75"><i class="bi bi-telephone"></i> Client contact: <?= sanitize($n['uphone']) ?> / <?= sanitize($n['uemail']) ?></small><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($user_type === 'freelancer'): ?>
                    <div class="card border-0 shadow-sm border-start border-4 border-primary mb-3">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-info-circle-fill text-primary fs-4 me-3"></i>
                                <div>
                                    <strong class="text-primary">You can work on MULTIPLE projects at once!</strong><br>
                                    <small class="text-muted">Browse available public projects or accept direct requests from clients.</small>
                                </div>
                                <div class="ms-auto d-flex gap-2">
                                    <a href="<?= dashQ(['page'=>'browse']) ?>" class="btn btn-primary btn-sm rounded-pill">Browse Projects</a>
                                    <a href="<?= dashQ(['page'=>'requests']) ?>" class="btn btn-outline-secondary btn-sm rounded-pill">Requests (<?= $total_pending_req ?>)</a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- ========== PAGE: USER POST PROJECT ========== -->
            <?php if ($page === 'post_project' && $user_type === 'user'): ?>
            <section id="postProject" class="mb-5">
                <div class="d-flex align-items-center mb-4 gap-2">
                    <a href="<?= dashQ(['page'=>'overview']) ?>" class="btn btn-outline-secondary btn-sm rounded-pill"><i class="bi bi-arrow-left me-1"></i> Back</a>
                    <h3 class="fw-bold mb-0 ms-2">Post Project</h3>
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4">
                        <h4 class="fw-bold mb-0"><i class="bi bi-plus-square me-2 text-primary"></i>
                            <?= $hire_freelancer ? "Send Project Request to " . sanitize($hire_freelancer['name']) : "Post a New Project" ?>
                        </h4>
                    </div>
                    <div class="card-body p-4">
                        <form method="POST">
                            <input type="hidden" name="action" value="post_project">
                            <?php if ($hire_freelancer): ?>
                                <input type="hidden" name="freelancer_id" value="<?= $hire_freelancer['id'] ?>">
                                <div class="alert alert-info mb-3">
                                    <i class="bi bi-info-circle me-2"></i> This project will be sent directly to 
                                    <strong><?= sanitize($hire_freelancer['name']) ?></strong> (<?= sanitize($hire_freelancer['title'] ?? 'Freelancer') ?>)
                                </div>
                            <?php endif; ?>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label fw-semibold">Project Title *</label>
                                    <input type="text" name="title" class="form-control" placeholder="e.g., E-commerce Website Development" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Budget (₹) *</label>
                                    <input type="number" name="budget" class="form-control" placeholder="10000" min="100" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Category</label>
                                    <select name="category_id" class="form-select">
                                        <option value="">Select Category</option>
                                        <?php foreach ($categories as $c): ?>
                                            <option value="<?= $c['id'] ?>"><?= sanitize($c['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Deadline</label>
                                    <input type="date" name="deadline" class="form-control" min="<?= date('Y-m-d') ?>">
                                </div>
                                <?php if (!$hire_freelancer): ?>
                                    <div class="col-12">
                                        <div class="alert alert-info py-2 mb-0 small">
                                            <i class="bi bi-info-circle-fill me-2"></i>
                                            <strong>Public Project:</strong> Posting without selecting a freelancer will show this project to <strong>ALL freelancers</strong>. Any freelancer can take it immediately.
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="col-12">
                                    <label class="form-label fw-semibold">Project Description *</label>
                                    <textarea name="description" rows="5" class="form-control" placeholder="Describe your project requirements in detail..." required></textarea>
                                </div>
                                <div class="col-12 mt-3">
                                    <button type="submit" class="btn btn-primary rounded-pill px-5 py-2 fw-semibold">
                                        <i class="bi bi-send me-2"></i>
                                        <?= $hire_freelancer ? "Send Project Request" : "Post Project Publicly" ?>
                                    </button>
                                    <?php if (!$hire_freelancer): ?>
                                        <small class="d-block mt-2 text-muted">
                                            <i class="bi bi-people me-1"></i> Visible to all freelancers - anyone can take it
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- ========== FREELANCER: BROWSE AVAILABLE PROJECTS ========== -->
            <?php if ($user_type === 'freelancer'): ?>
            <section id="browse" class="mb-5">
                <h4 class="fw-bold mb-4"><i class="bi bi-globe me-2 text-primary"></i> Browse Available Projects (Public)</h4>
                <!-- Category Filter for Browse -->
                <form method="GET" action="freelancer_dashboard.php#browse" class="mb-4">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small mb-1"><i class="bi bi-funnel me-1"></i> Filter by Category (Game Development & all 16 categories):</label>
                            <select name="browse_cat" class="form-select">
                                <option value="0">All Categories (Show all open projects)</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $browse_cat === (int)$c['id'] ? 'selected' : '' ?>>
                                        <?= sanitize($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary rounded-pill w-100"><i class="bi bi-search me-1"></i> Filter</button>
                        </div>
                        <?php if ($browse_cat > 0): ?>
                        <div class="col-md-3">
                            <a href="freelancer_dashboard.php#browse" class="btn btn-outline-secondary rounded-pill w-100"><i class="bi bi-x-circle me-1"></i> Clear Filter</a>
                        </div>
                        <?php endif; ?>
                    </div>
                </form>
                <?php if (count($available_projects) == 0): ?>
                    <div class="card border-0 shadow-sm py-5 text-center">
                        <i class="bi bi-folder-x display-3 text-muted opacity-50"></i>
                        <h5 class="mt-3 text-muted">No public projects available right now</h5>
                        <p class="text-muted mb-0">Check back soon! Wait for clients to post projects or send you direct requests.</p>
                    </div>
                <?php else: ?>
                    <div class="mb-3">
                        <span class="badge bg-primary rounded-pill py-2 px-3">
                            <i class="bi bi-lightning-charge me-1"></i> <?= count($available_projects) ?> open project<?= count($available_projects) > 1 ? 's' : '' ?> - Take as many as you can handle!
                        </span>
                    </div>
                    <div class="row g-4">
                        <?php foreach ($available_projects as $p): ?>
                            <div class="col-lg-6">
                                <div class="card border-0 shadow-sm h-100 border-top border-4 border-primary">
                                    <div class="card-header bg-white border-0 d-flex justify-content-between align-items-start pb-0">
                                        <div>
                                            <span class="badge bg-secondary"><?= sanitize($p['cname'] ?? 'General') ?></span>
                                            <h5 class="fw-bold mt-2 mb-0"><?= sanitize($p['title']) ?></h5>
                                        </div>
                                        <span class="badge rounded-pill bg-warning text-dark">OPEN</span>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted small mb-3"><?= sanitize($p['description']) ?></p>
                                        <div class="d-flex justify-content-between small mb-3 border-top pt-3">
                                            <div>
                                                <strong class="text-primary fs-5">₹<?= number_format($p['budget'], 0) ?></strong><br>
                                                <span class="text-muted">Budget</span>
                                            </div>
                                            <div class="text-end">
                                                <i class="bi bi-person text-muted"></i> Client: <strong><?= sanitize($p['uname']) ?></strong><br>
                                                <i class="bi bi-calendar text-muted"></i> Deadline: <?= $p['deadline'] ? date('M d, Y', strtotime($p['deadline'])) : 'Flexible' ?>
                                            </div>
                                        </div>
                                        <form method="POST" onsubmit="return confirm('Take this project? It will be assigned ONLY to you and the client will be notified immediately.');">
                                            <input type="hidden" name="action" value="take_project">
                                            <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-primary w-100 rounded-pill fw-semibold py-2">
                                                <i class="bi bi-briefcase-fill me-2"></i> Take This Project Now
                                            </button>
                                        </form>
                                        <?php if (!empty($p['uphone']) || !empty($p['uemail'])): ?>
                                            <small class="d-block mt-2 text-center text-muted small">
                                                <i class="bi bi-info-circle me-1"></i> After taking, you can contact client
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- ========== FREELANCER: MY ACTIVE WORK (multiple projects) ========== -->
            <?php if ($user_type === 'freelancer'): ?>
            <section id="mywork" class="mb-5">
                <h4 class="fw-bold mb-4"><i class="bi bi-folder-check me-2 text-primary"></i> My Active Work (Multiple Projects)</h4>
                <?php
                $active = array_values(array_filter($my_projects, fn($p) => $p['status'] === 'accepted' || $p['status'] === 'in_progress'));
                if (count($active) == 0): ?>
                    <div class="card border-0 shadow-sm py-5 text-center">
                        <i class="bi bi-briefcase display-3 text-muted opacity-50"></i>
                        <h5 class="mt-3 text-muted">No active work yet</h5>
                        <p class="text-muted mb-0">Browse public projects above or accept direct requests to start working!</p>
                    </div>
                <?php else: ?>
                    <div class="mb-3">
                        <span class="badge bg-info rounded-pill py-2 px-3">
                            <i class="bi bi-list-check me-1"></i> You are currently managing <?= count($active) ?> active project<?= count($active) > 1 ? 's' : '' ?> at once!
                        </span>
                    </div>
                    <div class="row g-4">
                        <?php foreach ($active as $p): ?>
                            <div class="col-lg-6">
                                <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
                                    <div class="card-header bg-white border-0 d-flex justify-content-between align-items-start pb-0">
                                        <div>
                                            <span class="badge bg-secondary"><?= sanitize($p['cname'] ?? 'General') ?></span>
                                            <h5 class="fw-bold mt-2 mb-0"><?= sanitize($p['title']) ?></h5>
                                        </div>
                                        <span class="badge rounded-pill bg-info"><?= $p['status'] === 'in_progress' ? 'IN PROGRESS' : 'ACCEPTED - START NOW' ?></span>
                                    </div>
                                    <div class="card-body">
                                        <div class="alert alert-success py-2 mb-3 small">
                                            <i class="bi bi-person-check-fill me-1"></i> Client: <strong><?= sanitize($p['uname']) ?></strong>
                                            <?php if (!empty($p['uphone'])): ?>
                                                <br><i class="bi bi-telephone me-1"></i> <?= sanitize($p['uphone']) ?> | <?= sanitize($p['uemail']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-muted small mb-3"><?= sanitize($p['description']) ?></p>
                                        <div class="d-flex justify-content-between small mb-3 border-top pt-3">
                                            <div>
                                                <strong class="text-primary fs-5">₹<?= number_format($p['budget'], 0) ?></strong><br>
                                                <span class="text-muted">Your Earnings</span>
                                            </div>
                                            <div class="text-end">
                                                <i class="bi bi-calendar text-muted"></i> Deadline: <?= $p['deadline'] ? date('M d, Y', strtotime($p['deadline'])) : 'N/A' ?><br>
                                                <span class="text-muted">Posted: <?= date('M d', strtotime($p['created_at'])) ?></span>
                                            </div>
                                        </div>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="update_project_status">
                                            <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                            <div class="d-flex gap-2">
                                                <select name="status" class="form-select form-select-sm">
                                                    <option value="in_progress" <?= $p['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                    <option value="completed">Mark as Completed</option>
                                                    <option value="cancelled">Cancel Project</option>
                                                </select>
                                                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">
                                                    <i class="bi bi-save"></i> Update
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- ========== PROJECTS LIST / ALL PROJECTS ========== -->
            <section id="projects" class="mb-5">
                <h4 class="fw-bold mb-4">
                    <?php if ($user_type === 'freelancer'): ?>
                        <i class="bi bi-archive me-2 text-primary"></i> All My Projects (History) - <small class="text-muted fw-normal">Game Development & 16 categories</small>
                    <?php else: ?>
                        <i class="bi bi-folder2-open me-2 text-primary"></i> My Projects
                    <?php endif; ?>
                </h4>
                <!-- Category Filter for History / My Projects -->
                <form method="GET" action="freelancer_dashboard.php#projects" class="mb-4">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small mb-1"><i class="bi bi-funnel me-1"></i> Filter Projects by Category:</label>
                            <select name="<?= $user_type === 'user' ? 'user_work_cat' : 'history_cat' ?>" class="form-select">
                                <option value="0">All Categories (Show every project)</option>
                                <?php foreach ($categories as $c): ?>
                                    <?php $sel_val = $user_type === 'user' ? $user_work_cat : $history_cat; ?>
                                    <option value="<?= $c['id'] ?>" <?= $sel_val === (int)$c['id'] ? 'selected' : '' ?>>
                                        <?= sanitize($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary rounded-pill w-100"><i class="bi bi-search me-1"></i> Filter</button>
                        </div>
                        <?php if (($history_cat > 0 || $user_work_cat > 0)): ?>
                        <div class="col-md-3">
                            <a href="freelancer_dashboard.php#projects" class="btn btn-outline-secondary rounded-pill w-100"><i class="bi bi-x-circle me-1"></i> Show All</a>
                        </div>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if (count($my_projects) == 0): ?>
                    <div class="card border-0 shadow-sm py-5 text-center">
                        <i class="bi bi-folder-x display-3 text-muted opacity-50"></i>
                        <h5 class="mt-3 text-muted">No projects yet</h5>
                        <p class="text-muted mb-0"><?= $user_type === 'user' ? "Post your first project above!" : "Wait for project requests from clients." ?></p>
                    </div>
                <?php else: ?>
                    <div class="row g-4">
                        <?php foreach ($my_projects as $p): ?>
                            <div class="col-lg-6">
                                <div class="card border-0 shadow-sm h-100">
                                    <div class="card-header bg-white border-0 d-flex justify-content-between align-items-start pb-0">
                                        <div>
                                            <span class="badge bg-secondary"><?= sanitize($p['cname'] ?? 'General') ?></span>
                                            <h5 class="fw-bold mt-2 mb-0"><?= sanitize($p['title']) ?></h5>
                                        </div>
                                        <span class="badge rounded-pill 
                                            <?php
                                            $s = $p['status'];
                                            if ($s === 'completed') echo 'bg-success';
                                            elseif ($s === 'in_progress' || $s === 'accepted') echo 'bg-info';
                                            elseif ($s === 'rejected' || $s === 'cancelled') echo 'bg-danger';
                                            else echo 'bg-warning text-dark';
                                            ?>"><?= ucwords(str_replace('_', ' ', $p['status'])) ?></span>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted small mb-3"><?= sanitize($p['description']) ?></p>

                                        <!-- ACCEPTED BY / ASSIGNED TO - PROMINENT DISPLAY -->
                                        <?php if ($p['status'] !== 'pending' || !empty($p['freelancer_id'])): ?>
                                            <?php
                                            $rvAll = $pdo->prepare("SELECT * FROM reviews WHERE project_id=?");
                                            $rvAll->execute([$p['id']]);
                                            $revData = $rvAll->fetch(PDO::FETCH_ASSOC);
                                            ?>
                                            <?php if ($user_type === 'user'): ?>
                                                <?php if (!empty($p['fname'])): ?>
                                                    <div class="alert alert-success py-2 mb-3 small">
                                                        <i class="bi bi-person-check-fill text-success me-2 fs-6"></i>
                                                        <strong>Project Accepted By:</strong> <span class="fw-bold"><?= sanitize($p['fname']) ?></span>
                                                        <br>
                                                        <small class="text-muted">
                                                            <i class="bi bi-envelope"></i> <?= sanitize($p['femail']) ?>
                                                            <?php if (!empty($p['fphone'])): ?> | <i class="bi bi-telephone"></i> <?= sanitize($p['fphone']) ?><?php endif; ?>
                                                        </small>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="alert alert-info py-2 mb-3 small">
                                                    <i class="bi bi-person-badge me-2 fs-6"></i>
                                                    <strong>Client Name (Project Owner):</strong> <span class="fw-bold"><?= sanitize($p['uname']) ?></span>
                                                    <br>
                                                    <small class="text-muted">
                                                        <i class="bi bi-envelope"></i> <?= sanitize($p['uemail']) ?>
                                                        <?php if (!empty($p['uphone'])): ?> | <i class="bi bi-telephone"></i> <?= sanitize($p['uphone']) ?><?php endif; ?>
                                                    </small>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div class="alert alert-warning py-2 mb-3 small">
                                                <i class="bi bi-hourglass-split me-2"></i>
                                                <strong>Status:</strong> Waiting for freelancer to accept this project.
                                            </div>
                                        <?php endif; ?>

                                        <div class="d-flex justify-content-between small mb-3 border-top pt-3">
                                            <div><strong class="text-primary">₹<?= number_format($p['budget'], 0) ?></strong><br><span class="text-muted">Budget</span></div>
                                            <div class="text-end">
                                                <i class="bi bi-calendar text-muted"></i>
                                                <?= $p['deadline'] ? date('M d, Y', strtotime($p['deadline'])) : 'N/A' ?><br>
                                                <?php if ($user_type === 'user'): ?>
                                                    <span class="text-muted">Freelancer: <?= $p['fname'] ? sanitize($p['fname']) : 'Not Assigned' ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted">Client: <?= sanitize($p['uname']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <!-- FREELANCER ACTIONS -->
                                        <?php if ($user_type === 'freelancer'): ?>
                                            <?php if ($p['status'] === 'pending'): ?>
                                                <div class="d-flex gap-2">
                                                    <form method="POST" class="flex-fill">
                                                        <input type="hidden" name="action" value="project_action">
                                                        <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                                        <input type="hidden" name="decision" value="accepted">
                                                        <button class="btn btn-success w-100 rounded-pill btn-sm" type="submit"><i class="bi bi-check-lg"></i> Accept Project</button>
                                                    </form>
                                                    <form method="POST" class="flex-fill">
                                                        <input type="hidden" name="action" value="project_action">
                                                        <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                                        <input type="hidden" name="decision" value="rejected">
                                                        <button class="btn btn-outline-danger w-100 rounded-pill btn-sm" type="submit"><i class="bi bi-x-lg"></i> Reject</button>
                                                    </form>
                                                </div>
                                            <?php elseif ($p['status'] === 'accepted' || $p['status'] === 'in_progress'): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="update_project_status">
                                                    <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                                    <div class="d-flex gap-2">
                                                        <select name="status" class="form-select form-select-sm">
                                                            <option value="in_progress" <?= $p['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                            <option value="completed">Mark as Completed</option>
                                                            <option value="cancelled">Cancelled</option>
                                                        </select>
                                                        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3"><i class="bi bi-save"></i></button>
                                                    </div>
                                                </form>
                                            <?php endif; ?>

                                            <!-- FREELANCER: RATE THE CLIENT (USER) on COMPLETED PROJECT -->
                                            <?php if ($p['status'] === 'completed'): ?>
                                                <?php
                                                $freelancerReviewedUser = !empty($revData['user_rating']) && $revData['user_rating'] > 0;
                                                if (!$freelancerReviewedUser):
                                                ?>
                                                <button class="btn btn-outline-info rounded-pill btn-sm w-100 mt-2" data-bs-toggle="modal" data-bs-target="#rateUserModal<?= $p['id'] ?>">
                                                    <i class="bi bi-star me-1"></i> Rate This Client
                                                </button>
                                                <div class="modal fade" id="rateUserModal<?= $p['id'] ?>">
                                                    <div class="modal-dialog"><div class="modal-content">
                                                        <form method="POST">
                                                            <input type="hidden" name="action" value="rate_user">
                                                            <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                                            <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title fw-bold">Rate Client: <?= sanitize($p['uname']) ?></h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <div class="alert alert-info py-2 small">
                                                                    <i class="bi bi-info-circle me-1"></i> Your rating helps other freelancers know about this client.
                                                                </div>
                                                                <label class="form-label fw-semibold">Client Rating (1-5) *</label>
                                                                <select name="rating" class="form-select mb-3" required>
                                                                    <option value="5">⭐⭐⭐⭐⭐ Excellent Client (5)</option>
                                                                    <option value="4">⭐⭐⭐⭐ Very Good (4)</option>
                                                                    <option value="3">⭐⭐⭐ Average (3)</option>
                                                                    <option value="2">⭐⭐ Needs Improvement (2)</option>
                                                                    <option value="1">⭐ Poor (1)</option>
                                                                </select>
                                                                <label class="form-label fw-semibold">Your Comment</label>
                                                                <textarea name="comment" rows="3" class="form-control" placeholder="How was working with this client? Payment, communication..."></textarea>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-info rounded-pill px-4 text-white">Submit Rating</button>
                                                            </div>
                                                        </form>
                                                    </div></div>
                                                </div>
                                                <?php else: ?>
                                                    <div class="alert alert-info py-2 mb-0 small mt-2">
                                                        <i class="bi bi-person-fill me-1"></i> Client Rated by You:
                                                        <?php for ($i=1; $i<=5; $i++): ?>
                                                            <i class="bi bi-star<?= $i<=$revData['user_rating'] ? '-fill text-info' : '' ?>"></i>
                                                        <?php endfor; ?>
                                                        - <?= sanitize($revData['user_comment'] ?? '') ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <!-- USER ACTIONS: REVIEW FREELANCER + SHOW BOTH RATINGS -->
                                        <?php if ($user_type === 'user' && $p['status'] === 'completed' && $p['freelancer_id']): ?>
                                            <?php
                                            $userReviewedFreelancer = !empty($revData['freelancer_rating']) || !empty($revData['rating']);
                                            $fr_rating = !empty($revData['freelancer_rating']) ? $revData['freelancer_rating'] : ($revData['rating'] ?? 0);
                                            $fr_comment = !empty($revData['freelancer_comment']) ? $revData['freelancer_comment'] : ($revData['comment'] ?? '');
                                            ?>
                                            <!-- Show mutual ratings -->
                                            <?php if (!empty($revData['user_rating'])): ?>
                                                <div class="alert alert-info py-2 mb-2 small">
                                                    <i class="bi bi-star-fill text-info me-1"></i>
                                                    <strong>Freelancer <?= sanitize($p['fname']) ?> rated YOU:</strong>
                                                    <?php for ($i=1; $i<=5; $i++): ?>
                                                        <i class="bi bi-star<?= $i<=$revData['user_rating'] ? '-fill text-info' : '' ?>"></i>
                                                    <?php endfor; ?>
                                                    <?php if (!empty($revData['user_comment'])): ?>
                                                        <br><small class="opacity-75">"<?= sanitize($revData['user_comment']) ?>"</small>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (!$userReviewedFreelancer): ?>
                                            <button class="btn btn-outline-warning rounded-pill btn-sm w-100" data-bs-toggle="modal" data-bs-target="#reviewModal<?= $p['id'] ?>">
                                                <i class="bi bi-star me-1"></i> Rate Freelancer <?= sanitize($p['fname']) ?>
                                            </button>
                                            <!-- REVIEW MODAL -->
                                            <div class="modal fade" id="reviewModal<?= $p['id'] ?>">
                                                <div class="modal-dialog"><div class="modal-content">
                                                    <form method="POST">
                                                        <input type="hidden" name="action" value="add_review">
                                                        <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                                        <input type="hidden" name="freelancer_id" value="<?= $p['freelancer_id'] ?>">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title fw-bold">Rate & Review Freelancer: <?= sanitize($p['fname']) ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <label class="form-label fw-semibold">Freelancer Rating (1-5) *</label>
                                                            <select name="rating" class="form-select mb-3" required>
                                                                <option value="5">⭐⭐⭐⭐⭐ Excellent (5)</option>
                                                                <option value="4">⭐⭐⭐⭐ Very Good (4)</option>
                                                                <option value="3">⭐⭐⭐ Good (3)</option>
                                                                <option value="2">⭐⭐ Fair (2)</option>
                                                                <option value="1">⭐ Poor (1)</option>
                                                            </select>
                                                            <label class="form-label fw-semibold">Your Review</label>
                                                            <textarea name="comment" rows="3" class="form-control" placeholder="Share your experience working with this freelancer..."></textarea>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-warning rounded-pill px-4 text-white fw-semibold">Submit Review</button>
                                                        </div>
                                                    </form>
                                                </div></div>
                                            </div>
                                            <?php else: ?>
                                                <div class="alert alert-warning py-2 mb-0 small">
                                                    <i class="bi bi-star-fill"></i> <strong>You rated Freelancer:</strong>
                                                    <?php for ($i=1; $i<=5; $i++): ?>
                                                        <i class="bi bi-star<?= $i<=$fr_rating ? '-fill' : '' ?>"></i>
                                                    <?php endfor; ?>
                                                    - <?= sanitize($fr_comment) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- ========== FREELANCER: REQUESTS SECTION ========== -->
            <?php if ($user_type === 'freelancer'): ?>
            <section id="requests" class="mb-5">
                <h4 class="fw-bold mb-4"><i class="bi bi-inbox me-2 text-primary"></i> Pending Requests</h4>
                <?php
                $pending = array_filter($my_projects, fn($p) => $p['status'] === 'pending');
                if (count($pending) == 0): ?>
                    <div class="card border-0 shadow-sm py-5 text-center">
                        <i class="bi bi-inbox display-3 text-muted opacity-50"></i>
                        <h5 class="mt-3 text-muted">No pending requests</h5>
                        <p class="text-muted mb-0">Great job! You're all caught up.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($pending as $p): ?>
                        <div class="col-md-6">
                            <div class="card border border-warning shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="fw-bold mb-0"><?= sanitize($p['title']) ?></h6>
                                        <span class="badge bg-warning text-dark">₹<?= number_format($p['budget'], 0) ?></span>
                                    </div>
                                    <small class="text-muted mb-2 d-block">Client: <strong><?= sanitize($p['uname']) ?></strong></small>
                                    <p class="small text-muted mb-3"><?= substr(sanitize($p['description']), 0, 100) ?>...</p>
                                    <div class="d-flex gap-2">
                                        <form method="POST" class="flex-fill">
                                            <input type="hidden" name="action" value="project_action">
                                            <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                            <input type="hidden" name="decision" value="accepted">
                                            <button class="btn btn-success w-100 btn-sm rounded-pill" type="submit"><i class="bi bi-check"></i> Accept</button>
                                        </form>
                                        <form method="POST" class="flex-fill">
                                            <input type="hidden" name="action" value="project_action">
                                            <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                            <input type="hidden" name="decision" value="rejected">
                                            <button class="btn btn-outline-danger w-100 btn-sm rounded-pill" type="submit"><i class="bi bi-x"></i> Reject</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- ========== FREELANCER: ADD NEW SERVICE / GIG ========== -->
            <?php if ($user_type === 'freelancer'): ?>
            <section id="addPostedProject" class="mb-5">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4">
                        <h4 class="fw-bold mb-0"><i class="bi bi-plus-circle me-2 text-success"></i> Add New Service / Project Gig</h4>
                        <small class="text-muted">Add unlimited services you offer. Clients can see and hire you directly.</small>
                    </div>
                    <div class="card-body p-4">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="add_freelancer_project">
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label fw-semibold">Service Title *</label>
                                    <input type="text" name="title" class="form-control" placeholder="e.g., I will build professional WordPress website" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Category</label>
                                    <select name="category_id" class="form-select">
                                        <option value="">Select Category</option>
                                        <?php foreach ($categories as $c): ?>
                                            <option value="<?= $c['id'] ?>"><?= sanitize($c['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Price (₹) *</label>
                                    <input type="number" name="price" class="form-control" placeholder="5000" min="0" step="0.01" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Delivery Days</label>
                                    <input type="number" name="delivery_days" class="form-control" placeholder="7" min="0">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Project Image</label>
                                    <input type="file" name="project_image" accept="image/*" class="form-control">
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-semibold">Tags (comma separated)</label>
                                    <input type="text" name="tags" class="form-control" placeholder="php, mysql, website, ecommerce">
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-semibold">Service Description *</label>
                                    <textarea name="description" rows="5" class="form-control" placeholder="Describe the service in detail - what you will deliver, requirements, revisions, etc..." required></textarea>
                                </div>
                                <div class="col-12 mt-3">
                                    <button type="submit" class="btn btn-success rounded-pill px-5 py-2 fw-semibold">
                                        <i class="bi bi-cloud-upload me-2"></i> Publish Service (Add More Later)
                                    </button>
                                    <small class="d-block mt-2 text-muted">
                                        <i class="bi bi-info-circle me-1"></i> You can add UNLIMITED services. After saving, this form will reset so you can add another.
                                    </small>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

            <!-- ========== FREELANCER: MY POSTED PROJECTS / SERVICES ========== -->
            <section id="myPostedProjects" class="mb-5">
                <h4 class="fw-bold mb-4"><i class="bi bi-collection me-2 text-success"></i> My Posted Services (<?= $total_posted_projects ?>)</h4>
                <?php if ($total_posted_projects == 0): ?>
                    <div class="card border-0 shadow-sm py-5 text-center">
                        <i class="bi bi-collection display-3 text-muted opacity-50"></i>
                        <h5 class="mt-3 text-muted">No services posted yet</h5>
                        <p class="text-muted mb-0">Add services you offer above so clients can find and hire you!</p>
                        <div class="mt-3">
                            <a href="#addPostedProject" class="btn btn-success rounded-pill px-4">
                                <i class="bi bi-plus-circle me-2"></i> Add Your First Service
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="mb-3 d-flex flex-wrap gap-2">
                        <span class="badge bg-success rounded-pill py-2 px-3">
                            <i class="bi bi-check-circle me-1"></i> <?= count(array_filter($my_posted_projects, fn($fp) => $fp['status'] === 'active')) ?> Active
                        </span>
                        <span class="badge bg-secondary rounded-pill py-2 px-3">
                            <i class="bi bi-pause-circle me-1"></i> <?= count(array_filter($my_posted_projects, fn($fp) => $fp['status'] === 'paused')) ?> Paused
                        </span>
                        <a href="#addPostedProject" class="btn btn-outline-success rounded-pill btn-sm ms-auto">
                            <i class="bi bi-plus-circle me-1"></i> Add Another Service
                        </a>
                    </div>
                    <div class="row g-4">
                        <?php foreach ($my_posted_projects as $fp): ?>
                            <div class="col-lg-6">
                                <div class="card border-0 shadow-sm h-100 border-top border-4 border-success">
                                    <?php if (!empty($fp['project_image'])): ?>
                                        <img src="uploads/<?= sanitize($fp['project_image']) ?>" class="card-img-top" alt="Service" style="height:160px;object-fit:cover;">
                                    <?php else: ?>
                                        <div class="text-center py-4 bg-gradient bg-success bg-opacity-10">
                                            <i class="bi bi-briefcase display-4 text-success opacity-40"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="card-header bg-white border-0 d-flex justify-content-between align-items-start pb-0 pt-3">
                                        <div>
                                            <span class="badge bg-secondary"><?= sanitize($fp['cname'] ?? 'General') ?></span>
                                            <h5 class="fw-bold mt-2 mb-0"><?= sanitize($fp['title']) ?></h5>
                                        </div>
                                        <span class="badge rounded-pill <?= $fp['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>">
                                            <?= strtoupper($fp['status']) ?>
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted small mb-3"><?= sanitize(substr($fp['description'], 0, 150)) ?>...</p>
                                        <?php if (!empty($fp['tags'])): ?>
                                            <div class="mb-3">
                                                <?php
                                                $tags = array_filter(array_map('trim', explode(',', $fp['tags'])));
                                                foreach ($tags as $t): ?>
                                                    <span class="badge bg-light text-dark border me-1 mb-1"><?= sanitize($t) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="d-flex justify-content-between small mb-3 border-top pt-3">
                                            <div>
                                                <strong class="text-success fs-5">₹<?= number_format($fp['price'], 0) ?></strong><br>
                                                <span class="text-muted">Starting Price</span>
                                            </div>
                                            <div class="text-end">
                                                <?php if ($fp['delivery_days'] > 0): ?>
                                                    <i class="bi bi-calendar3 text-muted"></i> <?= $fp['delivery_days'] ?> Days Delivery<br>
                                                <?php endif; ?>
                                                <span class="text-muted">Posted: <?= date('M d', strtotime($fp['created_at'])) ?></span>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <form method="POST" class="flex-fill">
                                                <input type="hidden" name="action" value="toggle_fp_status">
                                                <input type="hidden" name="fp_id" value="<?= $fp['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $fp['status'] === 'active' ? 'paused' : 'active' ?>">
                                                <button class="btn btn-outline-<?= $fp['status'] === 'active' ? 'secondary' : 'success' ?> w-100 rounded-pill btn-sm">
                                                    <i class="bi bi-<?= $fp['status'] === 'active' ? 'pause' : 'play' ?>-circle me-1"></i>
                                                    <?= $fp['status'] === 'active' ? 'Pause' : 'Activate' ?>
                                                </button>
                                            </form>
                                            <form method="POST" onsubmit="return confirm('Delete service: <?= sanitize($fp['title']) ?>?')">
                                                <input type="hidden" name="action" value="delete_freelancer_project">
                                                <input type="hidden" name="fp_id" value="<?= $fp['id'] ?>">
                                                <button class="btn btn-outline-danger rounded-pill btn-sm px-3">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- ========== PROFILE MANAGEMENT ========== -->
            <section id="profile" class="mb-5">
                <h4 class="fw-bold mb-4"><i class="bi bi-person-gear me-2 text-primary"></i> My Profile</h4>
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="row g-4">
                                <!-- Profile Image -->
                                <div class="col-md-3 text-center">
                                    <div class="profile-img-xl bg-primary bg-opacity-10 rounded-circle mx-auto d-flex align-items-center justify-content-center mb-3" style="width:150px;height:150px;">
                                        <i class="bi bi-person-badge-fill text-primary display-3"></i>
                                    </div>
                                    <label class="btn btn-outline-primary rounded-pill btn-sm">
                                        <i class="bi bi-camera me-1"></i> Change Photo
                                        <input type="file" name="profile_image" accept="image/*" class="d-none">
                                    </label>
                                </div>
                                <!-- Profile Fields -->
                                <div class="col-md-9">
                                    <div class="row g-3">
                                        <div class="col-md-6"><label class="form-label fw-semibold">Full Name</label><input type="text" name="name" class="form-control" value="<?= sanitize($me['name']) ?>" required></div>
                                        <div class="col-md-6"><label class="form-label fw-semibold">Email</label><input type="email" class="form-control" value="<?= sanitize($me['email']) ?>" disabled><div class="form-text">Email cannot be changed</div></div>
                                        <div class="col-md-6"><label class="form-label fw-semibold">Phone</label><input type="tel" name="phone" class="form-control" value="<?= sanitize($me['phone'] ?? '') ?>"></div>

                                        <?php if ($user_type === 'freelancer'): ?>
                                            <div class="col-md-6"><label class="form-label fw-semibold">Professional Title</label><input type="text" name="title" class="form-control" value="<?= sanitize($me['title'] ?? '') ?>"></div>
                                            <div class="col-md-4"><label class="form-label fw-semibold">Category</label>
                                                <select name="category_id" class="form-select">
                                                    <option value="0">Select</option>
                                                    <?php foreach ($categories as $c): ?>
                                                        <option value="<?= $c['id'] ?>" <?= ($me['category_id'] ?? 0) == $c['id'] ? 'selected' : '' ?>><?= sanitize($c['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-4"><label class="form-label fw-semibold">Hourly Rate (₹)</label><input type="number" name="hourly_rate" class="form-control" value="<?= $me['hourly_rate'] ?? 0 ?>"></div>
                                            <div class="col-md-4">
                                                <label class="form-label fw-semibold">Rating</label>
                                                <div class="form-control-plaintext">
                                                    <span class="text-warning">
                                                        <?php for ($i=1; $i<=5; $i++): ?><i class="bi bi-star<?= $i <= round($me['rating'] ?? 0) ? '-fill' : '' ?>"></i><?php endfor; ?>
                                                    </span>
                                                    <small class="text-muted ms-2"><?= number_format($me['rating'] ?? 0, 1) ?> (<?= $me['total_reviews'] ?? 0 ?> reviews)</small>
                                                </div>
                                            </div>
                                            <div class="col-12"><label class="form-label fw-semibold">Skills (comma separated)</label><input type="text" name="skills" class="form-control" value="<?= sanitize($me['skills'] ?? '') ?>"></div>
                                            <div class="col-12"><label class="form-label fw-semibold">Portfolio Links</label><input type="text" name="portfolio" class="form-control" value="<?= sanitize($me['portfolio'] ?? '') ?>"></div>
                                            <div class="col-12"><label class="form-label fw-semibold">Bio / About Me</label><textarea name="bio" rows="3" class="form-control"><?= sanitize($me['bio'] ?? '') ?></textarea></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-4">
                                        <button type="submit" class="btn btn-primary rounded-pill px-5 py-2 fw-semibold">
                                            <i class="bi bi-save me-2"></i> Save Changes
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="script.js"></script>
</body>
</html>
