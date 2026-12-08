<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$page = $_GET['page'] ?? 'dashboard';
$valid_pages = ['dashboard', 'classes', 'subjects', 'chapters', 'content', 'users', 'attendance', 'reports', 'reports_analytics', 'license', 'lan', 'settings', 'ai', 'content_scraper', 'paid_apis'];
if (!in_array($page, $valid_pages)) $page = 'dashboard';

$page_titles = [
    'dashboard' => 'Dashboard',
    'classes' => 'Manage Classes',
    'subjects' => 'Manage Subjects',
    'chapters' => 'Manage Chapters',
    'content' => 'Content Library',
    'users' => 'Manage Users',
    'attendance' => 'Attendance Records',
    'reports' => 'Reports & Analytics',
    'reports_analytics' => 'Advanced Analytics',
    'license' => 'Software Activation',
    'lan' => 'LAN Monitoring',
    'settings' => 'System Settings',
    'ai' => 'AI Insights',
    'content_scraper' => 'Free Content Scraper',
    'paid_apis' => 'Paid API Integrations'
];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'teacher'");
$total_teachers = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM classes");
$total_classes = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM content");
$total_content = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM subjects");
$total_subjects = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
$total_students = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM login_logs WHERE DATE(login_time) = CURDATE()");
$today_logins = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM login_logs WHERE MONTH(login_time) = MONTH(NOW())");
$monthly_logins = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM lan_logs");
$total_lan_logs = $stmt->fetch()['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $page_titles[$page]; ?> - KK Guru Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="admin-topbar-layout">
    <nav class="navbar navbar-expand-lg navbar-dark admin-nav">
        <div class="container-fluid px-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="?page=dashboard">
                <i class="bi bi-mortarboard fs-4"></i>
                <span><strong>KK Guru</strong> <small class="opacity-75">Admin Panel</small></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav" aria-controls="adminNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="adminNav">
                <ul class="navbar-nav ms-4 flex-wrap">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'dashboard' ? 'active' : ''; ?>" href="?page=dashboard">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'classes' ? 'active' : ''; ?>" href="?page=classes">
                            <i class="bi bi-building me-1"></i> Classes
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'subjects' ? 'active' : ''; ?>" href="?page=subjects">
                            <i class="bi bi-book me-1"></i> Subjects
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'chapters' ? 'active' : ''; ?>" href="?page=chapters">
                            <i class="bi bi-list-ul me-1"></i> Chapters
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'content' ? 'active' : ''; ?>" href="?page=content">
                            <i class="bi bi-file-earmark me-1"></i> Content
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'users' ? 'active' : ''; ?>" href="?page=users">
                            <i class="bi bi-people me-1"></i> Users
                            <span class="badge bg-light text-dark ms-1"><?php echo $total_teachers + $total_students; ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'attendance' ? 'active' : ''; ?>" href="?page=attendance">
                            <i class="bi bi-calendar-check me-1"></i> Attendance
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'reports' ? 'active' : ''; ?>" href="?page=reports">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'license' ? 'active' : ''; ?>" href="?page=license">
                            <i class="bi bi-shield-check me-1"></i> Activation
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'content_scraper' ? 'active' : ''; ?>" href="?page=content_scraper">
                            <i class="bi bi-globe2 me-1"></i> Free Scraper
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'paid_apis' ? 'active' : ''; ?>" href="?page=paid_apis">
                            <i class="bi bi-key me-1"></i> Paid APIs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'reports_analytics' ? 'active' : ''; ?>" href="?page=reports_analytics">
                            <i class="bi bi-graph-up me-1"></i> Analytics
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'ai' ? 'active' : ''; ?>" href="?page=ai">
                            <i class="bi bi-robot me-1"></i> AI Insights
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'lan' ? 'active' : ''; ?>" href="?page=lan">
                            <i class="bi bi-router me-1"></i> LAN Monitor
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $page == 'settings' ? 'active' : ''; ?>" href="?page=settings">
                            <i class="bi bi-gear me-1"></i> Settings
                        </a>
                    </li>
                </ul>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <div class="d-none d-md-flex align-items-center text-white-50 small me-2">
                        <i class="bi bi-clock me-1"></i>
                        <span id="liveTime"></span>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-quick-actions btn-sm dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" id="quickActionsBtn">
                            <i class="bi bi-lightning-charge-fill"></i>
                            <span class="d-none d-sm-inline">Quick Actions</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-2 quick-actions-menu">
                            <li><h6 class="dropdown-header small text-uppercase text-muted"><i class="bi bi-lightning-charge me-1"></i>Quick Actions</h6></li>
                            <li><a class="dropdown-item" href="?page=content"><i class="bi bi-cloud-arrow-up me-2 text-primary"></i>Upload Content</a></li>
                            <li><a class="dropdown-item" href="?page=users"><i class="bi bi-person-plus me-2 text-success"></i>Add User</a></li>
                            <li><a class="dropdown-item" href="?page=classes"><i class="bi bi-building-add me-2 text-info"></i>Add Class</a></li>
                            <li><a class="dropdown-item" href="?page=subjects"><i class="bi bi-book-half me-2 text-warning"></i>Add Subject</a></li>
                            <li><a class="dropdown-item" href="?page=chapters"><i class="bi bi-list-ul me-2 text-danger"></i>Add Chapter</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="?page=attendance"><i class="bi bi-calendar-check me-2 text-secondary"></i>Attendance</a></li>
                            <li><a class="dropdown-item" href="?page=reports"><i class="bi bi-file-earmark-pdf me-2 text-secondary"></i>Reports</a></li>
                            <li><a class="dropdown-item" href="?page=license"><i class="bi bi-shield-check me-2 text-secondary"></i>Activation</a></li>
                            <li><a class="dropdown-item" href="?page=reports_analytics"><i class="bi bi-graph-up me-2 text-secondary"></i>Analytics</a></li>
                            <li><a class="dropdown-item" href="?page=lan"><i class="bi bi-router me-2 text-secondary"></i>LAN Monitor</a></li>
                            <li><a class="dropdown-item" href="?page=ai"><i class="bi bi-robot me-2 text-secondary"></i>AI Insights</a></li>
                            <li><a class="dropdown-item" href="?page=settings"><i class="bi bi-gear me-2 text-secondary"></i>Settings</a></li>
                        </ul>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                            <div class="avatar-circle"><i class="bi bi-person"></i></div>
                            <span class="d-none d-sm-inline"><?php echo sanitize($_SESSION['user_name']); ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li><a class="dropdown-item" href="?page=settings"><i class="bi bi-gear me-2"></i>Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Page Content -->
    <main class="admin-content">
        <div class="container-fluid px-4 py-4 fade-in-up">
            <?php if ($page == 'dashboard'): ?>
                <?php include 'dashboard.php'; ?>
            <?php elseif ($page == 'classes'): ?>
                <?php include 'classes.php'; ?>
            <?php elseif ($page == 'subjects'): ?>
                <?php include 'subjects.php'; ?>
            <?php elseif ($page == 'chapters'): ?>
                <?php include 'chapters.php'; ?>
            <?php elseif ($page == 'content'): ?>
                <?php include 'content.php'; ?>
            <?php elseif ($page == 'users'): ?>
                <?php include 'users.php'; ?>
            <?php elseif ($page == 'attendance'): ?>
                <?php include 'attendance.php'; ?>
            <?php elseif ($page == 'reports'): ?>
                <?php include 'reports.php'; ?>
            <?php elseif ($page == 'reports_analytics'): ?>
                <?php include 'reports_analytics.php'; ?>
            <?php elseif ($page == 'license'): ?>
                <?php include 'license.php'; ?>
            <?php elseif ($page == 'ai'): ?>
                <?php include 'ai.php'; ?>
            <?php elseif ($page == 'lan'): ?>
                <?php include 'lan.php'; ?>
<?php elseif ($page == 'settings'): ?>
                <?php include 'settings.php'; ?>
            <?php elseif ($page == 'content_scraper'): ?>
                <?php include 'content_scraper.php'; ?>
            <?php elseif ($page == 'paid_apis'): ?>
                <?php include 'paid_apis.php'; ?>
            <?php endif; ?>
        </div>
        <footer class="admin-footer px-4 py-3 text-center">
            <small class="text-muted">KK Guru &copy; <?php echo date('Y'); ?> &bull; Designed &amp; Developed by <strong>Kumud Sisodia</strong></small>
        </footer>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="../assets/js/main.js"></script>
    <?php if ($page == 'dashboard'): ?>
    <script>
    const subjectCtx = document.getElementById('subjectChart').getContext('2d');
    new Chart(subjectCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($subject_usage, 'subject_name')); ?>,
            datasets: [{
                label: 'Access Count',
                data: <?php echo json_encode(array_column($subject_usage, 'access_count')); ?>,
                backgroundColor: '#556ee6',
                borderRadius: 6,
                barThickness: 32
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } }, x: { grid: { display: false } } }
        }
    });

    const contentTypeCtx = document.getElementById('contentTypeChart').getContext('2d');
    new Chart(contentTypeCtx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode(array_column($content_types, 'file_type')); ?>,
            datasets: [{
                data: <?php echo json_encode(array_column($content_types, 'count')); ?>,
                backgroundColor: ['#556ee6', '#34c38f', '#f1b44c', '#f46a6a', '#50a5f1'],
                borderWidth: 3, borderColor: '#fff'
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { padding: 16, usePointStyle: true, font: { size: 12 } } } },
            cutout: '65%'
        }
    });

    const dailyCtx = document.getElementById('dailyChart').getContext('2d');
    new Chart(dailyCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_map(function($d) { return date('M d', strtotime($d['date'])); }, $daily_activity)); ?>,
            datasets: [{
                label: 'Activities',
                data: <?php echo json_encode(array_column($daily_activity, 'count')); ?>,
                borderColor: '#556ee6',
                backgroundColor: 'rgba(85, 110, 230, 0.08)',
                tension: 0.4, fill: true,
                pointBackgroundColor: '#556ee6', pointBorderColor: '#fff', pointBorderWidth: 2, pointRadius: 5
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } }, x: { grid: { display: false } } }
        }
    });
    </script>
    <?php endif; ?>
    <script>
        function updateTime() {
            const now = new Date();
            document.getElementById('liveTime').textContent = now.toLocaleTimeString('en-US', {
                hour: '2-digit', minute: '2-digit', second: '2-digit'
            });
        }
        updateTime();
        setInterval(updateTime, 1000);
    </script>
</body>
</html>
