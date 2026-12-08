<?php
// E2E: teacher manual quiz creation (teacher/quiz.php) via HTTP
$base = 'http://localhost/LAN';
$jar = sys_get_temp_dir() . '/lan_teacher_manual.txt'; @unlink($jar);
$pdo = new PDO('mysql:host=localhost;dbname=lms_db;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);

function c($url, $opts = []) {
    global $jar;
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER=>1, CURLOPT_HEADER=>1, CURLOPT_COOKIEJAR=>$jar, CURLOPT_COOKIEFILE=>$jar, CURLOPT_FOLLOWLOCATION=>0]);
    $r = curl_exec($ch); $i = curl_getinfo($ch); curl_close($ch);
    return ['code'=>$i['http_code'], 'body'=>substr($r, $i['header_size']), 'url'=>$i['url'], 'raw'=>$r];
}

// Login as teacher
c("$base/login.php", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query(['email'=>'teacher@school.local','password'=>'teacher123','role'=>'teacher'])]);

// Start a teaching session (class 1, subject 2 = Mathematics)
$r = c("$base/teacher/select_session.php", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query(['start_session'=>1,'class_id'=>1,'subject_id'=>2,'board_id'=>2])]);
echo "Start session: HTTP {$r['code']}\n";

// Confirm quiz page shows the create form first
$pre = c("$base/teacher/quiz.php");
echo "Pre-check quiz.php form present: " . (strpos($pre['body'], 'save_quiz') !== false ? 'yes' : 'no') . "\n";

// Create a quiz
$title = 'Manual E2E Quiz ' . time();
$r = c("$base/teacher/quiz.php", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query([
    'save_quiz'=>1, 'title'=>$title, 'description'=>'Manual test', 'subject_id'=>2, 'chapter_id'=>0, 'duration_minutes'=>15, 'pass_percentage'=>40
])]);
$created = $pdo->query("SELECT * FROM quizzes WHERE title = " . $pdo->quote($title))->fetch();
if (!$created) {
    echo "quiz.php response HTTP {$r['code']}, final url {$r['url']}\n";
    // Show any alert or error text and whether the create form is present
    preg_match_all('/class="alert[^"]*"[^>]*>(.*?)<\/div>/s', $r['body'], $mm);
    foreach (($mm[1] ?? []) as $al) echo "Alert: " . trim(strip_tags($al)) . "\n";
    echo "Has create form (save_quiz): " . (strpos($r['body'], 'name="save_quiz"') !== false ? 'yes' : 'no') . "\n";
    echo "Has 'select a class' message: " . (stripos($r['body'], 'select a class') !== false ? 'yes' : 'no') . "\n";
}
echo $created ? "Quiz created: id={$created['id']}\n" : "FAIL: quiz not created\n";
file_put_contents(__DIR__ . '/_e2e_manual_response.html', $r['body']);
echo "Raw response saved to _e2e_manual_response.html ({$r['code']})\n";
$quizId = $created['id'] ?? 0;

// Add a question (uses correct_marks column)
if ($quizId) {
    $r = c("$base/teacher/quiz.php", [CURLOPT_POST=>1, CURLOPT_POSTFIELDS=>http_build_query([
        'add_question'=>1, 'quiz_id'=>$quizId, 'question'=>'What is 3 x 4?',
        'option_a'=>'7','option_b'=>'12','option_c'=>'9','option_d'=>'16','correct_option'=>'b','marks'=>2
    ])]);
    $q = $pdo->query("SELECT * FROM quiz_questions WHERE quiz_id = $quizId")->fetch();
    if ($q) {
        echo "PASS question added: '{$q['question']}' correct={$q['correct_option']} marks={$q['marks']} correct_marks={$q['correct_marks']}\n";
    } else {
        echo "FAIL: question not added\n";
        echo "Body snippet: " . substr(strip_tags($r['body']),0,300) . "\n";
    }
    // Cleanup
    $pdo->exec("DELETE FROM quiz_questions WHERE quiz_id = $quizId");
    $pdo->exec("DELETE FROM quizzes WHERE id = $quizId");
    echo "(cleaned up manual quiz)\n";
}
