-- Add section/grade column to student_enrollments if missing
ALTER TABLE student_enrollments
    ADD COLUMN IF NOT EXISTS section varchar(20) DEFAULT NULL AFTER class_id;
