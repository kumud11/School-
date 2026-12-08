<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';

// ============================================
// Create / Save lesson plan format (dummy template)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_format'])) {
    $format_id = (int)($_POST['format_id'] ?? 0);
    $format_name = sanitize($_POST['format_name']);
    $format_content = trim($_POST['format_content'] ?? '');

    if (!empty($format_name)) {
        if ($format_content === '') {
            // Build a default format from uploaded file text if no content was typed
            if (isset($_FILES['format_file']) && $_FILES['format_file']['error'] === 0) {
                $tmp = $_FILES['format_file']['tmp_name'];
                $format_content = file_get_contents($tmp);
                $format_content = mb_convert_encoding($format_content, 'UTF-8', 'auto');
            }
        }

        if ($format_id) {
            $stmt = $pdo->prepare("UPDATE lesson_plan_formats SET format_name=?, format_content=? WHERE id=? AND teacher_id=?");
            $stmt->execute([$format_name, $format_content, $format_id, $_SESSION['user_id']]);
            $message = 'Lesson plan format updated!';
        } else {
            $stmt = $pdo->prepare("INSERT INTO lesson_plan_formats (teacher_id, format_name, format_content) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $format_name, $format_content]);
            $message = 'Lesson plan format saved!';
        }
        logActivity($_SESSION['user_id'], "Saved lesson plan format: $format_name", 'whiteboard/lesson_formats.php');
        header('Location: lesson_formats.php?msg=' . urlencode($message));
        exit();
    } else {
        $error = 'Please enter a format name.';
    }
}

// ============================================
// Upload dummy lesson plan format file
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_format'])) {
    $format_name = sanitize($_POST['format_name']);
    if (!empty($format_name) && isset($_FILES['format_file']) && $_FILES['format_file']['error'] === 0) {
        $file = $_FILES['format_file'];
        $allowed = ['pdf', 'doc', 'docx', 'txt'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            $error = 'Invalid format file type. Allowed: ' . implode(', ', $allowed);
        } elseif ($file['size'] > 20 * 1024 * 1024) {
            $error = 'Format file must be less than 20MB';
        } else {
            $upload_dir = UPLOAD_DIR . 'formats/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $filename = uniqid() . '_format_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                // Try to extract text from the file for use as format content
                $content = '';
                if ($ext === 'txt') {
                    $content = file_get_contents($upload_dir . $filename);
                }
                $stmt = $pdo->prepare("INSERT INTO lesson_plan_formats (teacher_id, format_name, format_content, file_path, file_type) VALUES (?, ?, ?, ?, 'uploaded')");
                $stmt->execute([$_SESSION['user_id'], $format_name, $content, 'uploads/formats/' . $filename]);
                $message = 'Lesson plan format uploaded successfully!';
                logActivity($_SESSION['user_id'], "Uploaded lesson plan format: $format_name", 'whiteboard/lesson_formats.php');
                header('Location: lesson_formats.php?msg=' . urlencode($message));
                exit();
            } else {
                $error = 'Failed to upload format file.';
            }
        }
    } else {
        $error = 'Please provide a format name and select a file.';
    }
}

// ============================================
// Delete format
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_format'])) {
    $id = (int)$_POST['format_id'];
    $stmt = $pdo->prepare("SELECT * FROM lesson_plan_formats WHERE id = ? AND teacher_id = ?");
    $stmt->execute([$id, $_SESSION['user_id']]);
    $fmt = $stmt->fetch();
    if ($fmt) {
        if ($fmt['file_path']) {
            $fp = __DIR__ . '/../' . $fmt['file_path'];
            if (file_exists($fp)) unlink($fp);
        }
        $stmt = $pdo->prepare("DELETE FROM lesson_plan_formats WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Format deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted lesson plan format: {$fmt['format_name']}", 'whiteboard/lesson_formats.php');
    }
}

$message = isset($_GET['msg']) ? sanitize($_GET['msg']) : $message;

// Load formats
$stmt = $pdo->prepare("SELECT * FROM lesson_plan_formats WHERE teacher_id = ? ORDER BY created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$formats = $stmt->fetchAll();

// Editing format
$editing_format = null;
if (isset($_GET['edit']) && (int)$_GET['edit']) {
    foreach ($formats as $f) {
        if ($f['id'] === (int)$_GET['edit']) { $editing_format = $f; break; }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lesson Plan Formats - LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .format-drop {
            border: 2px dashed #c0c4cc;
            border-radius: 10px;
            padding: 24px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            background: #f8f9fc;
        }
        .format-drop:hover { border-color: var(--primary); background: var(--primary-light); }
        .placeholder-chip {
            background: var(--primary-light);
            color: var(--primary);
            border-radius: 6px;
            padding: 2px 8px;
            font-size: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-block;
        }
        .placeholder-chip:hover { background: var(--primary); color: #fff; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="../teacher/select_session.php"><i class="bi bi-mortarboard"></i> LMS Teacher</a>
            <span class="navbar-text text-white-50"><i class="bi bi-file-earmark-text"></i> Lesson Plan Formats</span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="sessions.php?tab=plans" class="btn btn-outline-light btn-sm"><i class="bi bi-journal-text"></i> Lesson Plans</a>
                <a href="../teacher/select_session.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-file-earmark-text me-2"></i>Lesson Plan Formats (Templates)</h2>
            <span class="badge bg-primary fs-6"><i class="bi bi-stars"></i> AI Uses These Formats</span>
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

        <!-- How it works info -->
        <div class="alert alert-info d-flex align-items-center">
            <i class="bi bi-info-circle fs-4 me-3"></i>
            <div>
                <strong>How it works:</strong> Create or upload a "dummy" lesson plan format (template) below. The AI will generate new lesson plans
                following <strong>your</strong> structure and instructions. Use placeholders like <code>{Topic}</code>, <code>{Duration}</code>, <code>{Class}</code>, <code>{Subject}</code>
                to tell the AI exactly where to place content.
            </div>
        </div>

        <div class="row g-4">
            <!-- Create / Upload Format -->
            <div class="col-lg-5">
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-plus-circle me-2"></i><?php echo $editing_format ? 'Edit' : 'Create'; ?> Format</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <?php if ($editing_format): ?>
                            <input type="hidden" name="format_id" value="<?php echo $editing_format['id']; ?>">
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label">Format Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="format_name" value="<?php echo $editing_format ? sanitize($editing_format['format_name']) : ''; ?>" placeholder="e.g., CBSE Standard Format" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Format Content (Template)</label>
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Topic}')">{Topic}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Duration}')">{Duration}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Class}')">{Class}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Subject}')">{Subject}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Chapter}')">{Chapter}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Objectives}')">{Objectives}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Materials}')">{Materials}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Activities}')">{Activities}</span>
                                    <span class="placeholder-chip" onclick="insertPlaceholder('{Assessment}')">{Assessment}</span>
                                </div>
                                <textarea class="form-control" name="format_content" id="formatContent" rows="10" placeholder="Paste your dummy lesson plan format here. Use placeholders like {Topic}, {Duration}, {Objectives}, {Activities}, {Assessment} to define the structure..."><?php echo $editing_format ? htmlspecialchars($editing_format['format_content']) : ''; ?></textarea>
                                <small class="text-muted">The AI fills in the placeholders according to your structure.</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Or Upload a Dummy Format File (TXT/DOC/PDF)</label>
                                <div class="format-drop" onclick="document.getElementById('formatFileInput').click()">
                                    <i class="bi bi-file-earmark-arrow-up display-5 text-muted"></i>
                                    <p class="mb-1 mt-2 small text-muted">Click to choose a dummy lesson plan file</p>
                                    <small class="text-muted">TXT, DOC, DOCX, PDF (max 20MB)</small>
                                </div>
                                <input type="file" class="d-none" name="format_file" id="formatFileInput" accept=".pdf,.doc,.docx,.txt">
                            </div>

                            <button type="submit" name="save_format" class="btn btn-primary w-100">
                                <i class="bi bi-save"></i> <?php echo $editing_format ? 'Update Format' : 'Save Format'; ?>
                            </button>
                            <?php if ($editing_format): ?>
                            <a href="lesson_formats.php" class="btn btn-outline-secondary w-100 mt-2"><i class="bi bi-x-circle"></i> Cancel Edit</a>
                            <?php else: ?>
                            <button type="submit" name="upload_format" class="btn btn-success w-100 mt-2">
                                <i class="bi bi-cloud-arrow-up"></i> Save with Uploaded File
                            </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Format List -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="bi bi-collection me-2"></i>My Formats (<?php echo count($formats); ?>)</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 modern-table">
                                <thead><tr><th>Name</th><th>Type</th><th>Created</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($formats as $f): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo sanitize($f['format_name']); ?></strong>
                                            <?php if ($f['format_content']): ?>
                                            <small class="d-block text-muted text-truncate" style="max-width:300px;"><?php echo sanitize(substr($f['format_content'], 0, 80)); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($f['file_type'] === 'uploaded'): ?>
                                            <span class="badge bg-info"><i class="bi bi-paperclip"></i> File</span>
                                            <?php else: ?>
                                            <span class="badge bg-primary"><i class="bi bi-pencil-square"></i> Created</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted small"><?php echo date('d M Y', strtotime($f['created_at'])); ?></td>
                                        <td>
                                            <div class="d-flex gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#viewFormatModal<?php echo $f['id']; ?>" title="View"><i class="bi bi-eye"></i></button>
                                                <a href="lesson_formats.php?edit=<?php echo $f['id']; ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
                                                <?php if ($f['file_path']): ?>
                                                <a href="../<?php echo $f['file_path']; ?>" target="_blank" class="btn btn-sm btn-outline-info" title="Open File"><i class="bi bi-file-earmark"></i></a>
                                                <?php endif; ?>
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this format?')">
                                                    <input type="hidden" name="format_id" value="<?php echo $f['id']; ?>">
                                                    <button type="submit" name="delete_format" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- View Modal -->
                                    <div class="modal fade" id="viewFormatModal<?php echo $f['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title"><?php echo sanitize($f['format_name']); ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <pre class="bg-light p-3 rounded" style="white-space:pre-wrap;"><?php echo htmlspecialchars($f['format_content'] ?: '(No text content - uploaded file)'); ?></pre>
                                                </div>
                                                <div class="modal-footer">
                                                    <?php if ($f['file_path']): ?>
                                                    <a href="../<?php echo $f['file_path']; ?>" target="_blank" class="btn btn-outline-info"><i class="bi bi-file-earmark"></i> Open File</a>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    <?php if (empty($formats)): ?>
                                    <tr><td colspan="4" class="text-center py-5 text-muted">
                                        <i class="bi bi-file-earmark-text display-4"></i>
                                        <p class="mt-2">No formats yet. Create or upload a dummy lesson plan format.</p>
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
        function insertPlaceholder(ph) {
            const ta = document.getElementById('formatContent');
            const start = ta.selectionStart;
            const end = ta.selectionEnd;
            ta.value = ta.value.substring(0, start) + ph + ta.value.substring(end);
            ta.focus();
            ta.selectionStart = ta.selectionEnd = start + ph.length;
        }
    </script>
</body>
</html>
