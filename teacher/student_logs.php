<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
$flt_class = $active_class_id;

if (!$flt_class) {
    $error = 'Please select a class first from your session.';
}

$flt_student = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$flt_date_from = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : date('Y-m-d', strtotime('-7 days'));
$flt_date_to = isset($_GET['date_to']) ? sanitize($_GET['date_to']) : date('Y-m-d');
$flt_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';

// Get students for active class
$students = [];
$grades = [];
if ($flt_class) {
    $stmt = $pdo->prepare("SELECT u.id, u.name, u.student_id, e.section FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.role='student' AND e.class_id=? ORDER BY u.name");
    $stmt->execute([$flt_class]);
    $students = $stmt->fetchAll();

    // Get distinct grades/sections
    $stmt = $pdo->prepare("SELECT DISTINCT section FROM student_enrollments WHERE class_id=? AND section IS NOT NULL AND section != '' ORDER BY section");
    $stmt->execute([$flt_class]);
    $grades = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Filter by grade/section if selected
    if ($flt_grade !== '') {
        $students = array_values(array_filter($students, function($s) use ($flt_grade) {
            return $s['section'] == $flt_grade;
        }));
    }
}

// Build login logs query
$login_logs = [];
$att_summary = [];

$student_ids = array_column($students, 'id');
if (!empty($student_ids)) {
    $placeholders = implode(',', array_fill(0, count($student_ids), '?'));

    // Login logs
    $query = "SELECT l.*, u.name as student_name FROM login_logs l JOIN users u ON l.user_id=u.id WHERE u.role='student' AND l.user_id IN ($placeholders)";
    $params = $student_ids;
    if ($flt_student) {
        $query .= " AND l.user_id = ?";
        $params[] = $flt_student;
    }
    if ($flt_date_from) {
        $query .= " AND DATE(l.login_time) >= ?";
        $params[] = $flt_date_from;
    }
    if ($flt_date_to) {
        $query .= " AND DATE(l.login_time) <= ?";
        $params[] = $flt_date_to;
    }
    $query .= " ORDER BY l.login_time DESC LIMIT 200";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $login_logs = $stmt->fetchAll();

    // Attendance summary
    $att_query = "SELECT u.id, u.name, u.student_id,
        COUNT(a.id) as total_days,
        SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present_days,
        SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent_days,
        SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late_days
        FROM users u
        LEFT JOIN attendance a ON u.id=a.student_id AND a.attendance_date BETWEEN ? AND ?
        WHERE u.role='student' AND u.id IN ($placeholders)
        GROUP BY u.id ORDER BY u.name";
    $att_params = [$flt_date_from, $flt_date_to, ...$student_ids];
    if ($flt_student) {
        $att_query = str_replace("WHERE u.role='student' AND u.id IN", "WHERE u.role='student' AND u.id = ? AND u.id IN", $att_query);
        array_unshift($att_params, $flt_student);
    }
    $stmt = $pdo->prepare($att_query);
    $stmt->execute($att_params);
    $att_summary = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Logs - KK Guru Teacher</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="index.php?tab=studentlogs" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Back to Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="dashboard-greeting">
            <h2><i class="bi bi-journal-text me-2"></i>Student Logs</h2>
            <p>View student login activity and attendance summary.</p>
        </div>

        <!-- Filters -->
        <div class="muse-card mb-4">
            <div class="muse-card-header"><h5><i class="bi bi-funnel me-2"></i>Filters</h5></div>
            <div class="muse-card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small">Grade/Section</label>
                        <select class="form-select form-select-sm" name="grade">
                            <option value="">All Grades</option>
                            <?php foreach ($grades as $g): ?>
                            <option value="<?php echo sanitize($g); ?>" <?php echo $flt_grade==$g?'selected':''; ?>><?php echo sanitize($g); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Student</label>
                        <select class="form-select form-select-sm" name="student_id">
                            <option value="0">All Students</option>
                            <?php foreach ($students as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo $flt_student==$s['id']?'selected':''; ?>><?php echo sanitize($s['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">From</label>
                        <input type="date" class="form-control form-control-sm" name="date_from" value="<?php echo $flt_date_from; ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">To</label>
                        <input type="date" class="form-control form-control-sm" name="date_to" value="<?php echo $flt_date_to; ?>">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-search"></i> Filter</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-4">
            <!-- Login Logs -->
            <div class="col-lg-7">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-box-arrow-in-right me-2"></i>Login Logs <span class="badge bg-secondary"><?php echo count($login_logs); ?></span></h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="table-responsive" style="max-height:500px;">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Student</th><th>Login Time</th><th>Logout</th><th>Duration</th><th>IP Address</th></tr></thead>
                                <tbody>
                                    <?php foreach ($login_logs as $log): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($log['student_name'] ?? 'Unknown'); ?></strong></td>
                                        <td><?php echo date('d M Y H:i', strtotime($log['login_time'])); ?></td>
                                        <td><?php echo $log['logout_time'] ? date('d M Y H:i', strtotime($log['logout_time'])) : '<span class="badge bg-success">Active</span>'; ?></td>
                                        <td><?php echo $log['session_duration'] ? round($log['session_duration']/60, 1).' min' : '—'; ?></td>
                                        <td><small class="text-muted"><?php echo sanitize($log['ip_address']); ?></small></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($login_logs)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">No login logs found for selected filters.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Attendance Summary -->
            <div class="col-lg-5">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-clipboard-data me-2"></i>Attendance Summary</h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="table-responsive" style="max-height:500px;">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Student</th><th>Total</th><th>Present</th><th>Absent</th><th>Late</th></tr></thead>
                                <tbody>
                                    <?php foreach ($att_summary as $att): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($att['name']); ?></strong></td>
                                        <td><?php echo $att['total_days']; ?></td>
                                        <td><span class="badge bg-success"><?php echo $att['present_days']; ?></span></td>
                                        <td><span class="badge bg-danger"><?php echo $att['absent_days']; ?></span></td>
                                        <td><span class="badge bg-warning"><?php echo $att['late_days']; ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($att_summary)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">No attendance data for selected filters.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
