<?php
require_once '../config/database.php';
requireAuth();

$class_id = (int)($_GET['class'] ?? 0);
$subject_id = (int)($_GET['subject'] ?? 0);
$chapter_id = (int)($_GET['chapter'] ?? 0);
$search = sanitize($_GET['search'] ?? '');
$type_filter = sanitize($_GET['type'] ?? '');

// Get all classes
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();

// Build query
$query = "SELECT c.*, cl.class_name, s.subject_name as lookup_subject_name, ch.chapter_name, u.name as uploader_name 
    FROM content c
    JOIN classes cl ON c.class_id = cl.id
    LEFT JOIN subjects s ON c.subject_id = s.id
    LEFT JOIN chapters ch ON c.chapter_id = ch.id
    LEFT JOIN users u ON c.uploaded_by = u.id
    WHERE 1=1";
$params = [];

if ($class_id) { $query .= " AND c.class_id = ?"; $params[] = $class_id; }
if ($subject_id) { $query .= " AND c.subject_id = ?"; $params[] = $subject_id; }
if ($chapter_id) { $query .= " AND c.chapter_id = ?"; $params[] = $chapter_id; }
if ($search) { $query .= " AND (c.title LIKE ? OR c.description LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($type_filter) { $query .= " AND c.file_type = ?"; $params[] = $type_filter; }

$query .= " ORDER BY c.created_at DESC LIMIT 50";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$all_content = $stmt->fetchAll();

// Get subjects for selected class
$subjects = [];
if ($class_id) {
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE class_id = ? ORDER BY subject_name");
    $stmt->execute([$class_id]);
    $subjects = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Content Library - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="bi bi-mortarboard"></i> Content Library</a>
            <div class="ms-auto">
                <a href="../<?php echo isAdmin()?'admin/index.php':(isTeacher()?'teacher/select_session.php':'student/index.php'); ?>" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <!-- Filters -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small">Class</label>
                        <select class="form-select form-select-sm" name="class" onchange="this.form.submit()">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo $class_id == $c['id'] ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Subject</label>
                        <select class="form-select form-select-sm" name="subject" onchange="this.form.submit()">
                            <option value="">All Subjects</option>
                            <?php foreach ($subjects as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo $subject_id == $s['id'] ? 'selected':''; ?>><?php echo sanitize($s['subject_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Type</label>
                        <select class="form-select form-select-sm" name="type" onchange="this.form.submit()">
                            <option value="">All Types</option>
                            <option value="image" <?php echo $type_filter=='image'?'selected':''; ?>>Image</option>
                            <option value="video" <?php echo $type_filter=='video'?'selected':''; ?>>Video</option>
                            <option value="pdf" <?php echo $type_filter=='pdf'?'selected':''; ?>>PDF</option>
                            <option value="doc" <?php echo $type_filter=='doc'?'selected':''; ?>>Document</option>
                            <option value="link" <?php echo $type_filter=='link'?'selected':''; ?>>Link</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Search</label>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" name="search" placeholder="Search content..." value="<?php echo sanitize($search); ?>">
                            <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
                        </div>
                    <div class="col-md-auto">
                        <a href="index.php" class="btn btn-secondary btn-sm"><i class="bi bi-x-circle"></i> Clear</a>
                    </div>
                </form>
            </div>

        <!-- Content Grid -->
        <div class="row g-4">
            <div class="col-12">
                <h5 class="mb-3"><?php echo count($all_content); ?> Results Found</h5>
            </div>
            <?php foreach ($all_content as $item): ?>
            <div class="col-lg-3 col-md-4 col-sm-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-img-top bg-light d-flex align-items-center justify-content-center" style="height:140px;">
                        <?php if ($item['file_type'] == 'image' && $item['file_path']): ?>
                        <img src="../<?php echo $item['file_path']; ?>" alt="" style="max-height:100%;max-width:100%;object-fit:contain;">
                        <?php else: ?>
                        <i class="bi bi-file-earmark-<?php echo $item['file_type']; ?> display-3 text-<?php echo $item['file_type']=='pdf'?'danger':($item['file_type']=='video'?'success':'primary'); ?>"></i>
                        <?php endif; ?>
                    </div>
                    <div class="card-body py-2">
                        <h6 class="card-title small mb-1"><?php echo sanitize($item['title']); ?></h6>
                        <div class="d-flex gap-1 mb-1">
                            <span class="badge bg-light text-dark border px-2 py-1" style="font-size:10px;"><?php echo sanitize($item['class_name']); ?></span>
                            <span class="badge bg-light text-dark border px-2 py-1" style="font-size:10px;"><?php echo sanitize($item['subject_name']); ?></span>
                        </div>
                        <?php if ($item['chapter_name']): ?>
                        <small class="text-muted d-block" style="font-size:10px;"><i class="bi bi-list-ul"></i> <?php echo sanitize($item['chapter_name']); ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer bg-white border-0 pt-0">
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="text-muted"><i class="bi bi-eye"></i> <?php echo $item['access_count']; ?></small>
                            <a href="../content/view.php?id=<?php echo $item['id']; ?>" class="btn btn-primary btn-sm py-0">Open</a>
                        </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($all_content)): ?>
            <div class="col-12 text-center py-5">
                <i class="bi bi-folder2-open display-1 text-muted"></i>
                <p class="text-muted mt-3">No content found matching your criteria.</p>
            </div>
            <?php endif; ?>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
