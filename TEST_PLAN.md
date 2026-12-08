Test Plan: LAN LMS — Complete Flow

Scope
- Verify end-to-end flow for Admin, Teacher, Student roles including AI features (lesson plan generation), activity logs, reports, and admin access.

Goals
- Confirm all pages load and key actions succeed
- Validate AI lesson plan generation from form inputs
- Verify logging/tracking (students, class activity, teacher logs)
- Ensure admin can access work reports and download PDFs
- Provide automated E2E coverage for core flows

Smoke checks (quick manual/automated checks to run first)
1. Environment
   - Apache and MySQL (XAMPP) are running
   - Database SQL file present: database/lms_database.sql
   - config/database.php exists and credentials are set
2. Files & Permissions
   - uploads/, uploads/images/, uploads/videos/, uploads/pdfs/, uploads/docs/ exist and are writable by web server
3. Default users
   - Admin and Teacher default credentials documented in README
4. PHP syntax
   - Run `php -l` lint on key entry files (index.php, login.php, admin/index.php)
5. Basic HTTP checks
   - Visit http://localhost/lms (or http://localhost/LAN depending on folder) and confirm login page loads

Manual test checklist (detailed)
- Authentication
  - Admin can log in, access admin panel
  - Teacher can log in, access teacher dashboard and whiteboard
  - Student can log in and view enrolled content
- Admin panel
  - Manage classes, subjects, teachers
  - Access reports.php and generate PDF export
  - View AI analytics (ai/dashboard.php) if present
- Teacher flows
  - Create or select class → open whiteboard → save session
  - Access content, upload content, and mark attendance
  - AI lesson plan generation: submit lesson-form (define fields below) and get generated plan variations
- Student flows
  - View enrolled classes and content
  - View personal attendance and performance
- Activity & logs
  - Student/class activity logs recorded in database (check attendance, whiteboard_sessions, usage logs)
  - Teacher login/logout times recorded
- AI features
  - AI receives form input: class, subject, chapter, duration, learning objectives, student level
  - AI generates multiple lesson plan variants (e.g., "concise", "detailed", "activity-focused")
  - Generated lesson plans saved to ai_insights or similar table and visible in admin/ai dashboard

Automated E2E plan (Cypress)
- Install Cypress as dev dependency
- Scaffold tests:
  - auth.spec.js: login flows for Admin/Teacher/Student
  - teacher.spec.js: create class, open whiteboard, save session
  - ai.spec.js: submit lesson-form, assert generated plans appear
  - admin.spec.js: generate a report and download PDF
- Test data: use a seeded database imported from database/lms_database.sql; provide a command in README to import

AI simulation scripts
- Create a small PHP script under ai/simulate_ai.php that accepts form POST data and produces sample JSON lesson plans and inserts into ai_insights table (if present). This will let E2E tests validate AI outputs without depending on external AI providers.

Next actions to implement now (in order)
1. Run basic smoke checks (file presence, writable dirs) and report results
2. Initialize npm and install Cypress (devDependency) to scaffold tests
3. Create a minimal cypress test that runs the login smoke test
4. Create ai/simulate_ai.php script to simulate lesson plan generation

Notes
- Installing Cypress requires Node.js and npm to be available on the machine where the tests will run.
- Running PHP lint and HTTP checks will be attempted next if you approve.

