<?php
header('Content-Type: text/plain');
echo "=== AI Tutor Connectivity Test ===\n\n";

$query = 'photosynthesis';
$urls = [
    'Wikipedia' => 'https://en.wikipedia.org/w/api.php?action=opensearch&search=' . urlencode($query) . '&limit=5&namespace=0&format=json',
    'DDG' => 'https://api.duckduckgo.com/?q=' . urlencode($query) . '&format=json&no_html=1&skip_disambig=1'
];

foreach ($urls as $name => $url) {
    echo "=== $name ===\n";
    echo "URL: $url\n";
    
    if (function_exists('curl_version')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'KK-Guru-LMS/1.0',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2
        ]);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        echo "HTTP Code: $code\n";
        echo "cURL Error: " . ($err ?: 'none') . "\n";
        echo "Response length: " . ($res !== false ? strlen($res) : 'false') . "\n";
        if ($res !== false) {
            echo "Response preview: " . substr($res, 0, 200) . "\n";
        }
    } else {
        echo "cURL not available\n";
    }
    echo "\n";
}
