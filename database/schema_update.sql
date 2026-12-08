-- ============================================
-- LMS Database Schema Update
-- Adds tables for Student role, Attendance, Chapters, 3D Models, AI Insights
-- Run this after the original schema
-- ============================================

USE lms_db;

-- Add student_id and remember_token to users
ALTER TABLE users ADD COLUMN IF NOT EXISTS student_id VARCHAR(50) UNIQUE AFTER id;
ALTER TABLE users ADD COLUMN IF NOT EXISTS remember_token VARCHAR(255) AFTER password;
ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar VARCHAR(500) AFTER remember_token;
ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'teacher', 'student') DEFAULT 'teacher';

-- ============================================
-- Chapters Table (for content organization)
-- ============================================
CREATE TABLE IF NOT EXISTS chapters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_id INT NOT NULL,
    chapter_name VARCHAR(255) NOT NULL,
    description TEXT,
    order_index INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    UNIQUE KEY unique_chapter_per_subject (subject_id, chapter_name)
);

-- Add chapter_id to content
ALTER TABLE content ADD COLUMN IF NOT EXISTS chapter_id INT AFTER subject_id;
ALTER TABLE content ADD COLUMN IF NOT EXISTS is_3d_model TINYINT(1) DEFAULT 0 AFTER external_url;
ALTER TABLE content ADD COLUMN IF NOT EXISTS tags VARCHAR(500) AFTER is_3d_model;

-- Add foreign key for chapter_id
-- ALTER TABLE content ADD FOREIGN KEY IF NOT EXISTS (chapter_id) REFERENCES chapters(id) ON DELETE SET NULL;
-- (MySQL doesn't support IF NOT EXISTS for FK, run this only if needed)

-- ============================================
-- Student Enrollments Table
-- ============================================
CREATE TABLE IF NOT EXISTS student_enrollments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT NOT NULL,
    academic_year VARCHAR(20) DEFAULT '2026-2027',
    enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_enrollment (student_id, class_id, academic_year)
);

-- ============================================
-- Attendance Table
-- ============================================
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT NOT NULL,
    subject_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('present', 'absent', 'late', 'excused') DEFAULT 'present',
    marked_by INT,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_attendance (student_id, class_id, subject_id, attendance_date)
);

-- ============================================
-- Whiteboard Pages Table
-- ============================================
CREATE TABLE IF NOT EXISTS whiteboard_pages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    page_number INT DEFAULT 1,
    page_type VARCHAR(20) DEFAULT 'blank',
    canvas_data LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id) REFERENCES whiteboard_sessions(id) ON DELETE CASCADE
);

-- Add columns to whiteboard_sessions
ALTER TABLE whiteboard_sessions ADD COLUMN IF NOT EXISTS class_id INT AFTER session_name;
ALTER TABLE whiteboard_sessions ADD COLUMN IF NOT EXISTS subject_id INT AFTER class_id;
ALTER TABLE whiteboard_sessions ADD COLUMN IF NOT EXISTS chapter_id INT AFTER subject_id;
ALTER TABLE whiteboard_sessions ADD COLUMN IF NOT EXISTS data_json LONGTEXT AFTER image_path;
ALTER TABLE whiteboard_sessions ADD COLUMN IF NOT EXISTS page_type VARCHAR(20) DEFAULT 'blank' AFTER data_json;
ALTER TABLE whiteboard_sessions ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1 AFTER duration;

-- ============================================
-- AI Insights Table
-- ============================================
CREATE TABLE IF NOT EXISTS ai_insights (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT,
    subject_id INT,
    insight_type VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    severity ENUM('low', 'medium', 'high', 'critical') DEFAULT 'medium',
    data_json JSON,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    INDEX idx_insight_type (insight_type),
    INDEX idx_severity (severity)
);

-- ============================================
-- Student Performance Table
-- ============================================
CREATE TABLE IF NOT EXISTS student_performance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT,
    subject_id INT,
    content_access_count INT DEFAULT 0,
    attendance_rate DECIMAL(5,2) DEFAULT 0,
    metrics_json JSON,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    UNIQUE KEY unique_performance (student_id, class_id, subject_id)
);

-- ============================================
-- Quizzes Table
-- ============================================
CREATE TABLE IF NOT EXISTS quizzes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    class_id INT,
    subject_id INT,
    chapter_id INT,
    duration_minutes INT DEFAULT 10,
    total_marks INT DEFAULT 0,
    pass_percentage DECIMAL(5,2) DEFAULT 40,
    created_by INT,
    is_published TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ============================================
-- Quiz Questions Table
-- ============================================
CREATE TABLE IF NOT EXISTS quiz_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    question TEXT NOT NULL,
    option_a VARCHAR(500) NOT NULL,
    option_b VARCHAR(500) NOT NULL,
    option_c VARCHAR(500) NOT NULL,
    option_d VARCHAR(500) NOT NULL,
    correct_option ENUM('a','b','c','d') NOT NULL,
    marks INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
);

-- ============================================
-- Quiz Attempts Table
-- ============================================
CREATE TABLE IF NOT EXISTS quiz_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    student_id INT NOT NULL,
    score INT DEFAULT 0,
    total_marks INT DEFAULT 0,
    percentage DECIMAL(5,2) DEFAULT 0,
    status ENUM('in_progress','completed','failed','passed') DEFAULT 'in_progress',
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- Quiz Answers Table
-- ============================================
CREATE TABLE IF NOT EXISTS quiz_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    attempt_id INT NOT NULL,
    question_id INT NOT NULL,
    selected_option ENUM('a','b','c','d'),
    is_correct TINYINT(1) DEFAULT 0,
    FOREIGN KEY (attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE
);

-- ============================================
-- Content Tags Table
-- ============================================
CREATE TABLE IF NOT EXISTS content_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    content_id INT NOT NULL,
    tag_name VARCHAR(100) NOT NULL,
    FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
    INDEX idx_tag (tag_name)
);

-- ============================================
-- Sample Data for Students
-- ============================================
INSERT IGNORE INTO users (name, email, password, role, student_id) VALUES
('Alice Johnson', 'student@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'STU001'),
('Bob Williams', 'bob@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'STU002'),
('Charlie Brown', 'charlie@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'STU003'),
('Diana Prince', 'diana@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'STU004'),
('Edward Norton', 'edward@school.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'STU005');

-- Enroll students in classes
INSERT IGNORE INTO student_enrollments (student_id, class_id, academic_year)
SELECT u.id, c.id, '2026-2027'
FROM users u
CROSS JOIN classes c
WHERE u.role = 'student' AND c.class_name IN ('Class 1', 'Class 2', 'Class 3', 'Class 4', 'Class 5', 'Class 6', 'Class 7', 'Class 8', 'Class 9', 'Class 10', 'Class 11', 'Class 12')
LIMIT 10;

-- Sample chapters
INSERT IGNORE INTO chapters (subject_id, chapter_name, description, order_index) VALUES
(1, 'Alphabet Basics', 'Learning ABCs', 1),
(1, 'Phonics', 'Sound of letters', 2),
(2, 'Numbers 1-10', 'Counting basics', 1),
(2, 'Addition', 'Simple addition', 2),
(3, 'Living Things', 'Plants and animals', 1),
(3, 'My Body', 'Human body parts', 2),
(5, 'Grammar Basics', 'Nouns and verbs', 1),
(5, 'Sentences', 'Building sentences', 2),
(9, 'Multiplication', 'Times tables', 1),
(9, 'Division', 'Simple division', 2);

-- Sample attendance records
INSERT IGNORE INTO attendance (student_id, class_id, subject_id, attendance_date, status, marked_by)
SELECT 
    u.id, 
    e.class_id, 
    s.id, 
    DATE_SUB(NOW(), INTERVAL FLOOR(RAND() * 30) DAY),
    ELT(FLOOR(1 + RAND() * 4), 'present', 'present', 'present', 'absent') as status,
    (SELECT id FROM users WHERE role = 'teacher' LIMIT 1)
FROM users u
JOIN student_enrollments e ON u.id = e.student_id
CROSS JOIN subjects s
WHERE u.role = 'student'
LIMIT 50;
