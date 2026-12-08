-- ============================================
-- LMS Database Schema Update - Lesson Plans
-- Run this after the original schema & schema_update.sql
-- ============================================

USE lms_db;

-- ============================================
-- Add subject_name & chapter_name (free-text) to content table
-- ============================================
ALTER TABLE content ADD COLUMN IF NOT EXISTS subject_name VARCHAR(255) NULL AFTER subject_id;
ALTER TABLE content ADD COLUMN IF NOT EXISTS chapter_name VARCHAR(255) NULL AFTER chapter_id;

-- ============================================
-- Extend content.file_type enum to support text, audio & 3d
-- (MySQL requires redefining the column)
-- ============================================
ALTER TABLE content MODIFY COLUMN file_type ENUM('image','video','pdf','doc','link','text','audio','3d') NOT NULL;

-- ============================================
-- Lesson Plans Table
-- Stores teacher-created lesson plans and uploaded lesson plan files
-- file_type: 'created' = created via form, 'uploaded' = uploaded file
-- ============================================
CREATE TABLE IF NOT EXISTS lesson_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    class_id INT,
    subject_id INT,
    subject_name VARCHAR(255),
    chapter_id INT,
    chapter_name VARCHAR(255),
    objectives TEXT,
    materials TEXT,
    activities TEXT,
    assessment TEXT,
    file_path VARCHAR(500),
    file_type ENUM('created', 'uploaded') DEFAULT 'created',
    file_size BIGINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE SET NULL
);
