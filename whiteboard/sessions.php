<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$active_tab = sanitize($_GET['tab'] ?? 'plans');

// ============================================
// Handle Whiteboard Session Delete
// ============================================
$action = sanitize($_GET['action'] ?? '');
if ($action === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT image_path FROM whiteboard_sessions WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $_SESSION['user_id']]);
    $session = $stmt->fetch();
    if ($session && $session['image_path']) {
        $file_path = __DIR__ . '/../' . $session['image_path'];
        if (file_exists($file_path)) unlink($file_path);
    }
    $stmt = $pdo->prepare("DELETE FROM whiteboard_sessions WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $_SESSION['user_id']]);
    logActivity($_SESSION['user_id'], "Deleted whiteboard session #$id", 'whiteboard/sessions.php');
    header('Location: sessions.php?tab=boards&msg=deleted');
    exit();
}

// Handle reuse (copy session)
if ($action === 'reuse' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    header("Location: index.php?session=$id");
    exit();
}

// ============================================
// Handle Lesson Plan Create / Update
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_lesson_plan'])) {
    $plan_id = (int)($_POST['plan_id'] ?? 0);
    $title = sanitize($_POST['title']);
    $class_id = (int)($_POST['class_id'] ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $chapter_name = sanitize($_POST['chapter_name'] ?? '');
    $board_id = (int)($_POST['board_id'] ?? 0);
    $board = '';
    $board_name = '';
    if ($board_id) {
        $stmt = $pdo->prepare("SELECT board_code, board_name FROM educational_boards WHERE id = ?");
        $stmt->execute([$board_id]);
        $row = $stmt->fetch();
        $board = $row ? strtolower($row['board_code']) : '';
        $board_name = $row ? $row['board_name'] : '';
    }

    if (!$subject_id && $class_id && $subject_name) {
        $resolved_subject = resolveSubjectRecord($class_id, $subject_name, 0);
        $subject_id = $resolved_subject['id'];
        if (!$subject_name && $resolved_subject['subject_name']) {
            $subject_name = $resolved_subject['subject_name'];
        }
    } elseif ($subject_id && $class_id) {
        $resolved_subject = resolveSubjectRecord($class_id, $subject_name, $subject_id);
        if (!$resolved_subject['id']) {
            $error = 'Please select a valid subject for this class.';
        } else {
            $subject_id = $resolved_subject['id'];
            if (!$subject_name) {
                $subject_name = $resolved_subject['subject_name'];
            }
        }
    }

    if (!$error && $subject_id && $class_id && !teacherHasSubjectAccess($_SESSION['user_id'], $class_id, $subject_id)) {
        $error = 'You do not have access to this class and subject combination.';
    }

    $objectives = sanitize($_POST['objectives'] ?? '');
    $materials = sanitize($_POST['materials'] ?? '');
    $activities = sanitize($_POST['activities'] ?? '');
    $assessment = sanitize($_POST['assessment'] ?? '');

    if (!$error && !empty($title)) {
        if ($plan_id) {
            $stmt = $pdo->prepare("UPDATE lesson_plans SET title=?, class_id=?, subject_id=?, subject_name=?, chapter_id=?, chapter_name=?, board_id=?, board=?, board_name=?, objectives=?, materials=?, activities=?, assessment=? WHERE id=? AND teacher_id=?");
            $stmt->execute([$title, $class_id ?: null, $subject_id ?: null, $subject_name ?: null, $chapter_id ?: null, $chapter_name ?: null, $board_id ?: null, $board ?: null, $board_name ?: null, $objectives, $materials, $activities, $assessment, $plan_id, $_SESSION['user_id']]);
            $message = 'Lesson plan updated successfully!';
            logActivity($_SESSION['user_id'], "Updated lesson plan: $title", 'whiteboard/sessions.php');
        } else {
            $stmt = $pdo->prepare("INSERT INTO lesson_plans (teacher_id, title, class_id, subject_id, subject_name, chapter_id, chapter_name, board_id, board, board_name, objectives, materials, activities, assessment, file_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'created')");
            $stmt->execute([$_SESSION['user_id'], $title, $class_id ?: null, $subject_id ?: null, $subject_name ?: null, $chapter_id ?: null, $chapter_name ?: null, $board_id ?: null, $board ?: null, $board_name ?: null, $objectives, $materials, $activities, $assessment]);
            $message = 'Lesson plan created successfully!';
            logActivity($_SESSION['user_id'], "Created lesson plan: $title", 'whiteboard/sessions.php');
        }
        header('Location: sessions.php?tab=plans&msg=' . urlencode($message));
        exit();
    } elseif (!$error) {
        $error = 'Please enter a lesson plan title.';
    }
}

// ============================================
// Handle Lesson Plan File Upload
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_lesson_plan'])) {
    $title = sanitize($_POST['title']);
    $class_id = (int)($_POST['class_id'] ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $chapter_name = sanitize($_POST['chapter_name'] ?? '');
    $board_id = (int)($_POST['board_id'] ?? 0);
    $board = '';
    $board_name = '';
    if ($board_id) {
        $stmt = $pdo->prepare("SELECT board_code, board_name FROM educational_boards WHERE id = ?");
        $stmt->execute([$board_id]);
        $row = $stmt->fetch();
        $board = $row ? strtolower($row['board_code']) : '';
        $board_name = $row ? $row['board_name'] : '';
    }

    if (!empty($title) && isset($_FILES['plan_file']) && $_FILES['plan_file']['error'] === 0) {
        $file = $_FILES['plan_file'];
        $allowed = ['pdf', 'doc', 'docx', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            $error = 'Invalid file type for lesson plan. Allowed: ' . implode(', ', $allowed);
        } elseif ($file['size'] > 100 * 1024 * 1024) {
            $error = 'File size must be less than 100MB';
        } else {
            $upload_dir = UPLOAD_DIR . 'docs/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $filename = uniqid() . '_plan_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                $stmt = $pdo->prepare("INSERT INTO lesson_plans (teacher_id, title, class_id, subject_id, subject_name, chapter_id, chapter_name, board_id, board, board_name, file_path, file_type, file_size) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'uploaded', ?)");
                $stmt->execute([$_SESSION['user_id'], $title, $class_id ?: null, $subject_id ?: null, $subject_name ?: null, $chapter_id ?: null, $chapter_name ?: null, $board_id ?: null, $board ?: null, $board_name ?: null, 'uploads/docs/' . $filename, $file['size']]);
                $message = 'Lesson plan file uploaded successfully!';
                logActivity($_SESSION['user_id'], "Uploaded lesson plan: $title", 'whiteboard/sessions.php');
                header('Location: sessions.php?tab=plans&msg=' . urlencode($message));
                exit();
            } else {
                $error = 'Failed to upload lesson plan file.';
            }
        }
    } else {
        $error = 'Please provide a title and select a file to upload.';
    }
}

// ============================================
// Handle Lesson Plan Delete
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_lesson_plan'])) {
    $plan_id = (int)$_POST['plan_id'];
    $stmt = $pdo->prepare("SELECT * FROM lesson_plans WHERE id = ? AND teacher_id = ?");
    $stmt->execute([$plan_id, $_SESSION['user_id']]);
    $plan = $stmt->fetch();
    if ($plan) {
        if ($plan['file_path']) {
            $file_path = __DIR__ . '/../' . $plan['file_path'];
            if (file_exists($file_path)) unlink($file_path);
        }
        $stmt = $pdo->prepare("DELETE FROM lesson_plans WHERE id = ?");
        $stmt->execute([$plan_id]);
        $message = 'Lesson plan deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted lesson plan: {$plan['title']}", 'whiteboard/sessions.php');
    }
}

// ============================================
// Handle Library Content Upload (school library)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_content'])) {
$class_id = (int)$_POST['class_id'];
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $chapter_name = sanitize($_POST['chapter_name'] ?? '');
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $file_type = sanitize($_POST['file_type']);
    $external_url = sanitize($_POST['external_url']);

    if (!empty($title) && !empty($class_id) && !empty($subject_name)) {
        $file_path = null;
        $file_size = 0;

// Handle text content (stored in description)
        if ($file_type === 'text') {
            $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, subject_name, chapter_id, chapter_name, title, description, file_type, uploaded_by) VALUES (?,?,?,?,?,?,?,'text',?)");
            $stmt->execute([$class_id, $subject_id ?: null, $subject_name, $chapter_id ?: null, $chapter_name ?: null, $title, $description, $_SESSION['user_id']]);
            $message = 'Text content added to library!';
            logActivity($_SESSION['user_id'], "Uploaded text content: $title", 'whiteboard/sessions.php');
            header('Location: sessions.php?tab=library&msg=' . urlencode($message));
            exit();
        }

        // Handle 3D model (external URL)
        if ($file_type === '3d') {
            $url = filter_var($external_url, FILTER_VALIDATE_URL) ? $external_url : 'https://' . $external_url;
            $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, subject_name, chapter_id, chapter_name, title, description, file_type, external_url, uploaded_by, is_3d_model) VALUES (?,?,?,?,?,?,?,'3d',?,?,1)");
            $stmt->execute([$class_id, $subject_id ?: null, $subject_name, $chapter_id ?: null, $chapter_name ?: null, $title, $description, $url, $_SESSION['user_id']]);
            $message = '3D model added to library!';
            logActivity($_SESSION['user_id'], "Uploaded 3D content: $title", 'whiteboard/sessions.php');
            header('Location: sessions.php?tab=library&msg=' . urlencode($message));
            exit();
        }

        // Handle file upload
        if ($file_type !== 'link' && isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
            $file = $_FILES['file'];
            $allowed_types = [
                'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                'video' => ['mp4', 'webm', 'ogg', 'mov'],
                'audio' => ['mp3', 'wav', 'ogg', 'm4a', 'aac'],
                'pdf' => ['pdf'],
                'doc' => ['doc', 'docx', 'txt']
            ];
            
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed_exts = $allowed_types[$file_type] ?? [];
            
            if (!in_array($ext, $allowed_exts)) {
                $error = "Invalid file type for $file_type. Allowed: " . implode(', ', $allowed_exts);
            } elseif ($file['size'] > 100 * 1024 * 1024) {
                $error = 'File size must be less than 100MB';
            } else {
                $upload_dir = UPLOAD_DIR . $file_type . 's/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                
                $filename = uniqid() . '_' . time() . '.' . $ext;
                $destination = $upload_dir . $filename;
                
                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    $file_path = "uploads/$file_type" . "s/" . $filename;
                    $file_size = $file['size'];
                } else {
                    $error = 'Failed to upload file';
                }
            }
        } elseif ($file_type === 'link' && !empty($external_url)) {
            $external_url = filter_var($external_url, FILTER_VALIDATE_URL) ? $external_url : 'https://' . $external_url;
        } elseif ($file_type !== 'link') {
            $error = 'Please select a file to upload';
        }

if (empty($error)) {
            $stmt = $pdo->prepare("
                INSERT INTO content (class_id, subject_id, subject_name, chapter_id, chapter_name, title, description, file_path, file_type, external_url, file_size, uploaded_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$class_id, $subject_id ?: null, $subject_name, $chapter_id ?: null, $chapter_name ?: null, $title, $description, $file_path, $file_type, $external_url, $file_size, $_SESSION['user_id']]);
            $message = 'Content uploaded to library successfully!';
            logActivity($_SESSION['user_id'], "Teacher uploaded library content: $title", 'whiteboard/sessions.php');
            header('Location: sessions.php?tab=library&msg=' . urlencode($message));
            exit();
        }
    } else {
        $error = 'Please fill in all required fields';
    }
}

// ============================================
// Handle Library Content Edit (rename lesson / title)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_content'])) {
    $id = (int)$_POST['content_id'];
    $new_title = sanitize($_POST['title'] ?? '');
    $new_description = sanitize($_POST['description'] ?? '');
    $new_class_id = (int)($_POST['class_id'] ?? 0);
    $new_subject_id = (int)($_POST['subject_id'] ?? 0);
    $new_subject_name = sanitize($_POST['subject_name'] ?? '');
    $new_chapter_id = (int)($_POST['chapter_id'] ?? 0);

if (!empty($new_title)) {
        // Verify ownership and get existing row
        $stmt = $pdo->prepare("SELECT * FROM content WHERE id = ? AND uploaded_by = ?");
        $stmt->execute([$id, $_SESSION['user_id']]);
        $existing = $stmt->fetch();
        if ($existing) {
            $final_class = $new_class_id ?: (int)$existing['class_id'];
            $final_subject = $new_subject_id ?: (int)$existing['subject_id'];
            $final_subject_name = $new_subject_name ?: $existing['subject_name'];
            $final_chapter = $new_chapter_id ?: ($existing['chapter_id'] ? (int)$existing['chapter_id'] : null);
            // Derive chapter_name from the selected chapter
            $final_chapter_name = $existing['chapter_name'] ?? '';
            if ($new_chapter_id) {
                $stmt2 = $pdo->prepare("SELECT chapter_name FROM chapters WHERE id = ?");
                $stmt2->execute([$new_chapter_id]);
                $ch_row = $stmt2->fetch();
                if ($ch_row) $final_chapter_name = $ch_row['chapter_name'];
            }
            $stmt = $pdo->prepare("UPDATE content SET title=?, description=?, class_id=?, subject_id=?, subject_name=?, chapter_id=?, chapter_name=? WHERE id=? AND uploaded_by=?");
            $stmt->execute([$new_title, $new_description, $final_class, $final_subject, $final_subject_name, $final_chapter, $final_chapter_name, $id, $_SESSION['user_id']]);
            $message = 'Library content updated successfully!';
            logActivity($_SESSION['user_id'], "Edited library content #$id: $new_title", 'whiteboard/sessions.php');
        }
    } else {
        $error = 'Lesson/Title name cannot be empty.';
    }
}

// ============================================
// Handle Library Content Delete
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_content'])) {
    $id = (int)$_POST['content_id'];
    $stmt = $pdo->prepare("SELECT * FROM content WHERE id = ? AND uploaded_by = ?");
    $stmt->execute([$id, $_SESSION['user_id']]);
    if ($stmt->fetch()) {
        $stmt = $pdo->prepare("DELETE FROM content WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Library content deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted library content #$id", 'whiteboard/sessions.php');
    }
}

// ============================================
// Load data for all tabs
// ============================================
$message = isset($_GET['msg']) ? sanitize($_GET['msg']) : $message;

// All whiteboard sessions for this teacher
$stmt = $pdo->prepare("
    SELECT ws.*, c.class_name, s.subject_name, ch.chapter_name,
        (SELECT COUNT(*) FROM whiteboard_pages wp WHERE wp.session_id = ws.id) as page_count
    FROM whiteboard_sessions ws
    LEFT JOIN classes c ON ws.class_id = c.id
    LEFT JOIN subjects s ON ws.subject_id = s.id
    LEFT JOIN chapters ch ON ws.chapter_id = ch.id
    WHERE ws.user_id = ?
    ORDER BY ws.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$sessions = $stmt->fetchAll();

// Lesson plans for this teacher
$stmt = $pdo->prepare("
    SELECT lp.*, c.class_name, s.subject_name as lookup_subject_name, COALESCE(NULLIF(lp.subject_name,''), s.subject_name) as subject_name, ch.chapter_name
    FROM lesson_plans lp
    LEFT JOIN classes c ON lp.class_id = c.id
    LEFT JOIN subjects s ON lp.subject_id = s.id
    LEFT JOIN chapters ch ON lp.chapter_id = ch.id
    WHERE lp.teacher_id = ?
    ORDER BY lp.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$lesson_plans = $stmt->fetchAll();

// Library content uploaded by this teacher
$stmt = $pdo->prepare("
    SELECT c.*, cl.class_name, s.subject_name as lookup_subject_name, COALESCE(NULLIF(c.subject_name,''), s.subject_name) as subject_name, ch.chapter_name
    FROM content c
    LEFT JOIN classes cl ON c.class_id = cl.id
    LEFT JOIN subjects s ON c.subject_id = s.id
    LEFT JOIN chapters ch ON c.chapter_id = ch.id
    WHERE c.uploaded_by = ?
    ORDER BY c.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$library_content = $stmt->fetchAll();

// Classes and subjects for selectors
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();
$stmt = $pdo->query("SELECT * FROM subjects ORDER BY subject_name");
$all_subjects = $stmt->fetchAll();
$stmt = $pdo->query("SELECT * FROM chapters ORDER BY chapter_name");
$chapters = $stmt->fetchAll();

// Load lesson plan formats for AI generation
$stmt = $pdo->query("SELECT * FROM lesson_plan_formats ORDER BY created_at DESC");
$plan_formats = $stmt->fetchAll();

// Editing an existing lesson plan
$editing_plan = null;
if (isset($_GET['edit']) && (int)$_GET['edit']) {
    $edit_id = (int)$_GET['edit'];
    foreach ($lesson_plans as $lp) {
        if ($lp['id'] === $edit_id && $lp['file_type'] === 'created') {
            $editing_plan = $lp;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lesson Plans & Library - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
<style>
        .plan-upload-drop {
            border: 2px dashed #c0c4cc;
            border-radius: 10px;
            padding: 24px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            background: #f8f9fc;
        }
        .plan-upload-drop:hover { border-color: var(--primary); background: var(--primary-light); }
        .file-type-badge { font-size: 0.7rem; }
        .tab-content { margin-top: 20px; }

        /* ===== Fix active tab text contrast ===== */
        .nav-tabs .nav-link {
            color: #556ee6;
            font-weight: 600;
        }
        .nav-tabs .nav-link:hover {
            color: #4a5fd9;
        }
        .nav-tabs .nav-link.active {
            color: #ffffff;
            background: var(--primary);
            border-color: var(--primary);
        }
        .nav-tabs .nav-link.active .badge {
            background: #ffffff !important;
            color: var(--primary) !important;
        }

        /* ===== Fix selected dropdown option contrast ===== */
        .form-select:focus option:checked,
        .form-select option:checked,
        .form-control option:checked {
            background: var(--primary);
            color: #ffffff;
        }

        /* ===== Fix text selection highlight ===== */
        ::selection {
            background: var(--primary);
            color: #ffffff;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
<a class="navbar-brand" href="../teacher/select_session.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <span class="navbar-text text-white-50"><i class="bi bi-journal-bookmark"></i> Lesson Plans & Library</span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <span class="text-white-50 d-none d-md-inline me-2"><?php echo sanitize($_SESSION['user_name']); ?></span>
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-palette"></i> Whiteboard</a>
                <a href="../teacher/select_session.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-journal-bookmark me-2"></i>Lesson Plans & School Library</h2>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i><?php echo $message; ?>
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?>
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Tabs -->
        <ul class="nav nav-tabs" id="hubTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link <?php echo $active_tab === 'plans' ? 'active' : ''; ?>" data-bs-toggle="tab" href="#tab-plans" role="tab">
                    <i class="bi bi-journal-text me-1"></i> Lesson Plans <span class="badge badge-pill bg-primary text-white ms-1"><?php echo count($lesson_plans); ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $active_tab === 'library' ? 'active' : ''; ?>" data-bs-toggle="tab" href="#tab-library" role="tab">
                    <i class="bi bi-collection me-1"></i> Library Content <span class="badge badge-pill bg-primary text-white ms-1"><?php echo count($library_content); ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $active_tab === 'boards' ? 'active' : ''; ?>" data-bs-toggle="tab" href="#tab-boards" role="tab">
                    <i class="bi bi-clock-history me-1"></i> My Boards <span class="badge badge-pill bg-primary text-white ms-1"><?php echo count($sessions); ?></span>
                </a>
            </li>
        </ul>

        <div class="tab-content" id="hubTabContent">

            <!-- ============ TAB: LESSON PLANS ============ -->
            <div class="tab-pane fade <?php echo $active_tab === 'plans' ? 'show active' : ''; ?>" id="tab-plans" role="tabpanel">
                <div class="row g-4">
                    <!-- Create / Upload Plan Form -->
                    <div class="col-lg-4">
                        <div class="muse-card mb-4">
                            <div class="muse-card-header">
                                <h5><i class="bi bi-plus-circle me-2"></i><?php echo $editing_plan ? 'Edit' : 'Create'; ?> Lesson Plan</h5>
                            </div>
                            <div class="muse-card-body">
                                <form id="lessonPlanForm" method="POST" enctype="multipart/form-data">
                                    <?php if ($editing_plan): ?>
                                    <input type="hidden" name="plan_id" value="<?php echo (int)$editing_plan['id']; ?>">
                                    <?php endif; ?>
                                    <div class="mb-3">
                                        <label class="form-label">Plan Title <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="title" id="planTitle" value="<?php echo $editing_plan ? sanitize($editing_plan['title']) : ''; ?>" placeholder="e.g., Chapter 1 - Introduction" required>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label">Class</label>
                                            <select class="form-select" name="class_id" id="planClass">
                                                <option value="">Class</option>
                                                <?php foreach ($classes as $c): ?>
                                                <option value="<?php echo (int)$c['id']; ?>" <?php echo $editing_plan && $editing_plan['class_id'] == $c['id'] ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Subject <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="subject_name" id="planSubject" value="<?php echo $editing_plan ? sanitize($editing_plan['subject_name'] ?? '') : ''; ?>" placeholder="e.g., Mathematics (CBSE)" required>
                                            <input type="hidden" name="subject_id" id="planSubjectId" value="<?php echo $editing_plan ? (int)($editing_plan['subject_id'] ?? 0) : 0; ?>">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Board (for AI-aligned content)</label>
                                        <select class="form-select" name="board_id" id="planBoard">
                                            <option value="">Select Board</option>
                                            <?php
                                            $stmt = $pdo->query("SELECT * FROM educational_boards ORDER BY board_name");
                                            $boards_list = $stmt->fetchAll();
                                            foreach ($boards_list as $b):
                                            ?>
                                            <option value="<?php echo $b['id']; ?>" <?php echo $editing_plan && isset($editing_plan['board_id']) && $editing_plan['board_id'] == $b['id'] ? 'selected':''; ?>><?php echo sanitize($b['board_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">AI will fetch board-specific resources for lesson planning.</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Chapter</label>
                                        <input type="text" class="form-control" name="chapter_name" id="planChapter" value="<?php echo $editing_plan ? sanitize($editing_plan['chapter_name']) : ''; ?>" placeholder="e.g., Chapter 1 - Fractions">
                                        <input type="hidden" name="chapter_id" id="planChapterId" value="<?php echo $editing_plan ? ($editing_plan['chapter_id'] ?? 0) : 0; ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Learning Objectives</label>
                                        <textarea class="form-control" name="objectives" rows="2" placeholder="What students will learn..."><?php echo $editing_plan ? sanitize($editing_plan['objectives']) : ''; ?></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Materials Needed</label>
                                        <textarea class="form-control" name="materials" rows="2" placeholder="Books, worksheets, equipment..."><?php echo $editing_plan ? sanitize($editing_plan['materials']) : ''; ?></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Activities</label>
                                        <textarea class="form-control" name="activities" rows="2" placeholder="Step-by-step activities..."><?php echo $editing_plan ? sanitize($editing_plan['activities']) : ''; ?></textarea>
                                    </div>
<div class="mb-3">
                                        <label class="form-label">Assessment</label>
                                        <textarea class="form-control" name="assessment" rows="2" placeholder="How learning will be assessed..."><?php echo $editing_plan ? sanitize($editing_plan['assessment']) : ''; ?></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label"><i class="bi bi-file-earmark-text me-1"></i>AI Format Template</label>
                                        <select class="form-select" id="aiFormatSelect">
                                            <option value="0">Standard (Built-in)</option>
                                            <?php foreach ($plan_formats as $pf): ?>
                                            <option value="<?php echo $pf['id']; ?>"><?php echo sanitize($pf['format_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">The AI generates the plan following this format.<br>
                                        <a href="lesson_formats.php" target="_blank" class="text-primary"><i class="bi bi-plus-circle"></i> Manage / Upload Formats</a></small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label"><i class="bi bi-chat-left-text me-1"></i>AI Instructions</label>
                                        <textarea class="form-control" id="aiInstructions" rows="2" placeholder="e.g., Add 2 examples, include a homework section, use simple language..."></textarea>
                                        <small class="text-muted">Optional instructions for the AI.</small>
                                    </div>
                                    <button type="button" class="btn btn-info w-100 mb-2" onclick="aiGeneratePlan(event)" title="Generate lesson plan content with AI (Template-based)">
                                        <i class="bi bi-stars"></i> AI Generate Plan (Built-in)
                                    </button>
                                    <button type="button" class="btn btn-success w-100 mb-2" onclick="aiGeneratePlanFree(event)" title="Generate lesson plan with Free AI (Gemini/Hugging Face)">
                                        <i class="bi bi-robot"></i> Free AI Generate Plan
                                    </button>
                                    <button type="button" class="btn btn-warning w-100 mb-2" onclick="aiGeneratePlanAPI(event)" title="Generate lesson plan via Python AI API">
                                        <i class="bi bi-cpu"></i> AI Generate Plan (Python API)
                                    </button>
                                    <button type="button" class="btn btn-dark w-100 mb-2" onclick="openQuizModal()" title="Generate a quiz with AI">
                                        <i class="bi bi-question-circle"></i> AI Generate Quiz
                                    </button>

                                    <!-- AI Resources Preview -->
                                    <div id="aiResourcePreview" class="mt-3" style="display:none;">
                                        <div class="card border-0 shadow-sm">
                                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                                <strong class="mb-0">Suggested Resources</strong>
                                                <small id="aiResourceCount" class="text-muted">0</small>
                                            </div>
                                            <div class="card-body" id="aiResourceList" style="max-height:320px;overflow:auto;"></div>
                                        </div>
                                    </div>

                                    <!-- AI Quiz Generator Modal -->
                                    <div class="modal fade" id="quizModal" tabindex="-1">
                                        <div class="modal-dialog modal-xl modal-dialog-scrollable">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title"><i class="bi bi-question-circle me-2"></i>AI Quiz Generator</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="alert alert-info py-2 mb-3"><i class="bi bi-journal-text me-1"></i>Questions are generated from the current lesson plan topic, objectives, activities, materials, and assessment.</div>
                                                    <div id="quizApiError" class="alert alert-danger" style="display:none;"></div>
                                                    <div id="quizLoading" class="text-center py-3" style="display:none;">
                                                        <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Generating...</span></div>
                                                        <p class="mt-2 text-muted">Generating quiz via AI...</p>
                                                    </div>
                                                    <div id="quizConfig">
                                                        <div class="row g-3 mb-4">
                                                            <div class="col-md-4">
                                                                <label class="form-label">Quiz Topic</label>
                                                                <input type="text" class="form-control" id="quizTopic" placeholder="e.g., Fractions">
                                                                <small class="text-muted">Defaults to lesson plan title.</small>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label">Class</label>
                                                                <select class="form-select" id="quizClass">
                                                                    <option value="">Select Class</option>
                                                                    <?php foreach ($classes as $c): ?>
                                                                    <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label">Subject</label>
                                                                <input type="text" class="form-control" id="quizSubject" placeholder="e.g., Mathematics">
                                                                <input type="hidden" id="quizSubjectId" value="0">
                                                            </div>
                                                            <div class="col-md-2">
                                                                <label class="form-label">Questions</label>
                                                                <select class="form-select" id="quizNumQuestions">
                                                                    <option value="5">5</option>
                                                                    <option value="10" selected>10</option>
                                                                    <option value="15">15</option>
                                                                    <option value="20">20</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="row g-3 mb-3">
                                                            <div class="col-md-4">
                                                                <label class="form-label">Board</label>
                                                                <select class="form-select" id="quizBoard">
                                                                    <option value="general">General</option>
                                                                    <?php foreach ($boards_list as $qb): ?>
                                                                    <option value="<?php echo (int)$qb['id']; ?>"><?php echo sanitize($qb['board_name']); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label class="form-label">Chapter</label>
                                                                <input type="text" class="form-control" id="quizChapter" placeholder="e.g., Chapter 1">
                                                                <input type="hidden" id="quizChapterId" value="0">
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label class="form-label">Quiz Title</label>
                                                                <input type="text" class="form-control" id="quizTitle" placeholder="e.g., Chapter 1 Quiz">
                                                                <input type="hidden" id="quizBoardId" value="0">
                                                                <input type="hidden" id="quizLessonPlanId" value="0">
                                                            </div>
                                                        </div>
                                                        <button type="button" class="btn btn-dark w-100" onclick="generateQuiz(event)">
                                                            <i class="bi bi-stars me-1"></i> Generate Quiz with AI
                                                        </button>
                                                    </div>
                                                    <div id="quizResults" style="display:none;">
                                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                                            <h6 class="mb-0"><i class="bi bi-check-square me-1"></i> Generated Questions</h6>
                                                            <span class="badge bg-primary" id="quizQCount">0 questions</span>
                                                        </div>
                                                        <div id="quizQuestionsList"></div>
                                                        <div class="mt-3 d-flex gap-2 justify-content-end">
                                                            <button type="button" class="btn btn-secondary" onclick="closeQuizModal()">Cancel</button>
                                                            <button type="button" class="btn btn-primary" onclick="saveGeneratedQuiz()">
                                                                <i class="bi bi-save me-1"></i> Save Quiz
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Quiz Save Confirmation Modal -->
                                    <div class="modal fade" id="quizSavedModal" tabindex="-1">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Quiz Saved</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body text-center">
                                                    <i class="bi bi-check-circle-fill text-success display-4"></i>
                                                    <p class="mt-2" id="quizSavedMsg">Quiz has been saved successfully!</p>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <button type="submit" name="save_lesson_plan" class="btn btn-primary w-100">
                                        <i class="bi bi-save"></i> <?php echo $editing_plan ? 'Update Plan' : 'Save Plan'; ?>
                                    </button>
                                    <?php if ($editing_plan): ?>
                                    <a href="sessions.php?tab=plans" class="btn btn-outline-secondary w-100 mt-2"><i class="bi bi-x-circle"></i> Cancel Edit</a>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>

                        <!-- Upload Plan File -->
                        <div class="muse-card">
                            <div class="muse-card-header">
                                <h5><i class="bi bi-cloud-arrow-up me-2"></i>Upload Plan File</h5>
                            </div>
                            <div class="muse-card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label">Title <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="title" placeholder="e.g., Week 3 Lesson Plan PDF" required>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <select class="form-select" name="class_id">
                                                <option value="">Class</option>
                                                <?php foreach ($classes as $c): ?>
                                                <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <select class="form-select" name="subject_id">
                                                <option value="">Subject</option>
                                                <?php foreach ($all_subjects as $s): ?>
                                                <option value="<?php echo $s['id']; ?>"><?php echo sanitize($s['subject_name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
<div class="mb-3">
                                        <label class="form-label">Chapter</label>
                                        <input type="text" class="form-control" name="chapter_name" placeholder="e.g., Chapter 1 - Fractions">
                                        <input type="hidden" name="chapter_id" value="0">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Plan File (PDF/DOC/Image) <span class="text-danger">*</span></label>
                                        <div class="plan-upload-drop" onclick="document.getElementById('planFileInput').click()">
                                            <i class="bi bi-cloud-arrow-up display-5 text-muted"></i>
                                            <p class="mb-1 mt-2 small text-muted">Click to choose a file</p>
                                            <small class="text-muted">PDF, DOC, DOCX, TXT, JPG, PNG (max 100MB)</small>
                                        </div>
                                        <input type="file" class="d-none" name="plan_file" id="planFileInput" accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png,.gif,.webp">
                                    </div>
                                    <button type="submit" name="upload_lesson_plan" class="btn btn-success w-100">
                                        <i class="bi bi-upload"></i> Upload Plan
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Lesson Plans List -->
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="bi bi-journal-text me-2"></i>My Lesson Plans (<?php echo count($lesson_plans); ?>)</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0 modern-table">
                                        <thead>
                                            <tr><th>Title</th><th>Class</th><th>Subject</th><th>Type</th><th>Date</th><th>Actions</th></tr>
                                        </thead>
<?php $plan_modals = ''; ?>
                                        <tbody>
                                            <?php foreach ($lesson_plans as $lp): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo sanitize($lp['title']); ?></strong>
                                                    <?php if ($lp['chapter_name']): ?>
                                                    <small class="d-block text-muted"><i class="bi bi-list-ul"></i> <?php echo sanitize($lp['chapter_name']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo $lp['class_name'] ? sanitize($lp['class_name']) : '<span class="text-muted">—</span>'; ?></td>
                                                <td><?php echo $lp['subject_name'] ? sanitize($lp['subject_name']) : '<span class="text-muted">—</span>'; ?></td>
                                                <td>
                                                    <?php if ($lp['file_type'] === 'uploaded'): ?>
                                                    <span class="badge bg-info file-type-badge"><i class="bi bi-paperclip"></i> File</span>
                                                    <?php else: ?>
                                                    <span class="badge bg-primary file-type-badge"><i class="bi bi-pencil-square"></i> Created</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-muted small"><?php echo date('d M Y', strtotime($lp['created_at'])); ?></td>
                                                <td>
                                                    <div class="d-flex gap-1">
                                                        <?php if ($lp['file_path']): ?>
                                                        <a href="../<?php echo $lp['file_path']; ?>" target="_blank" class="btn btn-sm btn-outline-info" title="Open File"><i class="bi bi-eye"></i></a>
                                                        <?php else: ?>
                                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#viewPlanModal<?php echo $lp['id']; ?>" title="View Plan"><i class="bi bi-eye"></i></button>
                                                        <?php endif; ?>
                                                        <?php if ($lp['file_type'] === 'created'): ?>
                                                        <a href="sessions.php?tab=plans&edit=<?php echo $lp['id']; ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
                                                        <?php endif; ?>
                                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this lesson plan?')">
                                                            <input type="hidden" name="plan_id" value="<?php echo $lp['id']; ?>">
                                                            <button type="submit" name="delete_lesson_plan" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>

<?php
                                            if ($lp['file_type'] === 'created') {
                                                ob_start();
                                                ?>
                                                <div class="modal fade" id="viewPlanModal<?php echo $lp['id']; ?>" tabindex="-1">
                                                    <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title"><?php echo sanitize($lp['title']); ?></h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <div class="d-flex flex-wrap gap-2 mb-3">
                                                                    <?php if ($lp['class_name']): ?><span class="badge bg-primary"><?php echo sanitize($lp['class_name']); ?></span><?php endif; ?>
                                                                    <?php if ($lp['subject_name']): ?><span class="badge bg-success"><?php echo sanitize($lp['subject_name']); ?></span><?php endif; ?>
                                                                    <?php if ($lp['chapter_name']): ?><span class="badge bg-info"><?php echo sanitize($lp['chapter_name']); ?></span><?php endif; ?>
                                                                </div>
                                                                <?php if ($lp['objectives']): ?>
                                                                <h6 class="text-primary"><i class="bi bi-bullseye me-1"></i>Learning Objectives</h6>
                                                                <p class="text-muted"><?php echo nl2br(sanitize($lp['objectives'])); ?></p>
                                                                <?php endif; ?>
                                                                <?php if ($lp['materials']): ?>
                                                                <h6 class="text-primary"><i class="bi bi-box-seam me-1"></i>Materials Needed</h6>
                                                                <p class="text-muted"><?php echo nl2br(sanitize($lp['materials'])); ?></p>
                                                                <?php endif; ?>
                                                                <?php if ($lp['activities']): ?>
                                                                <h6 class="text-primary"><i class="bi bi-list-check me-1"></i>Activities</h6>
                                                                <p class="text-muted"><?php echo nl2br(sanitize($lp['activities'])); ?></p>
                                                                <?php endif; ?>
                                                                <?php if ($lp['assessment']): ?>
                                                                <h6 class="text-primary"><i class="bi bi-clipboard-check me-1"></i>Assessment</h6>
                                                                <p class="text-muted"><?php echo nl2br(sanitize($lp['assessment'])); ?></p>
                                                                <?php endif; ?>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <a href="sessions.php?tab=plans&edit=<?php echo $lp['id']; ?>" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php
                                                $plan_modals .= ob_get_clean();
                                            }
                                            endforeach;
                                            ?>

                                            <?php if (empty($lesson_plans)): ?>
                                            <tr><td colspan="6" class="text-center py-5 text-muted">
                                                <i class="bi bi-journal-text display-4"></i>
                                                <p class="mt-2">You haven't created or uploaded any lesson plans yet.</p>
                                            </td></tr>
<?php endif; ?>
                                        </tbody>
                                    </table>
                                    <?php echo $plan_modals; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ TAB: LIBRARY CONTENT ============ -->
            <div class="tab-pane fade <?php echo $active_tab === 'library' ? 'show active' : ''; ?>" id="tab-library" role="tabpanel">
                <div class="row g-4">
                    <!-- Upload Library Content Form -->
                    <div class="col-lg-4">
                        <div class="muse-card">
                            <div class="muse-card-header">
                                <h5><i class="bi bi-cloud-arrow-up me-2"></i>Add to School Library</h5>
                            </div>
                            <div class="muse-card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label">Class <span class="text-danger">*</span></label>
                                        <select class="form-select" name="class_id" id="libClass" required>
                                            <option value="">Choose Class...</option>
                                            <?php foreach ($classes as $class): ?>
                                            <option value="<?php echo $class['id']; ?>"><?php echo sanitize($class['class_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
<div class="mb-3">
                                        <label class="form-label">Subject <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="subject_name" id="libSubject" placeholder="e.g., Mathematics (CBSE)" required>
                                    </div>
<div class="mb-3">
                                        <label class="form-label">Chapter</label>
                                        <input type="text" class="form-control" name="chapter_name" id="libChapter" placeholder="e.g., Chapter 1 - Fractions">
                                        <input type="hidden" name="chapter_id" value="0">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Title <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="title" placeholder="e.g., Chapter 1 Notes" required>
                                    </div>
<div class="mb-3" id="libDescArea">
                                        <label class="form-label">Description / Text Content</label>
                                        <textarea class="form-control" name="description" rows="4" placeholder="Brief description or paste text content here..."></textarea>
                                    </div>
<div class="mb-3">
                                        <label class="form-label">Content Type <span class="text-danger">*</span></label>
                                        <select class="form-select" name="file_type" id="libFileType" required>
                                            <option value="image">Image</option>
                                            <option value="video">Video</option>
                                            <option value="audio">Audio</option>
                                            <option value="text">Text</option>
                                            <option value="pdf">PDF</option>
                                            <option value="doc">Document</option>
                                            <option value="3d">3D Model</option>
                                            <option value="link">Video / External Link</option>
                                        </select>
                                    </div>
                                    <div class="mb-3" id="libFileUploadDiv">
                                        <label class="form-label">Upload File</label>
                                        <input type="file" class="form-control" name="file" id="libFileInput">
                                        <small class="text-muted">Max size: 100MB</small>
                                    </div>
                                    <div class="mb-3" id="libUrlInputDiv" style="display:none;">
                                        <label class="form-label">Video / External URL</label>
                                        <input type="text" class="form-control" name="external_url" placeholder="https://...">
                                        <small class="text-muted">Paste a YouTube or any external link</small>
                                    </div>
                                    <button type="submit" name="add_content" class="btn btn-primary w-100">
                                        <i class="bi bi-upload"></i> Add to Library
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Library Content List -->
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="bi bi-collection me-2"></i>My Library Content (<?php echo count($library_content); ?>)</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0 modern-table">
                                        <thead>
                                            <tr><th>Title</th><th>Class</th><th>Subject</th><th>Type</th><th>Views</th><th>Actions</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($library_content as $item): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo sanitize($item['title']); ?></strong>
                                                    <?php if ($item['description']): ?>
                                                    <small class="d-block text-muted"><?php echo sanitize(substr($item['description'],0,40)); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo sanitize($item['class_name']); ?></td>
                                                <td><?php echo sanitize($item['subject_name']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $item['file_type']=='pdf'?'danger':($item['file_type']=='video'?'success':($item['file_type']=='image'?'primary':'info')); ?> file-type-badge">
                                                        <?php echo ucfirst($item['file_type']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $item['access_count']; ?></td>
<td>
                                                    <div class="d-flex gap-1">
                                                        <a href="../content/view.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-outline-primary" title="View"><i class="bi bi-eye"></i></a>
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editContentModal<?php echo $item['id']; ?>" title="Edit Lesson Name"><i class="bi bi-pencil"></i></button>
                                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this content?')">
                                                            <input type="hidden" name="content_id" value="<?php echo $item['id']; ?>">
                                                            <button type="submit" name="delete_content" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>

                                            <!-- Edit Content Modal -->
                                            <div class="modal fade" id="editContentModal<?php echo $item['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <form method="POST">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Lesson Content</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <input type="hidden" name="content_id" value="<?php echo $item['id']; ?>">
                                                                <div class="mb-3">
                                                                    <label class="form-label">Lesson Name / Title <span class="text-danger">*</span></label>
                                                                    <input type="text" class="form-control" name="title" value="<?php echo sanitize($item['title']); ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Description</label>
                                                                    <textarea class="form-control" name="description" rows="3"><?php echo sanitize($item['description']); ?></textarea>
                                                                </div>
<div class="row g-2">
                                                                    <div class="col-6">
                                                                        <label class="form-label">Class</label>
                                                                        <select class="form-select" name="class_id">
                                                                            <option value="">Class</option>
                                                                            <?php foreach ($classes as $c): ?>
                                                                            <option value="<?php echo $c['id']; ?>" <?php echo $item['class_id'] == $c['id'] ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-6">
                                                                        <label class="form-label">Subject</label>
                                                                        <input type="text" class="form-control" name="subject_name" value="<?php echo sanitize($item['subject_name']); ?>" placeholder="e.g., Mathematics (CBSE)">
                                                                    </div>
                                                                </div>
                                                                <div class="mb-3 mt-2">
                                                                    <label class="form-label">Chapter</label>
                                                                    <select class="form-select" name="chapter_id">
                                                                        <option value="">No Specific Chapter</option>
                                                                        <?php foreach ($chapters as $ch): ?>
                                                                        <option value="<?php echo $ch['id']; ?>" <?php echo $item['chapter_id'] == $ch['id'] ? 'selected':''; ?>><?php echo sanitize($ch['chapter_name']); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" name="edit_content" class="btn btn-primary"><i class="bi bi-save"></i> Save Changes</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                            <?php if (empty($library_content)): ?>
                                            <tr><td colspan="6" class="text-center py-5 text-muted">
                                                <i class="bi bi-collection display-4"></i>
                                                <p class="mt-2">You haven't added any content to the library yet.</p>
                                            </td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ TAB: MY BOARDS ============ -->
            <div class="tab-pane fade <?php echo $active_tab === 'boards' ? 'show active' : ''; ?>" id="tab-boards" role="tabpanel">
                <div class="d-flex justify-content-end mb-3">
                    <a href="index.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New Board</a>
                </div>

                <?php if (empty($sessions)): ?>
                <div class="text-center py-5">
                    <i class="bi bi-palette display-1 text-muted"></i>
                    <p class="text-muted mt-3">You haven't saved any whiteboard sessions yet.</p>
                    <a href="index.php" class="btn btn-primary btn-lg"><i class="bi bi-plus-lg"></i> Create Your First Board</a>
                </div>
                <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($sessions as $s): ?>
                    <div class="col-lg-4 col-md-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-img-top bg-dark d-flex align-items-center justify-content-center" style="height:180px;">
                                <?php if ($s['image_path']): ?>
                                <img src="../<?php echo $s['image_path']; ?>" alt="<?php echo sanitize($s['session_name']); ?>" 
                                     style="max-width:100%;max-height:100%;object-fit:contain;" class="p-2">
                                <?php else: ?>
                                <i class="bi bi-palette text-white display-3"></i>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <h5 class="card-title"><?php echo sanitize($s['session_name']); ?></h5>
                                <div class="d-flex flex-wrap gap-1 mb-2">
                                    <?php if ($s['class_name']): ?>
                                    <span class="badge bg-primary"><?php echo sanitize($s['class_name']); ?></span>
                                    <?php endif; ?>
                                    <?php if ($s['subject_name']): ?>
                                    <span class="badge bg-success"><?php echo sanitize($s['subject_name']); ?></span>
                                    <?php endif; ?>
                                    <?php if ($s['chapter_name']): ?>
                                    <span class="badge bg-info"><?php echo sanitize($s['chapter_name']); ?></span>
                                    <?php endif; ?>
                                    <?php if ($s['page_type'] && $s['page_type'] !== 'blank'): ?>
                                    <span class="badge bg-secondary"><?php echo str_replace('-', ' ', $s['page_type']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted small">
                                    <i class="bi bi-clock"></i> <?php echo date('d M Y, H:i', strtotime($s['created_at'])); ?>
                                    <?php if ($s['page_count']): ?>
                                    | <i class="bi bi-files"></i> <?php echo $s['page_count']; ?> pages
                                    <?php endif; ?>
                                    <?php if ($s['duration']): ?>
                                    | <i class="bi bi-hourglass"></i> <?php echo gmdate('H:i', $s['duration']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="card-footer bg-white border-0 d-flex gap-2">
                                <a href="index.php?session=<?php echo $s['id']; ?>" class="btn btn-primary btn-sm flex-fill">
                                    <i class="bi bi-arrow-counterclockwise"></i> Reuse Board
                                </a>
                                <a href="sessions.php?action=reuse&id=<?php echo $s['id']; ?>" class="btn btn-outline-primary btn-sm" title="Reuse without modifying original">
                                    <i class="bi bi-copy"></i>
                                </a>
                                <a href="sessions.php?action=delete&id=<?php echo $s['id']; ?>" class="btn btn-outline-danger btn-sm" 
                                   onclick="return confirm('Delete this board?')" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const boardIdToCode = <?php
        $map = [];
        foreach ($boards_list as $b) {
            $map[(int)$b['id']] = strtolower($b['board_code']);
        }
        echo json_encode($map, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    ?>;
    const subjectIdByClassAndName = <?php
        $subject_map = [];
        foreach ($all_subjects as $s) {
            $class_key = isset($s['class_id']) && $s['class_id'] !== '' ? (int)$s['class_id'] . '|' : '|';
            $key = $class_key . strtolower(trim((string)$s['subject_name']));
            $subject_map[$key] = (int)$s['id'];
        }
        echo json_encode($subject_map, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    ?>;
    const chapterIdBySubjectAndName = <?php
        $chapter_map = [];
        foreach ($chapters as $ch) {
            $key = (int)$ch['subject_id'] . '|' . strtolower(trim((string)$ch['chapter_name']));
            $chapter_map[$key] = (int)$ch['id'];
        }
        echo json_encode($chapter_map, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    ?>;

    function normalizeContextValue(value) {
        return String(value || '').trim().toLowerCase().replace(/\s*\([^)]*\)\s*$/, '');
    }

    function findSubjectId(classId, subjectName) {
        const name = normalizeContextValue(subjectName);
        const classKey = (parseInt(classId, 10) || 0) + '|' + name;
        const globalKey = '|' + name;
        return subjectIdByClassAndName[classKey] || subjectIdByClassAndName[globalKey] || 0;
    }

    function findChapterId(subjectId, chapterName) {
        const key = (parseInt(subjectId, 10) || 0) + '|' + normalizeContextValue(chapterName);
        return chapterIdBySubjectAndName[key] || 0;
    }

    document.addEventListener('DOMContentLoaded', function() {
        const libFileType = document.getElementById('libFileType');
        if (libFileType) libFileType.addEventListener('change', function() {
            const v = this.value;
            const fileDiv = document.getElementById('libFileUploadDiv');
            const urlDiv = document.getElementById('libUrlInputDiv');
            const descDiv = document.getElementById('libDescArea');

            if (v === 'link' || v === '3d') {
                fileDiv.style.display = 'none';
                urlDiv.style.display = 'block';
                if (descDiv) descDiv.style.display = v === '3d' ? 'block' : 'none';
            } else if (v === 'text') {
                fileDiv.style.display = 'none';
                urlDiv.style.display = 'none';
                if (descDiv) descDiv.style.display = 'block';
            } else {
                fileDiv.style.display = 'block';
                urlDiv.style.display = 'none';
                if (descDiv) descDiv.style.display = 'none';
            }
        });

        const planClass = document.getElementById('planClass');
        const planSubject = document.getElementById('planSubject');
        const planSubjectId = document.getElementById('planSubjectId');
        const planChapter = document.getElementById('planChapter');
        const planChapterId = document.getElementById('planChapterId');

        function syncPlanSubjectId() {
            if (!planClass || !planSubject || !planSubjectId) return;
            planSubjectId.value = findSubjectId(planClass.value, planSubject.value) || '0';
        }

        function syncPlanChapterId() {
            if (!planSubjectId || !planChapter || !planChapterId) return;
            planChapterId.value = findChapterId(planSubjectId.value, planChapter.value) || '0';
        }

        if (planClass) planClass.addEventListener('change', function() {
            if (planSubjectId) planSubjectId.value = '0';
            syncPlanSubjectId();
            syncPlanChapterId();
        });
        if (planSubject) planSubject.addEventListener('input', function() {
            syncPlanSubjectId();
            syncPlanChapterId();
        });
        if (planChapter) planChapter.addEventListener('input', syncPlanChapterId);
        syncPlanSubjectId();
        syncPlanChapterId();

        const quizClassField = document.getElementById('quizClass');
        const quizSubjectField = document.getElementById('quizSubject');
        const quizChapterField = document.getElementById('quizChapter');
        const quizSubjectIdField = document.getElementById('quizSubjectId');
        const quizChapterIdField = document.getElementById('quizChapterId');

        function syncQuizContext() {
            if (!quizClassField || !quizSubjectField || !quizSubjectIdField || !quizChapterField || !quizChapterIdField) return;
            const resolvedSubjectId = findSubjectId(quizClassField.value, quizSubjectField.value);
            quizSubjectIdField.value = resolvedSubjectId || '0';
            quizChapterIdField.value = findChapterId(resolvedSubjectId, quizChapterField.value) || '0';
        }

        if (quizClassField) quizClassField.addEventListener('change', syncQuizContext);
        if (quizSubjectField) quizSubjectField.addEventListener('input', syncQuizContext);
        if (quizChapterField) quizChapterField.addEventListener('input', syncQuizContext);
    });

    // AI Lesson Plan Generator
        function aiGeneratePlan(event) {
        const title = document.getElementById('planTitle') ? document.getElementById('planTitle').value.trim() : '';
        const subject = document.getElementById('planSubject') ? document.getElementById('planSubject').value.trim() : '';
        const classSel = document.getElementById('planClass');
        const className = classSel && classSel.selectedIndex >= 0 ? classSel.options[classSel.selectedIndex].text : '';
        const classId = classSel && classSel.selectedIndex >= 0 && classSel.value ? classSel.value : '0';
        const boardSel = document.getElementById('planBoard');
        const boardId = boardSel && boardSel.selectedIndex >= 0 && boardSel.value ? boardSel.value : '0';
        const boardCode = boardIdToCode[boardId] || 'general';
        const formatId = document.getElementById('aiFormatSelect') ? document.getElementById('aiFormatSelect').value : '0';
        const instructions = document.getElementById('aiInstructions') ? document.getElementById('aiInstructions').value.trim() : '';
        const chapterId = document.getElementById('planChapterId') ? document.getElementById('planChapterId').value : '0';

        if (!title) {
            alert('Please enter a lesson plan title/topic first, then click AI Generate.');
            return;
        }

            const btn = event && event.target ? event.target.closest('button') : document.querySelector('button[onclick="aiGeneratePlan(event)"]');
            const original = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generating...'; }

            const formData = new FormData();
            formData.append('topic', title);
            formData.append('subject', subject || title);
            formData.append('class_name', className);
            formData.append('class_id', classId);
            formData.append('board', boardCode);
            formData.append('board_id', boardId);
            formData.append('subject_id', document.getElementById('planSubjectId') ? document.getElementById('planSubjectId').value : '0');
            formData.append('chapter_id', chapterId);
            formData.append('format_id', formatId);
            formData.append('instructions', instructions);

            fetch('ai_lesson_plan.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        document.querySelector('textarea[name="objectives"]').value = data.objectives;
                        document.querySelector('textarea[name="materials"]').value = data.materials;
                        document.querySelector('textarea[name="activities"]').value = data.activities;
                        document.querySelector('textarea[name="assessment"]').value = data.assessment;

                        // Render resource previews if any
                        if (data.api_sources && Array.isArray(data.api_sources)) {
                            renderAIResources(data.api_sources || []);
                        } else if (data.api_resources_count && data.api_resources_count > 0) {
                            // fallback: show basic count
                            const preview = document.getElementById('aiResourcePreview');
                            const countEl = document.getElementById('aiResourceCount');
                            if (preview) { preview.style.display = 'block'; }
                            if (countEl) { countEl.textContent = data.api_resources_count; }
                        }

                        // If a formatted plan was generated, show it and let the user review
                        if (data.formatted_plan) {
                            // Set the objectives field to the full formatted plan for review
                            document.querySelector('textarea[name="objectives"]').value = data.formatted_plan;
                            alert('AI lesson plan generated for "' + (data.topic || title) + '" using format "' + (data.format_name || '') + '" (' + (data.duration || '') + ').\n\nBoard: ' + (data.board || 'General') + '\nResources fetched: ' + (data.api_resources_count || (data.api_sources ? data.api_sources.length : 0)) + '\n\nThe full plan following your format is in the Learning Objectives field. Review and save!');
                        } else {
                            alert('AI lesson plan generated for "' + (data.topic || title) + '" (' + (data.duration || '') + ').\nBoard: ' + (data.board || 'General') + '\nResources fetched: ' + (data.api_resources_count || (data.api_sources ? data.api_sources.length : 0)) + '\nReview and save!');
                        }
                    } else {
                        alert(data.error || 'Could not generate plan.');
                    }
                })
                .catch(e => alert('Error generating plan. Please try again.'))
                .finally(() => { if (btn) { btn.disabled = false; btn.innerHTML = original; } });
        }

        // Renders AI resource cards into the preview panel and attaches insert buttons
        function renderAIResources(resources) {
            const preview = document.getElementById('aiResourcePreview');
            const list = document.getElementById('aiResourceList');
            const countEl = document.getElementById('aiResourceCount');
            if (!preview || !list || !countEl) return;
            list.innerHTML = '';
            if (!resources || resources.length === 0) {
                preview.style.display = 'none';
                countEl.textContent = '0';
                return;
            }
            preview.style.display = 'block';
            countEl.textContent = resources.length;

            resources.forEach((res, idx) => {
                const card = document.createElement('div');
                card.className = 'd-flex gap-3 align-items-start mb-3';

                // Thumbnail / preview
                const thumb = document.createElement('div');
                thumb.style.width = '120px';
                thumb.style.flex = '0 0 120px';

                if (res.type && res.type.toLowerCase().includes('image') && res.url) {
                    const img = document.createElement('img');
                    img.src = res.url;
                    img.style.width = '120px';
                    img.style.height = '80px';
                    img.style.objectFit = 'cover';
                    img.alt = res.title || 'Image';
                    thumb.appendChild(img);
                } else if (res.type && res.type.toLowerCase().includes('video') && res.url) {
                    // Try to embed YouTube thumbnail when possible
                    let thumbUrl = '';
                    const yMatch = res.url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
                    if (yMatch) {
                        thumbUrl = 'https://img.youtube.com/vi/' + yMatch[1] + '/hqdefault.jpg';
                    }
                    if (thumbUrl) {
                        const img = document.createElement('img');
                        img.src = thumbUrl;
                        img.style.width = '120px';
                        img.style.height = '80px';
                        img.style.objectFit = 'cover';
                        img.alt = res.title || 'Video';
                        thumb.appendChild(img);
                    } else {
                        const ico = document.createElement('div');
                        ico.className = 'bg-dark text-white d-flex align-items-center justify-content-center';
                        ico.style.width = '120px';
                        ico.style.height = '80px';
                        ico.textContent = 'Video';
                        thumb.appendChild(ico);
                    }
                } else if (res.type && res.type.toLowerCase().includes('3d') && res.url) {
                    const ico = document.createElement('div');
                    ico.className = 'bg-secondary text-white d-flex align-items-center justify-content-center';
                    ico.style.width = '120px';
                    ico.style.height = '80px';
                    ico.textContent = '3D';
                    thumb.appendChild(ico);
                } else {
                    const ico = document.createElement('div');
                    ico.className = 'bg-light text-dark d-flex align-items-center justify-content-center border';
                    ico.style.width = '120px';
                    ico.style.height = '80px';
                    ico.textContent = (res.type || 'Link').toUpperCase();
                    thumb.appendChild(ico);
                }

                const meta = document.createElement('div');
                meta.style.flex = '1 1 auto';

                const title = document.createElement('div');
                title.className = 'fw-bold';
                title.textContent = res.title || (res.url ? res.url : 'Resource');
                meta.appendChild(title);

                if (res.description) {
                    const desc = document.createElement('div');
                    desc.className = 'small text-muted mb-2';
                    desc.textContent = res.description.substring(0, 160);
                    meta.appendChild(desc);
                }

                const actions = document.createElement('div');
                actions.className = 'd-flex gap-2';

                // Open link
                if (res.url) {
                    const openBtn = document.createElement('a');
                    openBtn.href = res.url;
                    openBtn.target = '_blank';
                    openBtn.className = 'btn btn-sm btn-outline-primary';
                    openBtn.textContent = 'Open';
                    actions.appendChild(openBtn);
                }

                // Insert buttons
                ['objectives','materials','activities','assessment'].forEach(field => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'btn btn-sm btn-outline-secondary';
                    b.textContent = 'Insert to ' + field.charAt(0).toUpperCase() + field.slice(1);
                    b.addEventListener('click', function() {
                        insertResourceInto(field, res);
                    });
                    actions.appendChild(b);
                });

                meta.appendChild(actions);

                card.appendChild(thumb);
                card.appendChild(meta);
                list.appendChild(card);
            });
        }

function insertResourceInto(field, res) {
            const ta = document.querySelector('textarea[name="' + field + '"]');
            if (!ta) return;
            const insertText = '\n- ' + (res.title || '') + (res.url ? (': ' + res.url) : '');
            if (ta.value && !ta.value.endsWith('\n')) ta.value += '\n';
            ta.value += insertText + '\n';
            ta.focus();
        }

        // Free AI Lesson Plan Generator (Google Gemini / Hugging Face)
        async function aiGeneratePlanFree(event) {
            const title = document.getElementById('planTitle') ? document.getElementById('planTitle').value.trim() : '';
            const subject = document.getElementById('planSubject') ? document.getElementById('planSubject').value.trim() : '';
            const classSel = document.getElementById('planClass');
            const className = classSel && classSel.selectedIndex >= 0 ? classSel.options[classSel.selectedIndex].text : '';
            const classId = classSel && classSel.selectedIndex >= 0 && classSel.value ? classSel.value : '0';
            const boardSel = document.getElementById('planBoard');
            const boardId = boardSel && boardSel.selectedIndex >= 0 && boardSel.value ? boardSel.value : '0';
            const boardCode = boardIdToCode[boardId] || 'general';
            const formatId = document.getElementById('aiFormatSelect') ? document.getElementById('aiFormatSelect').value : '0';
            const instructions = document.getElementById('aiInstructions') ? document.getElementById('aiInstructions').value.trim() : '';
            const chapterId = document.getElementById('planChapterId') ? document.getElementById('planChapterId').value : '0';

            if (!title) {
                alert('Please enter a lesson plan title/topic first, then click Free AI Generate.');
                return;
            }

            const btn = event && event.target ? event.target.closest('button') : document.querySelector('button[onclick="aiGeneratePlanFree(event)"]');
            const original = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Free AI Generating...'; }

            const formData = new FormData();
            formData.append('topic', title);
            formData.append('subject', subject || title);
            formData.append('class_name', className);
            formData.append('class_id', classId);
            formData.append('board', boardCode);
            formData.append('board_id', boardId);
            formData.append('subject_id', document.getElementById('planSubjectId') ? document.getElementById('planSubjectId').value : '0');
            formData.append('chapter_id', chapterId);
            formData.append('format_id', formatId);
            formData.append('instructions', instructions);

            fetch('ai_lesson_plan_free.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        document.querySelector('textarea[name="objectives"]').value = data.objectives;
                        document.querySelector('textarea[name="materials"]').value = data.materials;
                        document.querySelector('textarea[name="activities"]').value = data.activities;
                        document.querySelector('textarea[name="assessment"]').value = data.assessment;

                        // Render resource previews if any
                        if (data.api_sources && Array.isArray(data.api_sources)) {
                            renderAIResources(data.api_sources || []);
                        } else if (data.api_resources_count && data.api_resources_count > 0) {
                            const preview = document.getElementById('aiResourcePreview');
                            const countEl = document.getElementById('aiResourceCount');
                            if (preview) { preview.style.display = 'block'; }
                            if (countEl) { countEl.textContent = data.api_resources_count; }
                        }

                        if (data.formatted_plan) {
                            document.querySelector('textarea[name="objectives"]').value = data.formatted_plan;
                            alert('Free AI lesson plan generated for "' + (data.topic || title) + '" using format "' + (data.format_name || '') + '" (' + (data.duration || '') + ').\n\nBoard: ' + (data.board || 'General') + '\nResources fetched: ' + (data.api_resources_count || (data.api_sources ? data.api_sources.length : 0)) + '\n\nThe full plan following your format is in the Learning Objectives field. Review and save!');
                        } else {
                            alert('Free AI lesson plan generated for "' + (data.topic || title) + '" (' + (data.duration || '') + ').\nBoard: ' + (data.board || 'General') + '\nResources fetched: ' + (data.api_resources_count || (data.api_sources ? data.api_sources.length : 0)) + '\nReview and save!');
                        }
                    } else {
                        alert(data.error || 'Could not generate plan with Free AI.');
                    }
                })
                .catch(e => alert('Error generating plan with Free AI. Please try again.'))
                .finally(() => { if (btn) { btn.disabled = false; btn.innerHTML = original; } });
        }

        // AI Lesson Plan via Python API (JSON)
        async function aiGeneratePlanAPI(event) {
            const title = document.getElementById('planTitle') ? document.getElementById('planTitle').value.trim() : '';
            const subject = document.getElementById('planSubject') ? document.getElementById('planSubject').value.trim() : '';
            const classSel = document.getElementById('planClass');
            const className = classSel && classSel.selectedIndex >= 0 ? classSel.options[classSel.selectedIndex].text : '';
            const classId = classSel && classSel.selectedIndex >= 0 && classSel.value ? classSel.value : '0';
            const boardSel = document.getElementById('planBoard');
            const boardId = boardSel && boardSel.selectedIndex >= 0 && boardSel.value ? boardSel.value : '0';
            const boardCode = boardIdToCode[boardId] || 'general';
            const formatId = document.getElementById('aiFormatSelect') ? document.getElementById('aiFormatSelect').value : '0';
            const instructions = document.getElementById('aiInstructions') ? document.getElementById('aiInstructions').value.trim() : '';
            const chapterId = document.getElementById('planChapterId') ? document.getElementById('planChapterId').value : '0';

            if (!title) {
                alert('Please enter a lesson plan title/topic first, then click AI Generate.');
                return;
            }

            const btn = event && event.target ? event.target.closest('button') : document.querySelector('button[onclick="aiGeneratePlanAPI(event)"]');
            const original = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Python AI Generating...'; }

            const payload = {
                action: 'lesson_plan',
                topic: title,
                subject: subject || title,
                class_name: className,
                grade: className,
                board: boardCode,
                board_id: boardId,
                subject_id: document.getElementById('planSubjectId') ? document.getElementById('planSubjectId').value : '0',
                chapter_id: chapterId,
                format_id: formatId,
                instructions: instructions,
                teacher_name: '<?php echo addslashes($_SESSION['user_name'] ?? 'Teacher'); ?>'
            };

            try {
                const resp = await fetch('../api/v1/ai.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const raw = await resp.text();
                let data = null;
                try {
                    data = JSON.parse(raw);
                } catch (parseErr) {
                    // Non-JSON response (e.g. an HTML error or login page).
                    let msg = 'The AI service returned an unexpected response (HTTP ' + resp.status + ').';
                    if (resp.status === 401) msg = 'Your session has expired. Please log in again.';
                    else if (resp.status === 403) msg = 'You do not have permission to use AI generation.';
                    else if (resp.status >= 500) msg = 'The AI service encountered an error. Please try again.';
                    const apiErr = document.getElementById('quizApiError');
                    if (apiErr) { apiErr.textContent = msg; apiErr.style.display = 'block'; }
                    alert(msg);
                    return;
                }
                if (data.success) {
                    if (data.objectives) document.querySelector('textarea[name="objectives"]').value = data.objectives;
                    if (data.materials) document.querySelector('textarea[name="materials"]').value = data.materials;
                    if (data.activities) document.querySelector('textarea[name="activities"]').value = data.activities;
                    if (data.assessment) document.querySelector('textarea[name="assessment"]').value = data.assessment;

                    if (data.formatted_plan) {
                        document.querySelector('textarea[name="objectives"]').value = data.formatted_plan;
                        alert('AI lesson plan generated via Python API for "' + (data.topic || title) + '" using format "' + (data.format_name || '') + '" (' + (data.duration || '') + ').\n\nBoard: ' + (data.board || 'General') + '\nThe full plan following your format is in the Learning Objectives field. Review and save!');
                    } else {
                        alert('AI lesson plan generated via Python API for "' + (data.topic || title) + '" (' + (data.duration || '') + ').\nBoard: ' + (data.board || 'General') + '\nReview and save!');
                    }
                } else {
                    const errMsg = data.error || 'Could not generate plan via Python API.';
                    const apiErr = document.getElementById('quizApiError');
                    if (apiErr) { apiErr.textContent = errMsg; apiErr.style.display = 'block'; }
                    alert(errMsg);
                }
            } catch (e) {
                const errMsg = 'Error connecting to AI API. Please try again.';
                const apiErr = document.getElementById('quizApiError');
                if (apiErr) { apiErr.textContent = errMsg; apiErr.style.display = 'block'; }
                alert(errMsg);
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = original; }
            }
        }

        // Quiz state
        let generatedQuizData = null;

        function openQuizModal() {
            generatedQuizData = null;
            const planForm = document.getElementById('lessonPlanForm');
            const titleField = document.getElementById('planTitle');
            const subjectField = document.getElementById('planSubject');
            const classField = document.getElementById('planClass');
            const boardField = document.getElementById('planBoard');
            const chapterField = document.getElementById('planChapter');
            const subjectIdField = document.getElementById('planSubjectId');
            const chapterIdField = document.getElementById('planChapterId');
            const planIdField = planForm ? planForm.querySelector('input[name="plan_id"]') : null;

            const topic = titleField ? titleField.value.trim() : '';
            const subject = subjectField ? subjectField.value.trim() : '';
            const classId = classField ? classField.value : '';
            const boardId = boardField && boardField.value ? boardField.value : 'general';
            const chapterName = chapterField ? chapterField.value.trim() : '';
            const subjectId = subjectIdField ? (parseInt(subjectIdField.value, 10) || findSubjectId(classId, subject)) : findSubjectId(classId, subject);
            const chapterId = chapterIdField ? (parseInt(chapterIdField.value, 10) || findChapterId(subjectId, chapterName)) : findChapterId(subjectId, chapterName);
            const lessonPlanId = planIdField ? (parseInt(planIdField.value, 10) || 0) : 0;

            document.getElementById('quizTopic').value = topic;
            document.getElementById('quizSubject').value = subject;
            document.getElementById('quizClass').value = classId;
            document.getElementById('quizSubjectId').value = subjectId || '0';
            document.getElementById('quizBoard').value = boardId;
            document.getElementById('quizBoardId').value = boardId === 'general' ? '0' : (parseInt(boardId, 10) || '0');
            document.getElementById('quizChapter').value = chapterName;
            document.getElementById('quizChapterId').value = chapterId || '0';
            document.getElementById('quizTitle').value = topic ? topic + ' Quiz' : '';
            document.getElementById('quizLessonPlanId').value = lessonPlanId || '0';
            document.getElementById('quizNumQuestions').value = '10';

            document.getElementById('quizConfig').style.display = 'block';
            document.getElementById('quizResults').style.display = 'none';
            document.getElementById('quizApiError').style.display = 'none';
            document.getElementById('quizLoading').style.display = 'none';

            const modal = new bootstrap.Modal(document.getElementById('quizModal'));
            modal.show();
        }

        function closeQuizModal() {
            const modal = bootstrap.Modal.getInstance(document.getElementById('quizModal'));
            if (modal) modal.hide();
        }

        function getLessonPlanContext() {
            const form = document.getElementById('lessonPlanForm');
            const value = (selector) => {
                const field = form ? form.querySelector(selector) : null;
                return field ? field.value.trim() : '';
            };
            return {
                title: document.getElementById('planTitle') ? document.getElementById('planTitle').value.trim() : '',
                subject_name: document.getElementById('planSubject') ? document.getElementById('planSubject').value.trim() : '',
                class_name: document.getElementById('planClass') && document.getElementById('planClass').selectedIndex >= 0 ? document.getElementById('planClass').options[document.getElementById('planClass').selectedIndex].text : '',
                chapter_name: value('input[name="chapter_name"]'),
                objectives: value('textarea[name="objectives"]'),
                materials: value('textarea[name="materials"]'),
                activities: value('textarea[name="activities"]'),
                assessment: value('textarea[name="assessment"]')
            };
        }

        async function generateQuiz(event) {
            const btn = event && event.target ? event.target.closest('button') : document.querySelector('button[onclick="generateQuiz(event)"]');
            const topic = document.getElementById('quizTopic').value.trim();
            const subject = document.getElementById('quizSubject').value.trim();
            const classId = document.getElementById('quizClass').value;
            const numQuestions = parseInt(document.getElementById('quizNumQuestions').value, 10);

            if (!topic || !classId || !subject) {
                const apiErr = document.getElementById('quizApiError');
                if (apiErr) { apiErr.textContent = 'Please complete the lesson topic, class, and subject.'; apiErr.style.display = 'block'; }
                return;
            }

            const boardSel = document.getElementById('quizBoard');
            const boardId = boardSel ? boardSel.value : 'general';
            const boardCode = boardIdToCode[boardId] || 'general';
            const boardDatabaseId = boardId === 'general' ? 0 : (parseInt(boardId, 10) || 0);
            const chapterName = document.getElementById('quizChapter').value.trim();
            const subjectId = parseInt(document.getElementById('quizSubjectId').value, 10) || 0;
            const chapterId = parseInt(document.getElementById('quizChapterId').value, 10) || 0;
            const lessonPlanId = parseInt(document.getElementById('quizLessonPlanId').value, 10) || 0;
            const lessonPlanContext = getLessonPlanContext();
            const hasLessonPlanContent = [lessonPlanContext.objectives, lessonPlanContext.materials, lessonPlanContext.activities, lessonPlanContext.assessment].some((value) => value.length > 0);

            if (!hasLessonPlanContent) {
                const apiErr = document.getElementById('quizApiError');
                if (apiErr) { apiErr.textContent = 'Generate or complete the lesson plan before creating quiz questions.'; apiErr.style.display = 'block'; }
                return;
            }

            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generating...'; }
            document.getElementById('quizLoading').style.display = 'block';
            document.getElementById('quizConfig').style.display = 'none';
            document.getElementById('quizResults').style.display = 'none';
            document.getElementById('quizApiError').style.display = 'none';

            const payload = {
                action: 'quiz',
                topic: topic,
                subject: subject || topic,
                class_id: parseInt(classId, 10) || 0,
                subject_id: subjectId,
                chapter_id: chapterId,
                chapter_name: chapterName,
                board_id: boardDatabaseId,
                lesson_plan_id: lessonPlanId,
                lesson_plan: lessonPlanContext,
                class_name: document.getElementById('quizClass').selectedIndex >= 0 ? (document.getElementById('quizClass').options[document.getElementById('quizClass').selectedIndex].text || '') : '',
                grade: document.getElementById('quizClass').selectedIndex >= 0 ? (document.getElementById('quizClass').options[document.getElementById('quizClass').selectedIndex].text || '') : '',
                board: boardCode,
                instructions: '',
                format_id: 0,
                num_questions: numQuestions,
                teacher_name: '<?php echo addslashes($_SESSION['user_name'] ?? 'Teacher'); ?>'
            };

            try {
                const resp = await fetch('../api/v1/ai.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await resp.json();
                if (data.success && data.quiz && Array.isArray(data.quiz.questions)) {
                    // Validate generated questions before rendering
                    const validationError = validateQuizQuestions(data.quiz.questions);
                    if (validationError) {
                        showQuizError('Generated quiz validation failed: ' + validationError);
                        return;
                    }
                    generatedQuizData = data;
                    renderQuizQuestions(data.quiz.questions);
                    document.getElementById('quizConfig').style.display = 'none';
                    document.getElementById('quizResults').style.display = 'block';
                    document.getElementById('quizQCount').textContent = data.quiz.questions.length + ' questions';
                } else {
                    const errMsg = (data && (data.error || data.message)) || 'Could not generate quiz.';
                    showQuizError(errMsg);
                }
            } catch (e) {
                showQuizError('Error generating quiz. Please try again.');
            } finally {
                document.getElementById('quizLoading').style.display = 'none';
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-stars me-1"></i> Generate Quiz with AI'; }
            }
        }

        function showQuizError(msg) {
            const apiErr = document.getElementById('quizApiError');
            if (apiErr) { apiErr.textContent = msg; apiErr.style.display = 'block'; }
            document.getElementById('quizConfig').style.display = 'block';
        }

        function renderQuizQuestions(questions) {
            const container = document.getElementById('quizQuestionsList');
            if (!container) return;
            container.innerHTML = '';
            if (!questions || questions.length === 0) {
                container.innerHTML = '<p class="text-muted">No questions generated.</p>';
                return;
            }

            questions.forEach((q, qIdx) => {
                // Ensure exactly 4 options
                let options = Array.isArray(q.options) ? q.options.slice(0, 4) : [];
                while (options.length < 4) {
                    options.push('Option ' + String.fromCharCode(65 + options.length));
                }
                // Normalize correct_index
                let correctIndex = -1;
                if (typeof q.correct_index === 'number' && q.correct_index >= 0 && q.correct_index < 4) {
                    correctIndex = q.correct_index;
                } else if (typeof q.correct_answer === 'number' && q.correct_answer >= 0 && q.correct_answer < 4) {
                    correctIndex = q.correct_answer;
                } else if (typeof q.correct_answer === 'string') {
                    const idx = ['a', 'b', 'c', 'd'].indexOf(q.correct_answer.toLowerCase());
                    if (idx >= 0) correctIndex = idx;
                }

                const card = document.createElement('div');
                card.className = 'card border-0 shadow-sm mb-3';

                let optionsHtml = '';
                options.forEach((opt, oIdx) => {
                    const isChecked = oIdx === correctIndex ? ' checked' : '';
                    optionsHtml += '<div class="form-check">' +
                        '<input class="form-check-input" type="radio" name="q' + qIdx + '" id="q' + qIdx + '_opt' + oIdx + '" value="' + oIdx + '"' + isChecked + '>' +
                        '<label class="form-check-label" for="q' + qIdx + '_opt' + oIdx + '">' + escapeHtml(opt) + '</label>' +
                        '</div>';
                });

                card.innerHTML = '<div class="card-body">' +
                    '<h6 class="card-title"><span class="badge bg-dark me-2">Q' + (q.number || (qIdx + 1)) + '</span>' + escapeHtml(q.question || 'Question') + '</h6>' +
                    '<div class="ms-3">' + optionsHtml + '</div>' +
                    (q.explanation ? '<small class="text-muted d-block mt-2"><i class="bi bi-lightbulb me-1"></i>' + escapeHtml(q.explanation) + '</small>' : '') +
                    '</div>';
                container.appendChild(card);
            });
        }

        function escapeHtml(text) {
            if (text == null) return '';
            const div = document.createElement('div');
            div.textContent = String(text);
            return div.innerHTML;
        }

        function validateQuizQuestions(questions) {
            if (!Array.isArray(questions) || questions.length === 0) {
                return 'No questions to validate.';
            }
            if (questions.length > 50) {
                return 'Quiz cannot have more than 50 questions.';
            }

            const seenQuestions = new Set();
            const seenOptions = new Set();

            for (let i = 0; i < questions.length; i++) {
                const q = questions[i];
                if (!q || typeof q !== 'object') {
                    return 'Question at index ' + i + ' is not a valid object.';
                }

                const questionText = (q.question || '').toString().trim();
                if (!questionText) {
                    return 'Question at index ' + i + ' has empty question text.';
                }

                const questionKey = questionText.toLowerCase();
                if (seenQuestions.has(questionKey)) {
                    return 'Duplicate question detected at index ' + i + ': ' + questionText.substring(0, 80);
                }
                seenQuestions.add(questionKey);

                const options = Array.isArray(q.options) ? q.options : [];
                if (options.length !== 4) {
                    return 'Question at index ' + i + ' must have exactly 4 options (found ' + options.length + ').';
                }

                const questionSeenOptions = new Set();
                for (let o = 0; o < options.length; o++) {
                    const optionText = (options[o] || '').toString().trim();
                    if (!optionText) {
                        return 'Question at index ' + i + ', option ' + o + ' is empty.';
                    }

                    const optionKey = optionText.toLowerCase();
                    if (questionSeenOptions.has(optionKey)) {
                        return 'Duplicate option in question at index ' + i + ': ' + optionText.substring(0, 80);
                    }
                    questionSeenOptions.add(optionKey);
                }

                const correctIndex = q.correct_index ?? q.correct_answer ?? -1;
                if (typeof correctIndex !== 'number' || correctIndex < 0 || correctIndex > 3) {
                    return 'Question at index ' + i + ' has invalid correct_index: ' + correctIndex;
                }
            }

            return null;
        }

        async function saveGeneratedQuiz() {
            if (!generatedQuizData) {
                alert('No quiz data to save.');
                return;
            }

            const quizTitle = document.getElementById('quizTitle').value.trim() || document.getElementById('quizTopic').value.trim() || 'Generated Quiz';
            const classId = parseInt(document.getElementById('quizClass').value, 10) || 0;
            const subjectId = parseInt(document.getElementById('quizSubjectId').value, 10) || 0;
            const subjectName = document.getElementById('quizSubject').value.trim() || '';
            const chapterId = parseInt(document.getElementById('quizChapterId').value, 10) || 0;
            const chapterName = document.getElementById('quizChapter').value.trim() || '';
            const boardId = parseInt(document.getElementById('quizBoardId').value, 10) || 0;
            const lessonPlanId = parseInt(document.getElementById('quizLessonPlanId').value, 10) || 0;

            if (!classId || !subjectName) {
                const apiErr = document.getElementById('quizApiError');
                if (apiErr) { apiErr.textContent = 'Please select a class and enter a subject.'; apiErr.style.display = 'block'; }
                return;
            }

            // Validate generated questions before saving
            const validationError = validateQuizQuestions(generatedQuizData.quiz.questions);
            if (validationError) {
                const apiErr = document.getElementById('quizApiError');
                if (apiErr) { apiErr.textContent = validationError; apiErr.style.display = 'block'; }
                alert('Quiz validation failed: ' + validationError);
                return;
            }

            // Build questions with exactly 4 options and correct indexes
            const questions = [];
            if (Array.isArray(generatedQuizData.quiz.questions)) {
                generatedQuizData.quiz.questions.forEach((q) => {
                    let options = Array.isArray(q.options) ? q.options.slice(0, 4) : [];
                    while (options.length < 4) {
                        options.push('Option ' + String.fromCharCode(65 + options.length));
                    }
                    let correctIndex = -1;
                    if (typeof q.correct_index === 'number' && q.correct_index >= 0 && q.correct_index < 4) {
                        correctIndex = q.correct_index;
                    } else if (typeof q.correct_answer === 'number' && q.correct_answer >= 0 && q.correct_answer < 4) {
                        correctIndex = q.correct_answer;
                    } else if (typeof q.correct_answer === 'string') {
                        const idx = ['a', 'b', 'c', 'd'].indexOf(q.correct_answer.toLowerCase());
                        if (idx >= 0) correctIndex = idx;
                    }
                    if (correctIndex < 0) correctIndex = 0;

                    questions.push({
                        question: (q.question || '').toString(),
                        options: options.map(o => o.toString()),
                        correct_index: correctIndex
                    });
                });
            }

            const payload = {
                action: 'save_quiz',
                quiz_title: quizTitle,
                class_id: classId,
                subject_id: subjectId,
                subject_name: subjectName,
                chapter_id: chapterId,
                chapter_name: chapterName,
                board_id: boardId,
                lesson_plan_id: lessonPlanId,
                lesson_plan: getLessonPlanContext(),
                description: 'AI-generated quiz from lesson plan',
                duration_minutes: 10,
                pass_percentage: 40,
                questions: questions
            };

            try {
                const resp = await fetch('../api/v1/ai.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await resp.json();
                if (data.success) {
                    const msg = document.getElementById('quizSavedMsg');
                    if (msg) msg.textContent = 'Quiz "' + escapeHtml(quizTitle) + '" saved successfully! (ID: ' + (data.quiz_id || '') + ')';
                    closeQuizModal();
                    const savedModal = new bootstrap.Modal(document.getElementById('quizSavedModal'));
                    savedModal.show();
                } else {
                    const errMsg = (data && (data.error || data.message)) || 'Could not save quiz.';
                    showQuizError(errMsg);
                    alert(errMsg);
                }
            } catch (e) {
                showQuizError('Error saving quiz. Please try again.');
                alert('Error saving quiz. Please try again.');
            }
        }
    </script>
</body>
</html>
