# LAN-based LMS + Smart Whiteboard System - Build Plan

## Project Location: `c:/xampp/htdocs/LAN`

## PHASE 1: Database & Backend Foundation
### Files to Create:
1. `database/schema.sql` - Complete database with tables for:
   - `users` (admin, teacher, student roles)
   - `classes`, `subjects`, `chapters`, `content`
   - `attendance`, `whiteboard_sessions`, `whiteboard_pages`
   - `activity_logs`, `login_logs`, `lan_logs`
   - `ai_insights`, `student_performance`, `content_tags`

2. `config/database.php` - PDO connection + helper functions
3. `config/auth.php` - Authentication middleware (all 3 roles)

## PHASE 2: Authentication System
### Files to Create:
4. `login.php` - Enhanced login with:
   - Email/Password + Role selector (Admin/Teacher/Student)
   - "Remember Me" cookie
   - QR code login for teachers
   - LAN auto-detect (IP-based quick access)

5. `logout.php` - Session destroy + log tracking

## PHASE 3: Admin Panel
### Files to Create:
6. `admin/index.php` - Admin router with sidebar (Dashboard, Content Library, Whiteboard, Attendance, Reports, Classes, Subjects, Users, Settings)
7. `admin/dashboard.php` - Analytics with Chart.js (teachers, classes, content stats, login trends, LAN usage)
8. `admin/classes.php` - CRUD for classes
9. `admin/subjects.php` - CRUD for subjects
10. `admin/chapters.php` - Chapter management per subject
11. `admin/content.php` - Content management with drag-drop upload, tagging, search
12. `admin/users.php` - Manage teachers & students
13. `admin/attendance.php` - Attendance overview & reports
14. `admin/reports.php` - AI analytics reports
15. `admin/lan.php` - LAN monitoring dashboard
16. `admin/settings.php` - System settings

## PHASE 4: Teacher Interface
### Files to Create:
17. `teacher/index.php` - Teacher dashboard (Today's classes, attendance, recent content)
18. `teacher/attendance.php` - Mark attendance for classes
19. `teacher/content.php` - View & use content library

## PHASE 5: Student Interface
### Files to Create:
20. `student/index.php` - Student dashboard (my classes, attendance, content)
21. `student/classes.php` - View enrolled classes & subjects
22. `student/content.php` - View learning materials

## PHASE 6: Content Library System
### Files to Create:
23. `content/index.php` - Class→Subject→Chapter→Content navigation
24. `content/view.php` - Content viewer (PDF, video, image, 3D model)

## PHASE 7: Advanced Whiteboard (Core Feature)
### Files to Create:
25. `whiteboard/index.php` - Full-featured whiteboard with:
    - Tools: Pen, Marker, Highlighter, Shapes (Circle/Square/Line), Text, Eraser
    - Page types: Blank, One-line, Two-line, Four-line, Graph paper
    - Colors & Brush sizes
    - Undo/Redo
    - Insert Image
    - Save as PNG/PDF
    - Auto-save sessions
    - "Reuse Board" - load previous sessions
    - Session management (name, tag with class/subject)

## PHASE 8: 3D Model Viewer
### Files to Create:
26. `3d/index.php` - Three.js-based 3D viewer with:
    - Subject-based models (Science: human body, atoms; Maths: geometry; Geography: earth)
    - Rotate/Zoom/Explode
    - Annotation tools
    - Insert into whiteboard

## PHASE 9: AI Analytics System
### Files to Create:
27. `ai/analytics.php` - AI-powered insights:
    - Weak student detection (based on attendance & activity)
    - Class performance trends
    - Suggested revision topics
28. `ai/api.php` - Simple AI processing endpoints

## PHASE 10: Frontend Assets
### Files to Create:
29. `assets/css/style.css` - Complete responsive stylesheet
30. `assets/js/main.js` - Core JavaScript
31. `assets/js/whiteboard.js` - Whiteboard canvas logic
32. `assets/js/3d-viewer.js` - Three.js viewer logic
33. `assets/js/ai.js` - AI analytics frontend

## Database Tables Overview

```sql
-- Users: id, name, email, password, role (admin/teacher/student), avatar, created_at
-- Classes: id, class_name, section, created_at
-- Subjects: id, class_id, subject_name, icon, created_at
-- Chapters: id, subject_id, chapter_name, description, order_index, created_at
-- Content: id, class_id, subject_id, chapter_id, title, description, file_path, file_type, external_url, tags, access_count, uploaded_by, created_at
-- Content_Tags: id, content_id, tag_name
-- Attendance: id, user_id, class_id, subject_id, date, status (present/absent/late), marked_by, created_at
-- Whiteboard_Sessions: id, user_id, session_name, class_id, subject_id, image_path, data_json, duration, created_at
-- Whiteboard_Pages: id, session_id, page_number, page_type, canvas_data, created_at
-- Login_Logs: id, user_id, login_time, logout_time, ip_address, user_agent, session_duration
-- Activity_Logs: id, user_id, activity, page, ip_address, timestamp
-- LAN_Logs: id, ip_address, website, usage_time, timestamp
-- Student_Enrollments: id, student_id, class_id, academic_year
-- AI_Insights: id, class_id, subject_id, insight_type, title, description, data_json, created_at
-- Student_Performance: id, student_id, class_id, subject_id, score, metrics_json, updated_at
```

