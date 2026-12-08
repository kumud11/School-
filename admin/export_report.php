<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$report_type = 'all';
$start_date = date('Y-m-d', strtotime('-30 days'));
$end_date = date('Y-m-d');

if (isset($_SESSION['report_params'])) {
    $params = $_SESSION['report_params'];
    $report_type = $params['type'] ?? 'all';
    $start_date = $params['start_date'] ?? $start_date;
    $end_date = $params['end_date'] ?? $end_date;
} elseif (isset($_GET['report_type'])) {
    $report_type = sanitize($_GET['report_type']);
    $start_date = sanitize($_GET['start_date'] ?? $start_date);
    $end_date = sanitize($_GET['end_date'] ?? $end_date);
}

unset($_SESSION['report_params']);

$data = [];

if ($report_type === 'teacher' || $report_type === 'all') {
    $stmt = $pdo->prepare("
        SELECT u.name, u.email, 
            COUNT(DISTINCT ll.id) as login_count,
            SUM(ll.session_duration) as total_duration,
            COUNT(DISTINCT cl.id) as class_logs_count,
            COUNT(DISTINCT ts.id) as session_count,
            COUNT(DISTINCT al.id) as activity_count,
            COUNT(DISTINCT cl.class_id) as distinct_classes,
            MIN(ll.login_time) as first_login,
            MAX(ll.login_time) as last_login
        FROM users u
        LEFT JOIN login_logs ll ON u.id = ll.user_id AND DATE(ll.login_time) BETWEEN ? AND ?
        LEFT JOIN class_logs cl ON u.id = cl.teacher_id AND cl.log_date BETWEEN ? AND ?
        LEFT JOIN teacher_sessions ts ON u.id = ts.teacher_id AND DATE(ts.started_at) BETWEEN ? AND ?
        LEFT JOIN activity_logs al ON u.id = al.user_id AND DATE(al.timestamp) BETWEEN ? AND ?
        WHERE u.role = 'teacher'
        GROUP BY u.id, u.name, u.email
        ORDER BY session_count DESC
    ");
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, $start_date, $end_date]);
    $data['teacher_stats'] = $stmt->fetchAll();
}

if ($report_type === 'student' || $report_type === 'all') {
    $stmt = $pdo->prepare("
        SELECT u.name, u.email, u.student_id,
            COUNT(DISTINCT a.id) as total_attendance,
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late_days,
            COUNT(DISTINCT qa.id) as quizzes_taken,
            AVG(qa.score) as avg_score
        FROM users u
        LEFT JOIN attendance a ON u.id=a.student_id AND a.attendance_date BETWEEN ? AND ?
        LEFT JOIN quiz_attempts qa ON u.id=qa.student_id AND qa.completed_at BETWEEN ? AND ?
        WHERE u.role='student'
        GROUP BY u.id, u.name, u.email, u.student_id
        ORDER BY present_days DESC
    ");
    $stmt->execute([$start_date, $end_date, $start_date, $end_date]);
    $data['student_stats'] = $stmt->fetchAll();
}

if ($report_type === 'content' || $report_type === 'all') {
    $stmt = $pdo->prepare("
        SELECT c.title, cl.class_name, s.subject_name, c.file_type, c.access_count, c.created_at
        FROM content c
        JOIN classes cl ON c.class_id = cl.id
        JOIN subjects s ON c.subject_id = s.id
        ORDER BY c.access_count DESC
    ");
    $stmt->execute();
    $data['content_stats'] = $stmt->fetchAll();
}

if ($report_type === 'lan' || $report_type === 'all') {
    $stmt = $pdo->prepare("
        SELECT ip_address, COUNT(*) as visits, SUM(usage_time) as total_time
        FROM lan_logs
        GROUP BY ip_address
        ORDER BY visits DESC
    ");
    $stmt->execute();
    $data['lan_stats'] = $stmt->fetchAll();
}

$report_title = [
    'teacher' => 'Teacher Activity Report',
    'student' => 'Student Performance Report',
    'content' => 'Content Usage Report',
    'lan' => 'LAN Usage Report',
    'all' => 'Complete System Report'
][$report_type] ?? 'System Report';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo $report_title; ?> - LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @media print {
            body { padding: 20px; }
            .no-print { display: none !important; }
        }
        body { padding: 0; font-family: Arial, sans-serif; }
        .report-header { text-align: center; margin-bottom: 40px; border-bottom: 2px solid #333; padding-bottom: 20px; }
        .report-title { font-size: 24px; font-weight: bold; margin-bottom: 10px; }
        .report-meta { color: #666; }
        table { margin-bottom: 30px; font-size: 12px; }
        th { background: #f8f9fa !important; }
        td, th { padding: 8px !important; }
        .print-nav { background: #f8f9fa; border-bottom: 1px solid #dee2e6; padding: 15px 0; margin-bottom: 30px; }
    </style>
</head>
<body>
    <div class="print-nav no-print">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-mortarboard fs-4 text-primary"></i>
                    <strong>KK Guru</strong>
                    <span class="text-muted">|</span>
                    <span class="text-muted"><?php echo $report_title; ?></span>
                </div>
                <div class="btn-group">
                    <button onclick="window.print()" class="btn btn-primary btn-sm">
                        <i class="bi bi-printer"></i> Print / Save PDF
                    </button>
                    <a href="index.php?page=reports" class="btn btn-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i> Reports
                    </a>
                    <a href="index.php?page=reports_analytics" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-graph-up"></i> Analytics
                    </a>
                    <a href="index.php?page=license" class="btn btn-outline-warning btn-sm">
                        <i class="bi bi-shield-check"></i> Activation
                    </a>
                    <a href="../singh/license.php" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-shield-exclamation"></i> Super Admin
                    </a>
                    <a href="index.php?page=dashboard" class="btn btn-outline-success btn-sm">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid px-4">
    <div class="report-header">
        <div class="report-title"><?php echo $report_title; ?></div>
        <div class="report-meta">
            Generated: <?php echo date('F d, Y H:i'); ?> | 
            Period: <?php echo date('M d, Y', strtotime($start_date)); ?> - <?php echo date('M d, Y', strtotime($end_date)); ?>
        </div>
    </div>

    <?php if ($report_type === 'teacher' || $report_type === 'all'): ?>
        <h3>Teacher Activity</h3>
        <table class="table table-bordered">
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
                <?php foreach ($data['teacher_stats'] ?? [] as $stat): ?>
                    <tr>
                        <td><?php echo sanitize($stat['name']); ?></td>
                        <td><?php echo sanitize($stat['email']); ?></td>
                        <td><?php echo $stat['session_count'] ?: 0; ?></td>
                        <td><?php echo $stat['distinct_classes'] ?: 0; ?></td>
                        <td><?php echo $stat['activity_count'] ?: 0; ?></td>
                        <td><?php echo $stat['class_logs_count'] ?: 0; ?></td>
                        <td><?php echo $stat['login_count'] ?: 0; ?></td>
                        <td><?php echo $stat['total_duration'] ? gmdate('H:i:s', $stat['total_duration']) : '0:00:00'; ?></td>
                        <td><?php echo $stat['first_login'] ? date('M d, Y H:i', strtotime($stat['first_login'])) : 'Never'; ?></td>
                        <td><?php echo $stat['last_login'] ? date('M d, Y H:i', strtotime($stat['last_login'])) : 'Never'; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($report_type === 'student' || $report_type === 'all'): ?>
        <h3>Student Performance</h3>
        <table class="table table-bordered">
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
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['student_stats'] ?? [] as $stat): ?>
                    <tr>
                        <td><?php echo sanitize($stat['name']); ?></td>
                        <td><?php echo sanitize($stat['student_id'] ?? '—'); ?></td>
                        <td><?php echo $stat['total_attendance'] ?: 0; ?> days</td>
                        <td><?php echo $stat['present_days'] ?: 0; ?></td>
                        <td><?php echo $stat['absent_days'] ?: 0; ?></td>
                        <td><?php echo $stat['late_days'] ?: 0; ?></td>
                        <td><?php echo $stat['quizzes_taken'] ?: 0; ?></td>
                        <td><?php echo $stat['avg_score'] ? round($stat['avg_score']) . '%' : '—'; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($report_type === 'content' || $report_type === 'all'): ?>
        <h3>Content Usage</h3>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Class</th>
                    <th>Subject</th>
                    <th>Type</th>
                    <th>Access Count</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['content_stats'] ?? [] as $content): ?>
                    <tr>
                        <td><?php echo sanitize($content['title']); ?></td>
                        <td><?php echo sanitize($content['class_name']); ?></td>
                        <td><?php echo sanitize($content['subject_name']); ?></td>
                        <td><?php echo ucfirst($content['file_type']); ?></td>
                        <td><?php echo $content['access_count']; ?></td>
                        <td><?php echo date('M d, Y', strtotime($content['created_at'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($report_type === 'lan' || $report_type === 'all'): ?>
        <h3>LAN Usage</h3>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>IP Address</th>
                    <th>Visits</th>
                    <th>Total Time</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['lan_stats'] ?? [] as $lan): ?>
                    <tr>
                        <td><?php echo sanitize($lan['ip_address']); ?></td>
                        <td><?php echo number_format($lan['visits']); ?></td>
                        <td><?php echo formatBytes($lan['total_time']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="no-print text-center mt-5 pt-4 border-top">
        <div class="btn-group">
            <button onclick="window.print()" class="btn btn-primary btn-lg">
                <i class="bi bi-printer"></i> Print / Save as PDF
            </button>
            <a href="index.php?page=reports" class="btn btn-secondary btn-lg">
                <i class="bi bi-arrow-left"></i> Back to Reports
            </a>
            <a href="index.php?page=reports_analytics" class="btn btn-outline-primary btn-lg">
                <i class="bi bi-graph-up"></i> Analytics
            </a>
            <a href="index.php?page=license" class="btn btn-outline-warning btn-lg">
                <i class="bi bi-shield-check"></i> Activation
            </a>
            <a href="../singh/license.php" class="btn btn-outline-danger btn-lg">
                <i class="bi bi-shield-exclamation"></i> Super Admin
            </a>
            <a href="index.php?page=dashboard" class="btn btn-outline-success btn-lg">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
        </div>
    </div>
    </div>
</body>
</html>

