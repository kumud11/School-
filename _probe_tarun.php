<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$t = IcsePublisherScraper::http('https://tarunpublications.com/icse--c/22', null, 30);
// product blocks
preg_match_all('#<a[^>]+href="([^"]+-p/\d+)"[^>]*>([\s\S]{0,400}?)</a>#i', $t, $m, PREG_SET_ORDER);
echo "tarun product anchors: " . count($m) . "\n";
foreach (array_slice($m, 0, 4) as $x) {
    echo "--- [{$x[1]}]\n" . preg_replace('/\s+/',' ', strip_tags($x[2])) . "\n";
}
// prices near product
preg_match_all('#-p/\d+[\s\S]{0,600}?([\d,]+\.\d{2})#i', $t, $pr);
echo "\nprices found: " . implode(',', array_slice($pr[1], 0, 10)) . "\n";

// total product links
preg_match_all('#href="([^"]+-p/\d+)"#i', $t, $all);
echo "all product urls: " . count(array_unique($all[1])) . "\n";

// Kohinoor price list
$k = IcsePublisherScraper::http('https://kohinoorpublications.com/price-list-2025-26/', null, 30);
echo "\nkohinoor pricelist len=" . strlen($k) . "\n";
$txt = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<style[\s\S]*?</style>#i','',$k)), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
echo substr($txt, 0, 1500) . "\n";
preg_match_all('#href="([^"]*\.(?:pdf|xlsx|xls)[^"]*)"#i', $k, $pdf);
echo "\npricelist files: " . implode(' | ', array_slice(array_unique($pdf[1]),0,10)) . "\n";
