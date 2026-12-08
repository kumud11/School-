<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$k = IcsePublisherScraper::http('https://kohinoorpublications.com/', null, 30);
preg_match_all('#<a[^>]+href="([^"]+)"[^>]*>(.*?)</a>#is', $k, $a, PREG_SET_ORDER);
echo "kohinoor anchors (" . count($a) . "):\n";
foreach (array_slice($a, 0, 40) as $x) echo "  [{$x[1]}] " . trim(preg_replace('/\s+/',' ', html_entity_decode(strip_tags($x[2])))) . "\n";

$t = IcsePublisherScraper::http('https://tarunpublications.com/icse--c/22', null, 30);
echo "\ntarun icse text (stripped css):\n";
$txt = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<style[\s\S]*?</style>#i','',$t)), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
echo substr($txt, 0, 3000) . "\n";
preg_match_all('#href="([^"]*(?:/icse|book|/class|series|/p/)[^"]*)"#i', $t, $m);
echo "\ntarun links: " . implode(' | ', array_slice(array_unique($m[1]), 0, 40)) . "\n";
