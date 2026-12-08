<?php
require_once '../config/database.php';
requireStudent();

$student_id = (int)$_SESSION['user_id'];
$quiz_id = (int)($_GET['id'] ?? 0);
$quiz = null;
$questions = [];
$error = '';

$published_column = databaseTableHasColumn('quizzes', 'is_published') ? 'is_published' : 'is_active';
$duration_column = databaseTableHasColumn('quizzes', 'duration_minutes') ? 'duration_minutes' : 'duration';
$pass_column = databaseTableHasColumn('quizzes', 'pass_percentage') ? 'pass_percentage' : 'pass_percentage';

if ($quiz_id) {
    $stmt = $pdo->prepare("
        SELECT q.*, c.class_name, s.subject_name, ch.chapter_name
        FROM quizzes q
        JOIN classes c ON c.id = q.class_id
        JOIN subjects s ON s.id = q.subject_id
        LEFT JOIN chapters ch ON ch.id = q.chapter_id
        WHERE q.id = ? AND q.`$published_column` = 1
    ");
    $stmt->execute([$quiz_id]);
    $quiz = $stmt->fetch();
}

if ($quiz) {
    $stmt = $pdo->prepare("SELECT 1 FROM student_enrollments WHERE student_id = ? AND class_id = ? LIMIT 1");
    $stmt->execute([$student_id, (int)$quiz['class_id']]);
    if (!$stmt->fetch()) {
        $quiz = null;
        $error = 'This quiz is not available for your enrolled class.';
    }
}

if ($quiz) {
    $stmt = $pdo->prepare("SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY id");
    $stmt->execute([(int)$quiz['id']]);
    $questions = $stmt->fetchAll();
    if (!$questions) {
        $quiz = null;
        $error = 'This quiz does not have any questions yet.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $quiz) {
    $answers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
    $total_marks = 0;
    $score = 0;
    foreach ($questions as $question) {
        $total_marks += (int)$question['correct_marks'];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO quiz_attempts
                (quiz_id, student_id, score, total_marks, percentage, status, started_at, completed_at)
            VALUES (?, ?, 0, ?, 0, 'in_progress', NOW(), NOW())
        ");
        $stmt->execute([(int)$quiz['id'], $student_id, $total_marks]);
        $attempt_id = (int)$pdo->lastInsertId();

        $answer_stmt = $pdo->prepare("
            INSERT INTO quiz_answers (attempt_id, question_id, selected_option, is_correct)
            VALUES (?, ?, ?, ?)
        ");
        foreach ($questions as $question) {
            $selected = strtolower(trim((string)($answers[$question['id']] ?? '')));
            $correct = strtolower((string)$question['correct_option']);
            $is_correct = in_array($selected, ['a', 'b', 'c', 'd'], true) && $selected === $correct ? 1 : 0;
            if ($is_correct) {
                $score += (int)$question['marks'];
            }
            $answer_stmt->execute([$attempt_id, (int)$question['id'], $selected ?: null, $is_correct]);
        }

        $percentage = $total_marks > 0 ? ($score * 100.0 / $total_marks) : 0.0;
        $status = $percentage >= (float)($quiz[$pass_column] ?? 40) ? 'passed' : 'failed';
        $stmt = $pdo->prepare("UPDATE quiz_attempts SET score = ?, percentage = ?, status = ? WHERE id = ?");
        $stmt->execute([$score, $percentage, $status, $attempt_id]);

        $pdo->commit();
        logActivity($student_id, "Completed quiz: " . $quiz['title'], 'student/quiz.php');
        header('Location: quiz_result.php?attempt=' . $attempt_id);
        exit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = 'Could not submit the quiz. Please try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $quiz ? sanitize($quiz['title']) : 'Quiz'; ?> - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
    <div class="container-fluid">
        <a class="navbar-brand" href="content.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Student</small></a>
        <div class="ms-auto"><a href="content.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Learning</a></div>
    </div>
</nav>

<div class="container py-4">
    <?php if ($error): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?php echo sanitize($error); ?></div>
        <a href="content.php" class="btn btn-primary"><i class="bi bi-arrow-left me-2"></i>Back to Learning</a>
    <?php elseif ($quiz): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="bi bi-patch-question me-2"></i><?php echo sanitize($quiz['title']); ?></h2>
                <p class="text-muted mb-0"><?php echo sanitize($quiz['subject_name']); ?> &bull; <?php echo sanitize($quiz['class_name']); ?><?php if (!empty($quiz['chapter_name'])): ?> &bull; <?php echo sanitize($quiz['chapter_name']); ?><?php endif; ?></p>
            </div>
            <span class="badge bg-info fs-6"><?php echo (int)($quiz[$duration_column] ?? 10); ?> minutes</span>
        </div>

        <form method="post" id="quizForm">
            <?php foreach ($questions as $index => $question): ?>
                <div class="card mb-3 border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><?php echo (int)$index + 1; ?>. <?php echo sanitize($question['question']); ?></h5>
                        <div class="row g-2 mt-2">
                            <?php foreach (['a', 'b', 'c', 'd'] as $option_key): ?>
                                <?php $option_value = $question['option_' . $option_key]; ?>
                                <div class="col-md-6">
                                    <label class="quiz-option card h-100 px-3 py-2">
                                        <input class="form-check-input me-2" type="radio" name="answers[<?php echo (int)$question['id']; ?>]" value="<?php echo $option_key; ?>" required>
                                        <strong><?php echo strtoupper($option_key); ?>.</strong> <?php echo sanitize($option_value); ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="d-flex justify-content-between align-items-center mt-4">
                <button type="button" class="btn btn-outline-secondary" onclick="history.back()"><i class="bi bi-arrow-left me-2"></i>Back</button>
                <button type="submit" class="btn btn-success btn-lg"><i class="bi bi-check2 me-2"></i>Submit Answers</button>
            </div>
        </form>
    <?php endif; ?>
</div>
<script>
document.getElementById('quizForm')?.addEventListener('submit', function () {
    const submit = this.querySelector('button[type="submit"]');
    submit.disabled = true;
    submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Submitting...';
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
