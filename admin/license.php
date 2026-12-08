<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$license = checkSoftwareLicense();

// Get license data
$stmt = $pdo->query("SELECT * FROM software_license WHERE id = 1 LIMIT 1");
$license_data = $stmt->fetch();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-shield-check me-2"></i>Software Activation</h2>
    <span class="badge bg-<?php echo $license['active'] ? 'success' : 'danger'; ?> fs-6">
        <?php echo $license['active'] ? 'Active' : 'Inactive'; ?>
    </span>
</div>

<div class="alert alert-info mb-4">
    <i class="bi bi-info-circle me-2"></i>
    <strong>Note:</strong> License activation and deactivation can only be performed by the super administrator.
    Please contact the super administrator to activate or modify the software license.
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <!-- Current License Status -->
        <div class="muse-card mb-4">
            <div class="muse-card-header">
                <h5><i class="bi bi-info-circle me-2"></i>Current License Status</h5>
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
                                $is_active = isset($license_data['is_active']) ? $license_data['is_active'] : ($license_data['status'] === 'active');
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

    </div>
</div>
