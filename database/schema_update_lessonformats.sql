-- ============================================
-- LMS Database Schema Update - Lesson Plan Formats
-- Stores reusable lesson plan format templates (dummy formats)
-- that the AI uses to generate lesson plans in a specific structure
-- ============================================

USE lms_db;

-- ============================================
-- Lesson Plan Formats Table
-- Stores format templates created or uploaded by teachers.
-- format_content: text template with section placeholders
-- file_path: optional uploaded dummy format file (PDF/DOC/TXT)
-- ============================================
CREATE TABLE IF NOT EXISTS lesson_plan_formats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    format_name VARCHAR(255) NOT NULL,
    format_content TEXT,
    file_path VARCHAR(500),
    file_type VARCHAR(20) DEFAULT 'created',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
);
