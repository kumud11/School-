<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';

// Show all classes (1-12) in selection
$classes = $pdo->query("SELECT * FROM classes ORDER BY class_name")->fetchAll();
$boards = $pdo->query("SELECT * FROM educational_boards ORDER BY id")->fetchAll();

$default_class = getTeacherDefaultClass($_SESSION['user_id']);
$default_class_id = $default_class['id'] ?? 0;
$selected_class_id = (int)($_POST['class_id'] ?? $_COOKIE['teacher_last_class'] ?? $default_class_id ?? 0);
$selected_board_id = (int)($_POST['board_id'] ?? $_COOKIE['teacher_last_board'] ?? 0);

if (empty($classes)) {
    $error = 'You have not been assigned to any classes yet. Please contact the administrator.';
}

// Handle session start
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_session'])) {
    $class_id = (int)$_POST['class_id'];
    $subject_id = (int)$_POST['subject_id'];
    $board_id = (int)($_POST['board_id'] ?? 0);

    if (!$class_id || !$subject_id) {
        $error = 'Please select a class and subject to begin.';
    }
    // Allow teachers to start sessions for any class & subject (show classes 1-12).
    // Log and auto-create teacher_classes when a subject assignment is missing.
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM teacher_classes WHERE teacher_id=? AND class_id=? AND subject_id=?");
    $stmt->execute([$_SESSION['user_id'], $class_id, $subject_id]);
    $assignedCnt = (int)$stmt->fetch()['cnt'];

    // End any existing active session
    $stmt = $pdo->prepare("UPDATE teacher_sessions SET session_status='ended', ended_at=NOW() WHERE teacher_id=? AND session_status='active'");
    $stmt->execute([$_SESSION['user_id']]);

    // Start new session (allow even if not assigned to subject)
    $stmt = $pdo->prepare("INSERT INTO teacher_sessions (teacher_id, class_id, subject_id, board_id) VALUES (?,?,?,?)");
    $stmt->execute([$_SESSION['user_id'], $class_id, $subject_id, $board_id ?: null]);
    $session_id = $pdo->lastInsertId();

    // Set active session in PHP session
    $_SESSION['teacher_session'] = [
        'id' => $session_id,
        'class_id' => $class_id,
        'subject_id' => $subject_id,
        'board_id' => $board_id ?: null
    ];

    // Get class/subject/board names
    $stmt = $pdo->prepare("SELECT class_name FROM classes WHERE id=?"); $stmt->execute([$class_id]);
    $class_name = $stmt->fetch()['class_name'];
    $stmt = $pdo->prepare("SELECT subject_name FROM subjects WHERE id=?"); $stmt->execute([$subject_id]);
    $subject_name = $stmt->fetch()['subject_name'];
    $board_name = '';
    $board_code = '';
    if ($board_id) {
        $stmt = $pdo->prepare("SELECT board_name, board_code FROM educational_boards WHERE id=?");
        $stmt->execute([$board_id]);
        $row = $stmt->fetch();
        $board_name = $row ? $row['board_name'] : '';
        $board_code = $row ? strtolower($row['board_code']) : '';
    }

    $_SESSION['teacher_session']['class_name'] = $class_name;
    $_SESSION['teacher_session']['subject_name'] = $subject_name;
    $_SESSION['teacher_session']['board_name'] = $board_name;
    $_SESSION['teacher_session']['board_code'] = $board_code;

    // Remember class/board selection in cookie for this device/browser
    setcookie('teacher_last_class', $class_id, time() + (86400 * 30), '/', '', false, true);
    setcookie('teacher_last_subject', $subject_id, time() + (86400 * 30), '/', '', false, true);
    setcookie('teacher_last_board', $board_id ?: 0, time() + (86400 * 30), '/', '', false, true);

    if ($assignedCnt === 0) {
        // Auto-create teacher assignment so teacher is now assigned to this subject for the class/board
        try {
            $ins = $pdo->prepare("INSERT INTO teacher_classes (teacher_id, class_id, subject_id, board_id, is_class_teacher) VALUES (?, ?, ?, ?, 0)");
            $ins->execute([$_SESSION['user_id'], $class_id, $subject_id, $board_id ?: null]);
            logActivity($_SESSION['user_id'], "Started UNASSIGNED teaching session and auto-assigned: $class_name - $subject_name ($board_name)", 'teacher/select_session.php');
        } catch (PDOException $e) {
            // If insert fails (race / duplicate), still log the start and continue
            logActivity($_SESSION['user_id'], "Started UNASSIGNED teaching session (auto-assign failed/exists): $class_name - $subject_name ($board_name)", 'teacher/select_session.php');
        }
    } else {
        logActivity($_SESSION['user_id'], "Started teaching session: $class_name - $subject_name ($board_name)", 'teacher/select_session.php');
    }

    header('Location: index.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Teaching Session - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-md-7 col-lg-5">
                <div class="card shadow-lg border-0">
                    <div class="card-body p-4">
                        <div class="text-center mb-4">
                            <div class="bg-primary text-white d-inline-flex align-items-center justify-content-center rounded-3 mb-3" style="width:72px;height:72px;">
                                <i class="bi bi-mortarboard display-5"></i>
                            </div>
                            <h3 class="fw-bold mb-0">Start Teaching Session</h3>
                            <p class="text-muted small">Select the class and subject you're teaching today</p>
                        </div>

                        <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show py-2">
                            <i class="bi bi-exclamation-circle me-1"></i> <?php echo $error; ?>
                            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                        </div>
                        <?php endif; ?>

                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Class <span class="text-danger">*</span></label>
                                <select class="form-select" name="class_id" id="selClass" required onchange="loadSubjects(this.value)">
                                    <option value="">Select Class...</option>
                                    <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo ($default_class_id == $c['id'] || $selected_class_id == $c['id']) ? 'selected' : ''; ?>><?php echo sanitize($c['class_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Subject <span class="text-danger">*</span></label>
                                <select class="form-select" name="subject_id" id="selSubject" required>
                                    <option value="">First select a class</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="form-label small fw-semibold">Board (Curriculum) <span class="text-muted">- you can switch anytime</span></label>
                                <div class="d-flex gap-2 flex-wrap" id="boardPicker">
                                    <input type="radio" class="btn-check" name="board_id" id="board0" value="0" <?php echo (($selected_board_id === 0 || $selected_board_id === null || $selected_board_id === '') ? 'checked' : ''); ?>>
                                    <label class="btn btn-outline-primary" for="board0">General</label>
                                    <?php foreach ($boards as $b): ?>
                                    <input type="radio" class="btn-check" name="board_id" id="board<?php echo $b['id']; ?>" value="<?php echo $b['id']; ?>" <?php echo ((int)$selected_board_id === (int)$b['id']) ? 'checked' : ''; ?>>
                                    <label class="btn btn-outline-primary" for="board<?php echo $b['id']; ?>"><?php echo sanitize($b['board_name']); ?></label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <button type="submit" name="start_session" class="btn btn-primary w-100 py-2">
                                <i class="bi bi-play-circle me-1"></i> Begin Session
                            </button>
                        </form>

                        <hr class="my-4">
                        <div class="text-center">
                            <a href="../logout.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-right"></i> Logout</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function getSelectedBoard() {
        const checked = document.querySelector('input[name="board_id"]:checked');
        return checked ? checked.value : 0;
    }

    function loadSubjects(classId) {
        const sel = document.getElementById('selSubject');
        sel.innerHTML = '<option value="">Loading...</option>';
        // Load ALL subjects for the class+board so teachers can choose any subject
        fetch('get_subjects.php?class_id=' + classId + '&teacher_only=0&board_id=' + getSelectedBoard())
            .then(r => r.json())
            .then(data => {
                sel.innerHTML = '<option value="">Select Subject...</option>';
                data.forEach(s => {
                    sel.innerHTML += '<option value="' + s.id + '">' + s.subject_name + '</option>';
                });
                if (data.length) {
                    sel.value = String(data[0].id);
                }
            })
            .catch(() => { sel.innerHTML = '<option value="">No subjects found</option>'; });
    }

    const classSelect = document.getElementById('selClass');
    if (classSelect) {
        classSelect.addEventListener('change', function() {
            loadSubjects(this.value);
        });
    }
    document.querySelectorAll('input[name="board_id"]').forEach(radio => {
        radio.addEventListener('change', function() {
            if (classSelect && classSelect.value) {
                loadSubjects(classSelect.value);
            }
        });
    });

    // Auto-load subjects if class is pre-selected
    const preselectedClass = document.getElementById('selClass')?.value;
    if (preselectedClass) {
        loadSubjects(preselectedClass);
    }
    </script>
</body>
</html>
