<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';
$error = '';

// Import simulated LAN logs
if (isset($_POST['import_logs'])) {
    $count = (int)($_POST['log_count'] ?? 50);
    $websites = ['google.com', 'youtube.com', 'github.com', 'wikipedia.org', 'stackoverflow.com', 
                 'facebook.com', 'twitter.com', 'reddit.com', 'amazon.com', 'netflix.com'];
    $logs = [];
    for ($i = 0; $i < $count; $i++) {
        $logs[] = [
            'ip' => '192.168.1.' . rand(1, 254),
            'website' => $websites[array_rand($websites)],
            'time' => rand(10, 600),
            'timestamp' => date('Y-m-d H:i:s', rand(strtotime('-7 days'), time()))
        ];
    }
    $stmt = $pdo->prepare("INSERT INTO lan_logs (ip_address, website, usage_time, timestamp) VALUES (?, ?, ?, ?)");
    foreach ($logs as $log) {
        $stmt->execute([$log['ip'], $log['website'], $log['time'], $log['timestamp']]);
    }
    $message = count($logs) . ' LAN logs imported successfully!';
    logActivity($_SESSION['user_id'], "Imported " . count($logs) . " LAN logs", 'admin/lan.php');
}

// Manual log entry
if (isset($_POST['add_log'])) {
    $ip = sanitize($_POST['ip_address']);
    $website = sanitize($_POST['website']);
    $usage_time = (int)$_POST['usage_time'];
    $timestamp = sanitize($_POST['timestamp']);
    
    $stmt = $pdo->prepare("INSERT INTO lan_logs (ip_address, website, usage_time, timestamp) VALUES (?, ?, ?, ?)");
    $stmt->execute([$ip, $website, $usage_time, $timestamp]);
    $message = 'LAN log added successfully!';
}

// Filter
$filter_ip = sanitize($_GET['ip'] ?? '');
$filter_date = sanitize($_GET['date'] ?? '');

$query = "SELECT * FROM lan_logs WHERE 1=1";
$params = [];
if ($filter_ip) {
    $query .= " AND ip_address = ?";
    $params[] = $filter_ip;
}
if ($filter_date) {
    $query .= " AND DATE(timestamp) = ?";
    $params[] = $filter_date;
}
$query .= " ORDER BY timestamp DESC LIMIT 500";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$lan_logs = $stmt->fetchAll();

// Statistics
$stmt = $pdo->query("SELECT COUNT(*) as total FROM lan_logs");
$total_logs = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(DISTINCT ip_address) as total FROM lan_logs");
$unique_ips = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT COUNT(DISTINCT website) as total FROM lan_logs");
$unique_sites = $stmt->fetch()['total'];

$stmt = $pdo->query("SELECT SUM(usage_time) as total FROM lan_logs");
$total_time = $stmt->fetch()['total'] ?? 0;
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-network"></i> LAN Monitoring</h2>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Stats -->
<div class="row g-4 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Total Logs</p>
                        <h3 class="mb-0"><?php echo number_format($total_logs); ?></h3>
                    </div>
                    <div class="icon-box bg-primary text-white"><i class="bi bi-list-ul"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Unique IPs</p>
                        <h3 class="mb-0"><?php echo number_format($unique_ips); ?></h3>
                    </div>
                    <div class="icon-box bg-success text-white"><i class="bi bi-router"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Unique Sites</p>
                        <h3 class="mb-0"><?php echo number_format($unique_sites); ?></h3>
                    </div>
                    <div class="icon-box bg-info text-white"><i class="bi bi-globe"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Total Time</p>
                        <h3 class="mb-0"><?php echo formatBytes($total_time); ?></h3>
                    </div>
                    <div class="icon-box bg-warning text-white"><i class="bi bi-clock"></i></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row mb-3">
    <div class="col-md-6">
        <form method="GET" class="row g-2">
            <div class="col-auto">
                <input type="text" class="form-control" name="ip" placeholder="Filter by IP..." value="<?php echo $filter_ip; ?>">
            </div>
            <div class="col-auto">
                <input type="date" class="form-control" name="date" value="<?php echo $filter_date; ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="?page=lan" class="btn btn-secondary">Clear</a>
            </div>
        </form>
    </div>
    <div class="col-md-6 text-end">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importModal">
            <i class="bi bi-upload"></i> Import Logs
        </button>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addLogModal">
            <i class="bi bi-plus-circle"></i> Add Log
        </button>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <h5 class="mb-0">LAN Logs (<?php echo count($lan_logs); ?> entries)</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>IP Address</th>
                        <th>Website</th>
                        <th>Usage Time</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lan_logs as $log): ?>
                        <tr>
                            <td><?php echo sanitize($log['ip_address']); ?></td>
                            <td><?php echo sanitize($log['website']); ?></td>
                            <td><?php echo formatBytes($log['usage_time']); ?></td>
                            <td><?php echo date('M d, Y H:i', strtotime($log['timestamp'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($lan_logs)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">No LAN logs found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import LAN Logs</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <p class="text-muted">Import simulated LAN logs for testing purposes.</p>
                    <div class="mb-3">
                        <label class="form-label">Number of logs to generate</label>
                        <input type="number" class="form-control" name="log_count" value="50" min="1" max="500">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="import_logs" class="btn btn-success">Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Log Modal -->
<div class="modal fade" id="addLogModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add LAN Log</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">IP Address</label>
                        <input type="text" class="form-control" name="ip_address" required placeholder="192.168.1.1">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Website</label>
                        <input type="text" class="form-control" name="website" required placeholder="google.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Usage Time (seconds)</label>
                        <input type="number" class="form-control" name="usage_time" value="60">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Timestamp</label>
                        <input type="datetime-local" class="form-control" name="timestamp" 
                               value="<?php echo date('Y-m-d\TH:i'); ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_log" class="btn btn-primary">Add Log</button>
                </div>
            </form>
        </div>
    </div>
</div>
