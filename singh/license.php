<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

// Super admin check - only allow specific super admin users
// For now, allow all admins, but this can be restricted by checking specific user IDs
$is_superadmin = true; // You can add specific user ID check here: in_array($_SESSION['user_id'], [1, 2, 3])

if (!$is_superadmin) {
    header('Location: ../admin/index.php?page=license');
    exit();
}

$license = checkSoftwareLicense();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize($_POST['action'] ?? '');
    
    if ($action === 'activate') {
        $plan = sanitize($_POST['plan'] ?? 'trial');
        $license_key = sanitize($_POST['license_key'] ?? '');
        
        $expires_at = null;
        switch ($plan) {
            case '3_month':
                $expires_at = date('Y-m-d H:i:s', strtotime('+3 months'));
                break;
            case '6_month':
                $expires_at = date('Y-m-d H:i:s', strtotime('+6 months'));
                break;
            case '1_year':
                $expires_at = date('Y-m-d H:i:s', strtotime('+1 year'));
                break;
            case 'lifetime':
                $expires_at = null;
                break;
            default:
                $expires_at = date('Y-m-d H:i:s', strtotime('+30 days'));
        }

        // Support both schema column sets (status/plan_type vs is_active/plan)
        $hasStatus = databaseTableHasColumn('software_license', 'status');
        $hasPlanType = databaseTableHasColumn('software_license', 'plan_type');
        $statusCol = $hasStatus ? 'status' : 'is_active';
        $statusVal = $hasStatus ? 'active' : 1;
        $planCol = $hasPlanType ? 'plan_type' : 'plan';

        $stmt = $pdo->prepare("
            UPDATE software_license 
            SET $statusCol = ?, $planCol = ?, expires_at = ?, activated_by = ?, activated_at = NOW(), updated_at = NOW()
            WHERE id = 1
        ");
        if ($stmt->execute([$statusVal, $plan, $expires_at, $_SESSION['user_id']])) {
            $message = 'Software activated successfully! Plan: ' . ucfirst($plan) . ($expires_at ? ' (Expires: ' . date('M d, Y', strtotime($expires_at)) . ')' : ' (Lifetime)');
            logActivity($_SESSION['user_id'], "SuperAdmin activated software with plan: $plan", 'singh/license.php');
            $license = checkSoftwareLicense();
        } else {
            $error = 'Failed to activate software.';
        }
    } elseif ($action === 'deactivate') {
        $hasStatus = databaseTableHasColumn('software_license', 'status');
        $statusCol = $hasStatus ? 'status' : 'is_active';
        $statusVal = $hasStatus ? 'inactive' : 0;
        $stmt = $pdo->prepare("UPDATE software_license SET $statusCol = ?, updated_at = NOW() WHERE id = 1");
        if ($stmt->execute([$statusVal])) {
            $message = 'Software deactivated successfully. All user access blocked.';
            logActivity($_SESSION['user_id'], 'SuperAdmin deactivated software', 'singh/license.php');
            $license = checkSoftwareLicense();
        } else {
            $error = 'Failed to deactivate software.';
        }
    } elseif ($action === 'renew') {
        $plan = sanitize($_POST['plan'] ?? 'trial');
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 year'));
        
        $hasStatus = databaseTableHasColumn('software_license', 'status');
        $hasPlanType = databaseTableHasColumn('software_license', 'plan_type');
        $statusCol = $hasStatus ? 'status' : 'is_active';
        $statusVal = $hasStatus ? 'active' : 1;
        $planCol = $hasPlanType ? 'plan_type' : 'plan';

        $stmt = $pdo->prepare("
            UPDATE software_license 
            SET $statusCol = ?, $planCol = ?, expires_at = ?, activated_by = ?, activated_at = NOW(), updated_at = NOW()
            WHERE id = 1
        ");
        if ($stmt->execute([$statusVal, $plan, $expires_at, $_SESSION['user_id']])) {
            $message = 'Software renewed successfully! New expiration: ' . date('M d, Y', strtotime($expires_at));
            logActivity($_SESSION['user_id'], "SuperAdmin renewed software with plan: $plan", 'singh/license.php');
            $license = checkSoftwareLicense();
        } else {
            $error = 'Failed to renew software.';
        }
    } elseif ($action === 'delete_license') {
        $stmt = $pdo->prepare("DELETE FROM software_license WHERE id = 1");
        if ($stmt->execute()) {
            $message = 'License deleted. Software is now inactive.';
            logActivity($_SESSION['user_id'], 'SuperAdmin deleted license', 'singh/license.php');
            $license = checkSoftwareLicense();
        } else {
            $error = 'Failed to delete license.';
        }
    }
}

// Get license data
$stmt = $pdo->query("SELECT * FROM software_license WHERE id = 1 LIMIT 1");
$license_data = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin - Software Activation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; }
        .superadmin-card { border-left: 4px solid #dc3545; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="../admin/index.php?page=license">
                <i class="bi bi-shield-check"></i> Super Admin Panel
            </a>
            <span class="navbar-text text-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>Full Control Mode
            </span>
            <div class="ms-auto">
                <a href="../admin/index.php?page=license" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left"></i> Back to Admin Panel
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-shield-exclamation me-2 text-danger"></i>Super Admin - Software Activation Control</h2>
            <span class="badge bg-<?php echo $license['active'] ? 'success' : 'danger'; ?> fs-6">
                <?php echo $license['active'] ? 'Active' : 'Inactive'; ?>
            </span>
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

        <div class="row g-4">
            <div class="col-lg-6">
                <!-- Current License Status -->
                <div class="muse-card mb-4 superadmin-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-info-circle me-2"></i>Current License Status</h5>
                        <span class="badge bg-danger">Super Admin View</span>
                    </div>
                    <div class="muse-card-body">
                        <?php if ($license_data): ?>
                        <div class="table-responsive">
                            <table class="table table-borderless">
                                <tr>
                                    <td width="40%"><strong>License Key</strong></td>
                                    <td><code><?php echo sanitize($license_data['license_key']); ?></code></td>
                                </tr>
                                <tr>
                                    <td><strong>Status</strong></td>
                                    <td>
                                        <?php 
                                        $is_active = isset($license_data['is_active']) ? $license_data['is_active'] : (($license_data['status'] ?? '') === 'active');
                                        ?>
                                        <span class="badge bg-<?php echo $is_active ? 'success' : 'danger'; ?>">
                                            <?php echo $is_active ? 'Active' : 'Deactivated'; ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Plan</strong></td>
                                    <td><span class="badge bg-primary"><?php echo ucfirst($license_data['plan_type'] ?? $license_data['plan'] ?? 'trial'); ?></span></td>
                                </tr>
                                <tr>
                                    <td><strong>Activated At</strong></td>
                                    <td><?php echo date('M d, Y H:i', strtotime($license_data['activated_at'])); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Expires At</strong></td>
                                    <td>
                                        <?php if ($license_data['expires_at']): ?>
                                            <?php echo date('M d, Y', strtotime($license_data['expires_at'])); ?>
                                            <?php if ($license['remaining_days'] !== null): ?>
                                                <span class="badge bg-<?php echo $license['remaining_days'] < 7 ? 'warning' : 'info'; ?> ms-2">
                                                    <?php echo $license['remaining_days']; ?> days left
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-success">Lifetime</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Activated By</strong></td>
                                    <td>User ID: <?php echo $license_data['activated_by'] ?? 'N/A'; ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Auto Renew</strong></td>
                                    <td><?php echo $license_data['auto_renew'] ? 'Yes' : 'No'; ?></td>
                                </tr>
                            </table>
                        </div>
                        <?php else: ?>
                        <p class="text-muted">No license found. Software is inactive.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <?php if ($license['active']): ?>
                <!-- Deactivate Form -->
                <div class="muse-card mb-4 border-danger">
                    <div class="muse-card-header bg-danger text-white">
                        <h5><i class="bi bi-x-circle me-2"></i>Deactivate Software</h5>
                    </div>
                    <div class="muse-card-body">
                        <div class="alert alert-warning">
                            <strong>Warning:</strong> This will immediately block all user access to the system.
                        </div>
                        <form method="POST" onsubmit="return confirm('Are you sure you want to deactivate the software? All users will be blocked immediately.');">
                            <input type="hidden" name="action" value="deactivate">
                            <button type="submit" class="btn btn-danger w-100">
                                <i class="bi bi-x-circle me-2"></i>Deactivate Software
                            </button>
                        </form>
                    </div>
                </div>
                <?php else: ?>
                <!-- Activation Form -->
                <div class="muse-card mb-4 border-success">
                    <div class="muse-card-header bg-success text-white">
                        <h5><i class="bi bi-check-circle me-2"></i>Activate Software</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="activate">
                            <div class="mb-3">
                                <label class="form-label">Select Plan</label>
                                <select class="form-select" name="plan" required>
                                    <option value="trial">Trial (30 Days)</option>
                                    <option value="3_month">3 Months</option>
                                    <option value="6_month">6 Months</option>
                                    <option value="1_year">1 Year</option>
                                    <option value="lifetime">Lifetime</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">License Key (Optional)</label>
                                <input type="text" class="form-control" name="license_key" placeholder="Enter license key if available">
                            </div>
                            <button type="submit" class="btn btn-success w-100">
                                <i class="bi bi-check-circle me-2"></i>Activate Software
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Renew Form -->
                <?php if ($license['active'] && $license['plan'] !== 'lifetime'): ?>
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-arrow-clockwise me-2"></i>Renew License</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="renew">
                            <div class="mb-3">
                                <label class="form-label">Renewal Plan</label>
                                <select class="form-select" name="plan" required>
                                    <option value="3_month">3 Months</option>
                                    <option value="6_month">6 Months</option>
                                    <option value="1_year" selected>1 Year</option>
                                    <option value="lifetime">Lifetime</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-arrow-clockwise me-2"></i>Renew Now
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Delete License -->
                <?php if ($license_data): ?>
                <div class="muse-card mt-4">
                    <div class="muse-card-header bg-dark text-white">
                        <h5><i class="bi bi-trash me-2"></i>Danger Zone</h5>
                    </div>
                    <div class="muse-card-body">
                        <p class="text-muted">Permanently delete the license record. This will deactivate the software.</p>
                        <form method="POST" onsubmit="return confirm('Are you sure? This will permanently delete the license and deactivate the software.');">
                            <input type="hidden" name="action" value="delete_license">
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="bi bi-trash me-2"></i>Delete License Record
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
