-- ============================================
-- Student Tracking Configuration
-- Shared tracking settings visible to all teachers
-- ============================================
CREATE TABLE IF NOT EXISTS student_tracking_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT NOT NULL,
    enabled_by_teacher_id INT NOT NULL,
    tracking_types JSON DEFAULT '["face","voice"]',
    is_enabled TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (enabled_by_teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_student_class (student_id, class_id),
    INDEX idx_tracking_enabled (is_enabled, class_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- Extend AI Tracker with more validation fields
-- ============================================
ALTER TABLE student_ai_tracker
    ADD COLUMN IF NOT EXISTS tracking_type VARCHAR(32) DEFAULT 'face' AFTER subject_id,
    ADD COLUMN IF NOT EXISTS attention_score DECIMAL(5,2) DEFAULT 0 AFTER confidence_score,
    ADD COLUMN IF NOT EXISTS attendance_correlation TINYINT(1) DEFAULT 0 AFTER attention_score,
    ADD COLUMN IF NOT EXISTS quiz_performance DECIMAL(5,2) DEFAULT 0 AFTER attendance_correlation,
    ADD COLUMN IF NOT EXISTS activity_level DECIMAL(5,2) DEFAULT 0 AFTER quiz_performance,
    ADD COLUMN IF NOT EXISTS validation_status VARCHAR(32) DEFAULT 'pending' AFTER activity_level,
    ADD COLUMN IF NOT EXISTS validated_by INT DEFAULT NULL AFTER validation_status,
    ADD COLUMN IF NOT EXISTS validated_at DATETIME DEFAULT NULL AFTER validated_by,
    ADD INDEX IF NOT EXISTS idx_tracker_type (tracking_type),
    ADD INDEX IF NOT EXISTS idx_tracker_validation (validation_status);

-- ============================================
-- Student Validation Logs
-- ============================================
CREATE TABLE IF NOT EXISTS student_validation_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT NOT NULL,
    teacher_id INT NOT NULL,
    validation_type VARCHAR(32) NOT NULL,
    status VARCHAR(32) NOT NULL,
    score DECIMAL(5,2) DEFAULT 0,
    details TEXT,
    ip_address VARCHAR(64),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_validation_student (student_id, class_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
