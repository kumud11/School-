-- ============================================
-- LMS Database Schema Update - Per-Student Mood Tracking
-- Adds student_id to student_mood_logs so each student's mood
-- can be tracked individually in the Class Tools page.
-- Run after schema_update_dashboard.sql
-- ============================================

USE lms_db;

-- Add student_id column to student_mood_logs (nullable so class-level logs still work)
ALTER TABLE student_mood_logs ADD COLUMN IF NOT EXISTS student_id INT AFTER class_id;

-- Add index for faster per-student lookups
ALTER TABLE student_mood_logs ADD INDEX IF NOT EXISTS idx_mood_student (student_id);
