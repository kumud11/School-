<?php
// E2E HTTP test harness: exercises login + page access via Apache/cURL
$base = 'http://localhost/LAN';
$jarDir = sys_get_temp_dir();
$results = [];
$pass = 0; $fail = 0;

function req($url, $post = null, $cookieJar = null, $follow = false, $raw = false) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    if ($cookieJar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar); curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar); }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
    }
    $resp = curl_exec($ch);
    $info = curl_getinfo($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($resp === false) return ['err' => $err, 'code' => 0, 'headers' => [], 'body' => ''];
    $headerSize = $info['header_size'];
    $headerRaw = substr($resp, 0, $headerSize);
    $body = substr($resp, $headerSize);
    return [
        'err' => '',
        'code' => $info['http_code'],
        'body' => $body,
        'headers' => $headerRaw,
        'location' => $info['redirect_url'] ?? '',
        'url' => $info['url'],
    ];
}

function assert_test(&$results, &$pass, &$fail, $name, $cond, $detail = '') {
    if ($cond) { $pass++; $results[] = "PASS  $name"; }
    else { $fail++; $results[] = "FAIL  $name" . ($detail ? "  ($detail)" : ''); }
}

echo "=== E2E HTTP TEST SUITE ===\n\n";

// ---- 1. Login page loads ----
$loginPage = req("$base/login.php");
assert_test($results, $pass, $fail, 'Login page returns 200', $loginPage['code'] == 200, "code={$loginPage['code']}");
assert_test($results, $pass, $fail, 'Login page has email field', strpos($loginPage['body'], 'name="email"') !== false);
assert_test($results, $pass, $fail, 'Login page has password field', strpos($loginPage['body'], 'name="password"') !== false);
assert_test($results, $pass, $fail, 'Login page has role selector', strpos($loginPage['body'], 'name="role"') !== false);

// ---- 2. Bad login rejected ----
$badJar = "$jarDir/lan_bad.txt"; @unlink($badJar);
$bad = req("$base/login.php", ['email' => 'admin@school.local', 'password' => 'wrongpass', 'role' => 'admin'], $badJar, true);
assert_test($results, $pass, $fail, 'Bad password rejected (stays on login)', strpos($bad['body'], 'Invalid email or password') !== false, "final={$bad['url']}");

// ---- 3. Role-mismatch rejected ----
$mrJar = "$jarDir/lan_mr.txt"; @unlink($mrJar);
$mr = req("$base/login.php", ['email' => 'teacher@school.local', 'password' => 'teacher123', 'role' => 'admin'], $mrJar, true);
assert_test($results, $pass, $fail, 'Role mismatch rejected', strpos($mr['body'], 'Invalid role selected') !== false, "final={$mr['url']}");

// ---- 4. Each role logs in and lands on correct dashboard ----
$roles = [
    'admin'   => ['email' => 'admin@school.local',   'password' => 'admin123',   'expect' => '/admin/index.php'],
    'teacher' => ['email' => 'teacher@school.local', 'password' => 'teacher123', 'expect' => '/teacher/select_session.php'],
    'student' => ['email' => 'student@school.local', 'password' => 'student123', 'expect' => '/student/content.php'],
];
$jars = [];
foreach ($roles as $role => $r) {
    $jar = "$jarDir/lan_{$role}.txt"; @unlink($jar);
    $jars[$role] = $jar;
    $resp = req("$base/login.php", ['email' => $r['email'], 'password' => $r['password'], 'role' => $role], $jar, false);
    $loc = '';
    if (preg_match('/^Location:\s*(.+)$/mi', $resp['headers'], $m)) $loc = trim($m[1]);
    // Location may be absolute (/LAN/...) or relative (admin/index.php) - normalize check
    $expect = ltrim($r['expect'], '/');
    assert_test($results, $pass, $fail, "Login redirect: $role -> expected", strpos(ltrim($loc, '/'), $expect) !== false, "Location=$loc");
    assert_test($results, $pass, $fail, "Session cookie set for $role", file_exists($jar) && strpos(file_get_contents($jar), 'PHPSESSID') !== false);
    // Load the landing page and confirm it renders (not a redirect back to login)
    $landing = req("$base" . $r['expect'], null, $jar, true);
    assert_test($results, $pass, $fail, "Landing page loads for $role", $landing['code'] == 200 && strpos($landing['body'], 'login.php') === false, "code={$landing['code']} final={$landing['url']}");
}

// ---- 5. Access control: student cannot reach admin ----
$studentAdmin = req("$base/admin/index.php", null, $jars['student'], false);
$saLoc = '';
if (preg_match('/^Location:\s*(.+)$/mi', $studentAdmin['headers'], $m)) $saLoc = trim($m[1]);
assert_test($results, $pass, $fail, 'Student blocked from admin panel', stripos($saLoc, 'admin') === false && stripos($saLoc, 'login.php') !== false, "Location=$saLoc code={$studentAdmin['code']}");

// Teacher cannot reach admin
$teacherAdmin = req("$base/admin/index.php", null, $jars['teacher'], true);
assert_test($results, $pass, $fail, 'Teacher redirected away from admin panel', strpos($teacherAdmin['url'], '/teacher/') !== false, "final={$teacherAdmin['url']}");

// ---- 6. Admin pages load ----
$adminPages = ['admin/index.php', 'admin/dashboard.php', 'admin/classes.php', 'admin/subjects.php', 'admin/users.php', 'admin/reports.php', 'admin/ai.php', 'admin/settings.php'];
foreach ($adminPages as $pg) {
    $r = req("$base/$pg", null, $jars['admin'], true);
    assert_test($results, $pass, $fail, "Admin page loads: $pg", $r['code'] == 200 && strpos($r['body'], 'login.php') === false, "code={$r['code']}");
}

// ---- 7. Teacher pages load ----
$teacherPages = ['teacher/index.php', 'teacher/content.php', 'teacher/attendance.php', 'teacher/quiz.php', 'teacher/student_logs.php', 'teacher/select_session.php'];
foreach ($teacherPages as $pg) {
    $r = req("$base/$pg", null, $jars['teacher'], true);
    assert_test($results, $pass, $fail, "Teacher page loads: $pg", $r['code'] == 200 && strpos($r['body'], 'login.php') === false, "code={$r['code']}");
}

// ---- 8. Whiteboard (teacher) ----
$wb = req("$base/whiteboard/index.php", null, $jars['teacher'], true);
assert_test($results, $pass, $fail, 'Whiteboard index loads (teacher)', $wb['code'] == 200, "code={$wb['code']}");

echo implode("\n", $results) . "\n\n";
echo "=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
