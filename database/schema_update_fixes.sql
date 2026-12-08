-- ============================================
-- Fix attendance.subject_id to allow NULL
-- ============================================

USE lms_db;

ALTER TABLE attendance MODIFY COLUMN subject_id INT NULL;
ALTER TABLE attendance DROP FOREIGN KEY IF EXISTS attendance_ibfk_3;
ALTER TABLE attendance ADD FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE;

-- ============================================
-- Create student_feedback table
-- ============================================

CREATE TABLE IF NOT EXISTS student_feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    student_id INT NOT NULL,
    class_id INT NOT NULL,
    subject_id INT NULL,
    type ENUM('positive', 'negative') NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
    INDEX idx_teacher_student (teacher_id, student_id)
);
