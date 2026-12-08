# LAN LMS + Smart Whiteboard System — Complete Build Plan

## Overview
Enhance the existing `c:/xampp/htdocs/lms` with all features to create a full LAN-based Learning Management System with Smart Whiteboard, 3D Viewer, AI Analytics, and Student Role.

---

## PHASE 1: Database Schema Update
**Goal**: Extend existing database to support students, chapters, attendance, AI insights, 3D models, whiteboard sessions

**New Tables**:
- `students` - Student profiles linked to users
- `chapters` - Chapter structure under subjects
- `student_enrollments` - Student-class enrollment tracking
- `attendance` - Daily attendance records
- `whiteboard_pages` - Individual pages within a whiteboard session
- `ai_insights` - AI-generated analytics and suggestions
- `student_performance` - Performance metrics per student

**Modified Tables**:
- `content` - Add `chapter_id`, `tags` column
- `users` - Add `avatar`, `student_id` fields
- `whiteboard_sessions` - Add `class_id`, `subject_id`, `data_json`

---

## PHASE 2: Authentication Overhaul
**Goal**: Student login, QR login, LAN auto-detect

**Files**: `login.php`, `logout.php`, `config/auth.php`
- Role-based login dropdown (Admin/Teacher/Student)
- "Remember Me" cookie persistence
- QR Code login for teachers (phpqrcode library)
- LAN IP auto-detect (recognise logged-in devices)
- Default credentials seeded for all 3 roles

---

## PHASE 3: Admin Panel Enhancements
**Goal**: Extend admin to manage students, attendance, chapters, AI insights

**Files in `admin/`**:
- `index.php` - Updated sidebar with Attendance, AI Analytics, 3D Models
- `dashboard.php` - Enhanced with student stats, attendance charts
- `classes.php` - Add section field
- `subjects.php` - Unchanged
- `chapters.php` - NEW: CRUD for chapters under subjects
- `content.php` - Add chapter dropdown, tags, search
- `users.php` - Manage students + teachers
- `attendance.php` - NEW: View all attendance records, export
- `reports.php` - Enhanced with AI-powered insights
- `lan.php` - Unchanged
- `settings.php` - Add system configuration options

---

## PHASE 4: Teacher Interface (Frontend Enhancement)
**Goal**: Dedicated teacher dashboard with attendance marking, content access, whiteboard

**Files in `teacher/`**:
- `index.php` - Teacher dashboard: Today's classes, recent content, quick actions
- `attendance.php` - Mark attendance per class/subject with date
- `content.php` - Filter by class/subject/chapter
- `whiteboard.php` - Redirect to whiteboard with pre-selected context

Also enhance `frontend/index.php` and `frontend/content.php` for teacher flow.

---

## PHASE 5: Student Interface (NEW)
**Goal**: Student login → My Classes → Subjects → Content → View materials

**Files in `student/`**:
- `index.php` - Dashboard: enrolled classes, attendance %, recent content
- `classes.php` - List enrolled classes with subjects
- `content.php` - View content by subject/chapter
- `profile.php` - View attendance history, performance

---

## PHASE 6: Content Library Navigation
**Goal**: Browse content via Class → Subject → Chapter → Content hierarchy

**Enhance**:
- `frontend/content.php` - Add chapter selector, search bar, tag filtering
- Content cards display: file type icon, title, chapter, download/view button

---

## PHASE 7: Advanced Whiteboard
**Goal**: Feature-rich HTML5 Canvas whiteboard

**Enhance `whiteboard/index.php`**:
- **Tools**: Pen, Marker, Highlighter, Shapes (Rectangle, Circle, Line, Arrow), Text tool, Eraser
- **Page Types**: Blank, One-line, Two-line, Four-line, Graph paper (grid overlay)
- **Colors**: Preset palette + custom color picker
- **Sizes**: Fine, Medium, Thick, Extra Thick
- **Actions**: Undo, Redo, Clear, Save PNG, Save PDF (html2pdf.js), Insert Image
- **Sessions**: Auto-save every 30s, name sessions, tag with Class/Subject
- **Reuse Board**: Load previous sessions from database, continue editing
- **Ruler/Protractor**: Simple measurement overlay tools

**New Files**:
- `whiteboard/sessions.php` - List saved sessions, search by class/subject
- `whiteboard/load.php` - AJAX endpoint to load a session's canvas data
- `whiteboard/save.php` - AJAX endpoint for auto-save

---

## PHASE 8: 3D Model Viewer (NEW)
**Goal**: Interactive 3D models using Three.js

**Files in `3d/`**:
- `index.php` - Subject selection → model viewer
- `models/` - Directory for .glb/.gltf model files

**Features**:
- Science: Atom, Human skeleton, Solar system (procedural)
- Maths: Geometric shapes (cube, sphere, cone, torus)
- Geography: Earth with texture
- Controls: Orbit (rotate/zoom/pan), Explode view for complex models
- Annotations: Click to label parts
- "Add to Whiteboard" button to insert screenshot into whiteboard

---

## PHASE 9: AI Analytics System
**Goal**: Generate insights from usage data

**Files in `ai/`**:
- `dashboard.php` - AI insights dashboard for admin
- `api.php` - PHP-based analytics processing (no external AI API needed)

**Analytics**:
- Weak student detection: students with low attendance + low content access
- Class performance trends: attendance patterns over time
- Subject popularity: most accessed subjects this month
- Teacher usage report: login frequency, content uploaded
- Suggested revision topics: subjects/chapters with low student engagement
- Charts: trends, comparisons, heat maps

---

## PHASE 10: Frontend Assets & Styling
**Goal**: Modern, responsive UI with consistent design

- `assets/css/style.css` - Updated with student theme, 3D viewer styles, whiteboard enhancements
- `assets/js/main.js` - Enhanced with student navigation, AJAX helpers
- `assets/js/whiteboard.js` - NEW: extracted whiteboard logic for modularity
- `assets/js/3d-viewer.js` - NEW: Three.js setup and controls
- `assets/js/ai.js` - NEW: AI dashboard charts and visualizations

---

## Implementation Order
1. Database schema (new tables + migrations)
2. Config & auth updates (student role)
3. Login page overhaul
4. Admin panel updates (chapters, attendance, enhanced content)
5. Teacher interface
6. Student interface
7. Content navigation
8. Advanced whiteboard
9. 3D model viewer
10. AI analytics
11. Assets & styling final pass
12. Testing & seeding data

