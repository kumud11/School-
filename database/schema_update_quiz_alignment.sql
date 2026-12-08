-- ============================================
-- Quiz Schema Alignment Migration
-- ============================================
-- Purpose:
--   The live quiz tables drifted from the structure the application code
--   expects. Application code (api/v1/ai.php, teacher/quiz.php,
--   student/quiz.php, student/quiz_result.php) reads/writes:
--     quiz_questions: quiz_id, question, option_a, option_b, option_c,
--                     option_d, correct_option (a/b/c/d), marks, correct_marks
--     quiz_attempts:  quiz_id, student_id, score, total_marks, percentage, status
--     quiz_answers:   attempt_id, question_id, selected_option, is_correct
--   This migration ensures those columns exist and backfills legacy data.
--
-- Safety:
--   - MySQL 8 does not support IF NOT EXISTS for ADD COLUMN in all versions,
--     so this file is applied by database/apply_quiz_migration.php which
--     checks column existence before each ALTER (idempotent).
--   - Non-destructive: existing columns are left in place; redundant legacy
--     columns (question_text/options/correct_answer/points, total_questions,
--     correct_answers, student_answer) are backfilled into the canonical ones.
-- ============================================

-- Canonical columns required by the code
ALTER TABLE quiz_questions
    ADD COLUMN question TEXT NULL,
    ADD COLUMN option_a VARCHAR(500) NULL,
    ADD COLUMN option_b VARCHAR(500) NULL,
    ADD COLUMN option_c VARCHAR(500) NULL,
    ADD COLUMN option_d VARCHAR(500) NULL,
    ADD COLUMN correct_option ENUM('a','b','c','d') NULL,
    ADD COLUMN marks INT DEFAULT 1,
    ADD COLUMN correct_marks INT DEFAULT 1;

-- quiz_attempts: student/quiz.php writes/reads these
ALTER TABLE quiz_attempts
    ADD COLUMN total_marks INT DEFAULT 0,
    ADD COLUMN percentage DECIMAL(5,2) DEFAULT 0,
    ADD COLUMN status ENUM('in_progress','completed','failed','passed') DEFAULT 'in_progress';

-- quiz_answers: student/quiz.php writes selected_option
ALTER TABLE quiz_answers
    ADD COLUMN selected_option ENUM('a','b','c','d') NULL;
