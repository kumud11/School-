<?php
require_once '../config/database.php';
requireAuth();

if (isAdmin()) {
    redirect('../admin/index.php');
}

$class_id = isset($_GET['class']) ? (int)$_GET['class'] : 0;

if ($class_id) {
    // Show subjects for selected class
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
    $stmt->execute([$class_id]);
    $class = $stmt->fetch();

    if (!$class) {
        redirect('../frontend/');
    }

    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE class_id = ? ORDER BY subject_name");
    $stmt->execute([$class_id]);
    $subjects = $stmt->fetchAll();

    // Get content count for each subject
    foreach ($subjects as &$subject) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM content WHERE subject_id = ?");
        $stmt->execute([$subject['id']]);
        $subject['content_count'] = $stmt->fetch()['cnt'];
    }
} else {
    // Show all classes
    $stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
    $classes = $stmt->fetchAll();
    $class = null;
    $subjects = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $class ? sanitize($class['class_name']) . ' - Subjects' : 'Classes'; ?> | KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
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

    <div class="container py-5 fade-in-up">
        <?php if (!$class): ?>
            <!-- Classes List -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="dashboard-greeting">
                        <h2><i class="bi bi-building me-2"></i>Select a Class</h2>
                        <p>Choose a class to view subjects and learning materials</p>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <?php foreach ($classes as $c): ?>
                    <?php
                    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM subjects WHERE class_id = ?");
                    $stmt->execute([$c['id']]);
                    $subject_count = $stmt->fetch()['cnt'];
                    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM content WHERE subject_id IN (SELECT id FROM subjects WHERE class_id = ?)");
                    $stmt->execute([$c['id']]);
                    $content_count = $stmt->fetch()['cnt'];
                    ?>
                    <div class="col-md-6 col-lg-4">
                        <a href="?class=<?php echo $c['id']; ?>" class="text-decoration-none">
                            <div class="subject-card border-0 shadow-sm h-100 p-4">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    <div class="icon-circle bg-primary text-white">
                                        <i class="bi bi-building"></i>
                                    </div>
                                    <div>
                                        <h5 class="mb-0"><?php echo sanitize($c['class_name']); ?></h5>
                                        <small class="text-muted">Class</small>
                                    </div>
                                </div>
                                <div class="d-flex gap-3">
                                    <div class="flex-fill text-center p-2 bg-light rounded">
                                        <div class="fw-bold text-primary"><?php echo $subject_count; ?></div>
                                        <small class="text-muted">Subjects</small>
                                    </div>
                                    <div class="flex-fill text-center p-2 bg-light rounded">
                                        <div class="fw-bold text-success"><?php echo $content_count; ?></div>
                                        <small class="text-muted">Content</small>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($classes)): ?>
                    <div class="col-12 text-center py-5">
                        <i class="bi bi-building display-1 text-muted"></i>
                        <p class="text-muted mt-3">No classes available yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- Breadcrumb -->
            <nav aria-label="breadcrumb" class="mb-4">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none"><i class="bi bi-building me-1"></i>Classes</a></li>
                    <li class="breadcrumb-item active"><?php echo sanitize($class['class_name']); ?></li>
                </ol>
            </nav>

            <!-- Subjects Header -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="dashboard-greeting">
                        <h2><i class="bi bi-book me-2"></i><?php echo sanitize($class['class_name']); ?></h2>
                        <p>Select a subject to view content and learning materials</p>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <?php foreach ($subjects as $subject): ?>
                    <div class="col-md-6 col-lg-4">
                        <a href="content.php?class=<?php echo $class_id; ?>&subject=<?php echo $subject['id']; ?>" 
                           class="text-decoration-none">
                            <div class="subject-card border-0 shadow-sm h-100 p-4">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    <div class="icon-circle bg-success text-white">
                                        <i class="bi bi-book"></i>
                                    </div>
                                    <div>
                                        <h5 class="mb-0"><?php echo sanitize($subject['subject_name']); ?></h5>
                                        <small class="text-muted">Subject</small>
                                    </div>
                                </div>
                                <div class="d-flex gap-3">
                                    <div class="flex-fill text-center p-2 bg-light rounded">
                                        <div class="fw-bold text-primary"><?php echo $subject['content_count'] ?? 0; ?></div>
                                        <small class="text-muted">Content</small>
                                    </div>
                                    <div class="flex-fill text-center p-2 bg-light rounded">
                                        <div class="fw-bold text-success">Available</div>
                                        <small class="text-muted">Status</small>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($subjects)): ?>
                    <div class="col-12 text-center py-5">
                        <i class="bi bi-book display-1 text-muted"></i>
                        <p class="text-muted mt-3">No subjects available for this class yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
