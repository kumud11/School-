<?php
require_once '../config/database.php';
requireAuth();

if (isAdmin()) {
    redirect('../admin/index.php');
}

$class_id = isset($_GET['class']) ? (int)$_GET['class'] : 0;
$subject_id = isset($_GET['subject']) ? (int)$_GET['subject'] : 0;

if (!$class_id || !$subject_id) {
    redirect('../frontend/');
}

// Get class and subject info
$stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM subjects WHERE id = ? AND class_id = ?");
$stmt->execute([$subject_id, $class_id]);
$subject = $stmt->fetch();

if (!$class || !$subject) {
    redirect('../frontend/');
}

// Get content for this subject
$stmt = $pdo->prepare("
    SELECT * FROM content 
    WHERE class_id = ? AND subject_id = ? 
    ORDER BY created_at DESC
");
$stmt->execute([$class_id, $subject_id]);
$contents = $stmt->fetchAll();

// Track content access
if (!empty($contents)) {
    $content_ids = array_column($contents, 'id');
    $placeholders = implode(',', array_fill(0, count($content_ids), '?'));
    $stmt = $pdo->prepare("UPDATE content SET access_count = access_count + 1 WHERE id IN ($placeholders)");
    $stmt->execute($content_ids);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo sanitize($subject['subject_name']); ?> - <?php echo sanitize($class['class_name']); ?> | KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="../frontend/">
<i class="bi bi-mortarboard"></i> KK Guru
            </a>
            <div class="ms-auto">
                <span class="text-white me-3">Welcome, <?php echo sanitize($_SESSION['user_name']); ?></span>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container py-5">
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="../frontend/">Classes</a></li>
                <li class="breadcrumb-item"><a href="?class=<?php echo $class_id; ?>"><?php echo sanitize($class['class_name']); ?></a></li>
                <li class="breadcrumb-item active"><?php echo sanitize($subject['subject_name']); ?></li>
            </ol>
        </nav>

        <div class="row mb-4">
            <div class="col-12">
                <h2><i class="bi bi-book"></i> <?php echo sanitize($subject['subject_name']); ?></h2>
                <p class="text-muted"><?php echo sanitize($class['class_name']); ?></p>
            </div>
        </div>

        <?php if (empty($contents)): ?>
            <div class="text-center py-5">
                <i class="bi bi-file-earmark display-1 text-muted"></i>
                <p class="text-muted mt-3">No content available for this subject yet.</p>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($contents as $content): ?>
                    <div class="col-lg-6 col-xl-4">
                        <div class="card content-card border-0 shadow-sm h-100">
                            <div class="card-header bg-white border-0">
                                <h5 class="card-title mb-0"><?php echo sanitize($content['title']); ?></h5>
                            </div>
                            <div class="card-body">
                                <?php if ($content['description']): ?>
                                    <p class="text-muted"><?php echo sanitize($content['description']); ?></p>
                                <?php endif; ?>
                                
                                <?php if ($content['file_type'] == 'image' && $content['file_path']): ?>
                                    <div class="text-center">
                                        <img src="../<?php echo $content['file_path']; ?>" 
                                             class="img-fluid rounded content-preview" 
                                             alt="<?php echo sanitize($content['title']); ?>"
                                             data-bs-toggle="modal" data-bs-target="#imageModal"
                                             onclick="showImage('<?php echo $content['file_path']; ?>', '<?php echo sanitize($content['title']); ?>')">
                                    </div>
                                <?php elseif ($content['file_type'] == 'video' && $content['file_path']): ?>
                                    <video controls class="w-100 rounded">
                                        <source src="../<?php echo $content['file_path']; ?>" type="video/mp4">
                                        Your browser does not support the video tag.
                                    </video>
                                <?php elseif ($content['file_type'] == 'pdf' && $content['file_path']): ?>
                                    <div class="text-center py-3">
                                        <i class="bi bi-file-earmark-pdf display-4 text-danger"></i>
                                        <p class="mt-2">PDF Document</p>
                                        <a href="../<?php echo $content['file_path']; ?>" target="_blank" 
                                           class="btn btn-outline-primary">
                                            <i class="bi bi-box-arrow-up-right"></i> Open PDF
                                        </a>
                                    </div>
                                <?php elseif ($content['file_type'] == 'doc' && $content['file_path']): ?>
                                    <div class="text-center py-3">
                                        <i class="bi bi-file-earmark-word display-4 text-primary"></i>
                                        <p class="mt-2">Document</p>
                                        <a href="../<?php echo $content['file_path']; ?>" download 
                                           class="btn btn-outline-primary">
                                            <i class="bi bi-download"></i> Download
                                        </a>
                                    </div>
                                <?php elseif ($content['file_type'] == 'link' && $content['external_url']): ?>
                                    <div class="text-center py-3">
                                        <i class="bi bi-link-45deg display-4 text-info"></i>
                                        <p class="mt-2">External Link</p>
                                        <a href="<?php echo $content['external_url']; ?>" target="_blank" 
                                           class="btn btn-outline-primary btn-lg">
                                            <i class="bi bi-box-arrow-up-right"></i> Visit Link
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="card-footer bg-white border-0">
                                <small class="text-muted">
                                    <i class="bi bi-eye"></i> <?php echo $content['access_count']; ?> views
                                    &nbsp;&bull;&nbsp;
                                    <i class="bi bi-calendar"></i> <?php echo date('M d, Y', strtotime($content['created_at'])); ?>
                                </small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Image Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content bg-dark">
                <div class="modal-header border-0">
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center p-0">
                    <img id="modalImage" src="" class="img-fluid" alt="">
                </div>
            </div>
        </div>
    </div>

    <script>
        function showImage(src, title) {
            document.getElementById('modalImage').src = '../' + src;
        }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
