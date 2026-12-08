<?php
/**
 * E2E test runner for the LAN LMS.
 *
 * Runs every automated end-to-end suite and reports a combined result.
 * Usage:  php tests/run_e2e.php   (or: npm test)
 *
 * Requires: Apache + MySQL (XAMPP) running, DB seeded, app reachable at
 *           http://localhost/LAN, and Python 3.x installed for the AI tests.
 */
$root = dirname(__DIR__);
$phpBin = PHP_BINARY ?: 'php';

// Locate a Python interpreter (mirrors api/v1/ai.php discovery).
function find_python() {
    $candidates = [
        'C:\\Python312\\python.exe', 'C:\\Python311\\python.exe',
        'C:\\Python313\\python.exe', 'C:\\Python314\\python.exe',
        'python', 'python3', 'py',
    ];
    foreach ($candidates as $c) {
        $probe = shell_exec(escapeshellarg($c) . ' --version 2>&1');
        if ($probe && stripos($probe, 'Python 3') !== false) return $c;
    }
    return null;
}

$suites = [
    ['name' => 'Auth & page access (HTTP)',      'cmd' => [$phpBin, "$root/_e2e_http_test.php"]],
    ['name' => 'AI API full suite',              'cmd' => [$phpBin, "$root/_e2e_api_full.php"]],
    ['name' => 'AI quiz API (sizes 5-50)',       'cmd' => [$phpBin, "$root/_e2e_quiz_api.php"]],
    ['name' => 'Student quiz attempt & grading', 'cmd' => [$phpBin, "$root/_e2e_student_quiz.php"]],
    ['name' => 'Teacher manual quiz creation',   'cmd' => [$phpBin, "$root/_e2e_teacher_manual.php"]],
];

$python = find_python();
if ($python) {
    $suites[] = ['name' => 'Python quiz generator stress', 'cmd' => [$python, "$root/ai/_e2e_stress.py"], 'cwd' => "$root/ai"];
}

// Start from a clean slate so tests are deterministic.
exec(escapeshellarg($phpBin) . ' ' . escapeshellarg("$root/_e2e_cleanup.php") . ' 2>&1');

$failed = 0;
echo str_repeat('=', 60) . "\n";
echo " LAN LMS — End-to-End Test Suite\n";
echo str_repeat('=', 60) . "\n\n";

foreach ($suites as $suite) {
    echo "▶ {$suite['name']}\n";
    $cmd = implode(' ', array_map('escapeshellarg', $suite['cmd']));
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, $suite['cwd'] ?? $root);
    if (!is_resource($proc)) { echo "  ERROR: could not start\n"; $failed++; continue; }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($proc);

    // Print only the summary lines to keep output readable.
    foreach (explode("\n", $out) as $line) {
        if (preg_match('/RESULT:|OVERALL:|PASS |FAIL |Attempt recorded|graded as|Quiz created|question added/i', $line)) {
            echo "  " . rtrim($line) . "\n";
        }
    }
    if ($err && stripos($err, 'deprecated') === false) echo "  stderr: " . trim($err) . "\n";
    echo $code === 0 ? "  ✓ PASSED\n\n" : "  ✗ FAILED (exit $code)\n\n";
    if ($code !== 0) $failed++;
}

echo str_repeat('=', 60) . "\n";
echo $failed === 0
    ? "ALL SUITES PASSED\n"
    : "$failed SUITE(S) FAILED\n";
echo str_repeat('=', 60) . "\n";
exit($failed === 0 ? 0 : 1);
