<?php
require_once '../config/database.php';
requireAuth();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit(); }

$stmt = $pdo->prepare("
    SELECT c.*, cl.class_name, s.subject_name as lookup_subject_name, ch.chapter_name, u.name as uploader_name 
    FROM content c
    JOIN classes cl ON c.class_id = cl.id
    LEFT JOIN subjects s ON c.subject_id = s.id
    LEFT JOIN chapters ch ON c.chapter_id = ch.id
    LEFT JOIN users u ON c.uploaded_by = u.id
    WHERE c.id = ?
");
$stmt->execute([$id]);
$item = $stmt->fetch();

if (!$item) { header('Location: index.php'); exit(); }

// Increment access count
$stmt = $pdo->prepare("UPDATE content SET access_count = access_count + 1 WHERE id = ?");
$stmt->execute([$id]);
logActivity($_SESSION['user_id'], "Viewed content: " . $item['title'], 'content/view.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo sanitize($item['title']); ?> - LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> Content</a>
            <div class="ms-auto d-flex gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-lg-8 mx-auto">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="index.php">Content</a></li>
                        <li class="breadcrumb-item"><a href="index.php?class=<?php echo $item['class_id']; ?>"><?php echo sanitize($item['class_name']); ?></a></li>
                        <li class="breadcrumb-item active"><?php echo sanitize($item['subject_name']); ?></li>
                    </ol>
                </nav>

                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h3><?php echo sanitize($item['title']); ?></h3>
                                <p class="text-muted mb-0">
                                    <i class="bi bi-building me-1"></i> <?php echo sanitize($item['class_name']); ?>
                                    <i class="bi bi-book ms-3 me-1"></i> <?php echo sanitize($item['subject_name']); ?>
                                    <?php if ($item['chapter_name']): ?>
                                    <i class="bi bi-list-ul ms-3 me-1"></i> <?php echo sanitize($item['chapter_name']); ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <span class="badge bg-<?php echo $item['file_type']=='pdf'?'danger':($item['file_type']=='video'?'success':($item['file_type']=='image'?'primary':'info')); ?> fs-6">
                                <?php echo ucfirst($item['file_type']); ?>
                            </span>
                        </div>
                        <?php if ($item['description']): ?>
                        <p class="mt-3"><?php echo sanitize($item['description']); ?></p>
                        <?php endif; ?>
                    </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <?php if ($item['file_type'] == 'image' && $item['file_path']): ?>
                        <div class="text-center p-4 bg-dark rounded-bottom">
                            <img src="../<?php echo $item['file_path']; ?>" class="img-fluid" alt="<?php echo sanitize($item['title']); ?>" style="max-height:80vh;">
                        </div>
                        <?php elseif ($item['file_type'] == 'video' && $item['file_path']): ?>
                        <div class="bg-dark p-4 text-center">
                            <video controls class="w-100" style="max-height:70vh;">
                                <source src="../<?php echo $item['file_path']; ?>" type="video/mp4">
                                Your browser does not support video playback.
                            </video>
                        </div>
                        <?php elseif ($item['file_type'] == 'pdf' && $item['file_path']): ?>
                        <div class="p-4 text-center">
                            <i class="bi bi-file-earmark-pdf text-danger display-1"></i>
                            <p class="mt-3">PDF Document</p>
                            <a href="../<?php echo $item['file_path']; ?>" target="_blank" class="btn btn-primary btn-lg">
                                <i class="bi bi-box-arrow-up-right"></i> Open PDF
                            </a>
                        </div>
                        <?php elseif ($item['file_type'] == 'doc' && $item['file_path']): ?>
                        <div class="p-4 text-center">
                            <i class="bi bi-file-earmark-word text-primary display-1"></i>
                            <p class="mt-3">Document File</p>
                            <a href="../<?php echo $item['file_path']; ?>" download class="btn btn-primary btn-lg">
                                <i class="bi bi-download"></i> Download Document
                            </a>
                        </div>
<?php elseif ($item['file_type'] == 'audio' && $item['file_path']): ?>
                        <div class="p-4 text-center bg-dark">
                            <i class="bi bi-music-note-beamed text-success display-3 mb-3"></i>
                            <p class="text-white mb-3">Audio Playback</p>
                            <audio controls class="w-100" style="max-width:600px;">
                                <source src="../<?php echo $item['file_path']; ?>">
                                Your browser does not support audio playback.
                            </audio>
                        </div>
                        <?php elseif ($item['file_type'] == 'text'): ?>
                        <div class="p-4">
                            <div class="d-flex align-items-center mb-3">
                                <i class="bi bi-file-text text-primary fs-3 me-2"></i>
                                <h5 class="mb-0">Text Content</h5>
                            </div>
                            <?php if ($item['description']): ?>
                            <div class="p-4 bg-light rounded border" style="white-space:pre-wrap;"><?php echo nl2br(sanitize($item['description'])); ?></div>
                            <?php else: ?>
                            <p class="text-muted">No text content provided.</p>
                            <?php endif; ?>
                        </div>
                        <?php elseif ($item['file_type'] == '3d'): ?>
                        <div class="p-4 text-center">
                            <i class="bi bi-bounding-box-circles text-info display-1"></i>
                            <p class="mt-3">3D Model</p>
                            <?php if ($item['external_url']): ?>
                            <a href="<?php echo $item['external_url']; ?>" target="_blank" class="btn btn-primary btn-lg">
                                <i class="bi bi-box-arrow-up-right"></i> Open 3D Model
                            </a>
                            <?php elseif ($item['file_path']): ?>
                            <a href="../<?php echo $item['file_path']; ?>" target="_blank" class="btn btn-primary btn-lg">
                                <i class="bi bi-box-arrow-up-right"></i> View 3D Model
                            </a>
                            <?php endif; ?>
                        </div>
                        <?php elseif ($item['file_type'] == 'link'): ?>
                        <div class="p-4 text-center">
                            <i class="bi bi-link-45deg text-info display-1"></i>
                            <p class="mt-3">External Resource</p>
                            <a href="<?php echo $item['external_url']; ?>" target="_blank" class="btn btn-primary btn-lg">
                                <i class="bi bi-box-arrow-up-right"></i> Visit Link
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>

                <div class="card border-0 shadow-sm mt-4">
                    <div class="card-body text-muted small">
                        <div class="row">
                            <div class="col-md-4"><i class="bi bi-upload me-1"></i> Uploaded by <?php echo sanitize($item['uploader_name'] ?? 'System'); ?></div>
                            <div class="col-md-4"><i class="bi bi-calendar me-1"></i> <?php echo date('M d, Y', strtotime($item['created_at'])); ?></div>
                            <div class="col-md-4"><i class="bi bi-eye me-1"></i> Viewed <?php echo $item['access_count']; ?> times</div>
                    </div>
            </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
