<?php
// Audit the AI modules: test each endpoint + check connectivity
$base = 'http://localhost/LAN';
$jar = sys_get_temp_dir() . '/lan_aiaudit.txt'; @unlink($jar);

function rc($url, $post = null, $jar = null, $json = false, $follow = true) {
    $ch = curl_init($url);
    $o = [CURLOPT_RETURNTRANSFER=>1, CURLOPT_HEADER=>1, CURLOPT_TIMEOUT=>60, CURLOPT_FOLLOWLOCATION=>$follow];
    if ($jar) { $o[CURLOPT_COOKIEJAR]=$jar; $o[CURLOPT_COOKIEFILE]=$jar; }
    if ($post !== null) {
        $o[CURLOPT_POST]=1;
        $o[CURLOPT_POSTFIELDS] = $json ? $post : http_build_query($post);
        if ($json) $o[CURLOPT_HTTPHEADER]=['Content-Type: application/json'];
    }
    curl_setopt_array($ch, $o);
    $r = curl_exec($ch); $i = curl_getinfo($ch); curl_close($ch);
    return ['code'=>$i['http_code'], 'body'=>substr($r, $i['header_size'])];
}

// Login
rc("$base/login.php", ['email'=>'teacher@school.local','password'=>'teacher123','role'=>'teacher'], $jar);

$form = ['topic'=>'Photosynthesis','subject'=>'Science','class_name'=>'Class 3','class_id'=>'1','board'=>'cbse','board_id'=>'2','subject_id'=>'3','chapter_id'=>'0','format_id'=>'0','instructions'=>''];

echo "=== Module audit ===\n\n";

// 1. Built-in (template engine)
$r = rc("$base/whiteboard/ai_lesson_plan.php", $form, $jar);
$d = json_decode($r['body'], true);
echo "1. BUILT-IN (ai_lesson_plan.php): HTTP {$r['code']}, success=" . ($d['success']?'true':'false') . ", category=" . ($d['category']??'?') . "\n";

// 2. Free AI (Gemini/HF)
$r = rc("$base/whiteboard/ai_lesson_plan_free.php", $form, $jar);
$d = json_decode($r['body'], true);
echo "2. FREE AI (ai_lesson_plan_free.php): HTTP {$r['code']}, success=" . ($d['success']?'true':'false') . ", category=" . ($d['category']??'?') . "\n";

// 3. Python API (lesson_plan)
$r = rc("$base/api/v1/ai.php", json_encode(['action'=>'lesson_plan','topic'=>'Photosynthesis','subject'=>'Science','class_name'=>'Class 3','grade'=>'Class 3','board'=>'cbse','board_id'=>2,'subject_id'=>'3','chapter_id'=>0,'format_id'=>0,'instructions'=>'']), $jar, true);
$d = json_decode($r['body'], true);
echo "3. PYTHON API (ai.php lesson_plan): HTTP {$r['code']}, success=" . ($d['success']??'?') . ", keys=" . implode(',', array_slice(array_keys($d ?? []),0,8)) . "\n";

// --- Connectivity checks (can PHP reach the cloud?) ---
echo "\n=== Outbound connectivity (from PHP) ===\n";
foreach ([
    'Google Generative AI' => 'https://generativelanguage.googleapis.com',
    'Hugging Face'         => 'https://api-inference.huggingface.co',
    'Groq'                 => 'https://api.groq.com',
    'OpenRouter'           => 'https://openrouter.ai',
    'Ollama (local)'       => 'http://localhost:11434',
] as $name => $host) {
    $ch = curl_init($host);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>1, CURLOPT_TIMEOUT=>8, CURLOPT_NOBODY=>1, CURLOPT_SSL_VERIFYPEER=>false]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    echo sprintf("  %-22s reachable=%s (http=%s%s)\n", $name, $code > 0 ? 'yes' : 'NO', $code, $err ? ", err=$err" : '');
}