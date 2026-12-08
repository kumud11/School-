<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
$class_id = $active_class_id;
$subject_id = (int)($_GET['subject'] ?? 0);
$board_id = (int)($_GET['board'] ?? $_SESSION['teacher_session']['board_id'] ?? 0);
$selected_date = $_GET['date'] ?? date('Y-m-d');

if (!$class_id) {
    $error = 'Please select a class first from your session.';
}

// Get subjects for the active class+board
$all_subjects = getTeacherAssignedSubjects($_SESSION['user_id'], $class_id, $board_id);

// Handle bulk attendance save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {
    $class_id = (int)$_POST['class_id'];
    $subject_id = (int)$_POST['subject_id'];
    $date = sanitize($_POST['attendance_date']);
    $statuses = $_POST['status'] ?? [];
    
        foreach ($statuses as $student_id => $status) {
            $student_id = (int)$student_id;
            $status = sanitize($status);
            $effective_subject = $subject_id ?: null;
            
            // Check if record exists
            $stmt = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND class_id = ? AND (subject_id = ? OR (subject_id IS NULL AND ? IS NULL)) AND attendance_date = ?");
            $stmt->execute([$student_id, $class_id, $effective_subject, $effective_subject, $date]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                $stmt = $pdo->prepare("UPDATE attendance SET status = ?, marked_by = ? WHERE id = ?");
                $stmt->execute([$status, $_SESSION['user_id'], $existing['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO attendance (student_id, class_id, subject_id, attendance_date, status, marked_by) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$student_id, $class_id, $effective_subject, $date, $status, $_SESSION['user_id']]);
            }
        }
    $message = 'Attendance saved successfully!';
    logActivity($_SESSION['user_id'], "Marked attendance for Class $class_id", 'teacher/attendance.php');
}

// Get students for selected class
$students = [];
if ($class_id) {
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.student_id, e.academic_year,
            COALESCE(a.status, '') as today_status
        FROM users u
        JOIN student_enrollments e ON u.id = e.student_id
        LEFT JOIN attendance a ON u.id = a.student_id AND a.class_id = ? AND a.attendance_date = ? AND (a.subject_id = ? OR (a.subject_id IS NULL AND ? IS NULL))
        WHERE u.role = 'student' AND e.class_id = ?
        ORDER BY u.name
    ");
    $stmt->execute([$class_id, $selected_date, $subject_id ?: null, $subject_id ?: null, $class_id]);
    $students = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mark Attendance - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru</a>
            <span class="navbar-text text-white-50"><i class="bi bi-calendar-check me-1"></i> Attendance</span>
            <div class="ms-auto">
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <h2 class="mb-4"><i class="bi bi-calendar-check"></i> Mark Attendance</h2>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <form method="GET" class="row g-3 mb-4">
            <div class="col-md-3">
                <label class="form-label">Board</label>
                <select class="form-select" name="board" onchange="this.form.submit()">
                    <option value="0" <?php echo $board_id == 0 ? 'selected' : ''; ?>>General</option>
                    <?php foreach ($pdo->query("SELECT id, board_name FROM educational_boards ORDER BY board_name")->fetchAll() as $b): ?>
                    <option value="<?php echo $b['id']; ?>" <?php echo $board_id == $b['id'] ? 'selected' : ''; ?>><?php echo sanitize($b['board_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Subject</label>
                <select class="form-select" name="subject" onchange="this.form.submit()">
                    <option value="">Select Subject</option>
                    <?php foreach ($all_subjects as $s): ?>
                    <option value="<?php echo $s['id']; ?>" <?php echo $subject_id == $s['id'] ? 'selected':''; ?>><?php echo sanitize($s['subject_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date</label>
                <input type="date" class="form-control" name="date" value="<?php echo $selected_date; ?>" onchange="this.form.submit()">
            </div>
        </form>

        <?php if (!empty($students)): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="bi bi-people me-2"></i>
                    <?php echo count($students); ?> Students
                </h5>
                <div class="d-flex gap-2">
                    <button class="btn btn-success btn-sm" onclick="markAll('present')"><i class="bi bi-check-all"></i> All Present</button>
                    <button class="btn btn-warning btn-sm" onclick="markAll('late')"><i class="bi bi-clock"></i> All Late</button>
                    <button class="btn btn-danger btn-sm" onclick="markAll('absent')"><i class="bi bi-x-all"></i> All Absent</button>
                </div>
            <div class="card-body p-0">
                <form method="POST">
                    <input type="hidden" name="class_id" value="<?php echo $class_id; ?>">
                    <input type="hidden" name="subject_id" value="<?php echo $subject_id; ?>">
                    <input type="hidden" name="attendance_date" value="<?php echo $selected_date; ?>">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Student Name</th>
                                    <th>Student ID</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $idx => $s): ?>
                                <tr>
                                    <td><?php echo $idx + 1; ?></td>
                                    <td><strong><?php echo sanitize($s['name']); ?></strong></td>
                                    <td><?php echo sanitize($s['student_id'] ?? 'N/A'); ?></td>
                                    <td id="status_<?php echo $s['id']; ?>">
                                        <?php if ($s['today_status']): ?>
                                        <span class="badge bg-<?php echo $s['today_status']=='present'?'success':($s['today_status']=='late'?'warning':'danger'); ?> fs-6">
                                            <?php echo ucfirst($s['today_status']); ?>
                                        </span>
                                        <?php else: ?>
                                        <span class="badge bg-secondary">Not marked</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-success <?php echo $s['today_status']=='present'?'active':''; ?>" 
                                                    onclick="setStatus(<?php echo $s['id']; ?>, 'present')">Present</button>
                                            <button type="button" class="btn btn-outline-warning <?php echo $s['today_status']=='late'?'active':''; ?>" 
                                                    onclick="setStatus(<?php echo $s['id']; ?>, 'late')">Late</button>
                                            <button type="button" class="btn btn-outline-danger <?php echo $s['today_status']=='absent'?'active':''; ?>" 
                                                    onclick="setStatus(<?php echo $s['id']; ?>, 'absent')">Absent</button>
                                        </div>
                                        <input type="hidden" name="status[<?php echo $s['id']; ?>]" id="input_<?php echo $s['id']; ?>" value="<?php echo $s['today_status']; ?>">
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-white text-end">
                        <button type="submit" name="save_attendance" class="btn btn-primary btn-lg">
                            <i class="bi bi-save"></i> Save All Attendance
                        </button>
                    </div>
                </form>
            </div>
        <?php elseif ($class_id): ?>
        <div class="text-center py-5">
            <i class="bi bi-people display-1 text-muted"></i>
            <p class="text-muted mt-3">No students enrolled in this class.</p>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function setStatus(studentId, status) {
        document.getElementById('input_' + studentId).value = status;
        
        const td = document.getElementById('status_' + studentId);
        const statusLabels = { present: ['bg-success', 'Present'], late: ['bg-warning', 'Late'], absent: ['bg-danger', 'Absent'] };
        const [bgClass, label] = statusLabels[status];
        td.innerHTML = `<span class="badge ${bgClass} fs-6">${label}</span>`;
        
        const btns = td.parentElement.querySelectorAll('.btn-group .btn');
        btns.forEach(b => b.classList.remove('active'));
        td.parentElement.querySelector(`.btn-outline-${status === 'present' ? 'success' : status === 'late' ? 'warning' : 'danger'}`).classList.add('active');
    }
    
    function markAll(status) {
        document.querySelectorAll('[id^="input_"]').forEach(input => {
            input.value = status;
            const sid = input.id.replace('input_', '');
            const td = document.getElementById('status_' + sid);
            if (td) {
                const statusLabels = { present: ['bg-success', 'Present'], late: ['bg-warning', 'Late'], absent: ['bg-danger', 'Absent'] };
                const [bgClass, label] = statusLabels[status];
                td.innerHTML = `<span class="badge ${bgClass} fs-6">${label}</span>`;
                const btns = td.parentElement.querySelectorAll('.btn-group .btn');
                btns.forEach(b => b.classList.remove('active'));
                td.parentElement.querySelector(`.btn-outline-${status === 'present' ? 'success' : status === 'late' ? 'warning' : 'danger'}`).classList.add('active');
            }
        });
}
    </script>

    <?php include 'ai_tutor_widget.php'; ?>
</body>
</html>
