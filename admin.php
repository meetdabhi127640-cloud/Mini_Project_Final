<?php
require_once 'config.php';
requireAdmin();

$flash = showFlash();
$admin_id = $_SESSION['user_id'];
$admin_name = $_SESSION['user_name'];

$page = $_GET['page'] ?? 'dashboard';
$allowed_pages = ['dashboard','users','freelancers','projects','services','reviews','categories'];
if (!in_array($page, $allowed_pages)) $page = 'dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action'])) {
    $action = sanitize($_POST['admin_action']);
    try {
        if ($action === 'delete_user') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            redirect('admin.php?page=users', 'User deleted successfully.');
        } elseif ($action === 'delete_freelancer') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM freelancers WHERE id = ?")->execute([$id]);
            redirect('admin.php?page=freelancers', 'Freelancer deleted successfully.');
        } elseif ($action === 'delete_project') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([$id]);
            redirect('admin.php?page=projects', 'Project deleted successfully.');
        } elseif ($action === 'update_project_status') {
            $id = (int)$_POST['id'];
            $status = sanitize($_POST['status']);
            $pdo->prepare("UPDATE projects SET status = ? WHERE id = ?")->execute([$status, $id]);
            redirect('admin.php?page=projects', 'Project status updated.');
        } elseif ($action === 'delete_review') {
            $id = (int)$_POST['id'];
            $r = $pdo->prepare("SELECT freelancer_id, user_id FROM reviews WHERE id = ?");
            $r->execute([$id]);
            $review = $r->fetch(PDO::FETCH_ASSOC);
            $pdo->prepare("DELETE FROM reviews WHERE id = ?")->execute([$id]);
            if ($review) {
                $avgStmt = $pdo->prepare("SELECT AVG(CASE WHEN freelancer_rating>0 THEN freelancer_rating ELSE rating END) avg_r, COUNT(*) cnt FROM reviews WHERE freelancer_id=? AND (freelancer_rating>0 OR rating>0)");
                $avgStmt->execute([$review['freelancer_id']]);
                $avg = $avgStmt->fetch(PDO::FETCH_ASSOC);
                $pdo->prepare("UPDATE freelancers SET rating=?, total_reviews=? WHERE id=?")->execute([$avg['avg_r'] ?? 0, $avg['cnt'] ?? 0, $review['freelancer_id']]);
                $avgStmt2 = $pdo->prepare("SELECT AVG(user_rating) avg_r, COUNT(*) cnt FROM reviews WHERE user_id=? AND user_rating>0");
                $avgStmt2->execute([$review['user_id']]);
                $avg2 = $avgStmt2->fetch(PDO::FETCH_ASSOC);
                $pdo->prepare("UPDATE users SET rating=?, total_reviews=? WHERE id=?")->execute([$avg2['avg_r'] ?? 0, $avg2['cnt'] ?? 0, $review['user_id']]);
            }
            redirect('admin.php?page=reviews', 'Review deleted successfully.');
        } elseif ($action === 'add_category') {
            $name = sanitize($_POST['name']);
            $desc = sanitize($_POST['description'] ?? '');
            $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)")->execute([$name, $desc]);
            redirect('admin.php?page=categories', 'Category added successfully.');
        } elseif ($action === 'delete_category') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
            redirect('admin.php?page=categories', 'Category deleted successfully.');
        }
    } catch (PDOException $e) {
        $flash = "Error: " . $e->getMessage();
    }
}

$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_freelancers = $pdo->query("SELECT COUNT(*) FROM freelancers")->fetchColumn();
$total_projects = $pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
$total_reviews = $pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
$total_categories = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
$total_completed = $pdo->query("SELECT COUNT(*) FROM projects WHERE status='completed'")->fetchColumn();
$total_pending = $pdo->query("SELECT COUNT(*) FROM projects WHERE status='pending'")->fetchColumn();
$total_earnings = $pdo->query("SELECT COALESCE(SUM(budget),0) FROM projects WHERE status='completed'")->fetchColumn();
$total_fp = $pdo->query("SELECT COUNT(*) FROM freelancer_projects")->fetchColumn();
$avg_user_rating = $pdo->query("SELECT COALESCE(AVG(rating),0) FROM users WHERE total_reviews>0")->fetchColumn();
$avg_freelancer_rating = $pdo->query("SELECT COALESCE(AVG(rating),0) FROM freelancers WHERE total_reviews>0")->fetchColumn();

$page_data = [];
if ($page === 'users') $page_data['users'] = $pdo->query("SELECT * FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
if ($page === 'freelancers') $page_data['freelancers'] = $pdo->query("SELECT f.*, c.name as cat_name FROM freelancers f LEFT JOIN categories c ON f.category_id=c.id ORDER BY f.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
if ($page === 'projects') $page_data['projects'] = $pdo->query("SELECT p.*, u.name as uname, f.name as fname, c.name as cname FROM projects p LEFT JOIN users u ON p.user_id=u.id LEFT JOIN freelancers f ON p.freelancer_id=f.id LEFT JOIN categories c ON p.category_id=c.id ORDER BY p.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
if ($page === 'reviews') $page_data['reviews'] = $pdo->query("SELECT r.*, u.name as uname, f.name as fname, p.title as ptitle FROM reviews r LEFT JOIN users u ON r.user_id=u.id LEFT JOIN freelancers f ON r.freelancer_id=f.id LEFT JOIN projects p ON r.project_id=p.id ORDER BY r.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
if ($page === 'categories') $page_data['categories'] = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
if ($page === 'services') $page_data['fp'] = $pdo->query("SELECT fp.*, f.name as fname, c.name as cname FROM freelancer_projects fp LEFT JOIN freelancers f ON fp.freelancer_id=f.id LEFT JOIN categories c ON fp.category_id=c.id ORDER BY fp.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

function pageActive($p, $current) { return $p === $current ? 'active' : ''; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - SkillHub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        body.admin-body {
            background: #f1f5f9;
            min-height: 100vh;
        }
        .admin-topnav {
            background: #0f172a !important;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            z-index: 1030;
        }
        .admin-sidebar {
            background: #0f172a;
            color: #fff;
            border-right: 1px solid #1e293b;
            min-height: calc(100vh - 56px);
        }
        .admin-sidebar .side-link {
            color: #cbd5e1 !important;
            border-radius: 8px;
            margin: 4px 12px;
            padding: 10px 16px;
            transition: all 0.2s;
            font-size: 0.92rem;
            font-weight: 500;
            display: flex;
            align-items: center;
        }
        .admin-sidebar .side-link i {
            width: 20px;
            margin-right: 10px;
            text-align: center;
            opacity: 0.8;
        }
        .admin-sidebar .side-link:hover {
            background: #1e293b;
            color: #fff !important;
        }
        .admin-sidebar .side-link.active {
            background: #2563eb;
            color: #fff !important;
            box-shadow: 0 2px 8px rgba(37,99,235,0.35);
        }
        .admin-sidebar .side-link.active i { opacity: 1; }
        .sidebar-badge {
            margin-left: auto;
            background: #334155;
            color: #fff;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.72rem;
            font-weight: 600;
        }
        .admin-sidebar .side-link.active .sidebar-badge {
            background: rgba(255,255,255,0.2);
        }
        .sidebar-section-label {
            text-transform: uppercase;
            font-size: 0.68rem;
            letter-spacing: 0.08em;
            color: #64748b;
            font-weight: 700;
            padding: 8px 20px 4px;
        }
        .admin-main {
            background: #f1f5f9;
            min-height: calc(100vh - 56px);
            padding: 2rem;
        }
        .admin-page-title {
            font-size: 1.6rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .admin-page-title i {
            color: #2563eb;
            font-size: 1.8rem;
        }
        .admin-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        }
        .admin-card-header {
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            padding: 1rem 1.25rem;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .admin-card-header h5 {
            font-weight: 700;
            color: #0f172a;
            margin: 0;
            font-size: 1rem;
        }
        .admin-badge-count {
            background: #2563eb;
            color: #fff;
            padding: 4px 12px;
            border-radius: 16px;
            font-size: 0.78rem;
            font-weight: 600;
        }
        .admin-stat {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border: none;
            border-bottom: 4px solid #2563eb;
            border-radius: 12px;
            padding: 1.25rem 1.5rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            position: relative;
            overflow: hidden;
        }
        .admin-stat::after {
            content: '';
            position: absolute;
            top: 0; right: 0;
            width: 80px; height: 80px;
            background: radial-gradient(circle, rgba(37,99,235,0.05) 0%, rgba(255,255,255,0) 70%);
            border-radius: 50%;
            transform: translate(30%, -30%);
        }
        .admin-stat:hover {
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            transform: translateY(-3px);
        }
        .admin-stat-label {
            color: #475569;
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .admin-stat-value {
            color: #0f172a;
            font-size: 2rem;
            font-weight: 800;
            margin-top: 5px;
            line-height: 1.1;
        }
        .admin-stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
            color: #2563eb;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(37,99,235,0.2);
        }
        .admin-stat-alt { border-bottom-color: #10b981; }
        .admin-stat-alt .admin-stat-icon { background: linear-gradient(135deg, #ecfdf5, #d1fae5); color: #10b981; box-shadow: 0 4px 12px rgba(16,185,129,0.2); }
        .admin-stat-warn { border-bottom-color: #f59e0b; }
        .admin-stat-warn .admin-stat-icon { background: linear-gradient(135deg, #fffbeb, #fef3c7); color: #f59e0b; box-shadow: 0 4px 12px rgba(245,158,11,0.2); }
        .admin-stat-info { border-bottom-color: #3b82f6; }
        .admin-stat-info .admin-stat-icon { background: linear-gradient(135deg, #f0f9ff, #e0f2fe); color: #3b82f6; box-shadow: 0 4px 12px rgba(59,130,246,0.2); }
        .admin-stat-danger { border-bottom-color: #ef4444; }
        .admin-stat-danger .admin-stat-icon { background: linear-gradient(135deg, #fef2f2, #fee2e2); color: #ef4444; box-shadow: 0 4px 12px rgba(239,68,68,0.2); }

        .admin-table { width: 100%; }
        .admin-table thead th {
            background: #f8fafc;
            color: #334155;
            font-weight: 700;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 2px solid #e2e8f0;
            padding: 0.85rem 1rem;
        }
        .admin-table tbody td {
            padding: 0.9rem 1rem;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            vertical-align: middle;
            font-size: 0.9rem;
        }
        .admin-table tbody tr:hover { background: #f8fafc; }
        .admin-avatar {
            width: 36px; height: 36px;
            border-radius: 50%;
            background: #2563eb;
            color: #fff;
            font-weight: 700;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-right: 10px;
            flex-shrink: 0;
        }
        .admin-avatar-alt { background: #475569; }
        .admin-name-cell { display: flex; align-items: center; }
        .admin-name-cell .nm { font-weight: 600; color: #0f172a; display: block; line-height: 1.2; }
        .admin-name-cell .em { color: #64748b; font-size: 0.8rem; }
        .chip {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 10px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .chip-blue { background: #eff6ff; color: #1d4ed8; }
        .chip-gray { background: #f1f5f9; color: #475569; }
        .chip-green { background: #ecfdf5; color: #047857; }
        .chip-red { background: #fef2f2; color: #b91c1c; }
        .chip-amber { background: #fffbeb; color: #b45309; }
        .chip-slate { background: #f1f5f9; color: #0f172a; }

        .btn-admin {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            border: none;
            transition: all 0.15s;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-admin-danger {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        .btn-admin-danger:hover { background: #fee2e2; }
        .btn-admin-primary {
            background: #2563eb;
            color: #fff;
        }
        .btn-admin-primary:hover { background: #1d4ed8; color: #fff; }

        .form-admin {
            padding: 1rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .form-admin input, .form-admin select, .admin-select {
            padding: 0.55rem 0.85rem;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            font-size: 0.9rem;
            background: #fff;
            transition: all 0.15s;
        }
        .form-admin input:focus, .form-admin select:focus, .admin-select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
            outline: none;
        }
        .rating-star { color: #f59e0b; }
        .rating-star-empty { color: #cbd5e1; }

        .review-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 1.25rem;
            background: #fff;
            margin-bottom: 0.75rem;
        }
        .review-half {
            padding: 1rem;
            border-radius: 8px;
            border-left: 3px solid;
        }
        .review-half-user { background: #eff6ff; border-color: #2563eb; }
        .review-half-free { background: #f8fafc; border-color: #475569; }

        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #94a3b8;
        }
        .empty-state i { font-size: 3rem; opacity: 0.4; margin-bottom: 0.75rem; display: block; }
        .empty-state p { margin: 0; font-weight: 500; }

        .progress-admin {
            height: 10px;
            background: #e2e8f0;
            border-radius: 20px;
            overflow: hidden;
        }
        .progress-admin-bar {
            height: 100%;
            background: #2563eb;
            border-radius: 20px;
        }
        .fp-thumb {
            width: 52px; height: 38px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
        }
        .fp-thumb-placeholder {
            width: 52px; height: 38px;
            border-radius: 6px;
            background: #2563eb;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }
        .top-brand {
            font-weight: 800;
            font-size: 1.05rem;
            color: #fff;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .top-brand i { color: #2563eb; }
        .top-user {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #e2e8f0;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .top-avatar {
            width: 34px; height: 34px;
            border-radius: 50%;
            background: #2563eb;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
        }
        .flash-alert {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 0.85rem 1.1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .flash-alert .ic {
            width: 28px; height: 28px;
            border-radius: 50%;
            background: #059669;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        @media (max-width: 991.98px) {
            .admin-sidebar { min-height: auto; }
            .admin-main { padding: 1rem; }
        }
    </style>
</head>
<body class="admin-body">

<nav class="navbar navbar-expand-lg navbar-dark admin-topnav sticky-top">
    <div class="container-fluid">
        <a class="top-brand" href="admin.php?page=dashboard">
            <i class="bi bi-shield-lock-fill"></i>
            SkillHub Admin
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="adminNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <li class="nav-item me-3">
                    <a class="nav-link" href="index.php" target="_blank" style="font-size:0.85rem;color:#94a3b8;">
                        <i class="bi bi-box-arrow-up-right me-1"></i> View Site
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle p-0 top-user" href="#" data-bs-toggle="dropdown">
                        <span class="top-avatar"><?= strtoupper(substr($admin_name, 0, 1)) ?></span>
                        <span class="d-none d-sm-inline"><?= sanitize($admin_name) ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" style="border-radius:10px;">
                        <li><a class="dropdown-item text-danger" href="logout.php" style="font-weight:600;"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid p-0">
    <div class="row g-0">
        <div class="col-lg-2 col-md-3 admin-sidebar pt-3 pb-4 overflow-y-auto" style="max-height:calc(100vh - 56px);position:sticky;top:56px;">
            <div class="sidebar-section-label">Main</div>
            <a href="admin.php?page=dashboard" class="side-link <?= pageActive('dashboard',$page) ?>">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <div class="sidebar-section-label mt-2">Manage</div>
            <a href="admin.php?page=users" class="side-link <?= pageActive('users',$page) ?>">
                <i class="bi bi-people"></i> Users <span class="sidebar-badge"><?= $total_users ?></span>
            </a>
            <a href="admin.php?page=freelancers" class="side-link <?= pageActive('freelancers',$page) ?>">
                <i class="bi bi-person-badge"></i> Freelancers <span class="sidebar-badge"><?= $total_freelancers ?></span>
            </a>
            <a href="admin.php?page=projects" class="side-link <?= pageActive('projects',$page) ?>">
                <i class="bi bi-folder2"></i> Projects <span class="sidebar-badge"><?= $total_projects ?></span>
            </a>
            <a href="admin.php?page=services" class="side-link <?= pageActive('services',$page) ?>">
                <i class="bi bi-collection"></i> Services <span class="sidebar-badge"><?= $total_fp ?></span>
            </a>
            <a href="admin.php?page=reviews" class="side-link <?= pageActive('reviews',$page) ?>">
                <i class="bi bi-stars"></i> Reviews <span class="sidebar-badge"><?= $total_reviews ?></span>
            </a>
            <a href="admin.php?page=categories" class="side-link <?= pageActive('categories',$page) ?>">
                <i class="bi bi-tags"></i> Categories <span class="sidebar-badge"><?= $total_categories ?></span>
            </a>
            <div class="sidebar-section-label mt-3">Account</div>
            <a href="index.php" class="side-link"><i class="bi bi-house"></i> Home Page</a>
            <a href="logout.php" class="side-link" style="color:#fca5a5 !important;"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </div>

        <div class="col-lg-10 col-md-9 admin-main">

            <?php if ($flash): ?>
                <div class="flash-alert alert-dismissible fade show" role="alert">
                    <span class="ic"><i class="bi bi-check2"></i></span>
                    <div><?= $flash ?></div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" style="font-size:0.7rem;"></button>
                </div>
            <?php endif; ?>

            <?php if ($page === 'dashboard'): ?>
                <h1 class="admin-page-title"><i class="bi bi-speedometer2"></i> Dashboard</h1>

                <div class="row g-3 mb-4">
                    <div class="col-lg-3 col-md-6"><div class="admin-stat d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Users</div><div class="admin-stat-value"><?= $total_users ?></div></div><div class="admin-stat-icon"><i class="bi bi-people"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-alt d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Freelancers</div><div class="admin-stat-value"><?= $total_freelancers ?></div></div><div class="admin-stat-icon"><i class="bi bi-person-badge"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-info d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Projects</div><div class="admin-stat-value"><?= $total_projects ?></div></div><div class="admin-stat-icon"><i class="bi bi-folder2"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-warn d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Reviews</div><div class="admin-stat-value"><?= $total_reviews ?></div></div><div class="admin-stat-icon"><i class="bi bi-stars"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-warn d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Pending</div><div class="admin-stat-value"><?= $total_pending ?></div></div><div class="admin-stat-icon"><i class="bi bi-hourglass-split"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-alt d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Completed</div><div class="admin-stat-value"><?= $total_completed ?></div></div><div class="admin-stat-icon"><i class="bi bi-check2-circle"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-info d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Services</div><div class="admin-stat-value"><?= $total_fp ?></div></div><div class="admin-stat-icon"><i class="bi bi-collection"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-danger d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Earnings</div><div class="admin-stat-value">₹<?= number_format($total_earnings, 0) ?></div></div><div class="admin-stat-icon"><i class="bi bi-currency-rupee"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Avg User Rating</div><div class="admin-stat-value"><?= number_format($avg_user_rating, 1) ?> <i class="bi bi-star-fill rating-star" style="font-size:1rem;vertical-align:middle;"></i></div></div><div class="admin-stat-icon"><i class="bi bi-person-hearts"></i></div></div></div>
                    <div class="col-lg-3 col-md-6"><div class="admin-stat admin-stat-alt d-flex align-items-center justify-content-between"><div><div class="admin-stat-label">Avg Freelancer Rating</div><div class="admin-stat-value"><?= number_format($avg_freelancer_rating, 1) ?> <i class="bi bi-star-fill rating-star" style="font-size:1rem;vertical-align:middle;"></i></div></div><div class="admin-stat-icon"><i class="bi bi-award"></i></div></div></div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="admin-card">
                            <div class="admin-card-header"><h5><i class="bi bi-bar-chart-line me-2 text-primary"></i> Project Overview</h5></div>
                            <div class="p-4">
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between mb-2"><span style="font-weight:600;color:#047857;font-size:0.85rem;"><i class="bi bi-check2-circle me-1"></i> Completed</span><span class="chip chip-green"><?= $total_completed ?></span></div>
                                    <div class="progress-admin"><div class="progress-admin-bar" style="width:<?= $total_projects ? ($total_completed/$total_projects)*100 : 0 ?>%;background:#059669;"></div></div>
                                </div>
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between mb-2"><span style="font-weight:600;color:#b45309;font-size:0.85rem;"><i class="bi bi-hourglass-split me-1"></i> Pending</span><span class="chip chip-amber"><?= $total_pending ?></span></div>
                                    <div class="progress-admin"><div class="progress-admin-bar" style="width:<?= $total_projects ? ($total_pending/$total_projects)*100 : 0 ?>%;background:#d97706;"></div></div>
                                </div>
                                <div>
                                    <div class="d-flex justify-content-between mb-2"><span style="font-weight:600;color:#1d4ed8;font-size:0.85rem;"><i class="bi bi-play-circle me-1"></i> In Progress / Other</span><span class="chip chip-blue"><?= $total_projects - $total_completed - $total_pending ?></span></div>
                                    <div class="progress-admin"><div class="progress-admin-bar" style="width:<?= $total_projects ? (($total_projects-$total_completed-$total_pending)/$total_projects)*100 : 0 ?>%;"></div></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="admin-card">
                            <div class="admin-card-header"><h5><i class="bi bi-lightning-charge me-2 text-primary"></i> Quick Jump</h5></div>
                            <div class="p-4">
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="admin.php?page=users" class="chip chip-blue" style="padding:8px 14px;text-decoration:none;font-size:0.85rem;"><i class="bi bi-people me-1"></i> Users</a>
                                    <a href="admin.php?page=freelancers" class="chip chip-green" style="padding:8px 14px;text-decoration:none;font-size:0.85rem;"><i class="bi bi-person-badge me-1"></i> Freelancers</a>
                                    <a href="admin.php?page=projects" class="chip chip-slate" style="padding:8px 14px;text-decoration:none;font-size:0.85rem;"><i class="bi bi-folder2 me-1"></i> Projects</a>
                                    <a href="admin.php?page=services" class="chip chip-amber" style="padding:8px 14px;text-decoration:none;font-size:0.85rem;"><i class="bi bi-collection me-1"></i> Services</a>
                                    <a href="admin.php?page=reviews" class="chip chip-gray" style="padding:8px 14px;text-decoration:none;font-size:0.85rem;"><i class="bi bi-stars me-1"></i> Reviews</a>
                                    <a href="admin.php?page=categories" class="chip chip-blue" style="padding:8px 14px;text-decoration:none;font-size:0.85rem;"><i class="bi bi-tags me-1"></i> Categories</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <?php elseif ($page === 'users'): ?>
                <h1 class="admin-page-title"><i class="bi bi-people"></i> Manage Users</h1>
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h5>All Registered Users</h5>
                        <span class="admin-badge-count"><?= count($page_data['users']) ?> Users</span>
                    </div>
                    <div class="p-0">
                        <?php if (count($page_data['users']) == 0): ?>
                            <div class="empty-state"><i class="bi bi-people"></i><p>No users registered</p></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table admin-table mb-0">
                                    <thead><tr>
                                        <th>ID</th><th>User</th><th>Phone</th><th>Rating</th><th>Reviews</th><th>Joined</th><th>Action</th>
                                    </tr></thead>
                                    <tbody>
                                    <?php foreach ($page_data['users'] as $u):
                                        $ur = (float)($u['rating'] ?? 0);
                                        $ucnt = (int)($u['total_reviews'] ?? 0);
                                    ?>
                                        <tr>
                                            <td><span class="chip chip-blue">#<?= $u['id'] ?></span></td>
                                            <td>
                                                <div class="admin-name-cell">
                                                    <span class="admin-avatar"><?= strtoupper(substr(sanitize($u['name']),0,1)) ?></span>
                                                    <span>
                                                        <span class="nm"><?= sanitize($u['name']) ?></span>
                                                        <span class="em"><?= sanitize($u['email']) ?></span>
                                                    </span>
                                                </div>
                                            </td>
                                            <td><?= sanitize($u['phone'] ?? '-') ?></td>
                                            <td>
                                                <?php if ($ucnt > 0): ?>
                                                    <?php for($i=1;$i<=5;$i++): ?><i class="bi bi-star<?= $i<=round($ur)?'-fill rating-star':' rating-star-empty' ?>"></i><?php endfor; ?>
                                                    <strong class="ms-1" style="color:#1d4ed8;"><?= number_format($ur, 1) ?></strong>
                                                <?php else: ?>
                                                    <span class="chip chip-gray">No ratings</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="chip <?= $ucnt>0?'chip-amber':'chip-gray' ?>"><?= $ucnt ?></span></td>
                                            <td><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                                            <td>
                                                <form method="POST" onsubmit="return confirm('Delete user <?= sanitize($u['name']) ?>? All their projects will be deleted.')">
                                                    <input type="hidden" name="admin_action" value="delete_user">
                                                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                                    <button class="btn-admin btn-admin-danger"><i class="bi bi-trash"></i> Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'freelancers'): ?>
                <h1 class="admin-page-title"><i class="bi bi-person-badge"></i> Manage Freelancers</h1>
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h5>All Registered Freelancers</h5>
                        <span class="admin-badge-count"><?= count($page_data['freelancers']) ?> Freelancers</span>
                    </div>
                    <div class="p-0">
                        <?php if (count($page_data['freelancers']) == 0): ?>
                            <div class="empty-state"><i class="bi bi-person-badge"></i><p>No freelancers yet</p></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table admin-table mb-0">
                                    <thead><tr>
                                        <th>ID</th><th>Freelancer</th><th>Title</th><th>Category</th><th>Rate/hr</th><th>Rating</th><th>Reviews</th><th>Action</th>
                                    </tr></thead>
                                    <tbody>
                                    <?php foreach ($page_data['freelancers'] as $f): ?>
                                        <tr>
                                            <td><span class="chip chip-green">#<?= $f['id'] ?></span></td>
                                            <td>
                                                <div class="admin-name-cell">
                                                    <span class="admin-avatar admin-avatar-alt"><?= strtoupper(substr(sanitize($f['name']),0,1)) ?></span>
                                                    <span>
                                                        <span class="nm"><?= sanitize($f['name']) ?></span>
                                                        <span class="em"><?= sanitize($f['email']) ?><?php if(!empty($f['phone'])): ?> • <?= sanitize($f['phone']) ?><?php endif; ?></span>
                                                    </span>
                                                </div>
                                            </td>
                                            <td><?= sanitize($f['title'] ?? '-') ?></td>
                                            <td><span class="chip chip-gray"><?= sanitize($f['cat_name'] ?? '-') ?></span></td>
                                            <td><strong style="color:#047857;">₹<?= number_format($f['hourly_rate'], 0) ?></strong></td>
                                            <td>
                                                <?php for($i=1;$i<=5;$i++): ?><i class="bi bi-star<?= $i<=round($f['rating'])?'-fill rating-star':' rating-star-empty' ?>"></i><?php endfor; ?>
                                                <strong class="ms-1" style="color:#b45309;"><?= number_format($f['rating'], 1) ?></strong>
                                            </td>
                                            <td><span class="chip chip-amber"><?= $f['total_reviews'] ?></span></td>
                                            <td>
                                                <form method="POST" onsubmit="return confirm('Delete freelancer <?= sanitize($f['name']) ?>?')">
                                                    <input type="hidden" name="admin_action" value="delete_freelancer">
                                                    <input type="hidden" name="id" value="<?= $f['id'] ?>">
                                                    <button class="btn-admin btn-admin-danger"><i class="bi bi-trash"></i> Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'projects'): ?>
                <h1 class="admin-page-title"><i class="bi bi-folder2"></i> Manage Projects</h1>
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h5>All Projects</h5>
                        <span class="admin-badge-count"><?= count($page_data['projects']) ?> Projects</span>
                    </div>
                    <div class="p-0">
                        <?php if (count($page_data['projects']) == 0): ?>
                            <div class="empty-state"><i class="bi bi-folder2"></i><p>No projects yet</p></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table admin-table mb-0">
                                    <thead><tr>
                                        <th>ID</th><th>Title</th><th>Client</th><th>Freelancer</th><th>Budget</th><th>Status</th><th>Actions</th>
                                    </tr></thead>
                                    <tbody>
                                    <?php foreach ($page_data['projects'] as $p):
                                        $badgeMap = ['completed'=>'chip-green','in_progress'=>'chip-blue','accepted'=>'chip-blue','pending'=>'chip-amber','rejected'=>'chip-red','cancelled'=>'chip-gray'];
                                        $badge = $badgeMap[$p['status']] ?? 'chip-gray';
                                    ?>
                                        <tr>
                                            <td><span class="chip chip-blue">#<?= $p['id'] ?></span></td>
                                            <td>
                                                <strong style="color:#0f172a;"><?= sanitize($p['title']) ?></strong><br>
                                                <span class="chip chip-gray"><?= sanitize($p['cname'] ?? '-') ?></span>
                                            </td>
                                            <td><?= sanitize($p['uname'] ?? '-') ?></td>
                                            <td><?= sanitize($p['fname'] ?? '<span class="text-muted">Unassigned</span>') ?></td>
                                            <td><strong style="color:#047857;">₹<?= number_format($p['budget'], 0) ?></strong></td>
                                            <td>
                                                <form method="POST" class="d-flex gap-2 align-items-center">
                                                    <input type="hidden" name="admin_action" value="update_project_status">
                                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                    <select name="status" class="admin-select" style="width:auto;">
                                                        <?php foreach (['pending','accepted','rejected','in_progress','completed','cancelled'] as $st): ?>
                                                            <option value="<?= $st ?>" <?= $p['status']===$st?'selected':'' ?>><?= ucwords(str_replace('_',' ',$st)) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button class="btn-admin btn-admin-primary"><i class="bi bi-save"></i></button>
                                                </form>
                                            </td>
                                            <td>
                                                <form method="POST" onsubmit="return confirm('Delete project?')">
                                                    <input type="hidden" name="admin_action" value="delete_project">
                                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                    <button class="btn-admin btn-admin-danger"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'services'): ?>
                <h1 class="admin-page-title"><i class="bi bi-collection"></i> Freelancer Posted Services</h1>
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h5>All Services posted by Freelancers</h5>
                        <span class="admin-badge-count"><?= count($page_data['fp']) ?> Services</span>
                    </div>
                    <div class="p-0">
                        <?php if (count($page_data['fp']) == 0): ?>
                            <div class="empty-state"><i class="bi bi-collection"></i><p>No services posted yet</p></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table admin-table mb-0">
                                    <thead><tr>
                                        <th>ID</th><th>Service</th><th>Freelancer</th><th>Category</th><th>Price</th><th>Delivery</th><th>Status</th><th>Posted</th>
                                    </tr></thead>
                                    <tbody>
                                    <?php foreach ($page_data['fp'] as $fp): ?>
                                        <tr>
                                            <td><span class="chip chip-green">#<?= $fp['id'] ?></span></td>
                                            <td>
                                                <div class="d-flex align-items-center gap-3">
                                                    <?php if (!empty($fp['project_image'])): ?>
                                                        <img src="uploads/<?= sanitize($fp['project_image']) ?>" class="fp-thumb" alt="">
                                                    <?php else: ?>
                                                        <span class="fp-thumb-placeholder"><i class="bi bi-briefcase"></i></span>
                                                    <?php endif; ?>
                                                    <div>
                                                        <strong style="color:#0f172a;"><?= sanitize($fp['title']) ?></strong>
                                                        <?php if (!empty($fp['tags'])):
                                                            $tt = array_filter(array_map('trim', explode(',', $fp['tags'])));
                                                            foreach (array_slice($tt,0,3) as $t): ?>
                                                                <span class="chip chip-gray ms-1" style="font-size:0.7rem;"><?= sanitize($t) ?></span>
                                                        <?php endforeach; endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><strong><?= sanitize($fp['fname'] ?? '-') ?></strong></td>
                                            <td><span class="chip chip-gray"><?= sanitize($fp['cname'] ?? '-') ?></span></td>
                                            <td><strong style="color:#047857;">₹<?= number_format($fp['price'], 0) ?></strong></td>
                                            <td><?= $fp['delivery_days']>0 ? $fp['delivery_days'].' days' : '-' ?></td>
                                            <td><span class="chip <?= $fp['status']==='active'?'chip-green':'chip-gray' ?>"><?= strtoupper($fp['status']) ?></span></td>
                                            <td><?= date('M d, Y', strtotime($fp['created_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'reviews'): ?>
                <h1 class="admin-page-title"><i class="bi bi-stars"></i> Manage Reviews & Ratings</h1>
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h5>All Reviews (2-way: User ↔ Freelancer)</h5>
                        <span class="admin-badge-count"><?= count($page_data['reviews']) ?> Reviews</span>
                    </div>
                    <div class="p-4">
                        <?php if (count($page_data['reviews']) == 0): ?>
                            <div class="empty-state"><i class="bi bi-stars"></i><p>No reviews yet</p></div>
                        <?php else:
                            foreach ($page_data['reviews'] as $r):
                                $fr = (int)($r['freelancer_rating'] ?? ($r['rating'] ?? 0));
                                $fc = !empty($r['freelancer_comment']) ? $r['freelancer_comment'] : ($r['comment'] ?? '');
                                $ur = (int)($r['user_rating'] ?? 0);
                                $uc = $r['user_comment'] ?? '';
                        ?>
                            <div class="review-card">
                                <div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
                                    <div>
                                        <span class="chip chip-blue mb-2"><i class="bi bi-folder2-open me-1"></i> Project: <?= sanitize($r['ptitle'] ?? 'N/A') ?></span>
                                        <div class="text-muted" style="font-size:0.8rem;"><i class="bi bi-clock me-1"></i> <?= date('M d, Y', strtotime($r['created_at'])) ?></div>
                                    </div>
                                    <form method="POST" onsubmit="return confirm('Delete this review? Both user and freelancer ratings will be removed.')">
                                        <input type="hidden" name="admin_action" value="delete_review">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <button class="btn-admin btn-admin-danger"><i class="bi bi-trash"></i> Delete</button>
                                    </form>
                                </div>
                                <div class="row g-3">
                                    <div class="col-lg-6">
                                        <div class="review-half review-half-user">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <h6 style="margin:0;font-weight:700;color:#1d4ed8;font-size:0.9rem;"><i class="bi bi-person-badge me-1"></i> User rated Freelancer</h6>
                                                <small class="text-muted" style="font-weight:600;"><?= sanitize($r['uname']) ?> → <?= sanitize($r['fname']) ?></small>
                                            </div>
                                            <?php if ($fr > 0): ?>
                                                <div class="mb-1">
                                                    <?php for($i=1;$i<=5;$i++): ?><i class="bi bi-star<?= $i<=$fr?'-fill rating-star':' rating-star-empty' ?>"></i><?php endfor; ?>
                                                    <strong class="ms-2" style="color:#b45309;"><?= $fr ?>/5</strong>
                                                </div>
                                                <?php if (!empty($fc)): ?><p class="mb-0 text-muted" style="font-size:0.85rem;">"<?= sanitize($fc) ?>"</p><?php endif; ?>
                                            <?php else: ?>
                                                <span class="chip chip-gray">User not rated yet</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="review-half review-half-free">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <h6 style="margin:0;font-weight:700;color:#334155;font-size:0.9rem;"><i class="bi bi-people me-1"></i> Freelancer rated User</h6>
                                                <small class="text-muted" style="font-weight:600;"><?= sanitize($r['fname']) ?> → <?= sanitize($r['uname']) ?></small>
                                            </div>
                                            <?php if ($ur > 0): ?>
                                                <div class="mb-1">
                                                    <?php for($i=1;$i<=5;$i++): ?><i class="bi bi-star<?= $i<=$ur?'-fill rating-star':' rating-star-empty' ?>"></i><?php endfor; ?>
                                                    <strong class="ms-2" style="color:#b45309;"><?= $ur ?>/5</strong>
                                                </div>
                                                <?php if (!empty($uc)): ?><p class="mb-0 text-muted" style="font-size:0.85rem;">"<?= sanitize($uc) ?>"</p><?php endif; ?>
                                            <?php else: ?>
                                                <span class="chip chip-gray">Freelancer not rated yet</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'categories'): ?>
                <h1 class="admin-page-title"><i class="bi bi-tags"></i> Manage Categories</h1>
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h5>All Categories</h5>
                        <span class="admin-badge-count"><?= count($page_data['categories']) ?> Categories</span>
                    </div>
                    <div class="p-4">
                        <form method="POST" class="form-admin mb-4">
                            <input type="hidden" name="admin_action" value="add_category">
                            <h6 style="font-weight:700;color:#0f172a;margin:0 0 0.75rem;"><i class="bi bi-plus-circle me-1 text-primary"></i> Add New Category</h6>
                            <div class="row g-3">
                                <div class="col-md-4"><input type="text" name="name" class="w-100" placeholder="Category Name (e.g., Data Entry)" required></div>
                                <div class="col-md-6"><input type="text" name="description" class="w-100" placeholder="Description"></div>
                                <div class="col-md-2"><button class="btn-admin btn-admin-primary w-100 justify-content-center py-2"><i class="bi bi-plus"></i> Add</button></div>
                            </div>
                        </form>

                        <?php if (count($page_data['categories']) == 0): ?>
                            <div class="empty-state"><i class="bi bi-tags"></i><p>No categories</p></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table admin-table mb-0">
                                    <thead><tr><th>ID</th><th>Name</th><th>Description</th><th>Actions</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($page_data['categories'] as $c): ?>
                                        <tr>
                                            <td><span class="chip chip-blue">#<?= $c['id'] ?></span></td>
                                            <td><strong style="color:#0f172a;"><?= sanitize($c['name']) ?></strong></td>
                                            <td><?= sanitize($c['description'] ?? '-') ?></td>
                                            <td>
                                                <form method="POST" onsubmit="return confirm('Delete category <?= sanitize($c['name']) ?>?')">
                                                    <input type="hidden" name="admin_action" value="delete_category">
                                                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                                    <button class="btn-admin btn-admin-danger"><i class="bi bi-trash"></i> Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="script.js"></script>
</body>
</html>
