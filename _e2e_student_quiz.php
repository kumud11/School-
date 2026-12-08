<?php
// Full student quiz attempt E2E over HTTP
$pdo = new PDO('mysql:host=localhost;dbname=lms_db;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);

// Find the latest saved E2E quiz
$quiz = $pdo->query("SELECT * FROM quizzes ORDER BY id DESC LIMIT 1")->fetch();
if (!$quiz) { echo "No quiz to test against. Run _e2e_api_full.php first.\n"; exit(1); }
$quizId = (int)$quiz['id'];

// Publish it and enroll the demo student (id=3) into its class
$publishCol = (int)$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quizzes' AND COLUMN_NAME='is_published'")->fetchColumn() > 0 ? 'is_published' : 'is_active';
$pdo->exec("UPDATE quizzes SET `$publishCol` = 1 WHERE id = $quizId");
$pdo->prepare("INSERT IGNORE INTO student_enrollments (student_id, class_id, academic_year) VALUES (3, ?, '2026-2027')")->execute([(int)$quiz['class_id']]);
echo "Quiz #$quizId published; student 3 enrolled in class {$quiz['class_id']}\n";

$base = 'http://localhost/LAN';
$jar = sys_get_temp_dir() . '/lan_student_quiz.txt'; @unlink($jar);

function c($url, $opts = []) {
    global $jar;
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER=>1, CURLOPT_HEADER=>1, CURLOPT_COOKIEJAR=>$jar, CURLOPT_COOKIEFILE=>$jar, CURLOPT_FOLLOWLOCATION=>0]);
    $r = curl_exec($ch); $i = curl_getinfo($ch); curl_close($ch);
    return ['code'=>$i['http_code'], 'body'=>substr($r, $i['header_size']), 'loc'=>$i['redirect_url'] ?? '', 'headers'=>$r];
}

// Student login
c("$base/login.php", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query(['email'=>'student@school.local','password'=>'student123','role'=>'student'])]);

// Load quiz
$r = c("$base/student/quiz.php?id=$quizId");
$has = strpos($r['body'], 'form') !== false || strpos($r['body'], 'name="answers') !== false;
echo "Load quiz page: HTTP {$r['code']}, form present=" . ($has ? 'yes' : 'no') . "\n";
if ($r['code'] != 200) { echo "Body: " . substr(strip_tags($r['body']),0,300) . "\n"; }

// Fetch question IDs to answer
$qs = $pdo->query("SELECT id, correct_option FROM quiz_questions WHERE quiz_id = $quizId ORDER BY id")->fetchAll();
$answers = [];
foreach ($qs as $q) { $answers[$q['id']] = $q['correct_option']; } // answer all correctly

// Submit (all correct)
$post = ['submit_quiz' => 1];
foreach ($answers as $qid => $opt) { $post["answers[$qid]"] = $opt; }
$r2 = c("$base/student/quiz.php?id=$quizId", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query($post), CURLOPT_FOLLOWLOCATION=>1]);
preg_match('/HTTP\/[\d.]+ (\d+)/', $r2['headers'], $m);
echo "Submit quiz: final HTTP " . ($m[1] ?? '?') . "\n";

// Check attempt + answers recorded
$attempt = $pdo->query("SELECT * FROM quiz_attempts WHERE quiz_id = $quizId AND student_id = 3 ORDER BY id DESC LIMIT 1")->fetch();
if ($attempt) {
    echo "Attempt recorded: score={$attempt['score']} total_marks={$attempt['total_marks']} pct={$attempt['percentage']} status={$attempt['status']}\n";
    $expected = count($qs);
    echo ($attempt['score'] == $expected ? "PASS" : "FAIL") . " all-correct submission scored {$attempt['score']}/$expected\n";
} else {
    echo "FAIL: no attempt recorded\n";
    echo "Response: " . substr(strip_tags($r2['body']),0,400) . "\n";
}

// --- Second attempt: answer deliberately wrong to verify grading ---
$wrong = [];
foreach ($qs as $i => $q) {
    // pick a letter different from the correct one
    $wrong[$q['id']] = ($q['correct_option'] === 'a') ? 'b' : 'a';
}
$post2 = ['submit_quiz' => 1];
foreach ($wrong as $qid => $opt) { $post2["answers[$qid]"] = $opt; }
$r4 = c("$base/student/quiz.php?id=$quizId", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query($post2), CURLOPT_FOLLOWLOCATION=>1]);
$attempt2 = $pdo->query("SELECT * FROM quiz_attempts WHERE quiz_id = $quizId AND student_id = 3 ORDER BY id DESC LIMIT 1")->fetch();
if ($attempt2 && $attempt2['id'] != $attempt['id']) {
    echo "Second (all-wrong) attempt: score={$attempt2['score']} pct={$attempt2['percentage']} status={$attempt2['status']}\n";
    echo ($attempt2['score'] == 0 && $attempt2['status'] === 'failed' ? "PASS" : "FAIL") . " all-wrong graded as 0/failed\n";
} else {
    echo "FAIL: second attempt not recorded\n";
}

// Check result page
$r3 = c("$base/student/quiz_result.php?attempt=" . ($attempt2['id'] ?? $attempt['id'] ?? 0));
echo "Result page: HTTP {$r3['code']}\n";
