-- ============================================
-- SkillHub - Freelancer Marketplace Database
-- Created for BCA Student Project
-- ============================================

-- Create database if not exists
CREATE DATABASE IF NOT EXISTS skillhub;
USE skillhub;

-- ============================================
-- Table 1: admin - Stores admin login details
-- ============================================
DROP TABLE IF EXISTS admin;
CREATE TABLE admin (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Default Admin Login: admin / admin123
INSERT INTO admin (username, email, password) VALUES 
('admin', 'admin@skillhub.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- ============================================
-- Table 2: categories - Freelancer skill categories
-- ============================================
DROP TABLE IF EXISTS categories;
CREATE TABLE categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO categories (name, description) VALUES
('Web Development', 'Building websites and web applications'),
('Graphic Design', 'Logo, banners, and visual design'),
('Content Writing', 'Articles, blogs, and copywriting'),
('Mobile Apps', 'Android and iOS app development'),
('Digital Marketing', 'SEO, social media, and advertising'),
('Video Editing', 'Video production and editing');

-- ============================================
-- Table 3: users - Regular users (clients who hire freelancers)
-- ============================================
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    profile_image VARCHAR(255) DEFAULT 'default_user.png',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================
-- Table 4: freelancers - Freelancer profiles
-- ============================================
DROP TABLE IF EXISTS freelancers;
CREATE TABLE freelancers (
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
);

-- ============================================
-- Table 5: projects - Project details and requests
-- ============================================
DROP TABLE IF EXISTS projects;
CREATE TABLE projects (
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
);

-- ============================================
-- Table 6: reviews - Ratings and reviews for freelancers
-- ============================================
DROP TABLE IF EXISTS reviews;
CREATE TABLE reviews (
    id INT PRIMARY KEY AUTO_INCREMENT,
    project_id INT NOT NULL,
    user_id INT NOT NULL,
    freelancer_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (freelancer_id) REFERENCES freelancers(id) ON DELETE CASCADE
);

-- ============================================
-- Table 7: messages - Communication between users
-- ============================================
DROP TABLE IF EXISTS messages;
CREATE TABLE messages (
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
);

-- ============================================
-- Sample Data for Testing
-- ============================================

-- Sample Users (Password: user123)
INSERT INTO users (name, email, password, phone) VALUES
('Rahul Sharma', 'rahul@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543210'),
('Priya Patel', 'priya@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543211');

-- Sample Freelancers (Password: free123)
INSERT INTO freelancers (name, email, password, phone, title, skills, category_id, hourly_rate, portfolio, bio, rating, total_reviews) VALUES
('Amit Kumar', 'amit@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543212', 'Full Stack Developer', 'PHP, MySQL, HTML, CSS, JavaScript', 1, 500.00, 'Built 50+ websites', '5 years of experience in web development', 4.50, 12),
('Sneha Reddy', 'sneha@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543213', 'Graphic Designer', 'Photoshop, Illustrator, Figma', 2, 300.00, 'Designed 100+ logos', 'Creative designer with 3 years experience', 4.80, 25);

-- Sample Projects
INSERT INTO projects (title, description, budget, user_id, freelancer_id, category_id, status, deadline) VALUES
('E-commerce Website', 'Build a complete e-commerce website with payment integration', 25000.00, 1, 1, 1, 'in_progress', '2024-12-31'),
('Company Logo Design', 'Design a professional logo for startup company', 5000.00, 2, 2, 2, 'completed', '2024-11-30'),
('Mobile App UI', 'Design UI screens for food delivery app', 15000.00, 1, NULL, 4, 'pending', '2025-01-15');

-- Sample Reviews
INSERT INTO reviews (project_id, user_id, freelancer_id, rating, comment) VALUES
(2, 2, 2, 5, 'Amazing work! Very creative and delivered on time. Highly recommended!');

-- Update freelancer average rating
UPDATE freelancers SET rating = 4.80, total_reviews = 1 WHERE id = 2;

-- ============================================
-- DATABASE RELATIONSHIPS EXPLANATION:
-- ============================================
-- 1. users.id    → projects.user_id        (One User can post Many Projects)
-- 2. freelancers.id → projects.freelancer_id (One Freelancer can do Many Projects)
-- 3. categories.id → projects.category_id (One Category has Many Projects)
-- 4. categories.id → freelancers.category_id (One Category has Many Freelancers)
-- 5. projects.id → reviews.project_id (One Project has One Review)
-- 6. users.id    → reviews.user_id    (One User can give Many Reviews)
-- 7. freelancers.id → reviews.freelancer_id (One Freelancer has Many Reviews)
-- 8. projects.id → messages.project_id (Optional project-related messages)
-- ============================================
