<?php
// Comprehensive E2E API coverage: lesson plan, quiz generation, quiz save, admin report
$base = 'http://localhost/LAN';
$pass = 0; $fail = 0; $out = [];
function check(&$pass, &$fail, &$out, $name, $cond, $detail = '') {
    if ($cond) { $pass++; $out[] = "PASS  $name"; }
    else { $fail++; $out[] = "FAIL  $name" . ($detail ? "  ($detail)" : ''); }
}
function session_for($base, $email, $pw, $role) {
    $jar = sys_get_temp_dir() . "/lan_api_{$role}_" . uniqid() . ".txt";
    $ch = curl_init("$base/login.php");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>1, CURLOPT_HEADER=>1, CURLOPT_COOKIEJAR=>$jar, CURLOPT_COOKIEFILE=>$jar,
        CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query(['email'=>$email,'password'=>$pw,'role'=>$role])]);
    curl_exec($ch); curl_close($ch);
    return $jar;
}
function api($base, $jar, $payload) {
    $ch = curl_init("$base/api/v1/ai.php");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>1, CURLOPT_HEADER=>1, CURLOPT_COOKIEJAR=>$jar, CURLOPT_COOKIEFILE=>$jar,
        CURLOPT_POST=>1, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode($payload), CURLOPT_TIMEOUT=>120]);
    $resp = curl_exec($ch); $info = curl_getinfo($ch); curl_close($ch);
    return ['code'=>$info['http_code'], 'body'=>substr($resp, $info['header_size'])];
}
function get($base, $jar, $path) {
    $ch = curl_init("$base/$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>1, CURLOPT_HEADER=>1, CURLOPT_COOKIEJAR=>$jar, CURLOPT_COOKIEFILE=>$jar, CURLOPT_FOLLOWLOCATION=>0]);
    $resp = curl_exec($ch); $info = curl_getinfo($ch); curl_close($ch);
    return ['code'=>$info['http_code'], 'body'=>substr($resp, $info['header_size']), 'headers'=>$resp];
}

echo "=== E2E API COVERAGE ===\n\n";
$tjar = session_for($base, 'teacher@school.local', 'teacher123', 'teacher');
$ajar = session_for($base, 'admin@school.local', 'admin123', 'admin');

// 1. Lesson plan generation (default action)
$lp = ['action'=>'lesson_plan','topic'=>'Photosynthesis','subject'=>'Science','class_id'=>3,'board'=>'cbse','grade'=>'3',
       'lesson_plan'=>['objectives'=>'Understand photosynthesis','activities'=>'Leaf experiment','assessment'=>'Exit ticket','materials'=>'Chart']];
$r = api($base, $tjar, $lp); $d = json_decode($r['body'], true);
check($pass,$fail,$out, 'API lesson_plan generation succeeds', !empty($d['success']), 'code='.$r['code'].' err='.($d['error']??substr(strip_tags($r['body']),0,150)));

// 2. Quiz generation various sizes
foreach ([5, 12, 20, 50] as $n) {
    $q = ['action'=>'quiz','topic'=>'Fractions','subject'=>'Mathematics','class_id'=>1,'subject_id'=>2,'board'=>'cbse','grade'=>'3',
          'num_questions'=>$n,'lesson_plan'=>['objectives'=>'Understand fractions','activities'=>'Practice problems','assessment'=>'Quiz','materials'=>'Worksheet']];
    $r = api($base, $tjar, $q); $d = json_decode($r['body'], true);
    $ok = !empty($d['success']) && count($d['quiz']['questions'] ?? []) === $n;
    check($pass,$fail,$out, "API quiz generation n=$n returns $n questions", $ok, 'code='.$r['code'].' err='.($d['error']??''));
}

// 3. Quiz save (persist to DB) using a small valid quiz
$savequiz = ['action'=>'save_quiz','quiz_title'=>'E2E Fractions Quiz','class_id'=>1,'subject_id'=>2,'board_id'=>2,
    'lesson_plan'=>['title'=>'Fractions','objectives'=>'Understand fractions','activities'=>'Practice fractions','assessment'=>'Fractions quiz','materials'=>'Fractions worksheet'],
    'duration_minutes'=>10,'pass_percentage'=>40,
    'questions'=>[
        ['question'=>'In fractions, what is 1/2 expressed as a percentage?','options'=>['25%','50%','75%','100%'],'correct_index'=>1],
        ['question'=>'Which fraction among these equals 0.25 in fractions?','options'=>['1/2','1/3','1/4','1/5'],'correct_index'=>2],
        ['question'=>'When adding fractions, what is 1/4 + 1/4?','options'=>['1/8','1/2','2/8','1'],'correct_index'=>1],
    ]];
$r = api($base, $tjar, $savequiz); $d = json_decode($r['body'], true);
check($pass,$fail,$out, 'API save_quiz persists a valid quiz', !empty($d['success']), 'err='.($d['error']??substr(strip_tags($r['body']),0,150)));

// 4. Quiz save rejects bad questions (validation)
$badquiz = $savequiz; $badquiz['questions'][0]['options'] = ['only','three','options'];
$r = api($base, $tjar, $badquiz); $d = json_decode($r['body'], true);
check($pass,$fail,$out, 'API save_quiz rejects questions with !=4 options', empty($d['success']), 'got success=1 unexpectedly');

// 5. Quiz generation rejects duplicates (validator) - simulate by asking >bank with old behaviour is gone; test empty
$noPlan = ['action'=>'quiz','topic'=>'','subject'=>'','class_id'=>0,'num_questions'=>5];
$r = api($base, $tjar, $noPlan); $d = json_decode($r['body'], true);
check($pass,$fail,$out, 'API quiz rejects missing lesson plan content', empty($d['success']));

// 6. Admin report pages
foreach (['admin/reports.php','admin/reports_analytics.php','admin/export_report.php?report_type=all'] as $pg) {
    $r = get($base, $ajar, $pg);
    check($pass,$fail,$out, "Admin loads $pg", $r['code'] == 200, 'code='.$r['code']);
}

// 7. Teacher quiz pages
foreach (['teacher/quiz.php','whiteboard/sessions.php?page=quiz'] as $pg) {
    $r = get($base, $tjar, $pg);
    check($pass,$fail,$out, "Teacher loads $pg", $r['code'] == 200, 'code='.$r['code']);
}

// 8. Unauthenticated API call must return JSON 401 (not an HTML redirect),
//    otherwise the browser fetch() gets HTML and resp.json() throws,
//    surfacing a misleading "Error connecting to AI API" to the user.
$anonJar = sys_get_temp_dir() . '/lan_anon_' . uniqid() . '.txt'; @unlink($anonJar);
$r = api($base, $anonJar, ['action'=>'lesson_plan','topic'=>'X','subject'=>'Y','class_name'=>'C','grade'=>'C','board'=>'cbse']);
$d = json_decode($r['body'], true);
check($pass,$fail,$out, 'Unauthenticated API returns HTTP 401', $r['code'] == 401, "code={$r['code']}");
check($pass,$fail,$out, 'Unauthenticated API body is valid JSON', $d !== null, 'body not JSON');
check($pass,$fail,$out, 'Unauthenticated API JSON has success=false', isset($d['success']) && $d['success'] === false);

// 9. Non-teacher (e.g. no session at all is covered above); ensure a student
//    session is rejected with 403 JSON, not a redirect.
$sjar = session_for($base, 'student@school.local', 'student123', 'student');
$r = api($base, $sjar, ['action'=>'lesson_plan','topic'=>'X','subject'=>'Y','class_name'=>'C','grade'=>'C','board'=>'cbse']);
$d = json_decode($r['body'], true);
check($pass,$fail,$out, 'Non-teacher API returns HTTP 403', $r['code'] == 403, "code={$r['code']}");
check($pass,$fail,$out, 'Non-teacher API body is valid JSON', $d !== null, 'body not JSON');

echo implode("\n", $out) . "\n\n=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
