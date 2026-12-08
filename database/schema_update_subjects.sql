-- ============================================
-- LMS Database Schema Update - Full Subjects & Content Types
-- Run this after the original schema, schema_update.sql, and schema_update_lessonplans.sql
-- ============================================

USE lms_db;

-- ============================================
-- Expand content.file_type enum to support audio, text, 3d
-- ============================================
ALTER TABLE content MODIFY COLUMN file_type ENUM('image','video','pdf','doc','link','audio','text','3d') NOT NULL;

-- ============================================
-- Full CBSE/ICSE Grade-wise Subject List
-- Uses INSERT IGNORE to preserve existing subjects
-- ============================================

-- Class 1 (id 1): English, Hindi, Marathi, Mathematics, EVS, GK, Computer, Art, Music, PE
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(1, 'Hindi'), (1, 'Marathi'), (1, 'EVS'), (1, 'General Knowledge'),
(1, 'Computer Science'), (1, 'Art & Craft'), (1, 'Music'), (1, 'Physical Education');

-- Class 2 (id 2)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(2, 'Hindi'), (2, 'Marathi'), (2, 'EVS'), (2, 'General Knowledge'),
(2, 'Computer Science'), (2, 'Art & Craft'), (2, 'Music'), (2, 'Physical Education');

-- Class 3 (id 3)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(3, 'Hindi'), (3, 'Marathi'), (3, 'General Knowledge'),
(3, 'Computer Science'), (3, 'Art & Craft'), (3, 'Music'), (3, 'Physical Education');

-- Class 4 (id 4)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(4, 'Hindi'), (4, 'Marathi'), (4, 'General Knowledge'),
(4, 'Computer Science'), (4, 'Art & Craft'), (4, 'Music'), (4, 'Physical Education');

-- Class 5 (id 5)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(5, 'Hindi'), (5, 'Marathi'), (5, 'General Knowledge'),
(5, 'Computer Science'), (5, 'Art & Craft'), (5, 'Music'), (5, 'Physical Education');

-- Class 6 (id 6): add Hindi, Marathi, Sanskrit, Social Science, Science(already), GK, Computer
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(6, 'Hindi'), (6, 'Marathi'), (6, 'Sanskrit'), (6, 'Social Science'),
(6, 'General Knowledge'), (6, 'Computer Science'), (6, 'Art & Craft'), (6, 'Physical Education');

-- Class 7 (id 7)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(7, 'Hindi'), (7, 'Marathi'), (7, 'Sanskrit'), (7, 'Social Science'),
(7, 'General Knowledge'), (7, 'Computer Science'), (7, 'Art & Craft'), (7, 'Physical Education');

-- Class 8 (id 8)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(8, 'Hindi'), (8, 'Marathi'), (8, 'Sanskrit'), (8, 'Social Science'),
(8, 'General Knowledge'), (8, 'Computer Science'), (8, 'Art & Craft'), (8, 'Physical Education');

-- Class 9 (id 9): add Hindi, Marathi, Sanskrit, Social Science, Political Science, IT
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(9, 'Hindi'), (9, 'Marathi'), (9, 'Sanskrit'), (9, 'Social Science'),
(9, 'Political Science'), (9, 'Information Technology'), (9, 'Physical Education');

-- Class 10 (id 10)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(10, 'Hindi'), (10, 'Marathi'), (10, 'Sanskrit'), (10, 'Social Science'),
(10, 'Political Science'), (10, 'Information Technology'), (10, 'Physical Education');

-- Class 11 (id 11)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(11, 'English'), (11, 'Mathematics'), (11, 'Physics'), (11, 'Chemistry'),
(11, 'Biology'), (11, 'Computer Science'), (11, 'Physical Education'),
(11, 'Economics'), (11, 'Accountancy'), (11, 'Business Studies');

-- Class 12 (id 12)
INSERT IGNORE INTO subjects (class_id, subject_name) VALUES
(12, 'English'), (12, 'Mathematics'), (12, 'Physics'), (12, 'Chemistry'),
(12, 'Biology'), (12, 'Computer Science'), (12, 'Physical Education'),
(12, 'Economics'), (12, 'Accountancy'), (12, 'Business Studies');
