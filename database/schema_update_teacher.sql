-- ============================================
-- LMS Database Schema Update - Teacher Features
-- Adds Class Logs for date-wise tracking
-- Run after original schema & schema_update.sql
-- ============================================

USE lms_db;

-- ============================================
-- Class Logs Table
-- Daily class session log recorded by teacher
-- ============================================
CREATE TABLE IF NOT EXISTS class_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    log_date DATE NOT NULL,
    class_id INT,
    subject_id INT,
    topic_taught VARCHAR(500),
    notes TEXT,
    students_total INT DEFAULT 0,
    students_present INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL
);

-- ============================================
-- Class Log Entries Table
-- Individual student presence per logged class
-- ============================================
CREATE TABLE IF NOT EXISTS class_log_entries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_log_id INT NOT NULL,
    student_id INT NOT NULL,
    status ENUM('present', 'absent', 'late') DEFAULT 'present',
    FOREIGN KEY (class_log_id) REFERENCES class_logs(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);

</content>
