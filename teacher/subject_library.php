<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
$active_board_id = (int)($_SESSION['teacher_session']['board_id'] ?? 0);
$active_board_name = $_SESSION['teacher_session']['board_name'] ?? 'General';

if (!$active_class_id) {
    $error = 'Please select a class first from your session.';
}

// Get subjects filtered by active board
$subjects = [];
if ($active_class_id) {
    if ($active_board_id > 0) {
        $stmt = $pdo->prepare("
            SELECT s.id, s.subject_name,
                COUNT(c.id) as content_count,
                COUNT(CASE WHEN c.file_type IN ('pdf','doc','text') THEN 1 END) as notes_count,
                COUNT(CASE WHEN c.file_type IN ('video','image','audio','link','3d') THEN 1 END) as media_count
            FROM subjects s
            LEFT JOIN content c ON c.subject_id = s.id AND c.class_id = ? AND c.uploaded_by = ?
            WHERE s.class_id = ? AND (s.board_id = ? OR s.board_id IS NULL OR s.board_id = 0)
            GROUP BY s.id, s.subject_name
            ORDER BY s.subject_name
        ");
        $stmt->execute([$active_class_id, $_SESSION['user_id'], $active_class_id, $active_board_id]);
    } else {
        $stmt = $pdo->prepare("
            SELECT s.id, s.subject_name,
                COUNT(c.id) as content_count,
                COUNT(CASE WHEN c.file_type IN ('pdf','doc','text') THEN 1 END) as notes_count,
                COUNT(CASE WHEN c.file_type IN ('video','image','audio','link','3d') THEN 1 END) as media_count
            FROM subjects s
            LEFT JOIN content c ON c.subject_id = s.id AND c.class_id = ? AND c.uploaded_by = ?
            WHERE s.class_id = ?
            GROUP BY s.id, s.subject_name
            ORDER BY s.subject_name
        ");
        $stmt->execute([$active_class_id, $_SESSION['user_id'], $active_class_id]);
    }
    $subjects = $stmt->fetchAll();
}

// Get content for selected subject
$selected_subject_id = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;
$subject_content = [];
$selected_subject_name = '';
if ($selected_subject_id && $active_class_id) {
    $stmt = $pdo->prepare("
        SELECT c.*, s.subject_name, ch.chapter_name
        FROM content c
        JOIN subjects s ON c.subject_id = s.id
        LEFT JOIN chapters ch ON c.chapter_id = ch.id
        WHERE c.class_id = ? AND c.subject_id = ? AND c.uploaded_by = ?
        ORDER BY c.created_at DESC
    ");
    $stmt->execute([$active_class_id, $selected_subject_id, $_SESSION['user_id']]);
    $subject_content = $stmt->fetchAll();
    
    $stmt = $pdo->prepare("SELECT subject_name FROM subjects WHERE id = ?");
    $stmt->execute([$selected_subject_id]);
    $selected_subject_name = $stmt->fetchColumn() ?: '';
}

// Add content
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    $subject_id = (int)$_POST['subject_id'];
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $note_type = sanitize($_POST['note_type']);
    $content_text = sanitize($_POST['content_text'] ?? '');
    $external_url = sanitize($_POST['external_url'] ?? '');

    if (!empty($title) && !empty($subject_id)) {
        if ($note_type === 'text' && !empty($content_text)) {
            $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_type, uploaded_by) VALUES (?,?,?,?,?,'text',?)");
            $stmt->execute([$active_class_id, $subject_id, $chapter_id ?: null, $title, $content_text, $_SESSION['user_id']]);
            $message = 'Note added successfully!';
            logActivity($_SESSION['user_id'], "Added note: $title", 'teacher/subject_library.php');
        } elseif ($note_type === 'link' && !empty($external_url)) {
            $external_url = filter_var($external_url, FILTER_VALIDATE_URL) ? $external_url : 'https://' . $external_url;
            $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_type, external_url, uploaded_by) VALUES (?,?,?,?,?,'link',?,?)");
            $stmt->execute([$active_class_id, $subject_id, $chapter_id ?: null, $title, $description, $external_url, $_SESSION['user_id']]);
            $message = 'Link added successfully!';
            logActivity($_SESSION['user_id'], "Added link: $title", 'teacher/subject_library.php');
        } elseif ($note_type === 'file' && isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
            $file = $_FILES['file'];
            $allowed_types = ['pdf' => ['pdf'], 'doc' => ['doc', 'docx', 'txt'], 'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'], 'video' => ['mp4', 'webm', 'ogg']];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed_exts = $allowed_types[$file_type] ?? [];
            
            if (!in_array($ext, $allowed_exts)) {
                $error = "Invalid file type. Allowed: " . implode(', ', $allowed_exts);
            } elseif ($file['size'] > 100 * 1024 * 1024) {
                $error = 'File size must be less than 100MB';
            } else {
                $upload_dir = UPLOAD_DIR . 'documents/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                $filename = uniqid() . '_' . time() . '.' . $ext;
                $destination = $upload_dir . $filename;
                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    $file_path = "uploads/documents/" . $filename;
                    $file_size = $file['size'];
                    $ft = in_array($ext, ['pdf']) ? 'pdf' : (in_array($ext, ['doc', 'docx', 'txt']) ? 'doc' : 'file');
                    $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_path, file_type, file_size, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)");
                    $stmt->execute([$active_class_id, $subject_id, $chapter_id ?: null, $title, $description, $file_path, $ft, $file_size, $_SESSION['user_id']]);
                    $message = 'File uploaded successfully!';
                    logActivity($_SESSION['user_id'], "Uploaded file: $title", 'teacher/subject_library.php');
                } else {
                    $error = 'Failed to upload file';
                }
            }
        } else {
            $error = 'Please fill all required fields';
        }
    } else {
        $error = 'Please fill in title and subject';
    }
}

// Import from web
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_from_web'])) {
    $subject_id = (int)$_POST['subject_id'];
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $url = sanitize($_POST['url']);
    $source = sanitize($_POST['source']);
    $item_type = sanitize($_POST['item_type']);
    
    if (!empty($title) && !empty($subject_id) && !empty($url)) {
        $file_type = 'link';
        if ($item_type === 'notes' || $item_type === 'article') $file_type = 'link';
        elseif ($item_type === 'video') $file_type = 'video';
        elseif ($item_type === 'book') $file_type = 'pdf';
        
        $stmt = $pdo->prepare("INSERT INTO content (class_id, subject_id, chapter_id, title, description, file_type, external_url, uploaded_by) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$active_class_id, $subject_id, $chapter_id ?: null, $title, $description . ' (Imported from ' . $source . ')', $file_type, $url, $_SESSION['user_id']]);
        $message = "Imported from $source: $title";
        logActivity($_SESSION['user_id'], "Imported content: $title from $source", 'teacher/subject_library.php');
    } else {
        $error = 'Missing required fields for import';
    }
}

// Delete content
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_note'])) {
    $id = (int)$_POST['content_id'];
    $stmt = $pdo->prepare("DELETE FROM content WHERE id = ? AND uploaded_by = ? AND class_id = ?");
    $stmt->execute([$id, $_SESSION['user_id'], $active_class_id]);
    if ($stmt->rowCount()) {
        $message = 'Content deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted content #$id", 'teacher/subject_library.php');
    }
}

// Get chapters for a subject (AJAX)
if (isset($_GET['get_chapters']) && isset($_GET['subject_id'])) {
    $subject_id = (int)$_GET['subject_id'];
    $stmt = $pdo->prepare("SELECT id, chapter_name FROM chapters WHERE subject_id = ? ORDER BY order_index, chapter_name");
    $stmt->execute([$subject_id]);
    echo json_encode($stmt->fetchAll());
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subject Library - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .subject-card {
            transition: all 0.2s;
            border: 1px solid #e8ecf1;
            border-radius: 12px;
            cursor: pointer;
        }
        .subject-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: #556ee6;
        }
        .subject-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        .note-item {
            border-left: 3px solid #556ee6;
            transition: all 0.2s;
        }
        .note-item:hover {
            border-left-color: #34c38f;
            background: #f8f9fc;
        }
        .stats-badge {
            font-size: 0.75rem;
            padding: 4px 10px;
            border-radius: 20px;
        }
        .web-result-card {
            border: 1px solid #e8ecf1;
            border-radius: 10px;
            padding: 12px;
            transition: all 0.2s;
            background: #fff;
        }
        .web-result-card:hover {
            border-color: #556ee6;
            box-shadow: var(--shadow-sm);
        }
        .import-btn {
            position: absolute;
            top: 8px;
            right: 8px;
            display: none;
        }
        .web-result-card:hover .import-btn {
            display: inline-block;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="bi bi-book-half me-2"></i>Subject Library</h2>
                <p class="text-muted mb-0">
                    Class <?php echo $active_class_id; ?> notes & notebooks 
                    <span class="badge bg-info ms-2"><?php echo sanitize($active_board_name); ?></span>
                </p>
            </div>
            <div>
                <span class="badge bg-primary"><i class="bi bi-building me-1"></i>Class <?php echo $active_class_id; ?></span>
                <span class="badge bg-success"><i class="bi bi-book me-1"></i><?php echo count($subjects); ?> Subjects</span>
            </div>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <?php if (!$selected_subject_id): ?>
        <!-- Subjects Grid -->
        <div class="row g-4">
            <?php foreach ($subjects as $subject): ?>
            <div class="col-lg-4 col-md-6">
                <div class="subject-card p-4 h-100">
                    <div class="d-flex align-items-start justify-content-between">
                        <div class="d-flex align-items-center gap-3">
                            <div class="subject-icon bg-primary bg-opacity-10 text-primary">
                                <i class="bi bi-book"></i>
                            </div>
                            <div>
                                <h5 class="mb-1 text-dark"><?php echo sanitize($subject['subject_name']); ?></h5>
                                <div class="d-flex gap-2 mt-1">
                                    <span class="badge bg-light text-dark border stats-badge">
                                        <i class="bi bi-file-text me-1"></i><?php echo $subject['notes_count']; ?> Notes
                                    </span>
                                    <span class="badge bg-light text-dark border stats-badge">
                                        <i class="bi bi-play-circle me-1"></i><?php echo $subject['media_count']; ?> Media
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top d-flex justify-content-between align-items-center">
                        <small class="text-muted"><?php echo $subject['content_count']; ?> items in library</small>
                        <div>
                            <button class="btn btn-sm btn-outline-primary me-1" onclick="openWebImport(<?php echo $subject['id']; ?>, '<?php echo sanitize($subject['subject_name']); ?>')" title="Import from web">
                                <i class="bi bi-cloud-download"></i> Import
                            </button>
                            <a href="?subject_id=<?php echo $subject['id']; ?>" class="btn btn-sm btn-primary">
                                <i class="bi bi-folder2-open"></i> Open
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (empty($subjects)): ?>
            <div class="col-12 text-center py-5 text-muted">
                <i class="bi bi-inbox display-1"></i>
                <p class="mt-2">No subjects found for Class <?php echo $active_class_id; ?> (<?php echo sanitize($active_board_name); ?>).</p>
                <p class="small">Please select a class with assigned subjects from your session.</p>
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <!-- Subject Detail View -->
        <div class="row">
            <div class="col-lg-3">
                <div class="muse-card mb-3">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-list me-2"></i>All Subjects</h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="list-group list-group-flush">
                            <a href="subject_library.php" class="list-group-item list-group-item-action">
                                <i class="bi bi-grid me-2 text-muted"></i>All Subjects
                            </a>
                            <?php foreach ($subjects as $subject): ?>
                            <a href="?subject_id=<?php echo $subject['id']; ?>" class="list-group-item list-group-item-action <?php echo $subject['id'] == $selected_subject_id ? 'active' : ''; ?>">
                                <i class="bi bi-book me-2"></i><?php echo sanitize($subject['subject_name']); ?>
                                <span class="badge bg-light text-dark border float-end"><?php echo $subject['content_count']; ?></span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-9">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0"><i class="bi bi-folder2-open me-2"></i><?php echo sanitize($selected_subject_name); ?></h5>
                    <div>
                        <button class="btn btn-outline-primary btn-sm me-1" onclick="openWebImport(<?php echo $selected_subject_id; ?>, '<?php echo sanitize($selected_subject_name); ?>')">
                            <i class="bi bi-cloud-download me-1"></i>Import from Web
                        </button>
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addNoteModal">
                            <i class="bi bi-plus-circle me-1"></i>Add Note
                        </button>
                    </div>
                </div>

                <?php if (!empty($subject_content)): ?>
                <div class="row g-3">
                    <?php foreach ($subject_content as $item): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="note-item card h-100 border-0 shadow-sm">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="badge bg-<?php echo $item['file_type']=='pdf'?'danger':($item['file_type']=='video'?'success':($item['file_type']=='image'?'primary':($item['file_type']=='text'?'info':'secondary'))); ?>">
                                        <i class="bi bi-<?php echo $item['file_type']=='pdf'?'file-earmark-pdf':($item['file_type']=='video'?'play-circle':($item['file_type']=='image'?'image':($item['file_type']=='text'?'file-text':'link45deg'))); ?> me-1"></i>
                                        <?php echo ucfirst($item['file_type']); ?>
                                    </span>
                                    <small class="text-muted"><?php echo date('d M', strtotime($item['created_at'])); ?></small>
                                </div>
                                <h6 class="card-title small fw-bold mb-1"><?php echo sanitize($item['title']); ?></h6>
                                <?php if ($item['description']): ?>
                                <p class="card-text small text-muted mb-2"><?php echo sanitize(substr($item['description'], 0, 100)); ?></p>
                                <?php endif; ?>
                                <?php if ($item['chapter_name']): ?>
                                <small class="text-muted"><i class="bi bi-bookmark me-1"></i><?php echo sanitize($item['chapter_name']); ?></small>
                                <?php endif; ?>
                                <div class="d-flex gap-2 mt-3">
                                    <?php if ($item['file_path']): ?>
                                    <a href="../<?php echo $item['file_path']; ?>" target="_blank" class="btn btn-sm btn-outline-primary flex-fill">
                                        <i class="bi bi-download me-1"></i>Download
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($item['external_url']): ?>
                                    <a href="<?php echo sanitize($item['external_url']); ?>" target="_blank" class="btn btn-sm btn-outline-success flex-fill">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Open
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($item['file_type'] === 'text'): ?>
                                    <button class="btn btn-sm btn-outline-info flex-fill" data-bs-toggle="modal" data-bs-target="#viewTextModal" data-text="<?php echo htmlspecialchars($item['description'] ?? '', ENT_QUOTES); ?>">
                                        <i class="bi bi-eye me-1"></i>Read
                                    </button>
                                    <?php endif; ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this note?')">
                                        <input type="hidden" name="content_id" value="<?php echo $item['id']; ?>">
                                        <button type="submit" name="delete_note" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-journal-text display-1"></i>
                    <p class="mt-2">No notes or notebooks added yet for <?php echo sanitize($selected_subject_name); ?>.</p>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addNoteModal">
                        <i class="bi bi-plus-circle me-1"></i>Add First Note
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Add Note Modal -->
    <div class="modal fade" id="addNoteModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i>Add Note / Notebook</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="addNoteForm">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Subject <span class="text-danger">*</span></label>
                                <select class="form-select" name="subject_id" id="noteSubject" required>
                                    <option value="">Choose Subject...</option>
                                    <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>" <?php echo $selected_subject_id == $subject['id'] ? 'selected' : ''; ?>><?php echo sanitize($subject['subject_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Chapter</label>
                                <select class="form-select" name="chapter_id" id="noteChapter">
                                    <option value="">No Specific Chapter</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="title" placeholder="e.g., Chapter 1 Notes, Lab Manual" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="2" placeholder="Brief description..."></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Type <span class="text-danger">*</span></label>
                                <select class="form-select" name="note_type" id="noteType" required>
                                    <option value="text">Text Note</option>
                                    <option value="pdf">PDF Document</option>
                                    <option value="doc">Word Document</option>
                                    <option value="link">External Link</option>
                                    <option value="image">Image</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="fileUploadField">
                                <label class="form-label">Upload File</label>
                                <input type="file" class="form-control" name="file" id="noteFile">
                            </div>
                            <div class="col-12" id="urlField" style="display:none;">
                                <label class="form-label">URL</label>
                                <input type="text" class="form-control" name="external_url" placeholder="https://...">
                            </div>
                            <div class="col-12" id="textField">
                                <label class="form-label">Note Content</label>
                                <textarea class="form-control" name="content_text" rows="6" placeholder="Write your notes here..."></textarea>
                            </div>
                        </div>
                        <div class="mt-3 text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="add_note" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- View Text Modal -->
    <div class="modal fade" id="viewTextModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-file-text me-2"></i>Note Content</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="bg-light p-3 rounded" style="white-space: pre-wrap; font-family: inherit; max-height: 60vh; overflow-y: auto;" id="viewTextContent"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Web Import Modal -->
    <div class="modal fade" id="webImportModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cloud-download me-2"></i>Import from Web - <span id="webImportSubjectName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form method="GET" class="row g-3 mb-4" id="webSearchForm">
                        <div class="col-md-4">
                            <label class="form-label">Search Query</label>
                            <input type="text" class="form-control" name="q" id="webSearchQuery" placeholder="e.g., Photosynthesis, Fractions, Grammar" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Type</label>
                            <select class="form-select" name="type" id="webSearchType">
                                <option value="all">All</option>
                                <option value="notes">Notes</option>
                                <option value="video">Videos</option>
                                <option value="book">Books</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Board</label>
                            <select class="form-select" name="board_id" id="webSearchBoard">
                                <option value="0">General</option>
                                <?php
                                $boards = $pdo->query("SELECT id, board_name FROM educational_boards ORDER BY board_name")->fetchAll();
                                foreach ($boards as $b):
                                ?>
                                <option value="<?php echo $b['id']; ?>" <?php echo $active_board_id == $b['id'] ? 'selected' : ''; ?>><?php echo sanitize($b['board_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Topic</label>
                            <input type="text" class="form-control" name="topic" id="webSearchTopic" placeholder="e.g., Computer Science, Algebra, Grammar">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Chapter</label>
                            <select class="form-select" name="chapter_id" id="webSearchChapter">
                                <option value="">All Chapters</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search me-1"></i>Search</button>
                        </div>
                        <input type="hidden" name="subject_id" id="webSearchSubjectId">
                    </form>

                    <div id="webSearchResults">
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-search display-1"></i>
                            <p class="mt-2">Search for notes, videos, and books from free web sources.</p>
                            <p class="small">Results from OpenStax, Wikipedia, Google Books, YouTube, and more.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const activeClassId = <?php echo json_encode($active_class_id); ?>;
    const activeBoardId = <?php echo json_encode($active_board_id); ?>;
    const activeBoardName = <?php echo json_encode($active_board_name); ?>;
    let currentImportSubjectId = 0;
    let currentImportSubjectName = '';
    
    // Load chapters when subject changes
    function loadNoteChapters(subjectId) {
        const select = document.getElementById('noteChapter');
        if (!select) return;
        select.innerHTML = '<option value="">No Specific Chapter</option>';
        if (!subjectId) return;
        fetch('get_chapters.php?subject_id=' + subjectId)
            .then(r => r.json())
            .then(data => {
                data.forEach(ch => {
                    select.innerHTML += '<option value="' + ch.id + '">' + ch.chapter_name + '</option>';
                });
            })
            .catch(() => {});
    }

    function loadWebImportChapters(subjectId) {
        const select = document.getElementById('webSearchChapter');
        if (!select) return;
        select.innerHTML = '<option value="">All Chapters</option>';
        if (!subjectId) return;
        fetch('get_chapters.php?subject_id=' + subjectId)
            .then(r => r.json())
            .then(data => {
                data.forEach(ch => {
                    select.innerHTML += '<option value="' + ch.id + '">' + ch.chapter_name + '</option>';
                });
            })
            .catch(() => {});
    }

    // Toggle form fields based on note type
    document.getElementById('noteType')?.addEventListener('change', function() {
        const type = this.value;
        const fileDiv = document.getElementById('fileUploadField');
        const urlDiv = document.getElementById('urlField');
        const textDiv = document.getElementById('textField');
        
        fileDiv.style.display = 'none';
        urlDiv.style.display = 'none';
        textDiv.style.display = 'none';
        
        if (type === 'text') {
            textDiv.style.display = 'block';
        } else if (type === 'link') {
            urlDiv.style.display = 'block';
        } else {
            fileDiv.style.display = 'block';
        }
    });

    // Load chapters when subject changes in modal
    document.getElementById('noteSubject')?.addEventListener('change', function() {
        loadNoteChapters(this.value);
    });

    // View text modal
    document.getElementById('viewTextModal')?.addEventListener('show.bs.modal', function(e) {
        const text = e.relatedTarget?.dataset?.text || '';
        document.getElementById('viewTextContent').textContent = text || 'No content available.';
    });

    // Web Import functions
    function openWebImport(subjectId, subjectName) {
        currentImportSubjectId = subjectId;
        currentImportSubjectName = subjectName;
        document.getElementById('webImportSubjectName').textContent = subjectName;
        document.getElementById('webSearchSubjectId').value = subjectId;
        document.getElementById('webSearchQuery').value = subjectName;
        
        // Load chapters for this subject
        loadWebImportChapters(subjectId);
        
        const modal = new bootstrap.Modal(document.getElementById('webImportModal'));
        modal.show();
    }

    let webImportResults = [];

    document.getElementById('webSearchForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        const query = document.getElementById('webSearchQuery').value.trim();
        const type = document.getElementById('webSearchType').value;
        const boardId = document.getElementById('webSearchBoard').value;
        const chapterId = document.getElementById('webSearchChapter').value;
        const subjectId = document.getElementById('webSearchSubjectId').value;
        const topic = document.getElementById('webSearchTopic').value.trim();
        
        if (!query && !topic) return;
        
        const resultsDiv = document.getElementById('webSearchResults');
        resultsDiv.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div><p class="mt-2">Searching web sources...</p></div>';
        
        let searchQuery = query;
        if (!searchQuery && topic) {
            searchQuery = topic;
        } else if (topic) {
            searchQuery += ' ' + topic;
        }
        
        let url = 'subject_library_api.php?q=' + encodeURIComponent(searchQuery) + '&type=' + type + '&board_id=' + boardId + '&subject_id=' + subjectId;
        if (chapterId) url += '&chapter_id=' + chapterId;
        
        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (!data.success || !data.results.length) {
                    resultsDiv.innerHTML = '<div class="text-center py-5 text-muted"><i class="bi bi-emoji-frown display-1"></i><p class="mt-2">No results found. Try a different search term.</p></div>';
                    return;
                }
                
                webImportResults = data.results;
                
                let html = '<div class="row g-3">';
                html += '<div class="col-12"><small class="text-muted">Found ' + data.count + ' results from ' + data.results.map(r => r.source).filter((v,i,a) => a.indexOf(v) === i).join(', ') + '</small></div>';
                
                data.results.forEach((item, index) => {
                    const typeBadge = item.type === 'video' ? 'success' : (item.type === 'book' ? 'warning' : (item.type === 'notes' ? 'info' : 'secondary'));
                    html += '<div class="col-md-6 col-lg-4">';
                    html += '<div class="web-result-card h-100 position-relative">';
                    html += '<button class="btn btn-sm btn-success import-btn" data-index="' + index + '" title="Import to library">';
                    html += '<i class="bi bi-plus-circle"></i> Import</button>';
                    html += '<div class="d-flex justify-content-between align-items-start mb-2">';
                    html += '<span class="badge bg-' + typeBadge + '"><i class="bi bi-' + (item.icon || 'link45deg') + ' me-1"></i>' + item.type + '</span>';
                    html += '<small class="text-muted">' + (item.board_supported || '') + '</small>';
                    html += '</div>';
                    html += '<h6 class="small fw-bold mb-1">' + escapeHtml(item.title) + '</h6>';
                    html += '<p class="card-text small text-muted mb-2">' + escapeHtml(substr(item.description, 0, 120)) + '</p>';
                    html += '<a href="' + escapeHtml(item.url) + '" target="_blank" class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-box-arrow-up-right me-1"></i>Open Source</a>';
                    html += '</div></div>';
                });
                
                html += '</div>';
                resultsDiv.innerHTML = html;
            })
            .catch(err => {
                resultsDiv.innerHTML = '<div class="text-center py-5 text-muted"><i class="bi bi-wifi-off display-1"></i><p class="mt-2">Network error. Please try again.</p></div>';
            });
    });

    // Event delegation for import buttons
    document.getElementById('webSearchResults')?.addEventListener('click', function(e) {
        const btn = e.target.closest('.import-btn');
        if (!btn) return;
        
        const index = parseInt(btn.dataset.index);
        const item = webImportResults[index];
        if (!item) return;
        
        if (!confirm('Import "' + item.title + '" to your library?')) return;
        
        const chapterId = document.getElementById('webSearchChapter')?.value || '';
        const subjectId = document.getElementById('webSearchSubjectId').value;
        
        const formData = new FormData();
        formData.append('import_from_web', '1');
        formData.append('subject_id', subjectId);
        formData.append('chapter_id', chapterId);
        formData.append('title', item.title);
        formData.append('description', item.description);
        formData.append('url', item.url);
        formData.append('source', item.source);
        formData.append('item_type', item.type);
        
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        
        fetch('', {
            method: 'POST',
            body: formData
        })
        .then(r => r.text())
        .then(() => {
            btn.innerHTML = '<i class="bi bi-check"></i> Imported';
            btn.classList.remove('btn-success');
            btn.classList.add('btn-success');
            setTimeout(() => {
                btn.innerHTML = '<i class="bi bi-plus-circle"></i> Import';
                btn.disabled = false;
            }, 1500);
        })
        .catch(() => {
            btn.innerHTML = '<i class="bi bi-x"></i> Failed';
            btn.classList.remove('btn-success');
            btn.classList.add('btn-danger');
            setTimeout(() => {
                btn.innerHTML = '<i class="bi bi-plus-circle"></i> Import';
                btn.disabled = false;
            }, 1500);
        });
    });

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function substr(str, len) {
        if (!str) return '';
        return str.length > len ? str.substring(0, len) + '...' : str;
    }

    // Auto-load chapters if subject is pre-selected
    <?php if ($selected_subject_id): ?>
    loadNoteChapters(<?php echo $selected_subject_id; ?>);
    <?php endif; ?>
    </script>

    <?php include 'ai_tutor_widget.php'; ?>
</body>
</html>
