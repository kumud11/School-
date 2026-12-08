<?php
require_once '../config/database.php';
requireStudent();

$student_id = (int)$_SESSION['user_id'];
$attempt_id = (int)($_GET['attempt'] ?? 0);
$attempt = null;
$questions = [];

if ($attempt_id) {
    $stmt = $pdo->prepare("
        SELECT qa.*, q.title, q.subject_name, q.class_name, q.chapter_name
        FROM quiz_attempts qa
        JOIN quizzes q ON q.id = qa.quiz_id
        WHERE qa.id = ? AND qa.student_id = ?
    ");
    $stmt->execute([$attempt_id, $student_id]);
    $attempt = $stmt->fetch();
}

if ($attempt) {
    $stmt = $pdo->prepare("
        SELECT qq.*, qans.selected_option, qans.is_correct
        FROM quiz_questions qq
        LEFT JOIN quiz_answers qans ON qans.question_id = qq.id AND qans.attempt_id = ?
        WHERE qq.quiz_id = ?
        ORDER BY qq.id
    ");
    $stmt->execute([$attempt_id, (int)$attempt['quiz_id']]);
    $questions = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz Result - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
    <div class="container-fluid">
        <a class="navbar-brand" href="content.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Student</small></a>
        <div class="ms-auto d-flex align-items-center gap-2">
            <a href="content.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Learning</a>
            <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <?php if (!$attempt): ?>
        <div class="alert alert-warning"><i class="bi bi-exclamation-circle me-2"></i>Quiz result not found.</div>
        <a href="content.php" class="btn btn-primary"><i class="bi bi-arrow-left me-2"></i>Back to Learning</a>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="muse-card text-center">
                    <div class="muse-card-body">
                        <h3><?php echo sanitize($attempt['title']); ?></h3>
                        <p class="text-muted"><?php echo sanitize($attempt['subject_name']); ?> &bull; <?php echo sanitize($attempt['class_name']); ?><?php if (!empty($attempt['chapter_name'])): ?> &bull; <?php echo sanitize($attempt['chapter_name']); ?><?php endif; ?></p>
                        <div class="display-4 fw-bold <?php echo (float)$attempt['percentage'] >= 40 ? 'text-success' : 'text-danger'; ?>"><?php echo number_format((float)$attempt['percentage'], 1); ?>%</div>
                        <p class="mb-1"><strong><?php echo (int)$attempt['score']; ?> / <?php echo (int)$attempt['total_marks']; ?></strong> marks</p>
                        <span class="badge <?php echo $attempt['status'] === 'passed' ? 'bg-success' : 'bg-warning'; ?> fs-6"><?php echo sanitize(ucfirst($attempt['status'])); ?></span>
                        <p class="text-muted small mt-3 mb-0">Completed <?php echo $attempt['completed_at'] ? date('d M Y, H:i', strtotime($attempt['completed_at'])) : '-'; ?></p>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-list-check me-2"></i>Answers and Correct Options</h5></div>
                    <div class="muse-card-body">
                        <?php foreach ($questions as $index => $question): ?>
                            <?php $letters = ['a', 'b', 'c', 'd']; ?>
                            <div class="border rounded-3 p-3 mb-3 <?php echo $question['is_correct'] ? 'border-success' : 'border-danger'; ?>">
                                <div class="d-flex justify-content-between gap-2">
                                    <h6 class="mb-2"><?php echo (int)$index + 1; ?>. <?php echo sanitize($question['question']); ?></h6>
                                    <span class="badge <?php echo $question['is_correct'] ? 'bg-success' : 'bg-danger'; ?> align-self-start"><?php echo $question['is_correct'] ? 'Correct' : 'Incorrect'; ?></span>
                                </div>
                                <div class="small">
                                    <?php
                                    $selected_key = strtolower((string)($question['selected_option'] ?? ''));
                                    $correct_key = strtolower((string)$question['correct_option']);
                                    if (!in_array($selected_key, ['a', 'b', 'c', 'd'], true)) $selected_key = 'a';
                                    if (!in_array($correct_key, ['a', 'b', 'c', 'd'], true)) $correct_key = 'a';
                                    $selected_text = $question['option_' . $selected_key] ?? '-';
                                    $correct_text = $question['option_' . $correct_key] ?? '-';
                                    ?>
                                    <div class="<?php echo $selected_key === $correct_key ? 'text-success' : 'text-muted'; ?>">Your answer: <strong><?php echo strtoupper($selected_key); ?>. <?php echo sanitize($selected_text); ?></strong></div>
                                    <div class="text-success">Correct answer: <strong><?php echo strtoupper($correct_key); ?>. <?php echo sanitize($correct_text); ?></strong></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
