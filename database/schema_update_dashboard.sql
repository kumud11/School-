-- ============================================
-- LMS Database Schema Update - Teacher Dashboard
-- Adds Student Feedback + AI Tracker tables
-- Run after original schema, schema_update.sql, schema_update_teacher.sql & schema_update_classroom.sql
-- ============================================

USE lms_db;

-- ============================================
-- Student Feedback Table
-- Teacher records positive & negative feedback per student
-- ============================================
CREATE TABLE IF NOT EXISTS student_feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    student_id INT NOT NULL,
    type ENUM('positive', 'negative') NOT NULL,
    category VARCHAR(100),
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_feedback_student (student_id),
    INDEX idx_feedback_type (type)
);

-- ============================================
-- Student Mood Logs Table
-- Teacher records student happiness/sadness mood in class
-- ============================================
CREATE TABLE IF NOT EXISTS student_mood_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    class_id INT,
    mood ENUM('happy', 'neutral', 'sad', 'confused') DEFAULT 'neutral',
    mood_scale INT DEFAULT 3,
    note TEXT,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
    INDEX idx_mood_type (mood),
    INDEX idx_mood_time (recorded_at)
);

-- ============================================
-- Student AI Tracker Table
-- Stores AI-derived per-student tracking metrics
-- ============================================
CREATE TABLE IF NOT EXISTS student_ai_tracker (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT,
    subject_id INT,
    engagement_score DECIMAL(5,2) DEFAULT 0,
    behavior_score DECIMAL(5,2) DEFAULT 0,
    confidence_score DECIMAL(5,2) DEFAULT 0,
    participation_count INT DEFAULT 0,
    ai_notes TEXT,
    tracking_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
    INDEX idx_tracker_student (student_id),
    INDEX idx_tracker_date (tracking_date)
);
