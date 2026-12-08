-- ============================================
-- Teacher Class Assignments
-- Maps teachers to specific class+subject+board combinations
-- Run after original schema and all schema updates
-- ============================================

USE lms_db;

CREATE TABLE IF NOT EXISTS teacher_classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    class_id INT NOT NULL,
    subject_id INT NOT NULL,
    board_id INT DEFAULT NULL,
    is_class_teacher TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (board_id) REFERENCES educational_boards(id) ON DELETE SET NULL,
    UNIQUE KEY unique_teacher_class_subject (teacher_id, class_id, subject_id),
    INDEX idx_teacher (teacher_id)
);
