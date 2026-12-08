<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$period = isset($_GET['period']) ? sanitize($_GET['period']) : 'monthly';
$report_type = isset($_GET['report_type']) ? sanitize($_GET['report_type']) : 'student';
$start_date = isset($_GET['start_date']) ? sanitize($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? sanitize($_GET['end_date']) : '';

// Auto-set date ranges based on period
$today = date('Y-m-d');
if (!$start_date || !$end_date) {
    switch ($period) {
        case 'weekly':
            $start_date = date('Y-m-d', strtotime('-7 days'));
            $end_date = $today;
            break;
        case 'monthly':
            $start_date = date('Y-m-d', strtotime('-30 days'));
            $end_date = $today;
            break;
        case 'yearly':
            $start_date = date('Y-m-d', strtotime('-365 days'));
            $end_date = $today;
            break;
        default:
            $start_date = date('Y-m-d', strtotime('-30 days'));
            $end_date = $today;
    }
}

// ============================================
// STUDENT-WISE REPORTS
// ============================================
$student_stats = [];
$student_chart_data = [];
$top_students = [];

if ($report_type === 'student') {
    // Overall student statistics
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.email, u.student_id,
            COUNT(DISTINCT a.id) as total_attendance,
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late_days,
            COUNT(DISTINCT qa.id) as quizzes_taken,
            AVG(qa.score) as avg_score,
            COUNT(DISTINCT t.id) as tracking_sessions,
            AVG(t.engagement_score) as avg_engagement,
            AVG(t.behavior_score) as avg_behavior
        FROM users u
        LEFT JOIN attendance a ON u.id=a.student_id AND a.attendance_date BETWEEN ? AND ?
        LEFT JOIN quiz_attempts qa ON u.id=qa.student_id AND qa.completed_at BETWEEN ? AND ?
        LEFT JOIN student_ai_tracker t ON u.id=t.student_id AND t.tracking_date BETWEEN ? AND ?
        WHERE u.role='student'
        GROUP BY u.id, u.name, u.email, u.student_id
        ORDER BY present_days DESC
    ");
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date]);
    $student_stats = $stmt->fetchAll();

    // Top performing students
    $stmt = $pdo->prepare("
        SELECT u.name, AVG(qa.score) as avg_score, COUNT(qa.id) as quizzes
        FROM users u
        JOIN quiz_attempts qa ON u.id=qa.student_id
        WHERE qa.completed_at BETWEEN ? AND ? AND qa.status='completed'
        GROUP BY u.id, u.name
        HAVING quizzes >= 1
        ORDER BY avg_score DESC
        LIMIT 10
    ");
    $stmt->execute([$start_date, $end_date]);
    $top_students = $stmt->fetchAll();

    // Daily attendance chart data
    if ($period === 'weekly' || $period === 'monthly') {
        $stmt = $pdo->prepare("
            SELECT DATE(attendance_date) as date,
                COUNT(*) as total,
                SUM(CASE WHEN status='present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status='absent' THEN 1 ELSE 0 END) as absent
            FROM attendance
            WHERE attendance_date BETWEEN ? AND ?
            GROUP BY DATE(attendance_date)
            ORDER BY date ASC
        ");
        $stmt->execute([$start_date, $end_date]);
        $student_chart_data = $stmt->fetchAll();
    }
}

// ============================================
// TEACHER-WISE REPORTS
// ============================================
$teacher_stats = [];
$teacher_chart_data = [];
$top_teachers = [];

if ($report_type === 'teacher') {
    // Overall teacher statistics with sessions, activities, and classes
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.email,
            COUNT(DISTINCT ll.id) as login_count,
            SUM(ll.session_duration) as total_duration,
            COUNT(DISTINCT cl.id) as class_logs_count,
            COUNT(DISTINCT ts.id) as session_count,
            COUNT(DISTINCT al.id) as activity_count,
            COUNT(DISTINCT cl.class_id) as distinct_classes,
            MIN(ll.login_time) as first_login,
            MAX(ll.login_time) as last_login
        FROM users u
        LEFT JOIN login_logs ll ON u.id=ll.user_id AND DATE(ll.login_time) BETWEEN ? AND ?
        LEFT JOIN class_logs cl ON u.id=cl.teacher_id AND cl.log_date BETWEEN ? AND ?
        LEFT JOIN teacher_sessions ts ON u.id=ts.teacher_id AND DATE(ts.started_at) BETWEEN ? AND ?
        LEFT JOIN activity_logs al ON u.id=al.user_id AND DATE(al.timestamp) BETWEEN ? AND ?
        WHERE u.role='teacher'
        GROUP BY u.id, u.name, u.email
        ORDER BY session_count DESC, login_count DESC
    ");
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, $start_date, $end_date]);
    $teacher_stats = $stmt->fetchAll();

    // Most active teachers by sessions
    $stmt = $pdo->prepare("
        SELECT u.name, 
            COUNT(DISTINCT ts.id) as sessions,
            COUNT(DISTINCT cl.id) as class_logs,
            COUNT(DISTINCT al.id) as activities,
            COUNT(DISTINCT cl.class_id) as classes
        FROM users u
        LEFT JOIN teacher_sessions ts ON u.id=ts.teacher_id AND DATE(ts.started_at) BETWEEN ? AND ?
        LEFT JOIN class_logs cl ON u.id=cl.teacher_id AND cl.log_date BETWEEN ? AND ?
        LEFT JOIN activity_logs al ON u.id=al.user_id AND DATE(al.timestamp) BETWEEN ? AND ?
        WHERE u.role='teacher'
        GROUP BY u.id, u.name
        ORDER BY sessions DESC
        LIMIT 10
    ");
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date]);
    $top_teachers = $stmt->fetchAll();

    // Daily comprehensive activity chart
    if ($period === 'weekly' || $period === 'monthly') {
        $stmt = $pdo->prepare("
            SELECT DATE(ts.started_at) as date,
                COUNT(DISTINCT ts.id) as sessions,
                COUNT(DISTINCT cl.id) as class_logs,
                COUNT(DISTINCT al.id) as activities
            FROM users u
            LEFT JOIN teacher_sessions ts ON u.id=ts.teacher_id AND DATE(ts.started_at) BETWEEN ? AND ?
            LEFT JOIN class_logs cl ON u.id=cl.teacher_id AND cl.log_date BETWEEN ? AND ?
            LEFT JOIN activity_logs al ON u.id=al.user_id AND DATE(al.timestamp) BETWEEN ? AND ?
            WHERE u.role='teacher'
            GROUP BY DATE(ts.started_at)
            ORDER BY date ASC
        ");
        $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date]);
        $teacher_chart_data = $stmt->fetchAll();
    }
}

// ============================================
// OVERALL STATS
// ============================================
$total_students = $pdo->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetchColumn();
$total_teachers = $pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher'")->fetchColumn();
$total_classes = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php?page=dashboard"><i class="bi bi-mortarboard"></i> KK Guru Admin</a>
            <div class="ms-auto">
                <a href="index.php?page=reports" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-graph-up me-2"></i>Reports & Analytics</h2>
                <div class="btn-group">
                    <button class="btn btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
                    <a href="export_report.php?report_type=<?php echo $report_type; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="btn btn-success" target="_blank"><i class="bi bi-download"></i> Export PDF</a>
                </div>
        </div>

        <!-- Filters -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Report Type</label>
                        <select class="form-select" name="report_type" onchange="this.form.submit()">
                            <option value="student" <?php echo $report_type==='student'?'selected':''; ?>>Student-wise Report</option>
                            <option value="teacher" <?php echo $report_type==='teacher'?'selected':''; ?>>Teacher-wise Report</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Period</label>
                        <select class="form-select" name="period" onchange="this.form.submit()">
                            <option value="weekly" <?php echo $period==='weekly'?'selected':''; ?>>Weekly</option>
                            <option value="monthly" <?php echo $period==='monthly'?'selected':''; ?>>Monthly</option>
                            <option value="yearly" <?php echo $period==='yearly'?'selected':''; ?>>Yearly</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" name="start_date" value="<?php echo $start_date; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control" name="end_date" value="<?php echo $end_date; ?>">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Apply Filters</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="stat-icon primary me-3"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="stat-label">Total Students</div>
                        <div class="stat-value"><?php echo $total_students; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="stat-icon success me-3"><i class="bi bi-person-badge"></i></div>
                    <div>
                        <div class="stat-label">Total Teachers</div>
                        <div class="stat-value"><?php echo $total_teachers; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="stat-icon warning me-3"><i class="bi bi-building"></i></div>
                    <div>
                        <div class="stat-label">Total Classes</div>
                        <div class="stat-value"><?php echo $total_classes; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card d-flex align-items-center">
                    <div class="stat-icon info me-3"><i class="bi bi-calendar-check"></i></div>
                    <div>
                        <div class="stat-label">Period</div>
                        <div class="stat-value" style="font-size:1rem;text-transform:capitalize;"><?php echo $period; ?></div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($report_type === 'student'): ?>
        <!-- STUDENT-WISE REPORTS -->
        <div class="row g-4">
            <div class="col-lg-8">
                <!-- Attendance Chart -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-calendar-check me-2"></i>Student Attendance Trends</h5>
                        <span class="badge bg-primary"><?php echo ucfirst($period); ?></span>
                    </div>
                    <div class="muse-card-body">
                        <?php if (!empty($student_chart_data)): ?>
                        <div class="chart-container"><canvas id="attendanceChart"></canvas></div>
                        <?php else: ?>
                        <p class="text-muted text-center py-4">No attendance data for selected period.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Top Students -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-trophy me-2"></i>Top Performing Students</h5>
                        <span class="badge bg-warning">By Quiz Score</span>
                    </div>
                    <div class="muse-card-body">
                        <?php if (!empty($top_students)): ?>
                        <div class="chart-container"><canvas id="topStudentsChart"></canvas></div>
                        <?php else: ?>
                        <p class="text-muted text-center py-4">No quiz data available.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Student Details Table -->
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-table me-2"></i>All Students Details</h5>
                        <span class="badge bg-secondary"><?php echo count($student_stats); ?> students</span>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="table-responsive">
                            <table class="modern-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Roll No</th>
                                        <th>Attendance</th>
                                        <th>Present</th>
                                        <th>Absent</th>
                                        <th>Late</th>
                                        <th>Quizzes</th>
                                        <th>Avg Score</th>
                                        <th>Tracking</th>
                                        <th>Engagement</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($student_stats as $stat): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($stat['name']); ?></strong></td>
                                        <td><?php echo sanitize($stat['student_id'] ?? '—'); ?></td>
                                        <td><?php echo $stat['total_attendance'] ?: 0; ?> days</td>
                                        <td><span class="badge bg-success"><?php echo $stat['present_days'] ?: 0; ?></span></td>
                                        <td><span class="badge bg-danger"><?php echo $stat['absent_days'] ?: 0; ?></span></td>
                                        <td><span class="badge bg-warning"><?php echo $stat['late_days'] ?: 0; ?></span></td>
                                        <td><?php echo $stat['quizzes_taken'] ?: 0; ?></td>
                                        <td><strong><?php echo $stat['avg_score'] ? round($stat['avg_score']) . '%' : '—'; ?></strong></td>
                                        <td><?php echo $stat['tracking_sessions'] ?: 0; ?></td>
                                        <td><?php echo $stat['avg_engagement'] ? round($stat['avg_engagement']) . '%' : '—'; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($student_stats)): ?>
                                    <tr><td colspan="10" class="text-center py-4 text-muted">No student data available.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <!-- Quick Stats -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header"><h5><i class="bi bi-bar-chart me-2"></i>Quick Stats</h5></div>
                    <div class="muse-card-body">
                        <?php
                        $total_present = array_sum(array_column($student_stats, 'present_days'));
                        $total_absent = array_sum(array_column($student_stats, 'absent_days'));
                        $total_late = array_sum(array_column($student_stats, 'late_days'));
                        $total_attendance = $total_present + $total_absent + $total_late;
                        $attendance_rate = $total_attendance > 0 ? round(($total_present / $total_attendance) * 100, 1) : 0;
                        $avg_quiz_score = array_filter(array_column($student_stats, 'avg_score'));
                        $avg_quiz_score = !empty($avg_quiz_score) ? round(array_sum($avg_quiz_score) / count($avg_quiz_score), 1) : 0;
                        ?>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Attendance Rate</span>
                            <strong class="text-success"><?php echo $attendance_rate; ?>%</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Present</span>
                            <strong><?php echo $total_present ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Absent</span>
                            <strong class="text-danger"><?php echo $total_absent ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Late</span>
                            <strong class="text-warning"><?php echo $total_late ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>Avg Quiz Score</span>
                            <strong><?php echo $avg_quiz_score; ?>%</strong>
                        </div>
                    </div>
                </div>

                <!-- Attendance Distribution -->
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-pie-chart me-2"></i>Attendance Distribution</h5></div>
                    <div class="muse-card-body">
                        <div class="chart-container" style="height:250px;">
                            <canvas id="attendancePieChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- TEACHER-WISE REPORTS -->
        <div class="row g-4">
            <div class="col-lg-8">
                <!-- Teacher Activity Timeline -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-graph-up me-2"></i>Teacher Activity Timeline</h5>
                        <span class="badge bg-primary"><?php echo ucfirst($period); ?></span>
                    </div>
                    <div class="muse-card-body">
                        <?php if (!empty($teacher_chart_data)): ?>
                        <div class="chart-container"><canvas id="loginChart"></canvas></div>
                        <?php else: ?>
                        <p class="text-muted text-center py-4">No activity data for selected period.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Teacher Details Table -->
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-table me-2"></i>All Teachers Details</h5>
                        <span class="badge bg-secondary"><?php echo count($teacher_stats); ?> teachers</span>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="table-responsive">
                            <table class="modern-table mb-0">
                                <thead>
                                <tr>
                                    <th>Teacher</th>
                                    <th>Email</th>
                                    <th>Sessions</th>
                                    <th>Classes</th>
                                    <th>Activities</th>
                                    <th>Class Logs</th>
                                    <th>Logins</th>
                                    <th>Total Duration</th>
                                    <th>First Login</th>
                                    <th>Last Login</th>
                                </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($teacher_stats as $stat): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($stat['name']); ?></strong></td>
                                        <td><?php echo sanitize($stat['email']); ?></td>
                                        <td><span class="badge bg-primary"><?php echo $stat['session_count'] ?: 0; ?></span></td>
                                        <td><span class="badge bg-info"><?php echo $stat['distinct_classes'] ?: 0; ?></span></td>
                                        <td><span class="badge bg-success"><?php echo $stat['activity_count'] ?: 0; ?></span></td>
                                        <td><?php echo $stat['class_logs_count'] ?: 0; ?></td>
                                        <td><?php echo $stat['login_count'] ?: 0; ?></td>
                                        <td><?php echo $stat['total_duration'] ? gmdate('H:i:s', $stat['total_duration']) : '0:00:00'; ?></td>
                                        <td><?php echo $stat['first_login'] ? date('M d, H:i', strtotime($stat['first_login'])) : 'Never'; ?></td>
                                        <td><?php echo $stat['last_login'] ? date('M d, H:i', strtotime($stat['last_login'])) : 'Never'; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($teacher_stats)): ?>
                                    <tr><td colspan="10" class="text-center py-4 text-muted">No teacher data available.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <!-- Teacher Performance Metrics -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-trophy me-2"></i>Top Teachers</h5>
                        <span class="badge bg-warning">By Sessions</span>
                    </div>
                    <div class="muse-card-body">
                        <?php if (!empty($top_teachers)): ?>
                        <div class="chart-container" style="height:300px;"><canvas id="topTeachersChart"></canvas></div>
                        <?php else: ?>
                        <p class="text-muted text-center py-4">No teacher activity data.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sessions vs Classes vs Activities -->
                <div class="muse-card mb-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-bar-chart-stacked me-2"></i>Sessions, Classes & Activities</h5>
                    </div>
                    <div class="muse-card-body">
                        <?php if (!empty($top_teachers)): ?>
                        <div class="chart-container" style="height:280px;"><canvas id="sessionsClassesChart"></canvas></div>
                        <?php else: ?>
                        <p class="text-muted text-center py-4">No data available.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-speedometer2 me-2"></i>Quick Stats</h5></div>
                    <div class="muse-card-body">
                        <?php
                        $total_sessions = array_sum(array_column($teacher_stats, 'session_count'));
                        $total_activities = array_sum(array_column($teacher_stats, 'activity_count'));
                        $total_classes = array_sum(array_column($teacher_stats, 'distinct_classes'));
                        $total_logins = array_sum(array_column($teacher_stats, 'login_count'));
                        $total_duration = array_sum(array_column($teacher_stats, 'total_duration'));
                        $total_class_logs = array_sum(array_column($teacher_stats, 'class_logs_count'));
                        $avg_duration = $total_logins > 0 ? round($total_duration / $total_logins / 60, 1) : 0;
                        ?>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Sessions</span>
                            <strong class="text-primary"><?php echo $total_sessions ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Classes</span>
                            <strong class="text-info"><?php echo $total_classes ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Activities</span>
                            <strong class="text-success"><?php echo $total_activities ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Class Logs</span>
                            <strong><?php echo $total_class_logs ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Logins</span>
                            <strong><?php echo $total_logins ?: 0; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Total Duration</span>
                            <strong><?php echo gmdate('H:i:s', $total_duration ?: 0); ?></strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>Avg Session</span>
                            <strong><?php echo $avg_duration; ?> min</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
    <?php if ($report_type === 'student' && !empty($student_chart_data)): ?>
    const attCtx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(attCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_map(fn($d) => date('M d', strtotime($d['date'])), $student_chart_data)); ?>,
            datasets: [
                { label: 'Present', data: <?php echo json_encode(array_column($student_chart_data, 'present')); ?>, backgroundColor: '#34c38f' },
                { label: 'Absent', data: <?php echo json_encode(array_column($student_chart_data, 'absent')); ?>, backgroundColor: '#f46a6a' }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } }
        }
    });

    const attPieCtx = document.getElementById('attendancePieChart').getContext('2d');
    new Chart(attPieCtx, {
        type: 'doughnut',
        data: {
            labels: ['Present', 'Absent', 'Late'],
            datasets: [{
                data: [
                    <?php echo array_sum(array_column($student_stats, 'present_days')); ?>,
                    <?php echo array_sum(array_column($student_stats, 'absent_days')); ?>,
                    <?php echo array_sum(array_column($student_stats, 'late_days')); ?>
                ],
                backgroundColor: ['#34c38f', '#f46a6a', '#f1b44c']
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    <?php if (!empty($top_students)): ?>
    const topStudCtx = document.getElementById('topStudentsChart').getContext('2d');
    new Chart(topStudCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($top_students, 'name')); ?>,
            datasets: [{
                label: 'Avg Quiz Score (%)',
                data: <?php echo json_encode(array_map(fn($s) => round($s['avg_score']), $top_students)); ?>,
                backgroundColor: '#556ee6',
                borderRadius: 6
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: { legend: { display: false } },
            scales: { x: { min: 0, max: 100 } }
        }
    });
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($report_type === 'teacher' && !empty($teacher_chart_data)): ?>
    const loginCtx = document.getElementById('loginChart');
    if (loginCtx) {
        new Chart(loginCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_map(fn($d) => date('M d', strtotime($d['date'])), $teacher_chart_data)); ?>,
                datasets: [
                    { label: 'Sessions', data: <?php echo json_encode(array_column($teacher_chart_data, 'sessions')); ?>, borderColor: '#556ee6', backgroundColor: 'rgba(85,110,230,0.1)', fill: true, tension: 0.3 },
                    { label: 'Classes', data: <?php echo json_encode(array_column($teacher_chart_data, 'class_logs')); ?>, borderColor: '#50a5f1', tension: 0.3 },
                    { label: 'Activities', data: <?php echo json_encode(array_column($teacher_chart_data, 'activities')); ?>, borderColor: '#34c38f', tension: 0.3 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'top' } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    }
    <?php endif; ?>

    <?php if ($report_type === 'teacher' && !empty($top_teachers)): ?>
    const topTeachCtx = document.getElementById('topTeachersChart').getContext('2d');
    new Chart(topTeachCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($top_teachers, 'name')); ?>,
            datasets: [{
                label: 'Sessions',
                data: <?php echo json_encode(array_column($top_teachers, 'sessions')); ?>,
                backgroundColor: '#556ee6',
                borderRadius: 6
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: { legend: { display: false } },
            scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
    <?php endif; ?>

    <?php if ($report_type === 'teacher' && !empty($top_teachers)): ?>
    const sessClassCtx = document.getElementById('sessionsClassesChart');
    if (sessClassCtx) {
        new Chart(sessClassCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($top_teachers, 'name')); ?>,
                datasets: [
                    { label: 'Sessions', data: <?php echo json_encode(array_column($top_teachers, 'sessions')); ?>, backgroundColor: '#556ee6', borderRadius: 4 },
                    { label: 'Classes', data: <?php echo json_encode(array_column($top_teachers, 'classes')); ?>, backgroundColor: '#50a5f1', borderRadius: 4 },
                    { label: 'Activities', data: <?php echo json_encode(array_column($top_teachers, 'activities')); ?>, backgroundColor: '#34c38f', borderRadius: 4 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'top', labels: { usePointStyle: true, padding: 16 } } },
                scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    }
    <?php endif; ?>
    </script>
</body>
</html>
