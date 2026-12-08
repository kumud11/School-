<?php
// Check what Ollama models are installed
function ollama($path, $payload = null) {
    $ch = curl_init('http://localhost:11434' . $path);
    $o = [CURLOPT_RETURNTRANSFER=>1, CURLOPT_TIMEOUT=>30];
    if ($payload !== null) { $o[CURLOPT_POST]=1; $o[CURLOPT_POSTFIELDS]=json_encode($payload); $o[CURLOPT_HTTPHEADER]=['Content-Type: application/json']; }
    curl_setopt_array($ch, $o);
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    curl_close($ch);
    return ['code'=>$code, 'body'=>$r, 'err'=>$err];
}

echo "=== Ollama /api/tags ===\n";
$r = ollama('/api/tags');
echo "HTTP {$r['code']}" . ($r['err'] ? " err={$r['err']}" : '') . "\n";
$d = json_decode($r['body'], true);
if (!empty($d['models'])) {
    foreach ($d['models'] as $m) {
        echo "  - {$m['name']}  (" . round(($m['size'] ?? 0)/1024/1024/1024, 2) . " GB, family=" . ($m['details']['family'] ?? '?') . ")\n";
    }
} else {
    echo "  (no models installed)\n";
}

// Test each model with a longer timeout to find one that generates well
foreach (($d['models'] ?? []) as $m) {
    $name = $m['name'];
    if (stripos($name, 'embed') !== false) continue;
    echo "\n=== Test generation with '$name' ===\n";
    $ch = curl_init('http://localhost:11434/api/generate');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>1, CURLOPT_POST=>1, CURLOPT_TIMEOUT=>180,
        CURLOPT_POSTFIELDS=>json_encode([
            'model'=>$name,
            'prompt'=>'Reply in exactly one short sentence: what is photosynthesis?',
            'stream'=>false,
            'options'=>['num_predict'=>80, 'temperature'=>0.5]
        ]),
        CURLOPT_HTTPHEADER=>['Content-Type: application/json']
    ]);
    $start = microtime(true);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $el = round(microtime(true) - $start, 1);
    $gd = json_decode($resp, true);
    echo "  HTTP $code in {$el}s" . ($err ? " err=$err" : '') . "\n";
    echo "  -> " . trim(substr($gd['response'] ?? '(none)', 0, 200)) . "\n";
    if ($code === 200 && !empty($gd['response'])) {
        echo "  >>> '$name' WORKS\n";
    }
}