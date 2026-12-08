-- ============================================
-- LMS Database Schema Update - Educational Boards & Teacher Sessions
-- Run after original schema & schema_update.sql
-- ============================================

USE lms_db;

-- ============================================
-- Educational Boards Table (CBSE, ICSE, State Board)
-- ============================================
CREATE TABLE IF NOT EXISTS educational_boards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    board_name VARCHAR(100) NOT NULL UNIQUE,
    board_code VARCHAR(20) NOT NULL UNIQUE,
    description VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default boards
INSERT IGNORE INTO educational_boards (board_name, board_code, description) VALUES
('CBSE', 'cbse', 'Central Board of Secondary Education'),
('ICSE', 'icse', 'Indian Certificate of Secondary Education'),
('State Board', 'state', 'State Board of Education');

-- Add board_id to subjects (optional per-subject board override)
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS board_id INT AFTER subject_name;
ALTER TABLE subjects ADD FOREIGN KEY IF NOT EXISTS (board_id) REFERENCES educational_boards(id) ON DELETE SET NULL;

-- ============================================
-- Teacher Sessions Table
-- Tracks which class/subject/board a teacher is actively teaching
-- ============================================
CREATE TABLE IF NOT EXISTS teacher_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    class_id INT,
    subject_id INT,
    board_id INT,
    session_status ENUM('active','ended') DEFAULT 'active',
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ended_at DATETIME,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
    FOREIGN KEY (board_id) REFERENCES educational_boards(id) ON DELETE SET NULL,
    INDEX idx_teacher_active (teacher_id, session_status)
);
