<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';

if (isset($_POST['generate_report'])) {
    $report_type = sanitize($_POST['report_type']);
    $start_date = sanitize($_POST['start_date']);
    $end_date = sanitize($_POST['end_date']);
    
    if (empty($start_date) || empty($end_date)) {
        $message = 'Please select date range';
    } else {
        // Store report parameters in session for PDF generation
        $_SESSION['report_params'] = [
            'type' => $report_type,
            'start_date' => $start_date,
            'end_date' => $end_date
        ];
        $message = 'Report generated! Click download below.';
    }
}

// Get report data for preview
$stmt = $pdo->query("
    SELECT u.name, COUNT(ll.id) as login_count, 
           SUM(ll.session_duration) as total_duration,
           MIN(ll.login_time) as first_login,
           MAX(ll.login_time) as last_login
    FROM users u
    LEFT JOIN login_logs ll ON u.id = ll.user_id 
    GROUP BY u.id, u.name
    ORDER BY login_count DESC
");
$teacher_stats = $stmt->fetchAll();

$stmt = $pdo->query("
    SELECT DATE(timestamp) as date, COUNT(*) as count 
    FROM activity_logs 
    WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY) 
    GROUP BY DATE(timestamp) 
    ORDER BY date DESC
");
$weekly_activity = $stmt->fetchAll();

$stmt = $pdo->query("
    SELECT ip_address, COUNT(*) as visits, SUM(usage_time) as total_time 
    FROM lan_logs 
    GROUP BY ip_address 
    ORDER BY visits DESC
");
$lan_stats = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-file-earmark-pdf"></i> Reports</h2>
    <a href="index.php?page=reports_analytics" class="btn btn-primary"><i class="bi bi-graph-up"></i> Advanced Analytics</a>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row mb-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-download"></i> Generate Report</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Report Type</label>
                        <select class="form-select" name="report_type">
                            <option value="teacher">Teacher Activity Report</option>
                            <option value="content">Content Usage Report</option>
                            <option value="lan">LAN Usage Report</option>
                            <option value="all">Complete System Report</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" name="start_date" 
                               value="<?php echo date('Y-m-d', strtotime('-7 days')); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control" name="end_date" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <button type="submit" name="generate_report" class="btn btn-primary w-100">
                        <i class="bi bi-file-earmark-pdf"></i> Generate PDF Report
                    </button>
                </form>
                <?php if (isset($_SESSION['report_params'])): ?>
                    <a href="export_report.php" class="btn btn-success w-100 mt-2" target="_blank">
                        <i class="bi bi-download"></i> Download PDF
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-graph-up"></i> Teacher Activity Summary</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Teacher</th>
                                <th>Logins</th>
                                <th>Total Duration</th>
                                <th>Last Login</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teacher_stats as $stat): ?>
                                <tr>
                                    <td><strong><?php echo sanitize($stat['name']); ?></strong></td>
                                    <td><?php echo $stat['login_count'] ?: 0; ?></td>
                                    <td><?php echo $stat['total_duration'] ? gmdate('H:i:s', $stat['total_duration']) : '0:00:00'; ?></td>
                                    <td><?php echo $stat['last_login'] ? date('M d, H:i', strtotime($stat['last_login'])) : 'Never'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($teacher_stats)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No data available</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-bar-chart"></i> Weekly Activity</h5>
            </div>
            <div class="card-body">
                <canvas id="weeklyChart" height="80"></canvas>
            </div>
        </div>
    </div>
</div>

<script>
const ctx = document.getElementById('weeklyChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_reverse(array_column($weekly_activity, 'date'))); ?>,
        datasets: [{
            label: 'Activities',
            data: <?php echo json_encode(array_reverse(array_column($weekly_activity, 'count'))); ?>,
            backgroundColor: 'rgba(54, 162, 235, 0.7)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false
    }
});
</script>
