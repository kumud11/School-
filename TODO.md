

sets/css/style.css`

## Task: Fix Admin Users Page (`admin/?page=users`)
- [x] Fixed unclosed `<div>` tags that broke the Bootstrap grid layout
- [x] Teachers form & list now render in proper layout
- [x] Students tab now loads correctly (was nested inside broken divs)
- [x] Students query uses `GROUP_CONCAT` to show each student once with all classes
- [x] Verified PHP syntax: no errors

## Task: Edit Users (Teachers & Students)
- [x] Added `edit_teacher` POST handler (name, email, optional password)
- [x] Added `edit_student` POST handler (name, email, student_id, class, optional password) with enrollment update
- [x] Added Edit (pencil) button to both Teachers and Students tables
- [x] Added Edit Teacher modal (name, email, new password)
- [x] Added Edit Student modal (name, email, student ID, class, new password)
- [x] Added JS functions `openEditTeacher()` and `openEditStudent()` to pre-fill modals
- [x] Bootstrap JS bundle confirmed loaded in admin layout (modals will work)
- [x] Verified PHP syntax: no errors

## Task: AI Insights Page Layout (`admin/?page=ai`)
- [x] Fixed broken/unclosed `<div>` tags that caused layout collapse
- [x] Added summary stat cards (At-Risk Students, Avg Attendance, Revision Topics, Active Teachers)
- [x] Used `muse-card` design system for consistent card styling
- [x] Added progress bars to At-Risk Students & Class Performance Trends
- [x] Added teacher avatars and badges in Teacher Usage table
- [x] Added empty states with friendly icons
- [x] Verified PHP syntax: no errors

## Task: Chapters Page Layout (`admin/?page=chapters`)
- [x] Fixed broken/unclosed `<div>` tags that caused layout collapse
- [x] Added summary stat cards (Total Chapters, Subjects, Classes, Content Items)
- [x] Moved class filter into a dedicated filter bar (separate from the add form)
- [x] Added AJAX subject loader when a class is selected
- [x] Added Edit chapter functionality (edit modal/URL + update handler)
- [x] Used `muse-card` design system for consistent card styling
- [x] Added "Add Chapter" anchor button in header, content badges, empty states
- [x] Verified PHP syntax: no errors

## Task: AI Tutor Widget (KK Guru Floating Assistant)
- [x] Created `teacher/ai_tutor_api.php` — backend API using Wikipedia/DuckDuckGo public web search (no API key required)
- [x] Created `teacher/ai_tutor_widget.php` — floating chat-bot UI (robot toggle, chat panel, suggestion chips, typing indicator)
- [x] Integrated into `teacher/index.php` (dashboard)
- [x] Integrated into `teacher/attendance.php`
- [x] Integrated into `teacher/quiz.php`
- [x] Integrated into `teacher/content.php`
- [x] Verified PHP syntax on all modified files: no errors

## Task: AI Detection - Correct Class Assignment for Logs
- [x] Updated `teacher/ai_detection.php` to load students WITH their enrolled class (via `student_enrollments`)
- [x] Added class & subject filter bar with student scope selection
- [x] Added `OBS_CONTEXT` JS with selected student's class/subject for correct logging
- [x] Added `studentClassMap` so logs always use the student's actual enrolled class
- [x] Added face detection logging (throttled to every 30s per student) to `student_ai_tracker`
- [x] Created `teacher/ai_observation_log.php` backend endpoint that resolves the correct class from enrollment if not provided, validates subject belongs to class, and inserts/updates `student_ai_tracker`
- [x] Fixed `student_ai_tracker` UPDATE to remove non-existent `updated_at` column
- [x] Verified all referenced tables/columns exist (student_ai_tracker, student_enrollments, student_biometrics, subjects)
- [x] PHP lint passed on both modified files

## Task: Add Student - AI Biometric Capture (Face + Voice)
- [x] Added AI Biometric Capture section (Face + Voice) to the Add Student form in `teacher/index.php`
- [x] Face capture: uses webcam (getUserMedia), snaps to canvas, stores base64 photo + descriptor
- [x] Voice capture: uses MediaRecorder, records audio (webm), stores base64 audio + features
- [x] Added JS functions `startFaceCapture()`, `snapFace()`, `clearFaceCapture()`, `startVoiceCapture()`, `stopVoiceCapture()`, `clearVoiceCapture()`
- [x] Backend `add_student` handler saves face photo to `uploads/faces/`, voice to `uploads/voices/`
- [x] Saves biometrics to `student_biometrics` table (upsert by student_id)
- [x] Verified `student_biometrics` table schema matches (student_id, face_descriptor, face_photo_path, voice_sample_path, voice_features)
- [x] PHP syntax verified: no errors

## Status: COMPLETE
</content>
