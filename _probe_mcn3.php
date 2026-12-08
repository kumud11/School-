<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$d = json_decode(IcsePublisherScraper::http('https://macmillaneducation.in/wp-json/wp/v2/pages/19896', null, 30), true);
$html = $d['content']['rendered'] ?? '';
preg_match_all('#<(h[1-6])[^>]*>(.*?)</\1>#is', $html, $m, PREG_SET_ORDER);
echo "headings (" . count($m) . "):\n";
foreach ($m as $h) echo "  [" . $h[1] . "] " . trim(preg_replace('/\s+/',' ', html_entity_decode(strip_tags($h[2])))) . "\n";

preg_match_all('#<a[^>]+href="([^"]+)"[^>]*>(.*?)</a>#is', $html, $a, PREG_SET_ORDER);
echo "\nanchors (" . count($a) . "):\n";
foreach (array_slice($a, 0, 30) as $x) echo "  [{$x[1]}] " . trim(preg_replace('/\s+/',' ', html_entity_decode(strip_tags($x[2])))) . "\n";

// images alt texts (book titles)
preg_match_all('#<img[^>]+alt="([^"]{4,120})"#i', $html, $im);
echo "\nimg alts: " . implode(' | ', array_slice(array_unique($im[1]), 0, 25)) . "\n";
