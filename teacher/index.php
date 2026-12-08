<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

// Enforce active teaching session - redirect to class/subject selection
if (empty($_SESSION['teacher_session'])) {
    header('Location: select_session.php');
    exit();
}
$teacher_session = $_SESSION['teacher_session'];
$active_class_id = (int)$teacher_session['class_id'];
$active_subject_id = (int)$teacher_session['subject_id'];
$active_board_id = isset($teacher_session['board_id']) ? (int)$teacher_session['board_id'] : 0;
$active_board_name = $teacher_session['board_name'] ?? 'General';

// Do not strictly enforce teacher assignment here — allow session to continue even when auto-assigned earlier.
// (Assignments are auto-created when the teacher starts a session for an unassigned subject.)

$message = '';
$error = '';
$active_tab = isset($_GET['tab']) ? sanitize($_GET['tab']) : 'overview';

// ============================================
// Class Logs - Save
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_class_log'])) {
    $class_id = (int)$_POST['class_id'];
    $subject_id = (int)$_POST['subject_id'];
    $log_date = sanitize($_POST['log_date']);
    $topic_taught = sanitize($_POST['topic_taught']);
    $notes = sanitize($_POST['notes']);
    $statuses = $_POST['status'] ?? [];

    if ($class_id && $subject_id && $log_date && !empty($topic_taught)) {
        $total = count($statuses);
        $present = count(array_filter($statuses, fn($s) => $s === 'present'));
        
        // Check for existing log that day
        $stmt = $pdo->prepare("SELECT id FROM class_logs WHERE teacher_id=? AND log_date=? AND class_id=? AND subject_id=?");
        $stmt->execute([$_SESSION['user_id'], $log_date, $class_id, $subject_id]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE class_logs SET topic_taught=?, notes=?, students_total=?, students_present=? WHERE id=?");
            $stmt->execute([$topic_taught, $notes, $total, $present, $existing['id']]);
            $log_id = $existing['id'];
            $stmt = $pdo->prepare("DELETE FROM class_log_entries WHERE class_log_id=?");
            $stmt->execute([$log_id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO class_logs (teacher_id, log_date, class_id, subject_id, topic_taught, notes, students_total, students_present) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([$_SESSION['user_id'], $log_date, $class_id, $subject_id, $topic_taught, $notes, $total, $present]);
            $log_id = $pdo->lastInsertId();
        }

        $stmt = $pdo->prepare("INSERT INTO class_log_entries (class_log_id, student_id, status) VALUES (?,?,?)");
        foreach ($statuses as $sid => $status) {
            $stmt->execute([$log_id, (int)$sid, sanitize($status)]);
        }
        $message = 'Class log saved successfully!';
        logActivity($_SESSION['user_id'], "Saved class log: $topic_taught", 'teacher/index.php');
        $active_tab = 'classlogs';
    } else {
        $error = 'Please fill class, subject, date, and topic.';
    }
}

// ============================================
// Feedback - Save
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_feedback'])) {
    $student_id = (int)$_POST['student_id'];
    $fb_type = sanitize($_POST['fb_type']);
    $category = sanitize($_POST['category']);
    $comment = sanitize($_POST['comment']);

    if ($student_id && !empty($comment)) {
        $stmt = $pdo->prepare("INSERT INTO student_feedback (teacher_id, student_id, type, category, comment) VALUES (?,?,?,?,?)");
        $stmt->execute([$_SESSION['user_id'], $student_id, $fb_type === 'negative' ? 'negative' : 'positive', $category, $comment]);
        $message = 'Feedback saved successfully!';
        logActivity($_SESSION['user_id'], "Added $fb_type feedback for student #$student_id", 'teacher/index.php');
        $active_tab = 'feedback';
    } else {
        $error = 'Please select a student and enter feedback.';
    }
}

// ============================================
// Students - Add
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $name = sanitize($_POST['name']);
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $student_id = strtoupper(sanitize($_POST['student_id']));
    $class_id = (int)$_POST['class_id'];

    if (empty($name) || empty($email) || empty($password) || empty($class_id)) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email=?"); $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'A user with this email already exists.';
        } else {
$hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, student_id) VALUES (?,?,?,'student',?)");
            $stmt->execute([$name, $email, $hashed, $student_id ?: null]);
            $new_id = $pdo->lastInsertId();
            $stmt = $pdo->prepare("INSERT INTO student_enrollments (student_id, class_id, academic_year) VALUES (?,?,'2026-2027')");
            $stmt->execute([$new_id, $class_id]);
            $message = "Student '$name' added and enrolled successfully!";

            // ---- Save AI biometrics captured during add-student (face + voice) ----
            $saved_face = false;
            $saved_voice = false;
            $face_descriptor = $_POST['face_descriptor'] ?? '';
            $face_photo = $_POST['face_photo'] ?? '';
            $voice_audio = $_POST['voice_audio'] ?? '';
            $voice_features = $_POST['voice_features'] ?? '';

            if (!empty($face_photo)) {
                $photo_data = str_replace('data:image/jpeg;base64,', '', $face_photo);
                $photo_data = str_replace('data:image/png;base64,', '', $photo_data);
                $photo_data = str_replace(' ', '+', $photo_data);
                $img = base64_decode($photo_data);
                $dir = UPLOAD_DIR . 'faces/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $fname = 'face_' . $new_id . '_' . time() . '.jpg';
                if (file_put_contents($dir . $fname, $img)) {
                    json_decode($face_descriptor);
                    if (json_last_error() !== JSON_ERROR_NONE) $face_descriptor = '[]';
                    $saved_face = true;
                }
            }

            if (!empty($voice_audio)) {
                $audio_data = str_replace('data:audio/webm;codecs=opus;base64,', '', $voice_audio);
                $audio_data = str_replace('data:audio/webm;base64,', '', $voice_audio);
                $audio_data = str_replace('data:audio/wav;base64,', '', $voice_audio);
                $audio_data = str_replace(' ', '+', $audio_data);
                $audio = base64_decode($audio_data);
                $vdir = UPLOAD_DIR . 'voices/';
                if (!is_dir($vdir)) mkdir($vdir, 0755, true);
                $vfname = 'voice_' . $new_id . '_' . time() . '.webm';
                if (file_put_contents($vdir . $vfname, $audio)) {
                    json_decode($voice_features);
                    if (json_last_error() !== JSON_ERROR_NONE) $voice_features = '[]';
                    $saved_voice = true;
                }
            }

            if ($saved_face || $saved_voice) {
                $stmt = $pdo->prepare("SELECT id FROM student_biometrics WHERE student_id = ?");
                $stmt->execute([$new_id]);
                $existing_bio = $stmt->fetch();
                if ($existing_bio) {
                    $stmt = $pdo->prepare("UPDATE student_biometrics SET face_descriptor = ?, face_photo_path = ?, voice_sample_path = ?, voice_features = ? WHERE student_id = ?");
                    $stmt->execute([$saved_face ? $face_descriptor : null, $saved_face ? 'uploads/faces/' . $fname : null, $saved_voice ? 'uploads/voices/' . $vfname : null, $saved_voice ? $voice_features : null, $new_id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO student_biometrics (student_id, face_descriptor, face_photo_path, voice_sample_path, voice_features) VALUES (?,?,?,?,?)");
                    $stmt->execute([$new_id, $saved_face ? $face_descriptor : null, $saved_face ? 'uploads/faces/' . $fname : null, $saved_voice ? 'uploads/voices/' . $vfname : null, $saved_voice ? $voice_features : null]);
                }
                if ($saved_face) $message .= " Face biometric captured.";
                if ($saved_voice) $message .= " Voice biometric captured.";
                logActivity($_SESSION['user_id'], "Registered AI biometrics for new student #$new_id", 'teacher/index.php');
            }

            logActivity($_SESSION['user_id'], "Added student: $name", 'teacher/index.php');
            $active_tab = 'students';
        }
    }
}

// ============================================
// Students - Delete
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_student'])) {
    $id = (int)$_POST['student_id'];
    $stmt = $pdo->prepare("DELETE FROM users WHERE id=? AND role='student'");
    $stmt->execute([$id]);
    $message = 'Student account deleted.';
    $active_tab = 'students';
}

// ============================================
// Mood Log - Save
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mood'])) {
    $class_id = (int)$_POST['mood_class'];
    $mood = sanitize($_POST['mood']);
    $mood_scale = (int)($_POST['mood_scale'] ?? 3);
    $note = sanitize($_POST['mood_note']);
    $allowed_moods = ['happy', 'neutral', 'sad', 'confused'];
    if (!in_array($mood, $allowed_moods)) $mood = 'neutral';
    $stmt = $pdo->prepare("INSERT INTO student_mood_logs (teacher_id, class_id, mood, mood_scale, note) VALUES (?,?,?,?,?)");
    $stmt->execute([$_SESSION['user_id'], $class_id ?: null, $mood, $mood_scale, $note]);
    $message = 'Classroom mood recorded!';
    logActivity($_SESSION['user_id'], "Recorded classroom mood: $mood", 'teacher/index.php');
    $active_tab = 'tools';
}

// ============================================
// Data Loads
// ============================================
// Show all classes 1-12 in dashboard
$classes = $pdo->query("SELECT * FROM classes ORDER BY class_name")->fetchAll();

// Overview stats: include all classes in the system
$assigned_class_ids = array_column($classes, 'id');
$class_list = !empty($assigned_class_ids) ? implode(',', $assigned_class_ids) : '0';

$stmt = $pdo->prepare("SELECT COUNT(*) c FROM student_enrollments e JOIN classes c2 ON e.class_id=c2.id WHERE e.class_id IN ($class_list)");
$row = $stmt->fetch();
$total_students = $row ? $row['c'] : 0;
$total_class_logs = $pdo->prepare("SELECT COUNT(*) c FROM class_logs WHERE teacher_id=?");
$total_class_logs->execute([$_SESSION['user_id']]);
$row = $total_class_logs->fetch();
$total_class_logs = $row ? $row['c'] : 0;
$today_absent = $pdo->prepare("SELECT COUNT(*) c FROM attendance WHERE attendance_date=CURDATE() AND status='absent' AND class_id IN ($class_list)");
$row = $today_absent->fetch();
$today_absent = $row ? $row['c'] : 0;
$positive_fb = $pdo->prepare("SELECT COUNT(*) c FROM student_feedback WHERE teacher_id=? AND type='positive'");
$positive_fb->execute([$_SESSION['user_id']]);
$row = $positive_fb->fetch();
$positive_fb = $row ? $row['c'] : 0;
$negative_fb = $pdo->prepare("SELECT COUNT(*) c FROM student_feedback WHERE teacher_id=? AND type='negative'");
$negative_fb->execute([$_SESSION['user_id']]);
$row = $negative_fb->fetch();
$negative_fb = $row ? $row['c'] : 0;

// Recent 5 class logs
$stmt = $pdo->prepare("
    SELECT cl.*, c.class_name, s.subject_name 
    FROM class_logs cl 
    LEFT JOIN classes c ON cl.class_id=c.id 
    LEFT JOIN subjects s ON cl.subject_id=s.id 
    WHERE cl.teacher_id=? ORDER BY cl.log_date DESC LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$recent_logs = $stmt->fetchAll();

$quiz_score_summary = [];
$quiz_score_rows = [];
if ($active_tab === 'quizscores') {
    $stmt = $pdo->prepare("
        SELECT q.id, q.title, s.subject_name, ch.chapter_name,
            COUNT(qa.id) as attempt_count,
            COUNT(DISTINCT qa.student_id) as student_count,
            ROUND(AVG(qa.percentage), 2) as average_percentage,
            ROUND(AVG(qa.score), 2) as average_score,
            MAX(qa.completed_at) as last_attempt_at
        FROM quizzes q
        JOIN subjects s ON s.id = q.subject_id
        LEFT JOIN chapters ch ON ch.id = q.chapter_id
        LEFT JOIN quiz_attempts qa ON qa.quiz_id = q.id AND qa.completed_at IS NOT NULL
        WHERE q.class_id = ?
        GROUP BY q.id, q.title, s.subject_name, ch.chapter_name
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([$active_class_id]);
    $quiz_score_summary = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT qa.id as attempt_id, qa.completed_at, qa.score, qa.total_marks, qa.percentage, qa.status,
            u.id as student_id, u.name as student_name, u.student_id,
            q.id as quiz_id, q.title as quiz_title, s.subject_name
        FROM quiz_attempts qa
        JOIN quizzes q ON q.id = qa.quiz_id
        JOIN subjects s ON s.id = q.subject_id
        JOIN users u ON u.id = qa.student_id
        WHERE q.class_id = ? AND qa.completed_at IS NOT NULL
        ORDER BY qa.completed_at DESC
        LIMIT 200
    ");
    $stmt->execute([$active_class_id]);
    $quiz_score_rows = $stmt->fetchAll();
}

// Students list (filtered to active session class only)
$students = $pdo->prepare("
    SELECT u.id, u.name, u.email, u.student_id, u.created_at,
        GROUP_CONCAT(c.class_name SEPARATOR ', ') as classes
    FROM users u
    LEFT JOIN student_enrollments e ON u.id=e.student_id
    LEFT JOIN classes c ON e.class_id=c.id
    WHERE u.role='student' AND e.class_id=?
    GROUP BY u.id ORDER BY u.name
");
$students->execute([$active_class_id]);
$students = $students->fetchAll();

// Students for class log form (by class)
$class_students = [];
$flt_class = (int)($_GET['flt_class'] ?? 0);
if ($active_tab === 'classlogs' && $flt_class && teacherHasClassAccess($_SESSION['user_id'], $flt_class)) {
    $stmt = $pdo->prepare("SELECT u.id, u.name, u.student_id FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.role='student' AND e.class_id=? ORDER BY u.name");
    $stmt->execute([$flt_class]);
    $class_students = $stmt->fetchAll();
}

// Feedback list
$feedback = $pdo->prepare("
    SELECT f.*, u.name as student_name, u.student_id AS sid
    FROM student_feedback f JOIN users u ON f.student_id=u.id
    WHERE f.teacher_id=? ORDER BY f.created_at DESC LIMIT 30
");
$feedback->execute([$_SESSION['user_id']]);
$feedback = $feedback->fetchAll();

// AI tracker - selected class & student
$ai_class = (int)($_GET['ai_class'] ?? 0);
$ai_student = (int)($_GET['ai_student'] ?? 0);
$ai_tracker = [];
$ai_class_avg = null;
$ai_student_data = null;

// Class average
if ($ai_class) {
    $stmt = $pdo->prepare("
        SELECT AVG(engagement_score) eng, AVG(behavior_score) beh, AVG(confidence_score) conf, AVG(participation_count) part
        FROM student_ai_tracker WHERE class_id=?
    ");
    $stmt->execute([$ai_class]);
    $ai_class_avg = $stmt->fetch();
}

// Per-student tracker
if ($ai_student) {
    $stmt = $pdo->prepare("
        SELECT * FROM student_ai_tracker WHERE student_id=? ORDER BY tracking_date DESC LIMIT 10
    ");
    $stmt->execute([$ai_student]);
    $ai_tracker = $stmt->fetchAll();
    if ($ai_tracker) {
        $ai_student_data = $ai_tracker[0];
    }
}

// Students filtered by AI class
$ai_students = [];
if ($ai_class) {
    $stmt = $pdo->prepare("SELECT u.id, u.name, u.student_id FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.role='student' AND e.class_id=? ORDER BY u.name");
    $stmt->execute([$ai_class]);
    $ai_students = $stmt->fetchAll();
    // Fallback: if selected student not in class, reset
    if ($ai_student && !array_filter($ai_students, fn($s) => $s['id'] == $ai_student)) $ai_student = 0;
}

// Student detail for AI panel
$ai_student_info = null;
if ($ai_student) {
    $search_list = !empty($ai_students) ? $ai_students : $students;
    foreach ($search_list as $st) { if ($st['id'] == $ai_student) { $ai_student_info = $st; break; } }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KK Guru - Teacher Command Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
.dash-tabs .nav-link { font-weight: 600; color: var(--text-secondary); padding: 12px 18px; }
        .dash-tabs .nav-link.active { color: #ffffff !important; background: var(--primary) !important; border-bottom: 3px solid var(--primary); }
        .dash-tabs .nav-link.active:hover { color: #ffffff !important; }
        .dash-tabs .nav-link i { margin-right: 6px; }
        .feedback-positive { border-left: 4px solid var(--success); }
        .feedback-negative { border-left: 4px solid var(--danger); }
        .score-ring { position: relative; width: 90px; height: 90px; }
        .ai-score { position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%); font-weight: 800; font-size: 1.3rem; }
        .log-status-btn { padding: 4px 10px; font-size: 0.75rem; }
    </style>
</head>
<body>
    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
<a class="navbar-brand" href="#"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <span class="navbar-text text-white-50 d-none d-md-inline me-2"><?php echo sanitize($_SESSION['user_name']); ?></span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="../whiteboard/sessions.php" class="btn btn-soft-primary btn-sm text-white"><i class="bi bi-journal-text"></i> Lesson Plans</a>
                <a href="../whiteboard/index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-palette"></i> Whiteboard</a>
                <a href="attendance.php" class="btn btn-outline-light btn-sm"><i class="bi bi-calendar-check"></i></a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
<!-- Greeting -->
        <div class="dashboard-greeting">
            <h2><i class="bi bi-mortarboard-fill me-2"></i>Welcome, <?php echo sanitize($_SESSION['user_name']); ?>!</h2>
            <p>Your teaching command center — manage classes, logs, feedback, and AI tracking in one place.</p>
        </div>

        <!-- Active Session Banner -->
        <div class="alert alert-primary d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <i class="bi bi-play-circle-fill me-2"></i>
                <strong>Active Session:</strong>
                <span class="badge bg-primary ms-1"><i class="bi bi-building"></i> <?php echo sanitize($teacher_session['class_name'] ?? 'Class'); ?></span>
                <span class="badge bg-success ms-1"><i class="bi bi-book"></i> <?php echo sanitize($teacher_session['subject_name'] ?? 'Subject'); ?></span>
                <span class="badge bg-info ms-1"><i class="bi bi-mortarboard"></i> <?php echo sanitize($active_board_name); ?></span>
            </div>
            <div class="d-flex gap-2">
                <a href="edu_resources.php" class="btn btn-sm btn-light"><i class="bi bi-globe2 me-1"></i>Edu Resources</a>
                <a href="content_scraper.php" class="btn btn-sm btn-light"><i class="bi bi-cloud-download me-1"></i>Free Content Scraper</a>
                <a href="select_session.php" class="btn btn-sm btn-outline-light"><i class="bi bi-arrow-repeat me-1"></i>Switch Session</a>
            </div>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <!-- Tabs -->
        <ul class="nav nav-pills dash-tabs mb-4 border-bottom pb-2">
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='overview'?'active':''; ?>" href="?tab=overview"><i class="bi bi-grid-1x2"></i>Overview</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='classlogs'?'active':''; ?>" href="?tab=classlogs"><i class="bi bi-calendar-week"></i>Class Logs</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='studentlogs'?'active':''; ?>" href="?tab=studentlogs"><i class="bi bi-list-check"></i>Student Logs</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='feedback'?'active':''; ?>" href="?tab=feedback"><i class="bi bi-chat-heart"></i>Feedback</a></li>
<li class="nav-item"><a class="nav-link <?php echo $active_tab==='aitracker'?'active':''; ?>" href="?tab=aitracker"><i class="bi bi-cpu"></i>AI Tracker</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='quizscores'?'active':''; ?>" href="?tab=quizscores"><i class="bi bi-graph-up"></i>Quiz Scores</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='students'?'active':''; ?>" href="?tab=students"><i class="bi bi-people"></i>Students</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='tools'?'active':''; ?>" href="?tab=tools"><i class="bi bi-tools"></i>Class Tools</a></li>
        </ul>

        <!-- ============ OVERVIEW ============ -->
        <?php if ($active_tab === 'overview'): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-2 col-sm-6"><div class="stat-card d-flex align-items-center"><div class="stat-icon primary me-3"><i class="bi bi-people"></i></div><div><div class="stat-label">Students</div><div class="stat-value"><?php echo $total_students; ?></div></div></div></div>
            <div class="col-md-2 col-sm-6"><div class="stat-card d-flex align-items-center"><div class="stat-icon success me-3"><i class="bi bi-journal-check"></i></div><div><div class="stat-label">Class Logs</div><div class="stat-value"><?php echo $total_class_logs; ?></div></div></div></div>
            <div class="col-md-2 col-sm-6"><div class="stat-card d-flex align-items-center"><div class="stat-icon warning me-3"><i class="bi bi-calendar-x"></i></div><div><div class="stat-label">Absent Today</div><div class="stat-value text-danger"><?php echo $today_absent; ?></div></div></div></div>
            <div class="col-md-2 col-sm-6"><div class="stat-card d-flex align-items-center"><div class="stat-icon info me-3"><i class="bi bi-hand-thumbs-up"></i></div><div><div class="stat-label">Positive FB</div><div class="stat-value text-success"><?php echo $positive_fb; ?></div></div></div></div>
            <div class="col-md-2 col-sm-6"><div class="stat-card d-flex align-items-center"><div class="stat-icon danger me-3"><i class="bi bi-hand-thumbs-down"></i></div><div><div class="stat-label">Negative FB</div><div class="stat-value text-danger"><?php echo $negative_fb; ?></div></div></div></div>
            <div class="col-md-2 col-sm-6"><div class="stat-card d-flex align-items-center"><div class="stat-icon purple me-3"><i class="bi bi-cpu"></i></div><div><div class="stat-label">AI Tracked</div><div class="stat-value"><?php echo $pdo->query("SELECT COUNT(DISTINCT student_id) c FROM student_ai_tracker")->fetch()['c']; ?></div></div></div></div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-lightning me-2"></i>Quick Actions</h5></div>
                    <div class="muse-card-body">
                        <div class="row g-3">
                            <div class="col-md-4"><a href="?tab=classlogs" class="btn btn-primary w-100 py-3"><i class="bi bi-calendar-week me-2"></i>New Class Log</a></div>
                            <div class="col-md-4"><a href="?tab=feedback" class="btn btn-success w-100 py-3"><i class="bi bi-chat-heart me-2"></i>Give Feedback</a></div>
                            <div class="col-md-4"><a href="?tab=aitracker" class="btn btn-info text-white w-100 py-3"><i class="bi bi-cpu me-2"></i>AI Tracker</a></div>
                            <div class="col-md-4"><a href="../whiteboard/sessions.php" class="btn btn-outline-primary w-100 py-3"><i class="bi bi-journal-text me-2"></i>Lesson Plans</a></div>
                            <div class="col-md-4"><a href="../whiteboard/index.php" class="btn btn-outline-primary w-100 py-3"><i class="bi bi-palette me-2"></i>Whiteboard</a></div>
                            <div class="col-md-4"><a href="content.php" class="btn btn-outline-success w-100 py-3"><i class="bi bi-cloud-arrow-up me-2"></i>Upload Content</a></div>
                            <div class="col-md-4"><a href="?tab=students" class="btn btn-outline-warning w-100 py-3"><i class="bi bi-person-plus me-2"></i>Add Student</a></div>
                            <div class="col-md-4"><a href="attendance.php" class="btn btn-outline-info w-100 py-3"><i class="bi bi-calendar-check me-2"></i>Attendance</a></div>
                            <div class="col-md-4"><a href="noise.php" class="btn btn-outline-danger w-100 py-3"><i class="bi bi-volume-up me-2"></i>Noise Monitor</a></div>
                            <div class="col-md-4"><a href="ai_detection.php" class="btn btn-outline-secondary w-100 py-3"><i class="bi bi-camera-video me-2"></i>AI Detection</a></div>
                        </div>
                    </div>
                </div>

                <div class="muse-card mt-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-clock-history me-2"></i>Recent Class Logs</h5>
                        <a href="?tab=classlogs" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="muse-card-body p-0">
                        <table class="modern-table mb-0">
                            <thead><tr><th>Date</th><th>Class</th><th>Topic</th><th>Present</th></tr></thead>
                            <tbody>
                                <?php foreach ($recent_logs as $l): ?>
                                <tr>
                                    <td><?php echo date('d M Y', strtotime($l['log_date'])); ?></td>
                                    <td><?php echo sanitize($l['class_name'] ?? '—'); ?></td>
                                    <td><strong><?php echo sanitize($l['topic_taught']); ?></strong></td>
                                    <td><span class="badge bg-success"><?php echo $l['students_present']; ?>/<?php echo $l['students_total']; ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($recent_logs)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">No class logs yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-people me-2"></i>Class Roster</h5></div>
                    <div class="muse-card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach ($classes as $c):
                                $cnt = $pdo->prepare("SELECT COUNT(*) c FROM student_enrollments WHERE class_id=?");
                                $cnt->execute([$c['id']]); ?>
                            <a href="?tab=students&class=<?php echo $c['id']; ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-building me-2 text-primary"></i><?php echo sanitize($c['class_name']); ?></span>
                                <span class="badge bg-light text-dark border"><?php echo $cnt->fetch()['c']; ?> students</span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($active_tab === 'quizscores'): ?>
        <div class="row g-4">
            <div class="col-12">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-graph-up me-2"></i>Quiz Performance — <?php echo sanitize($teacher_session['class_name'] ?? 'Class'); ?></h5>
                        <span class="text-muted small">Visible to every teacher assigned to this class</span>
                    </div>
                    <div class="muse-card-body">
                        <?php if (!$quiz_score_summary): ?>
                            <div class="text-center text-muted py-4"><i class="bi bi-graph-up-arrow display-4"></i><p class="mb-0 mt-2">No quiz attempts have been recorded for this class.</p></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="modern-table">
                                    <thead><tr><th>Quiz</th><th>Subject</th><th>Students</th><th>Attempts</th><th>Class Average</th><th>Last Attempt</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($quiz_score_summary as $summary): ?>
                                        <tr>
                                            <td><strong><?php echo sanitize($summary['title']); ?></strong></td>
                                            <td><?php echo sanitize($summary['subject_name']); ?><?php if (!empty($summary['chapter_name'])): ?> &bull; <?php echo sanitize($summary['chapter_name']); ?><?php endif; ?></td>
                                            <td><?php echo (int)$summary['student_count']; ?></td>
                                            <td><?php echo (int)$summary['attempt_count']; ?></td>
                                            <td><span class="badge bg-primary"><?php echo number_format((float)$summary['average_percentage'], 1); ?>%</span></td>
                                            <td><?php echo $summary['last_attempt_at'] ? date('d M Y H:i', strtotime($summary['last_attempt_at'])) : '-'; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-list-check me-2"></i>Student Attempts</h5></div>
                    <div class="muse-card-body p-0">
                        <?php if (!$quiz_score_rows): ?>
                            <div class="text-center text-muted py-4">No completed attempts yet.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="modern-table">
                                    <thead><tr><th>Student</th><th>Quiz</th><th>Score</th><th>Percentage</th><th>Status</th><th>Completed</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($quiz_score_rows as $row): ?>
                                        <tr>
                                            <td><strong><?php echo sanitize($row['student_name']); ?></strong><br><small class="text-muted"><?php echo sanitize($row['student_id'] ?: '#'.$row['student_id']); ?></small></td>
                                            <td><?php echo sanitize($row['quiz_title']); ?><br><small class="text-muted"><?php echo sanitize($row['subject_name']); ?></small></td>
                                            <td><?php echo (int)$row['score']; ?> / <?php echo (int)$row['total_marks']; ?></td>
                                            <td><?php echo number_format((float)$row['percentage'], 1); ?>%</td>
                                            <td><span class="badge <?php echo $row['status'] === 'passed' ? 'bg-success' : 'bg-warning'; ?>"><?php echo sanitize(ucfirst($row['status'])); ?></span></td>
                                            <td><?php echo date('d M Y H:i', strtotime($row['completed_at'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ============ CLASS LOGS ============ -->
        <?php if ($active_tab === 'classlogs'): ?>
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-calendar-plus me-2"></i>New Class Log</h5></div>
                    <div class="muse-card-body">
                        <form method="GET" class="mb-3">
                            <label class="form-label small">Select Class to Load Students</label>
                            <select class="form-select" name="flt_class" onchange="this.form.submit()">
                                <option value="">Choose Class...</option>
                                <?php foreach ($classes as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo ($_GET['flt_class']??0)==$c['id']?'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="tab" value="classlogs">
                        </form>
                        <form method="POST">
                            <input type="hidden" name="class_id" id="logClassId" value="<?php echo (int)($_GET['flt_class']??0); ?>">
                            <div class="mb-3">
                                <label class="form-label">Subject <span class="text-danger">*</span></label>
                                <select class="form-select" name="subject_id" id="logSubject" required>
                                    <option value="">Select Subject</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="log_date" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Topic Taught <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="topic_taught" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Notes</label>
                                <textarea class="form-control" name="notes" rows="2"></textarea>
                            </div>
                            <?php if (!empty($class_students)): ?>
                            <div class="mb-3">
                                <label class="form-label">Student Presence (<?php echo count($class_students); ?>)</label>
                                <div class="d-flex gap-2 mb-2">
                                    <button type="button" class="btn btn-success btn-sm" onclick="markAllLog('present')">All Present</button>
                                    <button type="button" class="btn btn-warning btn-sm" onclick="markAllLog('late')">All Late</button>
                                    <button type="button" class="btn btn-danger btn-sm" onclick="markAllLog('absent')">All Absent</button>
                                </div>
                                <div class="table-responsive" style="max-height:300px;">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead class="table-light"><tr><th>Student</th><th class="text-end">Status</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($class_students as $cs): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo sanitize($cs['name']); ?></strong>
                                                    <small class="d-block text-muted"><?php echo sanitize($cs['student_id']); ?></small>
                                                </td>
                                                <td class="text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-success log-status-btn active" onclick="setLogStatus(this,'present')">P</button>
                                                        <button type="button" class="btn btn-outline-warning log-status-btn" onclick="setLogStatus(this,'late')">L</button>
                                                        <button type="button" class="btn btn-outline-danger log-status-btn" onclick="setLogStatus(this,'absent')">A</button>
                                                    </div>
                                                    <input type="hidden" name="status[<?php echo $cs['id']; ?>]" value="present">
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <button type="submit" name="save_class_log" class="btn btn-primary w-100"><i class="bi bi-save"></i> Save Class Log</button>
                            <?php else: ?>
                            <div class="alert alert-info">Select a class above to load the student presence list.</div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-list-check me-2"></i>All Class Logs</h5></div>
                    <div class="muse-card-body p-0">
                        <?php
                        $stmt = $pdo->prepare("SELECT cl.*, c.class_name, s.subject_name FROM class_logs cl LEFT JOIN classes c ON cl.class_id=c.id LEFT JOIN subjects s ON cl.subject_id=s.id WHERE cl.teacher_id=? ORDER BY cl.log_date DESC LIMIT 30");
                        $stmt->execute([$_SESSION['user_id']]);
                        $all_logs = $stmt->fetchAll();
                        ?>
                        <div class="table-responsive">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Date</th><th>Class</th><th>Subject</th><th>Topic</th><th>Present</th></tr></thead>
                                <tbody>
                                    <?php foreach ($all_logs as $l): ?>
                                    <tr>
                                        <td><?php echo date('d M Y', strtotime($l['log_date'])); ?></td>
                                        <td><?php echo sanitize($l['class_name'] ?? '—'); ?></td>
                                        <td><?php echo sanitize($l['subject_name'] ?? '—'); ?></td>
                                        <td><strong><?php echo sanitize($l['topic_taught']); ?></strong></td>
                                        <td><span class="badge bg-success"><?php echo $l['students_present']; ?>/<?php echo $l['students_total']; ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($all_logs)): ?>
                                    <tr><td colspan="5" class="text-center py-5 text-muted">No class logs yet.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ============ STUDENT LOGS ============ -->
        <?php if ($active_tab === 'studentlogs'): ?>
        <div class="muse-card mb-4">
            <div class="muse-card-body">
                <form method="GET" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="studentlogs">
                    <div class="col-md-3">
                        <label class="form-label small">Class</label>
                        <select class="form-select form-select-sm" name="flt_class" onchange="this.form.submit()">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo ($_GET['flt_class']??0)==$c['id']?'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Student</label>
                        <select class="form-select form-select-sm" name="flt_student" onchange="this.form.submit()">
                            <option value="">All Students</option>
                            <?php
                            $flt_class = (int)($_GET['flt_class']??0);
                            if ($flt_class) {
                                $st = $pdo->prepare("SELECT u.id,u.name FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.role='student' AND e.class_id=? ORDER BY u.name");
                                $st->execute([$flt_class]); $flt_students = $st->fetchAll();
                            } else { $flt_students = $students; }
                            foreach ($flt_students as $fs): ?>
                            <option value="<?php echo $fs['id']; ?>" <?php echo ($_GET['flt_student']??0)==$fs['id']?'selected':''; ?>><?php echo sanitize($fs['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Date</label>
                        <input type="date" class="form-control form-control-sm" name="flt_date" value="<?php echo sanitize($_GET['flt_date']??''); ?>">
                    </div>
                    <div class="col-md-3"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel"></i> Filter</button></div>
                </form>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-activity me-2"></i>Student Activity Logs</h5></div>
                    <div class="muse-card-body p-0">
                        <?php
                        $q = "SELECT al.*, u.name, u.student_id FROM activity_logs al JOIN users u ON al.user_id=u.id WHERE u.role='student'";
                        $p = [];
                        if ($flt_class) { $q .= " AND u.id IN (SELECT student_id FROM student_enrollments WHERE class_id=?)"; $p[]=$flt_class; }
                        if (($flt_student=intval($_GET['flt_student']??0))) { $q .= " AND al.user_id=?"; $p[]=$flt_student; }
                        if (($flt_date=sanitize($_GET['flt_date']??''))) { $q .= " AND DATE(al.timestamp)=?"; $p[]=$flt_date; }
                        $q .= " ORDER BY al.timestamp DESC LIMIT 100";
                        $st = $pdo->prepare($q); $st->execute($p); $logs = $st->fetchAll();
                        ?>
                        <div class="table-responsive">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Time</th><th>Student</th><th>Activity</th><th>Page</th></tr></thead>
                                <tbody>
                                    <?php foreach ($logs as $l): ?>
                                    <tr>
                                        <td><?php echo date('d M Y H:i', strtotime($l['timestamp'])); ?></td>
                                        <td><strong><?php echo sanitize($l['name']); ?></strong><br><small class="text-muted"><?php echo sanitize($l['student_id']); ?></small></td>
                                        <td><?php echo sanitize($l['activity']); ?></td>
                                        <td><code><?php echo sanitize($l['page']); ?></code></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($logs)): ?>
                                    <tr><td colspan="4" class="text-center py-5 text-muted">No activity logs found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="muse-card mb-4">
                    <div class="muse-card-header"><h5><i class="bi bi-box-arrow-in-right me-2"></i>Login Logs</h5></div>
                    <div class="muse-card-body p-0">
                        <?php
                        $lq = "SELECT ll.*, u.name FROM login_logs ll JOIN users u ON ll.user_id=u.id WHERE u.role='student'";
                        $lp = [];
                        if ($flt_student) { $lq .= " AND ll.user_id=?"; $lp[]=$flt_student; }
                        if ($flt_date) { $lq .= " AND DATE(ll.login_time)=?"; $lp[]=$flt_date; }
                        $lq .= " ORDER BY ll.login_time DESC LIMIT 30";
                        $st = $pdo->prepare($lq); $st->execute($lp); $login_logs = $st->fetchAll();
                        ?>
                        <table class="modern-table mb-0">
                            <thead><tr><th>Time</th><th>Student</th><th>Duration</th></tr></thead>
                            <tbody>
                                <?php foreach ($login_logs as $l): ?>
                                <tr>
                                    <td><?php echo date('d M H:i', strtotime($l['login_time'])); ?></td>
                                    <td><?php echo sanitize($l['name']); ?></td>
                                    <td><?php echo $l['session_duration'] ? gmdate('H:i:s', $l['session_duration']) : '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($login_logs)): ?><tr><td colspan="3" class="text-center py-4 text-muted">No login logs.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-clipboard-check me-2"></i>Attendance Summary</h5></div>
                    <div class="muse-card-body p-0">
                        <?php
                        $aq = "SELECT u.name, COUNT(a.id) total, SUM(a.status='present') present, SUM(a.status='absent') absent, SUM(a.status='late') late FROM users u LEFT JOIN attendance a ON u.id=a.student_id WHERE u.role='student'";
                        $ap = [];
                        if ($flt_class) { $aq .= " AND u.id IN (SELECT student_id FROM student_enrollments WHERE class_id=?)"; $ap[]=$flt_class; }
                        if ($flt_student) { $aq .= " AND u.id=?"; $ap[]=$flt_student; }
                        $aq .= " GROUP BY u.id ORDER BY u.name";
                        $st = $pdo->prepare($aq); $st->execute($ap); $att_summary = $st->fetchAll();
                        ?>
                        <table class="modern-table mb-0">
                            <thead><tr><th>Student</th><th>Total</th><th>Pres</th><th>Abs</th><th>Late</th></tr></thead>
                            <tbody>
                                <?php foreach ($att_summary as $a): ?>
                                <tr>
                                    <td><strong><?php echo sanitize($a['name']); ?></strong></td>
                                    <td><?php echo $a['total']; ?></td>
                                    <td class="text-success"><?php echo $a['present']; ?></td>
                                    <td class="text-danger"><?php echo $a['absent']; ?></td>
                                    <td class="text-warning"><?php echo $a['late']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($att_summary)): ?><tr><td colspan="5" class="text-center py-4 text-muted">No data.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ============ FEEDBACK ============ -->
        <?php if ($active_tab === 'feedback'): ?>
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-chat-heart me-2"></i>Give Feedback</h5></div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Student <span class="text-danger">*</span></label>
                                <select class="form-select" name="student_id" required>
                                    <option value="">Select Student...</option>
                                    <?php foreach ($students as $s): ?>
                                    <option value="<?php echo $s['id']; ?>"><?php echo sanitize($s['name']); ?> (<?php echo sanitize($s['classes'] ?? 'No class'); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Feedback Type <span class="text-danger">*</span></label>
                                <div class="d-flex gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="fb_type" value="positive" id="fbPos" checked>
                                        <label class="form-check-label text-success" for="fbPos"><i class="bi bi-hand-thumbs-up"></i> Positive</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="fb_type" value="negative" id="fbNeg">
                                        <label class="form-check-label text-danger" for="fbNeg"><i class="bi bi-hand-thumbs-down"></i> Negative</label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <select class="form-select" name="category">
                                    <option value="">General</option>
                                    <option>Participation</option>
                                    <option>Homework</option>
                                    <option>Behavior</option>
                                    <option>Attendance</option>
                                    <option>Quiz Performance</option>
                                    <option>Teamwork</option>
                                    <option>Creativity</option>
                                    <option>Discipline</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Comment <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="comment" rows="3" required></textarea>
                            </div>
                            <button type="submit" name="save_feedback" class="btn btn-primary w-100"><i class="bi bi-send"></i> Save Feedback</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="muse-card">
                            <div class="muse-card-header"><h5 class="text-success"><i class="bi bi-hand-thumbs-up me-2"></i>Positive Feedback</h5></div>
                            <div class="muse-card-body p-0" style="max-height:480px;overflow-y:auto;">
                                <?php foreach ($feedback as $f): if ($f['type'] !== 'positive') continue; ?>
                                <div class="p-3 feedback-positive border-bottom">
                                    <div class="d-flex justify-content-between">
                                        <strong><?php echo sanitize($f['student_name']); ?></strong>
                                        <small class="text-muted"><?php echo date('d M', strtotime($f['created_at'])); ?></small>
                                    </div>
                                    <?php if ($f['category']): ?><span class="badge bg-success mb-1"><?php echo sanitize($f['category']); ?></span><?php endif; ?>
                                    <p class="mb-0 small text-muted"><?php echo sanitize($f['comment']); ?></p>
                                </div>
                                <?php endforeach; ?>
                                <?php if (!array_filter($feedback, fn($f)=>$f['type']==='positive')): ?>
                                <div class="text-center py-5 text-muted"><i class="bi bi-hand-thumbs-up display-4"></i><p class="mt-2">No positive feedback yet.</p></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="muse-card">
                            <div class="muse-card-header"><h5 class="text-danger"><i class="bi bi-hand-thumbs-down me-2"></i>Negative Feedback</h5></div>
                            <div class="muse-card-body p-0" style="max-height:480px;overflow-y:auto;">
                                <?php foreach ($feedback as $f): if ($f['type'] !== 'negative') continue; ?>
                                <div class="p-3 feedback-negative border-bottom">
                                    <div class="d-flex justify-content-between">
                                        <strong><?php echo sanitize($f['student_name']); ?></strong>
                                        <small class="text-muted"><?php echo date('d M', strtotime($f['created_at'])); ?></small>
                                    </div>
                                    <?php if ($f['category']): ?><span class="badge bg-danger mb-1"><?php echo sanitize($f['category']); ?></span><?php endif; ?>
                                    <p class="mb-0 small text-muted"><?php echo sanitize($f['comment']); ?></p>
                                </div>
                                <?php endforeach; ?>
                                <?php if (!array_filter($feedback, fn($f)=>$f['type']==='negative')): ?>
                                <div class="text-center py-5 text-muted"><i class="bi bi-hand-thumbs-down display-4"></i><p class="mt-2">No negative feedback yet.</p></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ============ AI TRACKER ============ -->
        <?php if ($active_tab === 'aitracker'): ?>
        <div class="muse-card mb-4">
            <div class="muse-card-body">
                <form method="GET" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="aitracker">
                    <div class="col-md-4">
                        <label class="form-label">Class</label>
                        <select class="form-select" name="ai_class" onchange="this.form.submit()">
                            <option value="">Select Class...</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo $ai_class==$c['id']?'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Student</label>
                        <select class="form-select" name="ai_student" onchange="this.form.submit()">
                            <option value="">Select Student...</option>
                            <?php foreach ($ai_students as $as): ?>
                            <option value="<?php echo $as['id']; ?>" <?php echo $ai_student==$as['id']?'selected':''; ?>><?php echo sanitize($as['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><button class="btn btn-primary w-100"><i class="bi bi-cpu"></i> Track</button></div>
                </form>
            </div>
        </div>

        <div class="row g-4">
            <!-- Class Average -->
            <div class="col-lg-5">
                <div class="muse-card mb-4">
                    <div class="muse-card-header"><h5><i class="bi bi-bar-chart me-2"></i>Class AI Averages</h5></div>
                    <div class="muse-card-body">
                        <?php if ($ai_class_avg): ?>
                        <div class="row text-center g-3">
                            <div class="col-md-4">
                                <div class="score-ring mx-auto">
                                    <canvas id="classEng" width="90" height="90"></canvas>
                                    <div class="ai-score"><?php echo round($ai_class_avg['eng']); ?></div>
                                </div>
                                <small class="text-muted">Engagement</small>
                            </div>
                            <div class="col-md-4">
                                <div class="score-ring mx-auto">
                                    <canvas id="classBeh" width="90" height="90"></canvas>
                                    <div class="ai-score"><?php echo round($ai_class_avg['beh']); ?></div>
                                </div>
                                <small class="text-muted">Behavior</small>
                            </div>
                            <div class="col-md-4">
                                <div class="score-ring mx-auto">
                                    <canvas id="classConf" width="90" height="90"></canvas>
                                    <div class="ai-score"><?php echo round($ai_class_avg['conf']); ?></div>
                                </div>
                                <small class="text-muted">Confidence</small>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5 text-muted"><i class="bi bi-cpu display-4"></i><p class="mt-2">Select a class to view AI averages.</p></div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($ai_student_info): ?>
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-person-badge me-2"></i><?php echo sanitize($ai_student_info['name']); ?></h5>
                        <span class="badge bg-primary"><?php echo sanitize($ai_student_info['student_id'] ?? 'Student'); ?></span>
                    </div>
                    <div class="muse-card-body p-0">
                        <?php if ($ai_student_data): ?>
                        <div class="p-3 border-bottom d-flex justify-content-between">
                            <span>Engagement</span><strong><?php echo round($ai_student_data['engagement_score']); ?>%</strong>
                        </div>
                        <div class="p-3 border-bottom d-flex justify-content-between">
                            <span>Behavior</span><strong><?php echo round($ai_student_data['behavior_score']); ?>%</strong>
                        </div>
                        <div class="p-3 border-bottom d-flex justify-content-between">
                            <span>Confidence</span><strong><?php echo round($ai_student_data['confidence_score']); ?>%</strong>
                        </div>
                        <div class="p-3 border-bottom d-flex justify-content-between">
                            <span>Participation</span><strong><?php echo $ai_student_data['participation_count']; ?> times</strong>
                        </div>
                        <?php if ($ai_student_data['ai_notes']): ?>
                        <div class="p-3"><small class="text-muted"><i class="bi bi-info-circle me-1"></i><?php echo sanitize($ai_student_data['ai_notes']); ?></small></div>
                        <?php endif; ?>
                        <?php else: ?>
                        <div class="text-center py-4 text-muted">No AI tracking data for this student yet.</div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Live AI Tracking -->
                <?php if ($ai_student): ?>
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-camera-video me-2"></i>Live AI Tracking</h5>
                        <span class="badge bg-secondary" id="trackState"><i class="bi bi-camera-video-off"></i> Off</span>
                    </div>
                    <div class="muse-card-body">
                        <div class="text-center py-3" id="trackPlaceholder">
                            <i class="bi bi-camera-video display-4 text-muted"></i>
                            <p class="mt-2 text-muted">Start camera or mic to track <strong><?php echo sanitize($ai_student_info['name'] ?? 'student'); ?></strong></p>
                        </div>
                        <div id="trackUI" class="d-none">
                            <video id="trackVideo" autoplay muted playsinline class="w-100 mb-3" style="max-height:260px;background:#000;border-radius:8px;"></video>
                            <div class="d-flex gap-2 mb-3">
                                <button class="btn btn-primary flex-fill" id="startFaceBtn" onclick="startAIFaceTrack()">
                                    <i class="bi bi-camera"></i> Start Face Tracking
                                </button>
                                <button class="btn btn-success flex-fill" id="startVoiceBtn" onclick="startAIVoiceTrack()">
                                    <i class="bi bi-mic"></i> Start Voice Tracking
                                </button>
                                <button class="btn btn-danger d-none flex-fill" id="stopTrackBtn" onclick="stopAITrack()">
                                    <i class="bi bi-stop"></i> Stop
                                </button>
                            </div>
                            <div id="trackResult" class="alert alert-info d-none"></div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Student Trend -->
            <div class="col-lg-7">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-graph-up me-2"></i>Student AI Trend</h5></div>
                    <div class="muse-card-body">
                        <?php if (!empty($ai_tracker)): ?>
                        <canvas id="trackerChart" height="120"></canvas>
                        <div class="table-responsive mt-3">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Date</th><th>Engagement</th><th>Behavior</th><th>Confidence</th><th>Participation</th></tr></thead>
                                <tbody>
                                    <?php foreach ($ai_tracker as $t): ?>
                                    <tr>
                                        <td><?php echo date('d M Y', strtotime($t['tracking_date'])); ?></td>
                                        <td><?php echo round($t['engagement_score']); ?>%</td>
                                        <td><?php echo round($t['behavior_score']); ?>%</td>
                                        <td><?php echo round($t['confidence_score']); ?>%</td>
                                        <td><?php echo $t['participation_count']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5 text-muted"><i class="bi bi-graph-up display-4"></i><p class="mt-2">Select a class and student to view AI tracking trends.</p></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ============ STUDENTS ============ -->
        <?php if ($active_tab === 'students'): ?>
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-person-plus me-2"></i>Add New Student</h5></div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <div class="mb-3"><label class="form-label">Student Name <span class="text-danger">*</span></label><input type="text" class="form-control" name="name" required></div>
                            <div class="mb-3"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" class="form-control" name="email" required></div>
                            <div class="mb-3"><label class="form-label">Password <span class="text-danger">*</span></label><input type="text" class="form-control" name="password" required></div>
                            <div class="mb-3"><label class="form-label">Student ID</label><input type="text" class="form-control" name="student_id" placeholder="e.g., STU123"></div>
<div class="mb-3">
                                <label class="form-label">Class <span class="text-danger">*</span></label>
                                <select class="form-select" name="class_id" required>
                                    <option value="">Select Class</option>
                                    <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- AI Biometric Capture (Face + Voice) -->
                            <hr>
                            <h6 class="d-flex align-items-center gap-2 text-primary"><i class="bi bi-camera-video"></i> AI Biometric Capture <span class="badge bg-info text-white" style="font-size:10px;">Optional</span></h6>
                            <p class="small text-muted">Capture the student's face and voice now so AI can auto-recognize them later.</p>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold"><i class="bi bi-person-bounding-box"></i> Face</label>
                                    <div class="border rounded p-2 text-center bg-dark" style="position:relative;height:150px;">
                                        <video id="faceVideo" autoplay muted playsinline class="w-100 h-100" style="object-fit:cover;display:none;border-radius:6px;"></video>
                                        <canvas id="faceCanvas" class="w-100 h-100" style="display:none;border-radius:6px;"></canvas>
                                        <div id="facePlaceholder" class="text-white-50 d-flex flex-column align-items-center justify-content-center h-100" style="font-size:.8rem;">
                                            <i class="bi bi-camera fs-2 mb-1"></i>No face captured
                                        </div>
                                    </div>
                                    <div class="d-flex gap-1 mt-1">
                                        <button type="button" class="btn btn-sm btn-primary flex-fill" id="faceStartBtn" onclick="startFaceCapture()"><i class="bi bi-camera"></i> Capture</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger flex-fill" id="faceClearBtn" onclick="clearFaceCapture()" style="display:none;"><i class="bi bi-x"></i> Clear</button>
                                    </div>
                                    <input type="hidden" name="face_descriptor" id="faceDescriptor">
                                    <input type="hidden" name="face_photo" id="facePhoto">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold"><i class="bi bi-mic"></i> Voice Sample</label>
                                    <div class="border rounded p-2 text-center" style="height:150px;background:#f8f9fc;">
                                        <div id="voicePlaceholder" class="text-muted d-flex flex-column align-items-center justify-content-center h-100" style="font-size:.8rem;">
                                            <i class="bi bi-mic fs-2 mb-1"></i>No voice recorded
                                        </div>
                                        <div id="voiceStatus" class="text-muted d-none align-items-center justify-content-center h-100" style="font-size:.8rem;">
                                            <div class="text-center">
                                                <div class="spinner-border spinner-border-sm text-primary mb-1"></div>
                                                <div>Recording <span id="voiceTimer">0</span>s</div>
                                                <div class="small">Ask student to speak</div>
                                            </div>
                                        </div>
                                        <div id="voiceDone" class="text-success d-none flex-column align-items-center justify-content-center h-100" style="font-size:.8rem;">
                                            <i class="bi bi-check-circle fs-2 mb-1"></i>Voice sample saved
                                        </div>
                                    </div>
                                    <div class="d-flex gap-1 mt-1">
                                        <button type="button" class="btn btn-sm btn-success flex-fill" id="voiceStartBtn" onclick="startVoiceCapture()"><i class="bi bi-mic"></i> Record</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger flex-fill" id="voiceClearBtn" onclick="clearVoiceCapture()" style="display:none;"><i class="bi bi-x"></i> Clear</button>
                                    </div>
                                    <input type="hidden" name="voice_audio" id="voiceAudio">
                                    <input type="hidden" name="voice_features" id="voiceFeatures">
                                </div>
                            </div>

                            <button type="submit" name="add_student" class="btn btn-primary w-100"><i class="bi bi-person-plus"></i> Add Student</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-people me-2"></i>Class Roster (<?php echo count($students); ?>)</h5></div>
                    <div class="muse-card-body p-0">
                        <div class="table-responsive">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Name</th><th>Email</th><th>Student ID</th><th>Class</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($students as $s): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($s['name']); ?></strong></td>
                                        <td><?php echo sanitize($s['email']); ?></td>
                                        <td><?php echo sanitize($s['student_id'] ?? '—'); ?></td>
                                        <td><?php echo sanitize($s['classes'] ?? 'No class'); ?></td>
                                        <td>
                                            <a href="ai_detection.php?student=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-primary" title="Register Biometrics"><i class="bi bi-camera"></i></a>
                                            <a href="?tab=feedback" class="btn btn-sm btn-outline-success" title="Give Feedback"><i class="bi bi-chat-heart"></i></a>
                                            <a href="?tab=aitracker&ai_student=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-info" title="AI Track"><i class="bi bi-cpu"></i></a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this student?')">
                                                <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>">
                                                <button type="submit" name="delete_student" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($students)): ?>
                                    <tr><td colspan="5" class="text-center py-5 text-muted">No students yet.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
</div>
        <?php endif; ?>

        <!-- ============ CLASS TOOLS ============ -->
        <?php if ($active_tab === 'tools'): ?>
        <?php
        $mood_logs = $pdo->prepare("SELECT m.*, c.class_name FROM student_mood_logs m LEFT JOIN classes c ON m.class_id=c.id WHERE m.teacher_id=? ORDER BY m.recorded_at DESC LIMIT 20");
        $mood_logs->execute([$_SESSION['user_id']]);
        $mood_logs = $mood_logs->fetchAll();
        ?>
        <div class="row g-4">
            <!-- Noise Detection Meter -->
            <div class="col-lg-4">
                <div class="muse-card h-100">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-volume-up me-2"></i>Noise Detection Meter</h5>
                        <span class="badge bg-secondary" id="noiseState"><i class="bi bi-mic-mute"></i> Mic Off</span>
                    </div>
                    <div class="muse-card-body text-center">
                        <div class="noise-value display-3 fw-bold" id="noiseValue">0</div>
                        <div class="text-muted mb-2">dB</div>
                        <div class="progress" style="height:22px;">
                            <div class="progress-bar" id="noiseFill" role="progressbar" style="width:0%;background:#34c38f;"></div>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mt-1 mb-3">
                            <span>0 dB</span><span>50 dB</span><span>100 dB</span>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">Threshold</label>
                                <input type="range" class="form-range" id="noiseThreshold" min="40" max="90" value="70">
                                <div class="small fw-bold" id="noiseThresholdVal">70 dB</div>
                            </div>
                            <div class="col-6 d-flex align-items-end">
                                <button class="btn btn-primary w-100" id="noiseStartBtn" onclick="startNoiseMonitor()"><i class="bi bi-mic"></i> Start</button>
                                <button class="btn btn-danger w-100 d-none" id="noiseStopBtn" onclick="stopNoiseMonitor()"><i class="bi bi-stop"></i> Stop</button>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-2">Uses your microphone to gauge classroom noise.</small>
                    </div>
                </div>
            </div>

            <!-- Countdown Timer -->
            <div class="col-lg-4">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-stopwatch me-2"></i>Activity Timer</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="display-3 fw-bold text-primary" id="timerDisplay">05:00</div>
                        <div class="text-muted mb-3">Countdown Timer</div>
                        <div class="row g-2 mb-3">
                            <div class="col-4">
                                <label class="form-label small">Min</label>
                                <input type="number" class="form-control form-control-sm text-center" id="timerMin" value="5" min="0" max="120">
                            </div>
                            <div class="col-4">
                                <label class="form-label small">Sec</label>
                                <input type="number" class="form-control form-control-sm text-center" id="timerSec" value="0" min="0" max="59">
                            </div>
                            <div class="col-4">
                                <label class="form-label small">Label</label>
                                <input type="text" class="form-control form-control-sm text-center" id="timerLabel" value="Activity" placeholder="Activity">
                            </div>
                        </div>
                        <div class="d-flex gap-2 justify-content-center">
                            <button class="btn btn-success" onclick="startTimer()"><i class="bi bi-play"></i> Start</button>
                            <button class="btn btn-warning" onclick="pauseTimer()"><i class="bi bi-pause"></i> Pause</button>
                            <button class="btn btn-danger" onclick="resetTimer()"><i class="bi bi-arrow-counterclockwise"></i></button>
                        </div>
                        <div class="alert alert-success mt-3 mb-0 d-none" id="timerAlert"><i class="bi bi-bell"></i> Time's up!</div>
                    </div>
                </div>
            </div>

            <!-- Mood Tracker -->
            <div class="col-lg-4">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-emoji-smile me-2"></i>Class Mood Tracker</h5></div>
                    <div class="muse-card-body">
                        <form method="POST" class="mb-3">
                            <div class="mb-2">
                                <label class="form-label small">Class</label>
                                <select class="form-select form-select-sm" name="mood_class">
                                    <option value="">Select Class</option>
                                    <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">How is the class feeling?</label>
                                <div class="d-flex gap-2 flex-wrap">
                                    <button type="button" class="btn btn-outline-success mood-btn" data-mood="happy" onclick="selectMood(this,'happy')"><i class="bi bi-emoji-smile"></i> Happy</button>
                                    <button type="button" class="btn btn-outline-secondary mood-btn" data-mood="neutral" onclick="selectMood(this,'neutral')"><i class="bi bi-emoji-neutral"></i> Neutral</button>
                                    <button type="button" class="btn btn-outline-warning mood-btn" data-mood="confused" onclick="selectMood(this,'confused')"><i class="bi bi-emoji-frown"></i> Confused</button>
                                    <button type="button" class="btn btn-outline-danger mood-btn" data-mood="sad" onclick="selectMood(this,'sad')"><i class="bi bi-emoji-dizzy"></i> Sad</button>
                                </div>
                                <input type="hidden" name="mood" id="moodInput" value="neutral">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">Mood Scale (1-5)</label>
                                <input type="range" class="form-range" name="mood_scale" id="moodScale" min="1" max="5" value="3">
                                <div class="d-flex justify-content-between small text-muted"><span>Low</span><span id="moodScaleVal">3</span><span>High</span></div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">Note</label>
                                <input type="text" class="form-control form-control-sm" name="mood_note" placeholder="e.g., Engaged in group activity">
                            </div>
                            <button type="submit" name="save_mood" class="btn btn-primary w-100"><i class="bi bi-pencil-square"></i> Record Mood</button>
                        </form>
                        <hr>
                        <h6 class="small"><i class="bi bi-clock-history me-1"></i>Recent Mood Logs</h6>
                        <div class="list-group list-group-flush" style="max-height:180px;overflow-y:auto;">
                            <?php foreach ($mood_logs as $m): ?>
                            <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                                <div>
                                    <?php
                                    $mood_icon = ['happy'=>'bi-emoji-smile text-success','neutral'=>'bi-emoji-neutral text-secondary','confused'=>'bi-emoji-frown text-warning','sad'=>'bi-emoji-dizzy text-danger'];
                                    $mi = $mood_icon[$m['mood']] ?? 'bi-emoji-neutral';
                                    ?>
                                    <i class="bi <?php echo $mi; ?> me-2"></i>
                                    <strong class="small"><?php echo ucfirst($m['mood']); ?></strong>
                                    <small class="text-muted"> (<?php echo $m['mood_scale']; ?>/5)</small>
                                    <small class="d-block text-muted"><?php echo $m['class_name'] ? sanitize($m['class_name']) : 'General'; ?> &bull; <?php echo date('d M H:i', strtotime($m['recorded_at'])); ?></small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php if (empty($mood_logs)): ?>
                            <div class="text-center py-4 text-muted"><i class="bi bi-emoji-smile display-4"></i><p class="mt-2 small">No mood recorded yet.</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // ===== Class Log presence buttons =====
    function setLogStatus(btn, status) {
        const row = btn.closest('tr');
        row.querySelectorAll('.log-status-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        row.querySelector('input[type="hidden"]').value = status;
    }
    function markAllLog(status) {
        document.querySelectorAll('input[type="hidden"][name^="status["]').forEach(inp => {
            inp.value = status;
            const row = inp.closest('tr');
            row.querySelectorAll('.log-status-btn').forEach(b => b.classList.remove('active'));
            const map = { present: 0, late: 1, absent: 2 };
            row.querySelectorAll('.log-status-btn')[map[status]].classList.add('active');
        });
    }

    // ===== Subject loader for class log =====
    const logClassIdEl = document.getElementById('logClassId');
        const activeBoardId = <?php echo json_encode($active_board_id); ?>;
        if (logClassIdEl && logClassIdEl.value) {
            const boardParam = activeBoardId ? '&board_id=' + activeBoardId : '';
            fetch('../teacher/get_subjects.php?class_id=' + logClassIdEl.value + boardParam)
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('logSubject');
                    sel.innerHTML = '<option value="">Select Subject</option>';
                    data.forEach(s => { sel.innerHTML += '<option value="' + s.id + '">' + s.subject_name + '</option>'; });
                });
        }
    </script>
    <?php if ($ai_class_avg): ?>
    <script>
    // Draw score rings
    function drawRing(canvasId, value, color) {
        const c = document.getElementById(canvasId);
        if (!c) return;
        const ctx = c.getContext('2d');
        ctx.clearRect(0,0,90,90);
        ctx.beginPath(); ctx.arc(45,45,38,0,2*Math.PI); ctx.strokeStyle='#e8ecf1'; ctx.lineWidth=8; ctx.stroke();
        ctx.beginPath(); ctx.arc(45,45,38,-Math.PI/2,(-Math.PI/2)+(value/100)*2*Math.PI); ctx.strokeStyle=color; ctx.lineWidth=8; ctx.lineCap='round'; ctx.stroke();
    }
    drawRing('classEng', <?php echo round($ai_class_avg['eng']); ?>, '#556ee6');
    drawRing('classBeh', <?php echo round($ai_class_avg['beh']); ?>, '#34c38f');
    drawRing('classConf', <?php echo round($ai_class_avg['conf']); ?>, '#f1b44c');
    </script>
    <?php endif; ?>
    <?php if (!empty($ai_tracker)): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
    const dates = <?php echo json_encode(array_map(fn($t)=>date('d M', strtotime($t['tracking_date'])), $ai_tracker)); ?>;
    new Chart(document.getElementById('trackerChart'), {
        type: 'line',
        data: {
            labels: dates,
            datasets: [
                { label: 'Engagement', data: <?php echo json_encode(array_map(fn($t)=>round($t['engagement_score']), $ai_tracker)); ?>, borderColor:'#556ee6', backgroundColor:'rgba(85,110,230,0.1)', fill:true, tension:0.3 },
                { label: 'Behavior', data: <?php echo json_encode(array_map(fn($t)=>round($t['behavior_score']), $ai_tracker)); ?>, borderColor:'#34c38f', tension:0.3 },
                { label: 'Confidence', data: <?php echo json_encode(array_map(fn($t)=>round($t['confidence_score']), $ai_tracker)); ?>, borderColor:'#f1b44c', tension:0.3 }
            ]
        },
        options: { responsive:true, plugins:{ legend:{ position:'bottom' } }, scales:{ y:{ min:0, max:100 } } }
    });
</script>
    <?php endif; ?>

    <script>
    // ===== Mood selection =====
    function selectMood(btn, mood) {
        document.getElementById('moodInput').value = mood;
        document.querySelectorAll('.mood-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
    }
    document.getElementById('moodScale')?.addEventListener('input', function() {
        document.getElementById('moodScaleVal').textContent = this.value;
    });

    // ===== Noise Monitor =====
    let noiseCtx, noiseStream, noiseInterval;
    function startNoiseMonitor() {
        if (!navigator.mediaDevices || !window.AudioContext) {
            alert('Audio not supported in this browser.');
            return;
        }
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                noiseStream = stream;
                noiseCtx = new (window.AudioContext || window.webkitAudioContext)();
                const source = noiseCtx.createMediaStreamSource(stream);
                const analyser = noiseCtx.createAnalyser();
                analyser.fftSize = 512;
                source.connect(analyser);
                document.getElementById('noiseState').innerHTML = '<i class="bi bi-mic"></i> Listening';
                document.getElementById('noiseState').className = 'badge bg-success';
                document.getElementById('noiseStartBtn').classList.add('d-none');
                document.getElementById('noiseStopBtn').classList.remove('d-none');
                const data = new Uint8Array(analyser.frequencyBinCount);
                noiseInterval = setInterval(() => {
                    analyser.getByteFrequencyData(data);
                    let sum = 0;
                    for (let i = 0; i < data.length; i++) sum += data[i];
                    const avg = sum / data.length;
                    const db = Math.min(100, Math.round((avg / 255) * 100));
                    updateNoiseUI(db);
                }, 300);
            })
            .catch(() => alert('Microphone access denied.'));
    }
    function updateNoiseUI(db) {
        document.getElementById('noiseValue').textContent = db;
        const fill = document.getElementById('noiseFill');
        fill.style.width = db + '%';
        const threshold = parseInt(document.getElementById('noiseThreshold').value);
        if (db >= threshold) {
            fill.style.background = '#f46a6a';
            document.getElementById('noiseValue').style.color = '#f46a6a';
        } else {
            fill.style.background = db > threshold - 20 ? '#f1b44c' : '#34c38f';
            document.getElementById('noiseValue').style.color = db > threshold - 20 ? '#f1b44c' : '#34c38f';
        }
    }
    function stopNoiseMonitor() {
        if (noiseInterval) clearInterval(noiseInterval);
        if (noiseStream) noiseStream.getTracks().forEach(t => t.stop());
        if (noiseCtx) noiseCtx.close();
        document.getElementById('noiseState').innerHTML = '<i class="bi bi-mic-mute"></i> Mic Off';
        document.getElementById('noiseState').className = 'badge bg-secondary';
        document.getElementById('noiseStartBtn').classList.remove('d-none');
        document.getElementById('noiseStopBtn').classList.add('d-none');
    }
    document.getElementById('noiseThreshold')?.addEventListener('input', function() {
        document.getElementById('noiseThresholdVal').textContent = this.value + ' dB';
    });

    // ===== Countdown Timer =====
    let timerInterval, timerRemaining = 300, timerRunning = false;
    function updateTimerDisplay() {
        const m = Math.floor(timerRemaining / 60).toString().padStart(2, '0');
        const s = (timerRemaining % 60).toString().padStart(2, '0');
        document.getElementById('timerDisplay').textContent = m + ':' + s;
    }
    function startTimer() {
        if (timerRunning) return;
        const min = parseInt(document.getElementById('timerMin').value) || 0;
        const sec = parseInt(document.getElementById('timerSec').value) || 0;
        timerRemaining = min * 60 + sec;
        if (timerRemaining <= 0) { alert('Enter a valid time.'); return; }
        timerRunning = true;
        document.getElementById('timerAlert').classList.add('d-none');
        updateTimerDisplay();
        timerInterval = setInterval(() => {
            timerRemaining--;
            updateTimerDisplay();
            if (timerRemaining <= 0) {
                clearInterval(timerInterval);
                timerRunning = false;
                document.getElementById('timerAlert').classList.remove('d-none');
                const label = document.getElementById('timerLabel').value || 'Activity';
                document.getElementById('timerAlert').innerHTML = '<i class="bi bi-bell"></i> ' + label + ' time is up!';
            }
        }, 1000);
    }
    function pauseTimer() {
        if (!timerRunning) return;
        clearInterval(timerInterval);
        timerRunning = false;
    }
function resetTimer() {
        clearInterval(timerInterval);
        timerRunning = false;
        timerRemaining = parseInt(document.getElementById('timerMin').value || 0) * 60 + parseInt(document.getElementById('timerSec').value || 0);
        updateTimerDisplay();
        document.getElementById('timerAlert').classList.add('d-none');
    }
    </script>

<script>
    // ===== AI Biometric Capture (Face + Voice) for Add Student =====
    // Face capture
    let faceStream = null;
    function startFaceCapture() {
        const video = document.getElementById('faceVideo');
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('Camera not supported in this browser.');
            return;
        }
        navigator.mediaDevices.getUserMedia({ video: { width: 320, height: 240, facingMode: 'user' } })
            .then(stream => {
                faceStream = stream;
                video.srcObject = stream;
                video.style.display = 'block';
                document.getElementById('facePlaceholder').style.display = 'none';
                const btn = document.getElementById('faceStartBtn');
                btn.innerHTML = '<i class="bi bi-camera"></i> Snap';
                btn.onclick = snapFace;
                btn.classList.replace('btn-primary', 'btn-success');
            })
            .catch(() => alert('Camera access denied.'));
    }
    function snapFace() {
        const video = document.getElementById('faceVideo');
        const canvas = document.getElementById('faceCanvas');
        canvas.width = video.videoWidth || 320;
        canvas.height = video.videoHeight || 240;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.style.display = 'block';
        video.style.display = 'none';
        if (faceStream) faceStream.getTracks().forEach(t => t.stop());
        faceStream = null;
        // Store base64 photo
        const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
        document.getElementById('facePhoto').value = dataUrl;
        // Store a simple mock descriptor (grayscale thumbnail mean) - placeholder for real embedding
        try {
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
            const desc = [];
            for (let i = 0; i < imageData.length; i += (imageData.length / 64) | 0) {
                desc.push(imageData[i]);
            }
            document.getElementById('faceDescriptor').value = JSON.stringify(desc.slice(0, 64));
        } catch (e) {
            document.getElementById('faceDescriptor').value = '[]';
        }
        const btn = document.getElementById('faceStartBtn');
        btn.innerHTML = '<i class="bi bi-camera"></i> Re-Capture';
        btn.onclick = startFaceCapture;
        btn.classList.replace('btn-success', 'btn-primary');
        document.getElementById('faceClearBtn').style.display = 'block';
    }
    function clearFaceCapture() {
        document.getElementById('facePhoto').value = '';
        document.getElementById('faceDescriptor').value = '';
        document.getElementById('faceVideo').style.display = 'none';
        document.getElementById('faceCanvas').style.display = 'none';
        document.getElementById('facePlaceholder').style.display = 'flex';
        const btn = document.getElementById('faceStartBtn');
        btn.innerHTML = '<i class="bi bi-camera"></i> Capture';
        btn.onclick = startFaceCapture;
        btn.classList.replace('btn-success', 'btn-primary');
        document.getElementById('faceClearBtn').style.display = 'none';
    }

    // Voice capture
    let mediaRecorder = null, voiceChunks = [], voiceStream = null, voiceTimerInt = null, voiceSeconds = 0;
    function startVoiceCapture() {
        if (!navigator.mediaDevices || !window.MediaRecorder) {
            alert('Voice recording not supported in this browser.');
            return;
        }
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                voiceStream = stream;
                mediaRecorder = new MediaRecorder(stream);
                voiceChunks = [];
                mediaRecorder.ondataavailable = e => { if (e.data.size > 0) voiceChunks.push(e.data); };
                mediaRecorder.onstop = () => {
                    const blob = new Blob(voiceChunks, { type: 'audio/webm' });
                    const reader = new FileReader();
                    reader.onloadend = () => {
                        document.getElementById('voiceAudio').value = reader.result;
                        // Simple placeholder voice features
                        document.getElementById('voiceFeatures').value = JSON.stringify([blob.size]);
                        document.getElementById('voicePlaceholder').style.display = 'none';
                        document.getElementById('voiceStatus').style.display = 'none';
                        document.getElementById('voiceDone').style.display = 'flex';
                        document.getElementById('voiceClearBtn').style.display = 'block';
                        const btn = document.getElementById('voiceStartBtn');
                        btn.innerHTML = '<i class="bi bi-mic"></i> Re-Record';
                    };
                    reader.readAsDataURL(blob);
                    if (voiceStream) voiceStream.getTracks().forEach(t => t.stop());
                    voiceStream = null;
                };
                mediaRecorder.start();
                voiceSeconds = 0;
                document.getElementById('voiceTimer').textContent = '0';
                document.getElementById('voicePlaceholder').style.display = 'none';
                document.getElementById('voiceDone').style.display = 'none';
                document.getElementById('voiceStatus').style.display = 'flex';
                voiceTimerInt = setInterval(() => {
                    voiceSeconds++;
                    document.getElementById('voiceTimer').textContent = voiceSeconds;
                    if (voiceSeconds >= 10) stopVoiceCapture();
                }, 1000);
                const btn = document.getElementById('voiceStartBtn');
                btn.innerHTML = '<i class="bi bi-stop"></i> Stop';
                btn.onclick = stopVoiceCapture;
                btn.classList.replace('btn-success', 'btn-danger');
            })
            .catch(() => alert('Microphone access denied.'));
    }
    function stopVoiceCapture() {
        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            mediaRecorder.stop();
        }
        if (voiceTimerInt) clearInterval(voiceTimerInt);
        const btn = document.getElementById('voiceStartBtn');
        btn.innerHTML = '<i class="bi bi-mic"></i> Re-Record';
        btn.onclick = startVoiceCapture;
        btn.classList.replace('btn-danger', 'btn-success');
    }
    function clearVoiceCapture() {
        document.getElementById('voiceAudio').value = '';
        document.getElementById('voiceFeatures').value = '';
        document.getElementById('voicePlaceholder').style.display = 'flex';
        document.getElementById('voiceStatus').style.display = 'none';
        document.getElementById('voiceDone').style.display = 'none';
        document.getElementById('voiceClearBtn').style.display = 'none';
        const btn = document.getElementById('voiceStartBtn');
        btn.innerHTML = '<i class="bi bi-mic"></i> Record';
        btn.onclick = startVoiceCapture;
        btn.classList.replace('btn-danger', 'btn-success');
    }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <script>
    // ===== AI Live Tracking =====
    let trackStream = null, trackInterval = null, trackModelsLoaded = false;
    const TRACK_MODEL_URL = 'https://cdn.jsdelivr.net/gh/justadudewhohacks/face-api.js@0.22.2/weights/';

    async function loadAIFaceModels() {
        if (trackModelsLoaded) return true;
        if (typeof faceapi === 'undefined') {
            alert('Face detection library not loaded. Check internet connection.');
            return false;
        }
        try {
            await Promise.all([
                faceapi.nets.tinyFaceDetector.loadFromUri(TRACK_MODEL_URL),
                faceapi.nets.faceLandmark68Net.loadFromUri(TRACK_MODEL_URL),
                faceapi.nets.faceRecognitionNet.loadFromUri(TRACK_MODEL_URL)
            ]);
            trackModelsLoaded = true;
            return true;
        } catch (e) {
            console.error('Model load failed:', e);
            return false;
        }
    }

    async function startAIFaceTrack() {
        const ok = await loadAIFaceModels();
        if (!ok) return;
        try {
            trackStream = await navigator.mediaDevices.getUserMedia({ video: true });
            const video = document.getElementById('trackVideo');
            video.srcObject = trackStream;
            document.getElementById('trackPlaceholder').classList.add('d-none');
            document.getElementById('trackUI').classList.remove('d-none');
            document.getElementById('startFaceBtn').classList.add('d-none');
            document.getElementById('startVoiceBtn').classList.add('d-none');
            document.getElementById('stopTrackBtn').classList.remove('d-none');
            document.getElementById('trackState').innerHTML = '<i class="bi bi-camera"></i> Face Tracking';
            document.getElementById('trackState').className = 'badge bg-success';

            trackInterval = setInterval(async () => {
                const detections = await faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions())
                    .withFaceLandmarks().withFaceDescriptors();
                const result = document.getElementById('trackResult');
                result.classList.remove('d-none', 'alert-info');
                if (detections.length > 0) {
                    result.classList.add('alert-success');
                    result.innerHTML = '<i class="bi bi-person-check me-1"></i> Face detected! Logging observation...';
                    fetch('ai_observation_log.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'log_observation',
                            student_id: <?php echo $ai_student; ?>,
                            class_id: <?php echo $ai_class; ?>,
                            subject_id: <?php echo $active_subject_id; ?>,
                            method: 'face',
                            confidence: 85,
                            note: 'Live tracking from AI Tracker tab'
                        })
                    }).then(() => {
                        result.innerHTML = '<i class="bi bi-check-circle me-1"></i> Observation logged!';
                    }).catch(() => {
                        result.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i> Detection OK, but logging failed.';
                    });
                } else {
                    result.classList.remove('alert-success');
                    result.classList.add('alert-warning');
                    result.innerHTML = '<i class="bi bi-person-x me-1"></i> No face detected in current frame.';
                }
            }, 2000);
        } catch (e) {
            alert('Camera access denied: ' + e.message);
        }
    }

    function startAIVoiceTrack() {
        if (!('webkitSpeechRecognition' in window) && !('SpeechRecognition' in window)) {
            alert('Voice recognition not supported. Use Chrome or Edge.');
            return;
        }
        document.getElementById('trackPlaceholder').classList.add('d-none');
        document.getElementById('trackUI').classList.remove('d-none');
        document.getElementById('startFaceBtn').classList.add('d-none');
        document.getElementById('startVoiceBtn').classList.add('d-none');
        document.getElementById('stopTrackBtn').classList.remove('d-none');
        document.getElementById('trackState').innerHTML = '<i class="bi bi-mic"></i> Voice Tracking';
        document.getElementById('trackState').className = 'badge bg-success';

        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        const recognition = new SR();
        recognition.continuous = true;
        recognition.interimResults = false;
        recognition.lang = 'en-US';

        recognition.onresult = (e) => {
            const transcript = e.results[e.results.length - 1][0].transcript;
            const result = document.getElementById('trackResult');
            result.classList.remove('d-none', 'alert-info', 'alert-warning');
            result.classList.add('alert-success');
            result.innerHTML = '<i class="bi bi-mic me-1"></i> Heard: "' + transcript + '" - Logging...';
            fetch('ai_observation_log.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'log_observation',
                    student_id: <?php echo $ai_student; ?>,
                    class_id: <?php echo $ai_class; ?>,
                    subject_id: <?php echo $active_subject_id; ?>,
                    method: 'voice',
                    confidence: 75,
                    note: 'Voice: ' + transcript.substring(0, 100)
                })
            }).then(() => {
                result.innerHTML = '<i class="bi bi-check-circle me-1"></i> Voice observation logged!';
            }).catch(() => {
                result.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i> Voice detected, but logging failed.';
            });
        };

        recognition.onerror = (e) => {
            const result = document.getElementById('trackResult');
            result.classList.remove('d-none');
            result.classList.add('alert-warning');
            result.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i> Voice error: ' + e.error;
        };

        recognition.start();
        window._aiTrackRecognition = recognition;
    }

    function stopAITrack() {
        if (trackInterval) clearInterval(trackInterval);
        if (trackStream) trackStream.getTracks().forEach(t => t.stop());
        if (window._aiTrackRecognition) {
            try { window._aiTrackRecognition.stop(); } catch(e) {}
        }
        document.getElementById('trackVideo').srcObject = null;
        document.getElementById('trackPlaceholder').classList.remove('d-none');
        document.getElementById('trackUI').classList.add('d-none');
        document.getElementById('startFaceBtn').classList.remove('d-none');
        document.getElementById('startVoiceBtn').classList.remove('d-none');
        document.getElementById('stopTrackBtn').classList.add('d-none');
        document.getElementById('trackResult').classList.add('d-none');
        document.getElementById('trackState').innerHTML = '<i class="bi bi-camera-video-off"></i> Off';
        document.getElementById('trackState').className = 'badge bg-secondary';
        trackStream = null;
        trackInterval = null;
    }
    </script>

    <?php include 'ai_tutor_widget.php'; ?>
</body>
</html>
