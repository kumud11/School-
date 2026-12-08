<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 800): string {
    $b = IcsePublisherScraper::http($url, null, 35);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}
t('pearson-catalogue', 'https://in.pearson.com/support/download-catalogue.html', 1500);
t('pearson-searchbook', 'https://in.pearson.com/support/search-a-book.html', 800);

// find catalogue pdf links
$h = IcsePublisherScraper::http('https://in.pearson.com/support/download-catalogue.html', null, 35);
preg_match_all('#href="([^"]*\.(?:pdf|zip|xlsx)[^"]*)"#i', $h, $m);
echo "\npearson catalogue files: " . implode(' | ', array_slice(array_unique($m[1]), 0, 15)) . "\n";

// check goyalbrothers search flow
$g = IcsePublisherScraper::http('https://goyalbrothers.com/', null, 35);
preg_match_all('#href="([^"]+)"[^>]*>([^<]{2,60})</a>#i', $g, $gl, PREG_SET_ORDER);
echo "\ngoyalbrothers links: " . implode(' | ', array_slice(array_map(fn($x)=>$x[1], $gl), 0, 20)) . "\n";
