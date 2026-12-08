<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function look(string $label, string $url): string {
    $h = IcsePublisherScraper::http($url, null, 35);
    echo "\n===== $label len=" . strlen($h) . "\n";
    $t = preg_replace('/\s+/', ' ', strip_tags($h));
    echo "TEXT: " . substr($t, 0, 1200) . "\n";
    return $h;
}

$m = look('macmillan-icse', 'https://macmillaneducation.in/icse/');
preg_match_all('#<a[^>]+href="([^"]+)"[^>]*>([^<]{2,120})</a>#i', $m, $a, PREG_SET_ORDER);
echo "macmillan anchors: " . count($a) . "\n";
foreach (array_slice($a, 0, 30) as $x) echo "  [{$x[1]}] " . IcsePublisherScraper::clean($x[2]) . "\n";

$t = look('tarun-icse', 'https://tarunpublications.com/icse--c/22');
preg_match_all('#<a[^>]+href="([^"]+)"[^>]*>([^<]{2,120})</a>#i', $t, $a2, PREG_SET_ORDER);
$prod = array_values(array_filter($a2, fn($x)=>preg_match('#product|book|/p/|detail#i',$x[1])));
echo "tarun product anchors: " . count($prod) . "\n";
foreach (array_slice($prod, 0, 15) as $x) echo "  [{$x[1]}] " . IcsePublisherScraper::clean($x[2]) . "\n";

$mb = look('madhubun-icse', 'https://madhubunbooks.com/books-list/ICSE/english');
preg_match_all('#<a[^>]+href="([^"]+)"[^>]*>([^<]{2,120})</a>#i', $mb, $a3, PREG_SET_ORDER);
$prod3 = array_values(array_filter($a3, fn($x)=>preg_match('#book|detail|product#i',$x[1])));
echo "madhubun anchors: " . count($prod3) . "\n";
foreach (array_slice($prod3, 0, 20) as $x) echo "  [{$x[1]}] " . IcsePublisherScraper::clean($x[2]) . "\n";
