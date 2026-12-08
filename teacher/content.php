<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);

if (!$active_class_id) {
    $error = 'Please select a class first from your session.';
}

// Upload content
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_content'])) {
    $class_id = $active_class_id;
    $subject_id = (int)$_POST['subject_id'];
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $file_type = sanitize($_POST['file_type']);
    $external_url = sanitize($_POST['external_url']);

    if (!empty($title) && !empty($class_id) && !empty($subject_id)) {
        $file_path = null;
        $file_size = 0;

// Handle text content (stored in description)
        if ($file_type === 'text') {
            $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_type, uploaded_by) VALUES (?,?,?,?,?,'text',?)");
            $stmt->execute([$class_id, $subject_id, $chapter_id ?: null, $title, $description, $_SESSION['user_id']]);
            $message = 'Text content added successfully!';
            logActivity($_SESSION['user_id'], "Teacher uploaded text content: $title", 'teacher/content.php');
        } elseif ($file_type === '3d') {
            $external_url = filter_var($external_url, FILTER_VALIDATE_URL) ? $external_url : 'https://' . $external_url;
            $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_type, external_url, uploaded_by, is_3d_model) VALUES (?,?,?,?,?,'3d',?,?,1)");
            $stmt->execute([$class_id, $subject_id, $chapter_id ?: null, $title, $description, $external_url, $_SESSION['user_id']]);
            $message = '3D model added successfully!';
            logActivity($_SESSION['user_id'], "Teacher uploaded 3D content: $title", 'teacher/content.php');
        } else {
            // Handle file upload
            $file_path = null;
            $file_size = 0;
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
                    INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_path, file_type, external_url, file_size, uploaded_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$class_id, $subject_id, $chapter_id ?: null, $title, $description, $file_path, $file_type, $external_url, $file_size, $_SESSION['user_id']]);
                $message = 'Content uploaded successfully!';
                logActivity($_SESSION['user_id'], "Teacher uploaded content: $title", 'teacher/content.php');
            }
        }
    } else {
        $error = 'Please fill in all required fields';
    }
}

// Delete content
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_content'])) {
    $id = (int)$_POST['content_id'];
    $stmt = $pdo->prepare("SELECT * FROM content WHERE id = ? AND uploaded_by = ?");
    $stmt->execute([$id, $_SESSION['user_id']]);
    if ($stmt->fetch()) {
        $stmt = $pdo->prepare("DELETE FROM content WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Content deleted successfully!';
    }
}

// Get subjects for active class
$all_subjects = getTeacherAssignedSubjects($_SESSION['user_id'], $active_class_id);

// Get teacher's uploaded content for active class only
$query = "
    SELECT c.*, cl.class_name, s.subject_name, ch.chapter_name 
    FROM content c 
    JOIN classes cl ON c.class_id = cl.id 
    JOIN subjects s ON c.subject_id = s.id 
    LEFT JOIN chapters ch ON c.chapter_id = ch.id 
    WHERE c.uploaded_by = ? AND c.class_id = ?
    ORDER BY c.created_at DESC
";
$params = [$_SESSION['user_id'], $active_class_id];
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$my_content = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Upload Content - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
<a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../whiteboard/index.php" class="btn btn-soft-primary btn-sm text-white"><i class="bi bi-palette"></i> Whiteboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-cloud-arrow-up me-2"></i>Upload Content</h2>
            <a href="quiz.php" class="btn btn-outline-primary"><i class="bi bi-patch-question me-2"></i>Manage Quizzes</a>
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

        <div class="row">
            <!-- Upload Form -->
            <div class="col-lg-4">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-cloud-arrow-up me-2"></i>Upload New Content</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label">Subject <span class="text-danger">*</span></label>
                                <select class="form-select" name="subject_id" id="contentSubject" required>
                                    <option value="">Choose Subject...</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Chapter</label>
                                <select class="form-select" name="chapter_id" id="contentChapter">
                                    <option value="">No Specific Chapter</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="title" placeholder="e.g., Chapter 1 Notes" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="2" placeholder="Brief description..."></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Content Type <span class="text-danger">*</span></label>
<select class="form-select" name="file_type" id="fileType" required>
                                    <option value="image">Image</option>
                                    <option value="video">Video</option>
                                    <option value="audio">Audio</option>
                                    <option value="text">Text</option>
                                    <option value="pdf">PDF</option>
                                    <option value="doc">Document</option>
                                    <option value="3d">3D Model</option>
                                    <option value="link">External Link</option>
                                </select>
                            </div>
                            <div class="mb-3" id="fileUploadDiv">
                                <label class="form-label">Upload File</label>
                                <input type="file" class="form-control" name="file" id="fileInput">
                                <small class="text-muted">Max size: 100MB</small>
                            </div>
                            <div class="mb-3" id="urlInputDiv" style="display:none;">
                                <label class="form-label">Video / 3D / External URL</label>
                                <input type="text" class="form-control" name="external_url" placeholder="https://...">
                            </div>
                            <button type="submit" name="add_content" class="btn btn-primary w-100">
                                <i class="bi bi-upload"></i> Upload Content
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- My Content List -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="bi bi-collection me-2"></i>My Uploaded Content (<?php echo count($my_content); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <h6 class="small fw-semibold mb-2">Showing content for active class only</h6>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 modern-table">
                                <thead>
                                    <tr><th>Title</th><th>Class</th><th>Subject</th><th>Chapter</th><th>Type</th><th>Views</th><th>Actions</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($my_content as $item): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($item['title']); ?></strong>
                                            <?php if ($item['description']): ?>
                                            <small class="d-block text-muted"><?php echo sanitize(substr($item['description'],0,40)); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo sanitize($item['class_name']); ?></td>
                                        <td><?php echo sanitize($item['subject_name']); ?></td>
                                        <td><?php echo $item['chapter_name'] ? sanitize($item['chapter_name']) : '<span class="text-muted">—</span>'; ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $item['file_type']=='pdf'?'danger':($item['file_type']=='video'?'success':($item['file_type']=='image'?'primary':'info')); ?>">
                                                <?php echo ucfirst($item['file_type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo $item['access_count']; ?></td>
                                        <td>
                                            <a href="../content/view.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-outline-primary" title="View">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this content?')">
                                                <input type="hidden" name="content_id" value="<?php echo $item['id']; ?>">
                                                <button type="submit" name="delete_content" class="btn btn-sm btn-outline-danger" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($my_content)): ?>
                                    <tr><td colspan="7" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox display-4"></i>
                                        <p class="mt-2">You haven't uploaded any content yet.</p>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const teacherBoardId = <?php echo json_encode($_SESSION['teacher_session']['board_id'] ?? 0); ?>;
    function loadSubjects(classId) {
        const select = document.getElementById('contentSubject');
        select.innerHTML = '<option value="">Loading...</option>';
        const boardParam = teacherBoardId ? '&board_id=' + teacherBoardId : '';
        fetch('../admin/get_subjects.php?class_id=' + classId + boardParam)
            .then(r => r.json())
            .then(data => {
                select.innerHTML = '<option value="">Choose Subject...</option>';
                data.forEach(s => {
                    select.innerHTML += `<option value="${s.id}">${s.subject_name}</option>`;
                });
                loadChapters(document.getElementById('contentSubject').value);
            })
            .catch(() => { select.innerHTML = '<option value="">Choose Subject...</option>'; });
    }

    function loadChapters(subjectId) {
        const select = document.getElementById('contentChapter');
        select.innerHTML = '<option value="">No Specific Chapter</option>';
        if (!subjectId) return;
        fetch('get_chapters.php?subject_id=' + subjectId)
            .then(r => r.json())
            .then(data => {
                data.forEach(ch => {
                    select.innerHTML += `<option value="${ch.id}">${ch.chapter_name}</option>`;
                });
            })
            .catch(() => {});
    }

    document.getElementById('contentClass').addEventListener('change', function() {
        loadSubjects(this.value);
    });
    document.getElementById('contentSubject').addEventListener('change', function() {
        loadChapters(this.value);
    });

document.getElementById('fileType').addEventListener('change', function() {
        const v = this.value;
        const fileDiv = document.getElementById('fileUploadDiv');
        const urlDiv = document.getElementById('urlInputDiv');
        if (v === 'link' || v === '3d') {
            fileDiv.style.display = 'none';
            urlDiv.style.display = 'block';
        } else if (v === 'text') {
            fileDiv.style.display = 'none';
            urlDiv.style.display = 'none';
} else {
            fileDiv.style.display = 'block';
            urlDiv.style.display = 'none';
        }
    });
    </script>

    <?php include 'ai_tutor_widget.php'; ?>
</body>
</html>
