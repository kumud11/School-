#!/usr/bin/env node
/**
 * E2E test entry point for `npm test`.
 *
 * Locates a PHP CLI binary (PATH, then common XAMPP locations) and runs
 * tests/run_e2e.php, which executes every end-to-end suite.
 */
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');

function findPhp() {
    // 1) On PATH — probe quietly (avoid shell "not recognized" noise)
    try {
        const probe = spawnSync('php', ['-v'], { encoding: 'utf8', windowsHide: true });
        if (probe.status === 0 && /PHP/i.test(probe.stdout || '')) return 'php';
    } catch (e) { /* not on PATH */ }

    // 2) Common XAMPP / install locations
    const candidates = [
        process.env.PHP_BINARY,
        'C:\\xampp\\php\\php.exe',
        'C:\\xampp\\php\\php',
        '/usr/bin/php',
        '/usr/local/bin/php',
        '/opt/lampp/bin/php',
    ].filter(Boolean);
    for (const c of candidates) {
        try { if (fs.existsSync(c)) return c; } catch (e) { /* ignore */ }
    }
    return null;
}

const php = findPhp();
if (!php) {
    console.error('Could not find a PHP CLI binary. Install PHP or add it to PATH.');
    process.exit(1);
}

const runner = path.join(__dirname, 'run_e2e.php');
const res = spawnSync(php, [runner], { stdio: 'inherit' });
process.exit(res.status === null ? 1 : res.status);
