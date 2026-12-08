<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'teacher'");
$total_teachers = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM classes");
$total_classes = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM content");
$total_content = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
$total_students = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM subjects");
$total_subjects = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM login_logs WHERE DATE(login_time) = CURDATE()");
$today_logins = $stmt->fetch()['total'];

    $stmt = $pdo->query("SELECT COUNT(*) as total FROM login_logs WHERE WEEK(login_time) = WEEK(NOW())");
    $weekly_logins = $stmt->fetch()['total'];

    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lan_logs");
    $total_lan_logs = $stmt->fetch()['total'];

    $stmt = $pdo->query("SELECT COALESCE(SUM(session_duration),0) as total FROM login_logs WHERE WEEK(login_time) = WEEK(NOW())");
    $total_hours = round($stmt->fetch()['total'] / 3600, 1);

    // License status
    $license = checkSoftwareLicense();

// Recent activity
$stmt = $pdo->query("
    SELECT al.*, u.name as user_name 
    FROM activity_logs al 
    LEFT JOIN users u ON al.user_id = u.id 
    ORDER BY al.timestamp DESC LIMIT 8
");
$recent_activities = $stmt->fetchAll();

// Subject usage
$stmt = $pdo->query("
    SELECT s.subject_name, COUNT(c.id) as access_count 
    FROM subjects s LEFT JOIN content c ON s.id = c.subject_id 
    GROUP BY s.id, s.subject_name ORDER BY access_count DESC LIMIT 10
");
$subject_usage = $stmt->fetchAll();

// Content types
$stmt = $pdo->query("SELECT file_type, COUNT(*) as count FROM content GROUP BY file_type");
$content_types = $stmt->fetchAll();

// Daily activity (7 days)
$stmt = $pdo->query("
    SELECT DATE(timestamp) as date, COUNT(*) as count 
    FROM activity_logs WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY) 
    GROUP BY DATE(timestamp) ORDER BY date ASC
");
$daily_activity = $stmt->fetchAll();

// Top websites
$stmt = $pdo->query("
    SELECT website, COUNT(*) as visits, SUM(usage_time) as total_time 
    FROM lan_logs GROUP BY website ORDER BY visits DESC LIMIT 5
");
$top_sites = $stmt->fetchAll();
?>

<!-- Greeting -->
<div class="dashboard-greeting mb-4">
    <h2><i class="bi bi-speedometer2 me-2"></i>Welcome, <?php echo sanitize($_SESSION['user_name']); ?>!</h2>
    <p>Here's an overview of your school system, learners, and network activity.</p>
</div>

<!-- Stat Cards Row 1 -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon primary me-3"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-label">Teachers</div>
                <div class="stat-value"><?php echo $total_teachers; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon success me-3"><i class="bi bi-mortarboard"></i></div>
            <div>
                <div class="stat-label">Students</div>
                <div class="stat-value"><?php echo $total_students; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon warning me-3"><i class="bi bi-building"></i></div>
            <div>
                <div class="stat-label">Classes</div>
                <div class="stat-value"><?php echo $total_classes; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon info me-3"><i class="bi bi-book"></i></div>
            <div>
                <div class="stat-label">Subjects</div>
                <div class="stat-value"><?php echo $total_subjects; ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Stat Cards Row 2 -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon purple me-3"><i class="bi bi-file-earmark"></i></div>
            <div>
                <div class="stat-label">Content Items</div>
                <div class="stat-value"><?php echo $total_content; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon danger me-3"><i class="bi bi-box-arrow-in-right"></i></div>
            <div>
                <div class="stat-label">Today Logins</div>
                <div class="stat-value"><?php echo $today_logins; ?></div>
                <div class="stat-change up"><i class="bi bi-arrow-up"></i> <?php echo $weekly_logins; ?> this week</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon dark me-3"><i class="bi bi-clock"></i></div>
            <div>
                <div class="stat-label">Hours This Week</div>
                <div class="stat-value"><?php echo $total_hours; ?>h</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon primary me-3"><i class="bi bi-router"></i></div>
            <div>
                <div class="stat-label">LAN Logs</div>
                <div class="stat-value"><?php echo number_format($total_lan_logs); ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <a href="index.php?page=license" class="text-decoration-none">
            <div class="stat-card d-flex align-items-center border-<?php echo $license['active'] ? 'success' : 'danger'; ?>">
                <div class="stat-icon <?php echo $license['active'] ? 'success' : 'danger'; ?> me-3"><i class="bi bi-shield-check"></i></div>
                <div>
                    <div class="stat-label">License</div>
                    <div class="stat-value" style="font-size:0.9rem;">
                        <?php echo $license['active'] ? 'Active' : 'Inactive'; ?>
                    </div>
                    <div class="stat-change <?php echo $license['active'] ? 'up' : 'down'; ?>">
                        <i class="bi bi-<?php echo $license['active'] ? 'check' : 'x'; ?>"></i>
                        <?php echo ucfirst($license['plan'] ?? 'N/A'); ?>
                        <?php if ($license['remaining_days'] !== null): ?>
                            (<?php echo $license['remaining_days']; ?> days)
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column -->
    <div class="col-lg-8">
        <!-- Charts -->
        <div class="muse-card mb-4">
            <div class="muse-card-header">
                <h5><i class="bi bi-bar-chart me-2"></i>Subject Usage</h5>
                <span class="badge bg-primary">Top 10</span>
            </div>
            <div class="muse-card-body">
                <div class="chart-container"><canvas id="subjectChart"></canvas></div>
            </div>
        </div>

        <div class="muse-card mb-4">
            <div class="muse-card-header">
                <h5><i class="bi bi-graph-up me-2"></i>Daily Activity</h5>
                <span class="badge bg-info">Last 7 Days</span>
            </div>
            <div class="muse-card-body">
                <div class="chart-container"><canvas id="dailyChart"></canvas></div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="muse-card">
            <div class="muse-card-header">
                <h5><i class="bi bi-clock-history me-2"></i>Recent Activity</h5>
                <span class="badge bg-secondary">Latest</span>
            </div>
            <div class="muse-card-body p-0">
                <div class="table-responsive">
                    <table class="modern-table mb-0">
                        <thead>
                            <tr><th>User</th><th>Activity</th><th>Page</th><th>Time</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_activities as $a): ?>
                            <tr>
                                <td><strong><?php echo sanitize($a['user_name'] ?? 'System'); ?></strong></td>
                                <td><?php echo sanitize($a['activity']); ?></td>
                                <td><span class="badge bg-light text-dark"><?php echo sanitize($a['page']); ?></span></td>
                                <td><small class="text-muted"><?php echo date('H:i', strtotime($a['timestamp'])); ?></small></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($recent_activities)): ?>
                            <tr><td colspan="4" class="text-center py-4 text-muted">No activity recorded</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Sidebar -->
    <div class="col-lg-4">
        <!-- Quick Actions -->
        <div class="muse-card mb-4">
            <div class="muse-card-header"><h5><i class="bi bi-lightning me-2"></i>Quick Actions</h5></div>
            <div class="muse-card-body">
                <div class="d-grid gap-2">
                    <a href="index.php?page=content" class="btn btn-primary"><i class="bi bi-cloud-arrow-up me-2"></i>Upload Content</a>
                    <a href="index.php?page=users" class="btn btn-success"><i class="bi bi-people me-2"></i>Manage Users</a>
                    <a href="index.php?page=classes" class="btn btn-info text-white"><i class="bi bi-building me-2"></i>Manage Classes</a>
                    <a href="index.php?page=subjects" class="btn btn-warning text-white"><i class="bi bi-book me-2"></i>Manage Subjects</a>
                    <a href="index.php?page=chapters" class="btn btn-outline-primary"><i class="bi bi-list-ul me-2"></i>Manage Chapters</a>
                    <a href="index.php?page=attendance" class="btn btn-outline-secondary"><i class="bi bi-calendar-check me-2"></i>Attendance</a>
                    <a href="index.php?page=reports" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-2"></i>Reports</a>
                    <a href="index.php?page=reports_analytics" class="btn btn-outline-primary"><i class="bi bi-graph-up me-2"></i>Analytics</a>
                    <a href="index.php?page=license" class="btn btn-outline-warning"><i class="bi bi-shield-check me-2"></i>Activation</a>
                    <a href="index.php?page=lan" class="btn btn-outline-secondary"><i class="bi bi-router me-2"></i>LAN Monitor</a>
                </div>
            </div>
        </div>

        <!-- Content Types -->
        <div class="muse-card mb-4">
            <div class="muse-card-header">
                <h5><i class="bi bi-pie-chart me-2"></i>Content Types</h5>
                <span class="badge bg-success">Distribution</span>
            </div>
            <div class="muse-card-body">
                <div class="chart-container" style="height:220px;"><canvas id="contentTypeChart"></canvas></div>
            </div>
        </div>

        <!-- Top Websites -->
        <div class="muse-card">
            <div class="muse-card-header">
                <h5><i class="bi bi-globe me-2"></i>Top Websites</h5>
                <span class="badge bg-warning">LAN</span>
            </div>
            <div class="muse-card-body p-0">
                <div class="list-group list-group-flush">
                    <?php foreach ($top_sites as $site): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-globe2 me-2 text-muted"></i><?php echo sanitize($site['website']); ?></span>
                        <span class="badge bg-primary rounded-pill"><?php echo $site['visits']; ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php if (empty($top_sites)): ?>
                    <div class="list-group-item text-center py-4 text-muted">No LAN data</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>


