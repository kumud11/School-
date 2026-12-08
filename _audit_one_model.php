<?php
// Test a single model with a bounded prompt to find a usable default
$model = $argv[1] ?? 'llama3:latest';
$prompt = 'Write one short sentence defining photosynthesis.';

$ch = curl_init('http://localhost:11434/api/generate');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER=>1, CURLOPT_POST=>1, CURLOPT_TIMEOUT=>300,
    CURLOPT_POSTFIELDS=>json_encode([
        'model'=>$model,
        'prompt'=>$prompt,
        'stream'=>false,
        'options'=>['num_predict'=>60, 'temperature'=>0.5]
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
echo "[$model] HTTP $code in {$el}s" . ($err ? " err=$err" : '') . "\n";
echo "  response: " . trim(substr($gd['response'] ?? '(none)', 0, 300)) . "\n";
if (!empty($gd['total_duration'])) {
    echo "  load=" . round($gd['load_duration']/1e9,1) . "s eval=" . round($gd['eval_duration']/1e9,1) . "s tokens=" . ($gd['eval_count'] ?? 0) . "\n";
}
