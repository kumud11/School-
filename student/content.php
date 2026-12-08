<?php
require_once '../config/database.php';
requireStudent();

$student_id = (int)$_SESSION['user_id'];
$classes = getStudentClasses($student_id);
$class_id = (int)($_GET['class'] ?? ($classes[0]['id'] ?? 0));
$enrolled_class_ids = array_column($classes, 'id');
if ($class_id && !in_array($class_id, $enrolled_class_ids, true)) {
    $class_id = $enrolled_class_ids[0] ?? 0;
}

$subjects = [];
if ($class_id) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_name
        FROM teacher_classes tc
        JOIN subjects s ON s.id = tc.subject_id
        WHERE tc.class_id = ?
        ORDER BY s.subject_name
    ");
    $stmt->execute([$class_id]);
    $subjects = $stmt->fetchAll();
}
$subject_id = (int)($_GET['subject'] ?? ($subjects[0]['id'] ?? 0));
$subject_ids = array_column($subjects, 'id');
if ($subject_id && !in_array($subject_id, $subject_ids, true)) {
    $subject_id = $subject_ids[0] ?? 0;
}

$has_published = databaseTableHasColumn('quizzes', 'is_published');
$has_duration = databaseTableHasColumn('quizzes', 'duration_minutes');
$published_column = $has_published ? 'is_published' : 'is_active';
$duration_column = $has_duration ? 'duration_minutes' : 'duration';
$quizzes = [];
if ($class_id && $subject_id) {
    $stmt = $pdo->prepare("
        SELECT q.*, c.class_name, s.subject_name, ch.chapter_name
        FROM quizzes q
        JOIN classes c ON c.id = q.class_id
        JOIN subjects s ON s.id = q.subject_id
        LEFT JOIN chapters ch ON ch.id = q.chapter_id
        WHERE q.class_id = ? AND q.subject_id = ? AND q.`$published_column` = 1
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([$class_id, $subject_id]);
    $quizzes = $stmt->fetchAll();
}

$stmt = $pdo->prepare("
    SELECT qa.*, q.title, q.subject_id, q.class_id
    FROM quiz_attempts qa
    JOIN quizzes q ON q.id = qa.quiz_id
    WHERE qa.student_id = ?
    ORDER BY qa.completed_at DESC
    LIMIT 6
");
$stmt->execute([$student_id]);
$recent_attempts = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Learning - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
    <div class="container-fluid">
        <a class="navbar-brand" href="content.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Student</small></a>
        <div class="ms-auto d-flex align-items-center gap-2">
            <a href="quiz_result.php" class="btn btn-outline-light btn-sm"><i class="bi bi-graph-up"></i> Results</a>
            <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </div>
    </div>
</nav>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="bi bi-backpack me-2"></i>My Learning</h2>
            <p class="text-muted mb-0">Published lessons, activities, and quizzes for your enrolled classes.</p>
        </div>
        <span class="badge bg-primary fs-6"><?php echo sanitize($_SESSION['user_name']); ?></span>
    </div>

    <?php if (!$classes): ?>
        <div class="alert alert-warning"><i class="bi bi-exclamation-circle me-2"></i>No class enrollment was found for this student.</div>
    <?php else: ?>
        <div class="row g-3 mb-4">
            <div class="col-md-5">
                <label class="form-label">Class</label>
                <select class="form-select" onchange="location.href='content.php?class='+this.value<?php echo $subject_id ? "+'&subject='.$subject_id" : ''; ?>">
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo (int)$class['id']; ?>" <?php echo $class_id === (int)$class['id'] ? 'selected' : ''; ?>><?php echo sanitize($class['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label">Subject</label>
                <select class="form-select" onchange="location.href='content.php?class=<?php echo $class_id; ?>&subject='+this.value">
                    <option value="">Choose subject</option>
                    <?php foreach ($subjects as $subject): ?>
                        <option value="<?php echo (int)$subject['id']; ?>" <?php echo $subject_id === (int)$subject['id'] ? 'selected' : ''; ?>><?php echo sanitize($subject['subject_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <?php if (!$subjects): ?>
            <div class="muse-card"><div class="muse-card-body text-center text-muted py-5"><i class="bi bi-book display-4"></i><p class="mb-0 mt-3">No subjects are assigned to this class yet.</p></div></div>
        <?php elseif (!$quizzes): ?>
            <div class="muse-card"><div class="muse-card-body text-center text-muted py-5"><i class="bi bi-patch-question display-4"></i><p class="mb-0 mt-3">No published quizzes are available for this subject yet.</p></div></div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($quizzes as $quiz): ?>
                    <div class="col-lg-4 col-xl-3">
                        <div class="card h-100 quiz-card border-0 shadow-sm">
                            <div class="card-body">
                                <div class="d-flex justify-content-between gap-2">
                                    <h5 class="card-title"><?php echo sanitize($quiz['title']); ?></h5>
                                    <span class="badge bg-success align-self-start">Published</span>
                                </div>
                                <p class="card-text text-muted small"><?php echo sanitize($quiz['description'] ?? ''); ?></p>
                                <div class="small text-muted">
                                    <div><i class="bi bi-clock me-1"></i><?php echo (int)($quiz[$duration_column] ?? 10); ?> minutes</div>
                                    <div><i class="bi bi-patch-question me-1"></i><?php echo sanitize($quiz['subject_name']); ?><?php if (!empty($quiz['chapter_name'])): ?> &bull; <?php echo sanitize($quiz['chapter_name']); ?><?php endif; ?></div>
                                </div>
                            </div>
                            <div class="card-footer bg-white border-0 d-flex justify-content-between align-items-center">
                                <span class="small text-muted"><?php echo sanitize($quiz['class_name']); ?></span>
                                <a href="quiz.php?id=<?php echo (int)$quiz['id']; ?>" class="btn btn-sm btn-primary"><i class="bi bi-play-fill me-1"></i>Start Quiz</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($recent_attempts): ?>
        <div class="muse-card mt-4">
            <div class="muse-card-header"><h5><i class="bi bi-graph-up me-2"></i>Recent Results</h5></div>
            <div class="muse-card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Quiz</th><th>Score</th><th>Percentage</th><th>Status</th><th>Completed</th></tr></thead>
                        <tbody>
                            <?php foreach ($recent_attempts as $attempt): ?>
                                <tr>
                                    <td><?php echo sanitize($attempt['title']); ?></td>
                                    <td><?php echo (int)$attempt['score']; ?> / <?php echo (int)$attempt['total_marks']; ?></td>
                                    <td><?php echo number_format((float)$attempt['percentage'], 1); ?>%</td>
                                    <td><span class="badge <?php echo $attempt['status'] === 'passed' ? 'bg-success' : 'bg-warning'; ?>"><?php echo sanitize(ucfirst($attempt['status'])); ?></span></td>
                                    <td><?php echo $attempt['completed_at'] ? date('d M Y H:i', strtotime($attempt['completed_at'])) : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
