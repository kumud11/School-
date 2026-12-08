-- ============================================
-- Add missing board_id column to lesson_plans
-- ============================================

USE lms_db;

ALTER TABLE lesson_plans ADD COLUMN IF NOT EXISTS board_id INT NULL AFTER chapter_name;
ALTER TABLE lesson_plans ADD FOREIGN KEY IF NOT EXISTS (board_id) REFERENCES educational_boards(id) ON DELETE SET NULL;
