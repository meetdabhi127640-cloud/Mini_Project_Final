<?php
/**
 * ============================================
 * config.php - Database Configuration File
 * ============================================
 * This file handles:
 * 1. Database connection using PDO (prevents SQL Injection)
 * 2. Session management (login security)
 * 3. Common functions used across all pages
 * 4. Auto database creation if not exists
 * ============================================
 */

// --- Show all errors (for debugging, remove in production) ---
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --- Output Buffering - Fixes "headers already sent" redirect issues ---
ob_start();

// --- Start Session for Login/Security ---
// Sessions store user login info on server-side
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Timezone fix for India (adjust as needed) ---
date_default_timezone_set('Asia/Kolkata');

// --- Database Configuration ---
// XAMPP default settings
$host = 'localhost';      // Server name
$dbname = 'skillhub';     // Database name
$username = 'root';       // XAMPP default username
$password = '';           // XAMPP default password (blank)

try {
    // --- Create Database Automatically if not exists ---
    // Connect first without database name
    $pdo_temp = new PDO("mysql:host=$host", $username, $password);
    $pdo_temp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create database query
    $pdo_temp->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // Now connect to the actual database
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // --- Auto-create Tables if they don't exist ---
    // This makes the project work without manually importing SQL
    createTablesIfNeeded($pdo);

} catch (PDOException $e) {
    // If connection fails, show error
    die("Database Connection Failed: " . $e->getMessage());
}

// ============================================
// FUNCTION: createTablesIfNeeded()
// Purpose: Automatically creates all 7 tables
// Called from: config.php on every page load
// ============================================
function createTablesIfNeeded($pdo) {
    // Admin table
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin (
        id INT PRIMARY KEY AUTO_INCREMENT,
        username VARCHAR(50) NOT NULL UNIQUE,
        email VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    // Insert default admin if not exists
    $check = $pdo->query("SELECT COUNT(*) FROM admin")->fetchColumn();
    if ($check == 0) {
        $admin_pass = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->exec("INSERT INTO admin (username, email, password) VALUES ('admin', 'admin@skillhub.com', '$admin_pass')");
    } else {
        // Verify default admin password is correct, if not reset it (fixes wrong hash issues)
        $admin_row = $pdo->query("SELECT * FROM admin WHERE username = 'admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($admin_row && !password_verify('admin123', $admin_row['password'])) {
            $admin_pass = password_hash('admin123', PASSWORD_DEFAULT);
            $pdo->exec("UPDATE admin SET password = '$admin_pass' WHERE username = 'admin'");
        }
    }

    // Categories table
    $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(100) NOT NULL,
        description TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    $check = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    if ($check == 0) {
        $pdo->exec("INSERT INTO categories (name, description) VALUES
            ('Web Development', 'Building websites and web applications'),
            ('Graphic Design', 'Logo, banners, and visual design'),
            ('Content Writing', 'Articles, blogs, and copywriting'),
            ('Mobile Apps', 'Android and iOS app development'),
            ('Digital Marketing', 'SEO, social media, and advertising'),
            ('Video Editing', 'Video production and editing'),
            ('Data Entry', 'Data processing, typing, and spreadsheet work'),
            ('SEO Optimization', 'Search engine optimization and ranking'),
            ('UI/UX Design', 'User interface and experience design'),
            ('Social Media Management', 'Managing social accounts and campaigns'),
            ('Photography', 'Product, event, and portrait photography'),
            ('Translation Services', 'Language translation and localization'),
            ('Copywriting', 'Sales copy, ads, and persuasive writing'),
            ('Game Development', '2D/3D game design and development'),
            ('Cloud Services', 'AWS, Azure, cloud setup and management'),
            ('Animation & 3D', '2D/3D animation, modeling, and motion graphics')");
    } else {
        $cat_names = [
            'Data Entry' => 'Data processing, typing, and spreadsheet work',
            'SEO Optimization' => 'Search engine optimization and ranking',
            'UI/UX Design' => 'User interface and experience design',
            'Social Media Management' => 'Managing social accounts and campaigns',
            'Photography' => 'Product, event, and portrait photography',
            'Translation Services' => 'Language translation and localization',
            'Copywriting' => 'Sales copy, ads, and persuasive writing',
            'Game Development' => '2D/3D game design and development',
            'Cloud Services' => 'AWS, Azure, cloud setup and management',
            'Animation & 3D' => '2D/3D animation, modeling, and motion graphics'
        ];
        foreach ($cat_names as $n => $d) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE name = ?");
            $chk->execute([$n]);
            if ($chk->fetchColumn() == 0) {
                $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)")->execute([$n, $d]);
            }
        }
    }

    // Users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        phone VARCHAR(20),
        profile_image VARCHAR(255) DEFAULT 'default_user.png',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Freelancers table
    $pdo->exec("CREATE TABLE IF NOT EXISTS freelancers (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        phone VARCHAR(20),
        title VARCHAR(150),
        skills TEXT,
        category_id INT,
        hourly_rate DECIMAL(10,2) DEFAULT 0.00,
        portfolio TEXT,
        bio TEXT,
        profile_image VARCHAR(255) DEFAULT 'default_freelancer.png',
        rating DECIMAL(3,2) DEFAULT 0.00,
        total_reviews INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
    )");

    // Projects table
    $pdo->exec("CREATE TABLE IF NOT EXISTS projects (
        id INT PRIMARY KEY AUTO_INCREMENT,
        title VARCHAR(200) NOT NULL,
        description TEXT NOT NULL,
        budget DECIMAL(12,2) NOT NULL,
        user_id INT NOT NULL,
        freelancer_id INT,
        category_id INT,
        status ENUM('pending', 'accepted', 'rejected', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
        deadline DATE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (freelancer_id) REFERENCES freelancers(id) ON DELETE SET NULL,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
    )");

    // Reviews table - 2-way mutual rating (user rates freelancer AND freelancer rates user)
    $pdo->exec("CREATE TABLE IF NOT EXISTS reviews (
        id INT PRIMARY KEY AUTO_INCREMENT,
        project_id INT NOT NULL,
        user_id INT NOT NULL,
        freelancer_id INT NOT NULL,
        rating INT NOT NULL DEFAULT 0,
        comment TEXT,
        user_rating INT NOT NULL DEFAULT 0,
        user_comment TEXT,
        freelancer_rating INT NOT NULL DEFAULT 0,
        freelancer_comment TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (freelancer_id) REFERENCES freelancers(id) ON DELETE CASCADE
    )");
    // Add new 2-way rating columns if table already exists but missing columns
    try { $pdo->exec("ALTER TABLE reviews ADD COLUMN user_rating INT NOT NULL DEFAULT 0"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE reviews ADD COLUMN user_comment TEXT"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE reviews ADD COLUMN freelancer_rating INT NOT NULL DEFAULT 0"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE reviews ADD COLUMN freelancer_comment TEXT"); } catch (Exception $e) {}

    // Users table: add average rating & review count for users (rated by freelancers)
    try { $pdo->exec("ALTER TABLE users ADD COLUMN rating DECIMAL(3,2) DEFAULT 0.00"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN total_reviews INT DEFAULT 0"); } catch (Exception $e) {}

    // Freelancer Posted Projects / Services (Gigs they offer, can post multiple)
    $pdo->exec("CREATE TABLE IF NOT EXISTS freelancer_projects (
        id INT PRIMARY KEY AUTO_INCREMENT,
        freelancer_id INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        description TEXT NOT NULL,
        category_id INT,
        price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        delivery_days INT DEFAULT 0,
        project_image VARCHAR(255),
        tags TEXT,
        status ENUM('active', 'paused', 'completed') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (freelancer_id) REFERENCES freelancers(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
    )");
    try { $pdo->exec("ALTER TABLE freelancer_projects ADD COLUMN project_image VARCHAR(255)"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE freelancer_projects ADD COLUMN tags TEXT"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE freelancer_projects ADD COLUMN delivery_days INT DEFAULT 0"); } catch (Exception $e) {}

    // Messages table
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INT PRIMARY KEY AUTO_INCREMENT,
        sender_type ENUM('user', 'freelancer') NOT NULL,
        sender_id INT NOT NULL,
        receiver_type ENUM('user', 'freelancer') NOT NULL,
        receiver_id INT NOT NULL,
        project_id INT,
        message TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
    )");

    // ============================================
    // INSERT SAMPLE DATA + PASSWORD RESET (on every page load)
    // This ensures logins always work, even if hashes are wrong
    // ============================================

    // --- USERS ---
    // Get category IDs first (safe lookup)
    $cat_web   = (int)$pdo->query("SELECT id FROM categories WHERE name='Web Development' LIMIT 1")->fetchColumn();
    $cat_design_row = $pdo->query("SELECT id FROM categories WHERE name='Graphic Design' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $cat_design = (int)($cat_design_row['id'] ?? 0);
    $cat_mobile_row = $pdo->query("SELECT id FROM categories WHERE name='Mobile Apps' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $cat_mobile = (int)($cat_mobile_row['id'] ?? 0);

    $pass_user = password_hash('user123', PASSWORD_DEFAULT);
    $pass_free = password_hash('free123', PASSWORD_DEFAULT);

    // User 1: Rahul
    $chk = $pdo->prepare("SELECT id, password FROM users WHERE email = ?");
    $chk->execute(['rahul@example.com']);
    $u = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$u) {
        $pdo->prepare("INSERT INTO users (name, email, password, phone) VALUES ('Rahul Sharma','rahul@example.com',?,'9876543210')")->execute([$pass_user]);
    } elseif (!password_verify('user123', $u['password'])) {
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$pass_user, $u['id']]);
    }

    // User 2: Priya
    $chk->execute(['priya@example.com']);
    $u = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$u) {
        $pdo->prepare("INSERT INTO users (name, email, password, phone) VALUES ('Priya Patel','priya@example.com',?,'9876543211')")->execute([$pass_user]);
    } elseif (!password_verify('user123', $u['password'])) {
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$pass_user, $u['id']]);
    }

    // --- FREELANCERS ---
    $chf = $pdo->prepare("SELECT id, password FROM freelancers WHERE email = ?");
    $chf->execute(['amit@example.com']);
    $fr = $chf->fetch(PDO::FETCH_ASSOC);
    if (!$fr) {
        $pdo->prepare("INSERT INTO freelancers (name, email, password, phone, title, skills, category_id, hourly_rate, portfolio, bio, rating, total_reviews)
            VALUES ('Amit Kumar','amit@example.com',?,'9876543212','Full Stack Developer','PHP, MySQL, HTML, CSS, JavaScript',$cat_web,500,'Built 50+ websites','5 years of experience in web development',4.50,12)")->execute([$pass_free]);
    } elseif (!password_verify('free123', $fr['password'])) {
        $pdo->prepare("UPDATE freelancers SET password = ? WHERE id = ?")->execute([$pass_free, $fr['id']]);
    }

    $chf->execute(['sneha@example.com']);
    $fr = $chf->fetch(PDO::FETCH_ASSOC);
    if (!$fr) {
        $pdo->prepare("INSERT INTO freelancers (name, email, password, phone, title, skills, category_id, hourly_rate, portfolio, bio, rating, total_reviews)
            VALUES ('Sneha Reddy','sneha@example.com',?,'9876543213','Graphic Designer','Photoshop, Illustrator, Figma',$cat_design,300,'Designed 100+ logos','Creative designer with 3 years experience',4.80,25)")->execute([$pass_free]);
    } elseif (!password_verify('free123', $fr['password'])) {
        $pdo->prepare("UPDATE freelancers SET password = ? WHERE id = ?")->execute([$pass_free, $fr['id']]);
    }

    // --- SAMPLE PROJECTS (only if 0 projects exist) ---
    $total_proj = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
    if ($total_proj == 0) {
        $uid1 = (int)$pdo->query("SELECT id FROM users WHERE email='rahul@example.com' LIMIT 1")->fetchColumn();
        $uid2 = (int)$pdo->query("SELECT id FROM users WHERE email='priya@example.com' LIMIT 1")->fetchColumn();
        $fid1 = (int)$pdo->query("SELECT id FROM freelancers WHERE email='amit@example.com' LIMIT 1")->fetchColumn();
        $fid2 = (int)$pdo->query("SELECT id FROM freelancers WHERE email='sneha@example.com' LIMIT 1")->fetchColumn();

        $pdo->prepare("INSERT INTO projects (title, description, budget, user_id, freelancer_id, category_id, status, deadline) VALUES
            ('E-commerce Website','Build a complete e-commerce website with payment integration',25000.00,$uid1,$fid1,$cat_web,'in_progress',DATE_ADD(CURDATE(), INTERVAL 30 DAY)),
            ('Company Logo Design','Design a professional logo for startup company',5000.00,$uid2,$fid2,$cat_design,'completed',DATE_SUB(CURDATE(), INTERVAL 5 DAY)),
            ('Mobile App UI','Design UI screens for food delivery app',15000.00,$uid1,NULL,$cat_mobile,'pending',DATE_ADD(CURDATE(), INTERVAL 45 DAY))")->execute();

        // Review for completed project
        $pid2 = (int)$pdo->query("SELECT id FROM projects WHERE title='Company Logo Design' LIMIT 1")->fetchColumn();
        if ($pid2 > 0) {
            $pdo->prepare("INSERT INTO reviews (project_id, user_id, freelancer_id, rating, comment) VALUES ($pid2, $uid2, $fid2, 5, 'Amazing work! Very creative and delivered on time. Highly recommended!')")->execute();
            $pdo->exec("UPDATE freelancers SET rating=(SELECT AVG(rating) FROM reviews WHERE freelancer_id=$fid2), total_reviews=(SELECT COUNT(*) FROM reviews WHERE freelancer_id=$fid2) WHERE id=$fid2");
        }
    }
}

// ============================================
// FUNCTION: isLoggedIn()
// Purpose: Check if user is currently logged in
// Returns: TRUE if logged in, FALSE otherwise
// ============================================
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_type']);
}

// ============================================
// FUNCTION: requireLogin()
// Purpose: Redirect to login page if not logged in
// Used in: dashboard.php, admin.php
// ============================================
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}

// ============================================
// FUNCTION: requireAdmin()
// Purpose: Only allow admin to access a page
// ============================================
function requireAdmin() {
    if (!isLoggedIn() || $_SESSION['user_type'] !== 'admin') {
        header("Location: login.php");
        exit();
    }
}

// ============================================
// FUNCTION: sanitize($data)
// Purpose: Prevent XSS attacks by escaping HTML
// Used in: All pages when showing user input
// ============================================
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

// ============================================
// FUNCTION: redirect($url, $message)
// Purpose: Easy page redirect with flash message
// ============================================
function redirect($url, $message = '') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
    }
    header("Location: $url");
    exit();
}

// ============================================
// FUNCTION: showFlash()
// Purpose: Show and clear flash message
// ============================================
function showFlash() {
    if (isset($_SESSION['flash_message'])) {
        $msg = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $msg;
    }
    return '';
}
?>
