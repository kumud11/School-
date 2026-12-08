<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 1200): string {
    $b = IcsePublisherScraper::http($url, null, 35);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

t('goyal-shop', 'https://goyalbrothers.com/shop', 900);
$g = IcsePublisherScraper::http('https://goyalbrothers.com/shop', null, 35);
preg_match_all('#href="([^"]+)"#i', $g, $m);
echo "\nlinks: " . implode(' | ', array_slice(array_unique($m[1]), 0, 30)) . "\n";
// self-hosted API hints
foreach (['/api/','/m/','search'] as $k) { $p = stripos($g, $k); if ($p!==false) echo "\n$k @ $p: " . substr($g, max(0,$p-300), 600) . "\n"; }
