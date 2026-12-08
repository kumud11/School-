-- ============================================
-- LMS Database Schema Update - Classroom Intelligence
-- Adds Noise Logs, Student Biometrics, Class Logs
-- Run after original schema & schema_update.sql
-- ============================================

USE lms_db;

-- ============================================
-- Noise Logs Table
-- Captures classroom noise levels (dB) from teacher's mic
-- ============================================
CREATE TABLE IF NOT EXISTS noise_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT,
    teacher_id INT,
    db_level DECIMAL(6,2) DEFAULT 0,
    status ENUM('quiet','moderate','loud') DEFAULT 'quiet',
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_noise_time (recorded_at)
);

-- ============================================
-- Student Biometrics Table
-- Stores face descriptor (JSON) and voice signature for AI detection
-- ============================================
CREATE TABLE IF NOT EXISTS student_biometrics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    face_descriptor JSON,
    face_photo_path VARCHAR(500),
    voice_sample_path VARCHAR(500),
    voice_features JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_student_biometric (student_id)
);

-- ============================================
-- Class Logs Table - Daily class session summary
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
-- Class Log Entries Table - Per-student presence
-- ============================================
CREATE TABLE IF NOT EXISTS class_log_entries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_log_id INT NOT NULL,
    student_id INT NOT NULL,
    status ENUM('present', 'absent', 'late') DEFAULT 'present',
    FOREIGN KEY (class_log_id) REFERENCES class_logs(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);
