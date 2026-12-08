<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$editing_quiz = null;
$edit_questions = [];
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
$has_duration_minutes = databaseTableHasColumn('quizzes', 'duration_minutes');
$has_pass_percentage = databaseTableHasColumn('quizzes', 'pass_percentage');
$has_is_published = databaseTableHasColumn('quizzes', 'is_published');
$has_is_active = databaseTableHasColumn('quizzes', 'is_active');
$duration_column = $has_duration_minutes ? 'duration_minutes' : 'duration';
$pass_column = $has_pass_percentage ? 'pass_percentage' : null;
$publish_column = $has_is_published ? 'is_published' : ($has_is_active ? 'is_active' : null);

if (!$active_class_id) {
    $error = 'Please select a class first from your session.';
}

// Create/Update quiz
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_quiz'])) {
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $class_id = $active_class_id;
    $subject_id = (int)$_POST['subject_id'];
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $duration = (int)$_POST['duration_minutes'];
    $pass_pct = (float)$_POST['pass_percentage'];
    $quiz_id = (int)($_POST['quiz_id'] ?? 0);

    if (!empty($title) && $class_id && $subject_id) {
        $quiz_columns = ['title', 'description', 'class_id', 'subject_id', 'chapter_id', 'created_by'];
        $quiz_values = [$title, $description, $class_id, $subject_id, $chapter_id ?: null, $_SESSION['user_id']];
        if ($has_duration_minutes) {
            $quiz_columns[] = 'duration_minutes';
            $quiz_values[] = $duration;
        } elseif (databaseTableHasColumn('quizzes', 'duration')) {
            $quiz_columns[] = 'duration';
            $quiz_values[] = $duration;
        }
        if ($pass_column) {
            $quiz_columns[] = $pass_column;
            $quiz_values[] = $pass_pct;
        }
        if ($publish_column) {
            $quiz_columns[] = $publish_column;
            $quiz_values[] = 0;
        }
        $quiz_columns_sql = implode(', ', array_map(static function ($column) { return '`' . $column . '`'; }, $quiz_columns));
        $quiz_placeholders = implode(', ', array_fill(0, count($quiz_values), '?'));

        if ($quiz_id) {
            $update_columns = array_slice($quiz_columns, 0, -1);
            $update_values = array_slice($quiz_values, 0, -1);
            $set_sql = implode(' = ?, ', array_map(static function ($column) { return '`' . $column . '`'; }, $update_columns)) . ' = ?';
            $stmt = $pdo->prepare("UPDATE quizzes SET $set_sql WHERE id = ? AND created_by = ?");
            $stmt->execute(array_merge($update_values, [$quiz_id, $_SESSION['user_id']]));
            $message = 'Quiz updated successfully!';
        } else {
            $stmt = $pdo->prepare("INSERT INTO quizzes ($quiz_columns_sql) VALUES ($quiz_placeholders)");
            $stmt->execute($quiz_values);
            $quiz_id = (int)$pdo->lastInsertId();
            $message = 'Quiz created successfully! Now add questions.';
        }
        logActivity($_SESSION['user_id'], "Saved quiz: $title", 'teacher/quiz.php');
    } else {
        $error = 'Please fill in required fields';
    }
}

// Add question to quiz
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_question'])) {
    $quiz_id = (int)$_POST['quiz_id'];
    $question = sanitize($_POST['question']);
    $option_a = sanitize($_POST['option_a']);
    $option_b = sanitize($_POST['option_b']);
    $option_c = sanitize($_POST['option_c']);
    $option_d = sanitize($_POST['option_d']);
    $correct = sanitize($_POST['correct_option']);
    $marks = (int)$_POST['marks'];

    // Verify quiz belongs to teacher
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ? AND created_by = ?");
    $stmt->execute([$quiz_id, $_SESSION['user_id']]);
    if ($stmt->fetch() && !empty($question) && $correct && $marks > 0) {
        $stmt = $pdo->prepare("INSERT INTO quiz_questions (quiz_id, question, option_a, option_b, option_c, option_d, correct_option, correct_marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$quiz_id, $question, $option_a, $option_b, $option_c, $option_d, $correct, $marks]);
        $message = 'Question added!';
    }
}

// Delete question
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_question'])) {
    $qid = (int)$_POST['question_id'];
    $quiz_id = (int)$_POST['quiz_id'];
    $stmt = $pdo->prepare("SELECT id FROM quizzes WHERE id = ? AND created_by = ?");
    $stmt->execute([$quiz_id, $_SESSION['user_id']]);
    if ($stmt->fetch()) {
        $stmt = $pdo->prepare("DELETE FROM quiz_questions WHERE id = ? AND quiz_id = ?");
        $stmt->execute([$qid, $quiz_id]);
    }
}

// Delete quiz
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_quiz'])) {
    $quiz_id = (int)$_POST['quiz_id'];
    $stmt = $pdo->prepare("DELETE FROM quizzes WHERE id = ? AND created_by = ?");
    $stmt->execute([$quiz_id, $_SESSION['user_id']]);
    $message = 'Quiz deleted!';
}

// Toggle publish
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_publish'])) {
    $quiz_id = (int)$_POST['quiz_id'];
    $stmt = $pdo->prepare("SELECT is_published FROM quizzes WHERE id = ? AND created_by = ?");
    $stmt->execute([$quiz_id, $_SESSION['user_id']]);
    $quiz = $stmt->fetch();
    if ($quiz) {
        $new = $quiz['is_published'] ? 0 : 1;
        $stmt = $pdo->prepare("UPDATE quizzes SET `$publish_column` = ? WHERE id = ?");
        $stmt->execute([$new, $quiz_id]);
        $message = $new ? 'Quiz published! Students can now take it.' : 'Quiz unpublished.';
    }
}

// Edit quiz
$edit_id = (int)($_GET['edit'] ?? 0);
if ($edit_id) {
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ? AND created_by = ?");
    $stmt->execute([$edit_id, $_SESSION['user_id']]);
    $editing_quiz = $stmt->fetch();
    if ($editing_quiz) {
        $stmt = $pdo->prepare("SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY id");
        $stmt->execute([$edit_id]);
        $edit_questions = $stmt->fetchAll();
    }
}

// Get teacher's quizzes for active class only
$duration_select = $has_duration_minutes ? 'q.duration_minutes' : 'COALESCE(q.duration, 10)';
$pass_select = $has_pass_percentage ? 'q.pass_percentage' : '40';
$publish_select = $publish_column ? "q.$publish_column" : '0';
$stmt = $pdo->prepare("
    SELECT q.*, c.class_name, s.subject_name, ch.chapter_name,
        $duration_select as duration_minutes,
        $pass_select as pass_percentage,
        $publish_select as is_published,
        (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as q_count,
        (SELECT COALESCE(SUM(correct_marks),0) FROM quiz_questions WHERE quiz_id = q.id) as total_marks,
        (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = q.id) as attempt_count
    FROM quizzes q 
    JOIN classes c ON q.class_id = c.id 
    JOIN subjects s ON q.subject_id = s.id 
    LEFT JOIN chapters ch ON q.chapter_id = ch.id
    WHERE q.created_by = ? AND q.class_id = ?
    ORDER BY q.created_at DESC
");
$stmt->execute([$_SESSION['user_id'], $active_class_id]);
$my_quizzes = $stmt->fetchAll();

// For creating new quiz - show all classes 1-12
$classes = $pdo->query("SELECT * FROM classes ORDER BY class_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Quizzes - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
<a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="content.php" class="btn btn-outline-light btn-sm"><i class="bi bi-cloud-arrow-up"></i> Upload Content</a>
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-patch-question me-2"></i>Quizzes & Questions</h2>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="row">
            <!-- Quiz List -->
            <div class="col-lg-5">
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-collection me-2"></i>My Quizzes (<?php echo count($my_quizzes); ?>)</h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach ($my_quizzes as $q): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong><?php echo sanitize($q['title']); ?></strong>
                                        <?php if ($q['is_published']): ?>
                                        <span class="badge bg-success ms-1">Published</span>
                                        <?php else: ?>
                                        <span class="badge bg-secondary ms-1">Draft</span>
                                        <?php endif; ?>
                                        <small class="d-block text-muted">
                                            <?php echo sanitize($q['class_name']); ?> &bull; <?php echo sanitize($q['subject_name']); ?>
                                            <?php if ($q['chapter_name']): ?> &bull; <?php echo sanitize($q['chapter_name']); ?><?php endif; ?>
                                        </small>
                                        <small class="d-block text-muted">
                                            <?php echo $q['q_count']; ?> questions &bull; <?php echo $q['total_marks']; ?> marks &bull; <?php echo $q['duration_minutes']; ?> min &bull; <?php echo $q['attempt_count']; ?> attempts
                                        </small>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <a href="?edit=<?php echo $q['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="quiz_id" value="<?php echo $q['id']; ?>">
                                            <button type="submit" name="toggle_publish" class="btn btn-sm btn-outline-<?php echo $q['is_published']?'warning':'success'; ?>" title="<?php echo $q['is_published']?'Unpublish':'Publish'; ?>">
                                                <i class="bi bi-<?php echo $q['is_published']?'eye-slash':'eye'; ?>"></i>
                                            </button>
                                        </form>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this quiz and all its questions?')">
                                            <input type="hidden" name="quiz_id" value="<?php echo $q['id']; ?>">
                                            <button type="submit" name="delete_quiz" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php if (empty($my_quizzes)): ?>
                            <div class="list-group-item text-center py-5 text-muted">
                                <i class="bi bi-patch-question display-4"></i>
                                <p class="mt-2">No quizzes created yet.</p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Create/Edit Quiz -->
            <div class="col-lg-7">
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-plus-circle me-2"></i><?php echo $editing_quiz ? 'Edit Quiz: '.sanitize($editing_quiz['title']) : 'Create New Quiz'; ?></h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <input type="hidden" name="quiz_id" value="<?php echo $editing_quiz ? $editing_quiz['id'] : 0; ?>">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Quiz Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="title" value="<?php echo $editing_quiz ? sanitize($editing_quiz['title']) : ''; ?>" placeholder="e.g., Chapter 1 Quiz" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Description</label>
                                    <textarea class="form-control" name="description" rows="2" placeholder="Short description..."><?php echo $editing_quiz ? sanitize($editing_quiz['description']) : ''; ?></textarea>
                                </div>
                                <div class="col-md-4 d-none">
                                    <label class="form-label">Class</label>
                                    <input type="hidden" name="class_id" value="<?php echo $active_class_id; ?>">
                                    <input type="text" class="form-control" value="Class <?php echo $active_class_id; ?>" disabled>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Subject <span class="text-danger">*</span></label>
                                    <select class="form-select" name="subject_id" id="quizSubject" required>
                                        <option value="">Choose...</option>
                                        <?php if ($editing_quiz):
                                            $stmt = $pdo->prepare("SELECT DISTINCT s.* FROM subjects s JOIN teacher_classes tc ON tc.subject_id = s.id WHERE tc.teacher_id = ? AND tc.class_id = ? ORDER BY s.subject_name");
                                            $stmt->execute([$_SESSION['user_id'], $editing_quiz['class_id']]);
                                            $qs = $stmt->fetchAll();
                                            foreach ($qs as $s): ?>
                                            <option value="<?php echo $s['id']; ?>" <?php echo $editing_quiz['subject_id'] == $s['id'] ? 'selected':''; ?>><?php echo sanitize($s['subject_name']); ?></option>
                                        <?php endforeach; endif; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Chapter</label>
                                    <select class="form-select" name="chapter_id" id="quizChapter">
                                        <option value="">No Chapter</option>
                                        <?php if ($editing_quiz):
                                            $stmt = $pdo->prepare("SELECT * FROM chapters WHERE subject_id = ?");
                                            $stmt->execute([$editing_quiz['subject_id']]);
                                            $qs = $stmt->fetchAll();
                                            foreach ($qs as $ch): ?>
                                            <option value="<?php echo $ch['id']; ?>" <?php echo $editing_quiz['chapter_id'] == $ch['id'] ? 'selected':''; ?>><?php echo sanitize($ch['chapter_name']); ?></option>
                                        <?php endforeach; endif; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Duration (minutes)</label>
                                    <input type="number" class="form-control" name="duration_minutes" value="<?php echo $editing_quiz ? $editing_quiz['duration_minutes'] : 10; ?>" min="1">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Pass Percentage (%)</label>
                                    <input type="number" class="form-control" name="pass_percentage" value="<?php echo $editing_quiz ? $editing_quiz['pass_percentage'] : 40; ?>" min="0" max="100">
                                </div>
                                <div class="col-12">
                                    <button type="submit" name="save_quiz" class="btn btn-primary w-100">
                                        <i class="bi bi-save me-2"></i><?php echo $editing_quiz ? 'Update Quiz' : 'Create Quiz & Add Questions'; ?>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <?php if ($editing_quiz): ?>
                <!-- Add Question -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-plus-circle me-2"></i>Add Question</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <input type="hidden" name="quiz_id" value="<?php echo $editing_quiz['id']; ?>">
                            <div class="mb-3">
                                <label class="form-label">Question <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="question" rows="2" placeholder="Enter the question..." required></textarea>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Option A <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="option_a" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Option B <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="option_b" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Option C <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="option_c" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Option D <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="option_d" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Correct Answer <span class="text-danger">*</span></label>
                                    <select class="form-select" name="correct_option" required>
                                        <option value="">Select...</option>
                                        <option value="a">A</option>
                                        <option value="b">B</option>
                                        <option value="c">C</option>
                                        <option value="d">D</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Marks</label>
                                    <input type="number" class="form-control" name="marks" value="1" min="1">
                                </div>
                                <div class="col-12">
                                    <button type="submit" name="add_question" class="btn btn-success w-100">
                                        <i class="bi bi-plus-circle me-2"></i>Add Question
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Questions List -->
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-list-ol me-2"></i>Questions (<?php echo count($edit_questions); ?>)</h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach ($edit_questions as $idx => $q): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <strong><?php echo ($idx+1).'. '.sanitize($q['question']); ?></strong>
                                    <span class="badge bg-primary"><?php echo $q['correct_marks']; ?> mark</span>
                                </div>
                                <div class="row mt-2 small">
                                    <div class="col-6">A. <?php echo sanitize($q['option_a']); ?></div>
                                    <div class="col-6">B. <?php echo sanitize($q['option_b']); ?></div>
                                    <div class="col-6">C. <?php echo sanitize($q['option_c']); ?></div>
                                    <div class="col-6">D. <?php echo sanitize($q['option_d']); ?></div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2">
                                    <span class="badge bg-success">Correct: <?php echo strtoupper($q['correct_option']); ?></span>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this question?')">
                                        <input type="hidden" name="quiz_id" value="<?php echo $editing_quiz['id']; ?>">
                                        <input type="hidden" name="question_id" value="<?php echo $q['id']; ?>">
                                        <button type="submit" name="delete_question" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php if (empty($edit_questions)): ?>
                            <div class="list-group-item text-center py-4 text-muted">No questions yet. Add questions above.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const activeQuizClassId = <?php echo json_encode($active_class_id); ?>;
    function loadQuizSubjects(classId, selectedSubject) {
        const select = document.getElementById('quizSubject');
        select.innerHTML = '<option value="">Loading...</option>';
        const boardParam = teacherBoardId ? '&board_id=' + teacherBoardId : '';
        fetch('../admin/get_subjects.php?class_id=' + classId + boardParam)
            .then(r => r.json())
            .then(data => {
                select.innerHTML = '<option value="">Choose Subject...</option>';
                data.forEach(s => {
                    const sel = selectedSubject && s.id == selectedSubject ? 'selected' : '';
                    select.innerHTML += `<option value="${s.id}" ${sel}>${s.subject_name}</option>`;
                });
                loadQuizChapters(select.value, null);
            })
            .catch(() => { select.innerHTML = '<option value="">Choose Subject...</option>'; });
    }

    function loadQuizChapters(subjectId, selectedChapter) {
        const select = document.getElementById('quizChapter');
        select.innerHTML = '<option value="">No Chapter</option>';
        if (!subjectId) return;
        fetch('get_chapters.php?subject_id=' + subjectId)
            .then(r => r.json())
            .then(data => {
                data.forEach(ch => {
                    const sel = selectedChapter && ch.id == selectedChapter ? 'selected' : '';
                    select.innerHTML += `<option value="${ch.id}" ${sel}>${ch.chapter_name}</option>`;
                });
            })
            .catch(() => {});
    }

    document.getElementById('quizSubject').addEventListener('change', function() {
        loadQuizChapters(this.value, 0);
    });

    // Load subjects for active class on page load
    if (activeQuizClassId) {
        loadQuizSubjects(activeQuizClassId, 0);
    }
    </script>

    <?php include 'ai_tutor_widget.php'; ?>
</body>
</html>
