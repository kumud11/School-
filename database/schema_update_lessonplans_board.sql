-- ============================================
-- Add board column to lesson_plans table
-- Run after schema_update_lessonplans.sql
-- ============================================

USE lms_db;

ALTER TABLE lesson_plans ADD COLUMN IF NOT EXISTS board VARCHAR(50) NULL AFTER chapter_name;
ALTER TABLE lesson_plans ADD COLUMN IF NOT EXISTS board_name VARCHAR(100) NULL AFTER board;
