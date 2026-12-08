-- ============================================
-- LMS Database Schema
-- ============================================

CREATE DATABASE IF NOT EXISTS lms_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE lms_db;

-- ============================================
-- Users Table (Admin & Teachers)
-- ============================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'teacher') DEFAULT 'teacher',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================
-- Classes Table (1-12)
-- ============================================
CREATE TABLE classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(50) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================
-- Subjects Table
-- ============================================
CREATE TABLE subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    subject_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_subject_per_class (class_id, subject_name)
);

-- ============================================
-- Content Table
-- ============================================
CREATE TABLE content (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    subject_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    file_path VARCHAR(500),
    file_type ENUM('image', 'video', 'pdf', 'doc', 'link') NOT NULL,
    external_url VARCHAR(500),
    file_size BIGINT DEFAULT 0,
    uploaded_by INT,
    access_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ============================================
-- Login Logs Table
-- ============================================
CREATE TABLE login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    login_time DATETIME NOT NULL,
    logout_time DATETIME,
    ip_address VARCHAR(45),
    user_agent TEXT,
    session_duration INT DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- Activity Logs Table
-- ============================================
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    activity VARCHAR(255) NOT NULL,
    page VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45),
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ============================================
-- LAN Logs Table
-- ============================================
CREATE TABLE lan_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    website VARCHAR(255) NOT NULL,
    usage_time INT DEFAULT 0,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip (ip_address),
    INDEX idx_timestamp (timestamp)
);

-- ============================================
-- Whiteboard Sessions Table
-- ============================================
CREATE TABLE whiteboard_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_name VARCHAR(255),
    image_path VARCHAR(500),
    duration INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- Sample Data
-- ============================================

-- Default Admin (password: password)
INSERT INTO users (name, email, password, role) VALUES
('System Administrator', 'admin@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Default Teacher (password: password)
INSERT INTO users (name, email, password, role) VALUES
('John Smith', 'teacher@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher');

-- Classes
INSERT INTO classes (class_name) VALUES
('Class 1'), ('Class 2'), ('Class 3'), ('Class 4'), ('Class 5'),
('Class 6'), ('Class 7'), ('Class 8'), ('Class 9'), ('Class 10'),
('Class 11'), ('Class 12');

-- Subjects
INSERT INTO subjects (class_id, subject_name) VALUES
(1, 'English'), (1, 'Mathematics'), (1, 'Science'), (1, 'Social Studies'),
(2, 'English'), (2, 'Mathematics'), (2, 'Science'), (2, 'Social Studies'),
(3, 'English'), (3, 'Mathematics'), (3, 'Science'), (3, 'Social Studies'),
(4, 'English'), (4, 'Mathematics'), (4, 'Science'), (4, 'Social Studies'),
(5, 'English'), (5, 'Mathematics'), (5, 'Science'), (5, 'Social Studies'),
(6, 'English'), (6, 'Mathematics'), (6, 'Science'), (6, 'Social Studies'),
(7, 'English'), (7, 'Mathematics'), (7, 'Science'), (7, 'Social Studies'),
(8, 'English'), (8, 'Mathematics'), (8, 'Science'), (8, 'Social Studies'),
(9, 'English'), (9, 'Mathematics'), (9, 'Science'), (9, 'Social Studies'),
(10, 'English'), (10, 'Mathematics'), (10, 'Science'), (10, 'Social Studies'),
(11, 'English'), (11, 'Mathematics'), (11, 'Physics'), (11, 'Chemistry'), (11, 'Biology'), (11, 'Computer Science'), (11, 'Physical Education'),
(12, 'English'), (12, 'Mathematics'), (12, 'Physics'), (12, 'Chemistry'), (12, 'Biology'), (12, 'Computer Science'), (12, 'Physical Education');

-- Sample Content
INSERT INTO content (class_id, subject_id, title, description, file_path, file_type, external_url, uploaded_by) VALUES
(1, 1, 'English Basics', 'Introduction to English letters', 'uploads/images/english_basics.jpg', 'image', NULL, 2),
(1, 2, 'Math Video Lesson', 'Learn numbers 1-10', 'uploads/videos/math_lesson.mp4', 'video', NULL, 2),
(1, 3, 'Science Textbook', 'Grade 1 Science PDF', 'uploads/pdfs/science_grade1.pdf', 'pdf', NULL, 2),
(2, 5, 'English Grammar', 'Basic grammar rules', 'uploads/docs/english_grammar.docx', 'doc', NULL, 2),
(3, 9, 'Math Worksheet', 'Addition practice', NULL, 'link', 'https://www.math-aids.com', 2);

-- Sample LAN Logs
INSERT INTO lan_logs (ip_address, website, usage_time, timestamp) VALUES
('192.168.1.10', 'google.com', 120, NOW() - INTERVAL 1 HOUR),
('192.168.1.11', 'youtube.com', 300, NOW() - INTERVAL 2 HOUR),
('192.168.1.10', 'github.com', 45, NOW() - INTERVAL 3 HOUR),
('192.168.1.12', 'wikipedia.org', 180, NOW() - INTERVAL 1 HOUR),
('192.168.1.11', 'stackoverflow.com', 90, NOW() - INTERVAL 4 HOUR),
('192.168.1.10', 'google.com', 60, NOW() - INTERVAL 5 HOUR),
('192.168.1.13', 'facebook.com', 240, NOW() - INTERVAL 2 HOUR),
('192.168.1.12', 'youtube.com', 150, NOW() - INTERVAL 3 HOUR);

-- Sample Login Logs
INSERT INTO login_logs (user_id, login_time, logout_time, ip_address) VALUES
(2, NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 1 HOUR, '192.168.1.10'),
(2, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 20 HOUR, '192.168.1.10');

-- Sample Activity Logs
INSERT INTO activity_logs (user_id, activity, page, ip_address) VALUES
(2, 'Viewed Class 1 > English', 'frontend/content.php', '192.168.1.10'),
(2, 'Accessed Whiteboard', 'whiteboard/index.php', '192.168.1.10'),
(2, 'Viewed Dashboard', 'admin/dashboard.php', '192.168.1.10');

-- Sample Whiteboard Sessions
INSERT INTO whiteboard_sessions (user_id, session_name, image_path, duration) VALUES
(2, 'Math Diagram', 'uploads/images/whiteboard_1.png', 300),
(2, 'Science Sketch', 'uploads/images/whiteboard_2.png', 450);
