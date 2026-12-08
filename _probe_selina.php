<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$s = IcsePublisherScraper::http('https://selinapublishers.com/online-test/public/publications', null, 30);
// find pagination links
preg_match_all('#href="([^"]*publications[^"]*)"#i', $s, $p);
echo "pagination links: " . implode(' | ', array_slice(array_unique($p[1]), 0, 20)) . "\n";
// find card markup around a title
$pos = strpos($s, 'Precise Mathematics');
echo "\n--- card context ---\n" . substr($s, max(0,$pos-900), 1600) . "\n";
