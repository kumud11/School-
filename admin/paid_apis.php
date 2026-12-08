<?php
// Partial included by admin/index.php (page=paid_apis)
// __DIR__-based paths so this works regardless of the current working directory.
require_once __DIR__ . '/../config/free_apis.php';

$message = '';
$error = '';

/** Supported paid provider presets */
$paid_presets = [
    'idream' => [
        'name' => 'iDream Education (NCERT / State Boards)',
        'desc' => 'Chapter-wise videos, PDFs, assessments & question banks for CBSE + state boards. Licenced per user.',
        'base_url' => 'https://api.idreameducation.org/v1',
        'docs' => 'https://www.idreameducation.org/blog/ncert-content-api-integration/',
        'auth_style' => 'bearer',
    ],
    'diksha_pro' => [
        'name' => 'DIKSHA Premium (Partner Access)',
        'desc' => 'Higher rate limits and extended metadata for DIKSHA/Sunbird content.',
        'base_url' => 'https://diksha.gov.in/action/composite/v3/search',
        'docs' => 'https://diksha.gov.in/',
        'auth_style' => 'header',
    ],
    'embibe' => [
        'name' => 'Embibe (Question Banks / Exams)',
        'desc' => 'AI-powered question banks and exam analytics for CBSE/state boards.',
        'base_url' => 'https://api.embibe.com/v1',
        'docs' => 'https://www.embibe.com/',
        'auth_style' => 'bearer',
    ],
    'custom' => [
        'name' => 'Custom Provider',
        'desc' => 'Any paid content API with base URL + key. Bearer / header auth.',
        'base_url' => '',
        'docs' => '',
        'auth_style' => 'custom',
    ],
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (isset($_POST['save_integration'])) {
        $id        = (int)($_POST['integration_id'] ?? 0);
        $slug      = sanitize($_POST['provider_slug'] ?? '');
        $name      = sanitize($_POST['provider_name'] ?? '');
        $base_url  = sanitize($_POST['base_url'] ?? '');
        $api_key   = trim($_POST['api_key'] ?? '');
        $api_secret= trim($_POST['api_secret'] ?? '');
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $extra     = sanitize($_POST['extra_config'] ?? '');

        if ($name === '' || $slug === '') {
            $error = 'Provider name and slug are required.';
        } else {
            if ($id) {
                $stmt = $pdo->prepare("UPDATE api_integrations SET provider_name=?, provider_slug=?, base_url=?, api_key=?, api_secret=?, extra_config=?, is_active=? WHERE id=?");
                $stmt->execute([$name, $slug, $base_url, $api_key, $api_secret, $extra, $is_active, $id]);
                $message = 'Integration updated!';
                logActivity($_SESSION['user_id'], "Updated paid API integration: $name", 'admin/paid_apis.php');
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO api_integrations (provider_name, provider_slug, base_url, api_key, api_secret, extra_config, is_active, created_by) VALUES (?,?,?,?,?,?,?,?)");
                    $stmt->execute([$name, $slug, $base_url, $api_key, $api_secret, $extra, $is_active, $_SESSION['user_id']]);
                    $message = 'Integration added! Teachers/admins can now use it.';
                    logActivity($_SESSION['user_id'], "Added paid API integration: $name", 'admin/paid_apis.php');
                } catch (PDOException $e) {
                    $error = (strpos($e->getMessage(), '1062') !== false) ? 'A provider with that slug already exists.' : 'DB error: ' . $e->getMessage();
                }
            }
        }
    }

    // ---- Delete ----
    if (isset($_POST['delete_integration'])) {
        $id = (int)$_POST['integration_id'];
        $pdo->prepare("DELETE FROM api_usage_logs WHERE integration_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM api_integrations WHERE id = ?")->execute([$id]);
        $message = 'Integration deleted.';
        logActivity($_SESSION['user_id'], "Deleted paid API integration ID: $id", 'admin/paid_apis.php');
    }

    // ---- Test connection ----
    if (isset($_POST['test_integration'])) {
        $id = (int)$_POST['integration_id'];
        $stmt = $pdo->prepare("SELECT * FROM api_integrations WHERE id = ?");
        $stmt->execute([$id]);
        $api = $stmt->fetch();
        if ($api && $api['base_url']) {
            $t0 = microtime(true);
            $headers = [];
            if (!empty($api['api_key'])) {
                // Common auth patterns; provider-specific headers can be added in extra_config
                $headers[] = 'Authorization: Bearer ' . $api['api_key'];
            }
            if (!empty($api['api_secret'])) {
                $headers[] = 'X-API-Secret: ' . $api['api_secret'];
            }
            $test_url = $api['base_url'] . (str_contains($api['base_url'], '?') ? '&' : '?') . 'q=test&limit=1';
            $resp = FreeContentScraper::httpGet($test_url, 10, $headers);
            $ms = (int)round((microtime(true) - $t0) * 1000);
            $ok = $resp !== null;
            $pdo->prepare("INSERT INTO api_usage_logs (integration_id, endpoint, status_code, response_time_ms, success) VALUES (?,?,?,?,?)")
                ->execute([$id, $test_url, $ok ? 200 : 0, $ms, $ok ? 1 : 0]);
            $pdo->prepare("UPDATE api_integrations SET last_used_at = NOW() WHERE id = ?")->execute([$id]);
            if ($ok) {
                $message = "Connection OK ({$ms} ms). Response received from provider.";
            } else {
                $error = "Connection failed after {$ms} ms. Check base URL / key / firewall. (Note: most paid providers need exact endpoints set in your provider dashboard.)";
            }
        } else {
            $error = 'Set a base URL first.';
        }
    }
}

// FreeContentScraper::httpGet is loaded above for the connection test

$integrations = $pdo->query("SELECT * FROM api_integrations ORDER BY created_at DESC")->fetchAll();
$edit_id = (int)($_GET['edit'] ?? 0);
$edit_row = null;
foreach ($integrations as $row) { if ($row['id'] === $edit_id) { $edit_row = $row; break; } }

$usage = $pdo->query("
    SELECT u.*, i.provider_name FROM api_usage_logs u
    JOIN api_integrations i ON i.id = u.integration_id
    ORDER BY u.created_at DESC LIMIT 20
")->fetchAll();
?>
<div class="d-flex align-items-center justify-content-between mb-3">
    <h4 class="mb-0"><i class="bi bi-key me-2"></i>Paid API Integrations</h4>
    <span class="badge bg-secondary">Licensed providers</span>
</div>
<div class="alert alert-secondary">
    <i class="bi bi-shield-lock me-2"></i>
    Configure <strong>paid/licensed content APIs</strong> here (iDream Education, Embibe, DIKSHA Premium, or any custom provider). Keys are stored in your database and used server-side — never exposed to students. Free sources need no setup — see the <a href="index.php?page=content_scraper">Free Content Scraper</a>.
</div>

        <?php if ($message): ?><div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?php echo sanitize($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-2"></i><?php echo sanitize($error); ?></div><?php endif; ?>

        <!-- Preset quick-add -->
        <div class="row g-3 mb-4">
            <?php foreach ($paid_presets as $slug => $p): ?>
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body">
                        <h6 class="fw-bold"><i class="bi bi-plug me-2"></i><?php echo sanitize($p['name']); ?></h6>
                        <p class="small text-muted mb-2"><?php echo sanitize($p['desc']); ?></p>
                        <?php if ($p['docs']): ?>
                        <a href="<?php echo $p['docs']; ?>" target="_blank" rel="noopener" class="small d-block mb-2"><i class="bi bi-link-45deg"></i>Provider docs</a>
                        <?php endif; ?>
                        <a href="?page=paid_apis&edit=0&preset=<?php echo $slug; ?>#form" class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-plus-lg me-1"></i>Configure</a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Integration form -->
        <div class="card shadow-sm mb-4" id="form">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-key me-2"></i><?php echo $edit_row ? 'Edit' : 'Add'; ?> Integration</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="index.php?page=paid_apis">
                    <input type="hidden" name="integration_id" value="<?php echo (int)($edit_row['id'] ?? 0); ?>">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Provider Slug (unique)</label>
                            <input type="text" name="provider_slug" class="form-control" required value="<?php echo sanitize($edit_row['provider_slug'] ?? ($_GET['preset'] ?? '')); ?>" placeholder="e.g. idream">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Display Name</label>
                            <input type="text" name="provider_name" class="form-control" required value="<?php echo sanitize($edit_row['provider_name'] ?? ''); ?>" placeholder="e.g. iDream Education">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Base URL / Endpoint</label>
                            <input type="text" name="base_url" class="form-control" value="<?php echo sanitize($edit_row['base_url'] ?? ''); ?>" placeholder="https://api.provider.com/v1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">API Key</label>
                            <input type="password" name="api_key" class="form-control" value="<?php echo sanitize($edit_row['api_key'] ?? ''); ?>" autocomplete="new-password">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">API Secret (optional)</label>
                            <input type="password" name="api_secret" class="form-control" value="<?php echo sanitize($edit_row['api_secret'] ?? ''); ?>" autocomplete="new-password">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Extra Config (JSON, optional)</label>
                            <input type="text" name="extra_config" class="form-control" value="<?php echo sanitize($edit_row['extra_config'] ?? ''); ?>" placeholder='{"auth_header":"X-API-Key"}'>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="isActive" <?php echo (!isset($edit_row) || $edit_row['is_active']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="isActive">Active</label>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 d-flex gap-2">
                        <button type="submit" name="save_integration" value="1" class="btn btn-primary"><i class="bi bi-save me-2"></i><?php echo $edit_row ? 'Update' : 'Save'; ?> Integration</button>
                        <?php if ($edit_row): ?>
                        <a href="?page=paid_apis" class="btn btn-outline-secondary">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- Integrations list -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-list me-2"></i>Configured Integrations</h5></div>
            <div class="card-body p-0">
                <?php if (empty($integrations)): ?>
                <div class="text-center text-muted py-4">No paid APIs configured yet. Use a preset above.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr>
                            <th>Provider</th><th>Slug</th><th>Base URL</th><th>Key</th><th>Status</th><th>Last Used</th><th class="text-end">Actions</th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($integrations as $row): ?>
                            <tr>
                                <td><strong><?php echo sanitize($row['provider_name']); ?></strong></td>
                                <td><code><?php echo sanitize($row['provider_slug']); ?></code></td>
                                <td class="small text-truncate" style="max-width:200px;"><?php echo sanitize($row['base_url'] ?? '-'); ?></td>
                                <td class="small"><?php echo $row['api_key'] ? '<span class="badge bg-success">set</span>' : '<span class="badge bg-secondary">none</span>'; ?></td>
                                <td><?php echo $row['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-warning text-dark">Inactive</span>'; ?></td>
                                <td class="small text-muted"><?php echo $row['last_used_at'] ? sanitize(date('d M, h:i', strtotime($row['last_used_at']))) : 'never'; ?></td>
                                <td class="text-end">
                                    <form method="POST" action="index.php?page=paid_apis" class="d-inline">
                                        <input type="hidden" name="integration_id" value="<?php echo (int)$row['id']; ?>">
                                        <button type="submit" name="test_integration" value="1" class="btn btn-sm btn-outline-info" title="Test connection"><i class="bi bi-lightning"></i></button>
                                    </form>
                                    <a href="?page=paid_apis&edit=<?php echo (int)$row['id']; ?>#form" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="index.php?page=paid_apis" class="d-inline" onsubmit="return confirm('Delete this integration and its logs?');">
                                        <input type="hidden" name="integration_id" value="<?php echo (int)$row['id']; ?>">
                                        <button type="submit" name="delete_integration" value="1" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Usage logs -->
        <div class="card shadow-sm">
            <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-activity me-2"></i>Recent API Usage (last 20)</h5></div>
            <div class="card-body p-0">
                <?php if (empty($usage)): ?>
                <div class="text-center text-muted py-4">No API calls logged yet. Use "Test connection" to verify an integration.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Provider</th><th>Endpoint</th><th>Status</th><th>Time</th><th>Date</th></tr></thead>
                        <tbody>
                            <?php foreach ($usage as $u): ?>
                            <tr>
                                <td><?php echo sanitize($u['provider_name']); ?></td>
                                <td class="small text-truncate" style="max-width:300px;"><?php echo sanitize($u['endpoint']); ?></td>
                                <td><?php echo $u['success'] ? '<span class="badge bg-success">' . (int)$u['status_code'] . '</span>' : '<span class="badge bg-danger">fail</span>'; ?></td>
                                <td class="small"><?php echo (int)$u['response_time_ms']; ?> ms</td>
                                <td class="small text-muted"><?php echo sanitize(date('d M, h:i', strtotime($u['created_at']))); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
</div>
