<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_content'])) {
        $class_id = (int)$_POST['class_id'];
        $subject_id = (int)$_POST['subject_id'];
        $title = sanitize($_POST['title']);
        $description = sanitize($_POST['description']);
        $file_type = sanitize($_POST['file_type']);
        $external_url = sanitize($_POST['external_url']);

        if (!empty($title) && !empty($class_id) && !empty($subject_id)) {
            $file_path = null;
            $file_size = 0;

            // Handle file upload
            if ($file_type !== 'link' && isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
                $file = $_FILES['file'];
                $allowed_types = [
                    'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                    'video' => ['mp4', 'webm', 'ogg', 'mov'],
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
                    INSERT INTO content (class_id, subject_id, title, description, file_path, file_type, external_url, file_size, uploaded_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$class_id, $subject_id, $title, $description, $file_path, $file_type, $external_url, $file_size, $_SESSION['user_id']]);
                $message = 'Content added successfully!';
                logActivity($_SESSION['user_id'], "Added content: $title", 'admin/content.php');
            }
        }
    } elseif (isset($_POST['delete_content'])) {
        $id = (int)$_POST['content_id'];
        $stmt = $pdo->prepare("DELETE FROM content WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Content deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted content ID: $id", 'admin/content.php');
    }
}

// Get filters
$filter_class = (int)($_GET['class'] ?? 0);
$filter_subject = (int)($_GET['subject'] ?? 0);
$filter_board = (int)($_GET['board'] ?? 0);

// Get classes and subjects for filters
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();
$boards = $pdo->query("SELECT * FROM educational_boards ORDER BY board_name")->fetchAll();

$subjects_query = "SELECT * FROM subjects WHERE 1=1";
$params = [];
if ($filter_class) {
    $subjects_query .= " AND class_id = ?";
    $params[] = $filter_class;
}
if ($filter_board > 0) {
    // Include general subjects along with board-specific ones
    $subjects_query .= " AND (board_id = ? OR board_id IS NULL OR board_id = 0)";
    $params[] = $filter_board;
}
$stmt = $pdo->prepare($subjects_query);
$stmt->execute($params);
$subjects = $stmt->fetchAll();

// Get content
$content_query = "
    SELECT c.*, cl.class_name, s.subject_name 
    FROM content c 
    JOIN classes cl ON c.class_id = cl.id 
    JOIN subjects s ON c.subject_id = s.id 
    WHERE 1=1
";
$params = [];
if ($filter_class) {
    $content_query .= " AND c.class_id = ?";
    $params[] = $filter_class;
}
if ($filter_subject) {
    $content_query .= " AND c.subject_id = ?";
    $params[] = $filter_subject;
}
$content_query .= " ORDER BY c.created_at DESC";
$stmt = $pdo->prepare($content_query);
$stmt->execute($params);
$all_content = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-file-earmark"></i> Manage Content</h2>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row mb-3">
    <div class="col-md-6">
        <form method="GET" class="row g-2">
            <div class="col-auto">
                <select class="form-select" name="board" id="contentBoard" onchange="this.form.submit()">
                    <option value="0" <?php echo $filter_board == 0 ? 'selected':''; ?>>All Boards</option>
                    <?php foreach ($boards as $b): ?>
                        <option value="<?php echo $b['id']; ?>" <?php echo $filter_board == $b['id'] ? 'selected':''; ?>><?php echo sanitize($b['board_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <select class="form-select" name="class" id="contentFilterClass" onchange="this.form.submit()">
                    <option value="0">All Classes</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo $filter_class == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo sanitize($class['class_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <select class="form-select" name="subject" id="contentFilterSubject" onchange="this.form.submit()">
                    <option value="0">All Subjects</option>
                    <?php foreach ($subjects as $subject): ?>
                        <option value="<?php echo $subject['id']; ?>" <?php echo $filter_subject == $subject['id'] ? 'selected' : ''; ?>>
                            <?php echo sanitize($subject['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<div class="row">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">Upload Content</h5>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label">Class</label>
                        <select class="form-select" name="class_id" id="contentClass" required>
                            <option value="">Choose...</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['id']; ?>"><?php echo sanitize($class['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <select class="form-select" name="subject_id" id="contentSubject" required>
                            <option value="">Choose...</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" class="form-control" name="title" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Content Type</label>
                        <select class="form-select" name="file_type" id="fileType" required>
                            <option value="image">Image</option>
                            <option value="video">Video</option>
                            <option value="pdf">PDF</option>
                            <option value="doc">Document</option>
                            <option value="link">External Link</option>
                        </select>
                    </div>
                    <div class="mb-3" id="fileUploadDiv">
                        <label class="form-label">Upload File</label>
                        <input type="file" class="form-control" name="file" id="fileInput">
                        <small class="text-muted">Max size: 100MB</small>
                    </div>
                    <div class="mb-3" id="urlInputDiv" style="display:none;">
                        <label class="form-label">External URL</label>
                        <input type="text" class="form-control" name="external_url" placeholder="https://...">
                    </div>
                    <button type="submit" name="add_content" class="btn btn-primary w-100">
                        <i class="bi bi-upload"></i> Upload Content
                    </button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">All Content (<?php echo count($all_content); ?>)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Title</th>
                                <th>Class</th>
                                <th>Subject</th>
                                <th>Type</th>
                                <th>Views</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($all_content as $content): ?>
                                <tr>
                                    <td><?php echo sanitize($content['title']); ?></td>
                                    <td><?php echo sanitize($content['class_name']); ?></td>
                                    <td><?php echo sanitize($content['subject_name']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $content['file_type'] == 'image' ? 'primary' : 
                                                ($content['file_type'] == 'video' ? 'success' : 
                                                ($content['file_type'] == 'pdf' ? 'danger' : 
                                                ($content['file_type'] == 'doc' ? 'warning' : 'info'))); 
                                        ?>">
                                            <?php echo ucfirst($content['file_type']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $content['access_count']; ?></td>
                                    <td>
                                        <form method="POST" style="display: inline;" 
                                              onsubmit="return confirm('Delete this content?')">
                                            <input type="hidden" name="content_id" value="<?php echo $content['id']; ?>">
                                            <button type="submit" name="delete_content" class="btn btn-danger btn-sm">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($all_content)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No content found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('fileType').addEventListener('change', function() {
    if (this.value === 'link') {
        document.getElementById('fileUploadDiv').style.display = 'none';
        document.getElementById('urlInputDiv').style.display = 'block';
    } else {
        document.getElementById('fileUploadDiv').style.display = 'block';
        document.getElementById('urlInputDiv').style.display = 'none';
    }
});

document.getElementById('contentClass').addEventListener('change', function() {
    const classId = this.value;
    const boardId = document.getElementById('contentBoard') ? document.getElementById('contentBoard').value : 0;
    fetch('get_subjects.php?class_id=' + classId + '&board_id=' + boardId)
        .then(r => r.json())
        .then(data => {
            const select = document.getElementById('contentSubject');
            select.innerHTML = '<option value="">Choose...</option>';
            data.forEach(s => {
                select.innerHTML += `<option value="${s.id}">${s.subject_name}</option>`;
            });
        });
});

// Update subjects when board filter changes
if (document.getElementById('contentBoard')) {
    document.getElementById('contentBoard').addEventListener('change', function() {
        const classSelect = document.getElementById('contentClass');
        if (classSelect && classSelect.value) {
            classSelect.dispatchEvent(new Event('change'));
        }
    });
}
</script>
