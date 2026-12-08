<?php
// E2E: teacher logs in, then calls the real AI quiz API over HTTP
$base = 'http://localhost/LAN';
$jar = sys_get_temp_dir() . '/lan_e2e_quiz.txt';
@unlink($jar);

function curl_req($url, $opts = []) {
    global $jar;
    $ch = curl_init($url);
    $defaults = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
    ];
    curl_setopt_array($ch, $opts + $defaults);
    $resp = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    $body = substr($resp, $info['header_size']);
    return ['code' => $info['http_code'], 'body' => $body];
}

// 1. Login as teacher
curl_req("$base/login.php", [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['email'=>'teacher@school.local','password'=>'teacher123','role'=>'teacher']),
    CURLOPT_FOLLOWLOCATION => false,
]);
// Confirm session
$chk = curl_req("$base/teacher/index.php");
echo "Teacher session check: HTTP {$chk['code']}\n";
preg_match('/^Location:\s*(.+)$/mi', $chk['body'], $lm);
if (!empty($lm[1])) echo "  (redirected to: " . trim($lm[1]) . ")\n";

// 2. Ask the AI API for quizzes of various sizes
foreach ([5, 12, 13, 20, 50] as $n) {
    $payload = [
        'action' => 'quiz',
        'topic' => 'Fractions',
        'subject' => 'Mathematics',
        'class_id' => 1,
        'board' => 'cbse',
        'grade' => '6',
        'num_questions' => $n,
        'lesson_plan' => [
            'objectives' => 'Students will understand fractions',
            'activities' => 'Practice fraction problems',
        ],
    ];
    $r = curl_req("$base/api/v1/ai.php", [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $data = json_decode($r['body'], true);
    preg_match('/^Location:\s*(.+)$/mi', $r['body'], $pm);
    if ($r['code'] == 302) { echo "n=$n: HTTP 302 redirect to " . trim($pm[1] ?? '?') . " (auth problem)\n"; continue; }
    if ($data === null) {
        echo "n=$n: HTTP {$r['code']} NON-JSON: " . substr(strip_tags($r['body']), 0, 200) . "\n";
        continue;
    }
    if (!empty($data['success'])) {
        $qs = $data['quiz']['questions'] ?? $data['questions'] ?? [];
        $qcount = count($qs);
        // Verify uniqueness + 4 distinct options + valid index
        $stems = array_map(function($q){ return strtolower(trim($q['question'])); }, $qs);
        $dupes = $qcount - count(array_unique($stems));
        $badOpts = 0; $badIdx = 0;
        foreach ($qs as $q) {
            $opts = $q['options'] ?? [];
            if (count($opts) !== 4) $badOpts++;
            elseif (count(array_unique(array_map('strtolower', array_map('trim', $opts)))) !== 4) $badOpts++;
            $ci = $q['correct_index'] ?? -1;
            if (!is_int($ci) || $ci < 0 || $ci > 3) $badIdx++;
        }
        $verdict = ($dupes === 0 && $badOpts === 0 && $badIdx === 0) ? 'VALID' : 'INVALID';
        echo "n=$n: SUCCESS, {$qcount} questions returned -> $verdict (dupes=$dupes badOpts=$badOpts badIdx=$badIdx)\n";
    } else {
        echo "n=$n: FAILED -> " . ($data['error'] ?? json_encode($data)) . "\n";
    }
}
