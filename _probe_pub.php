<?php
require __DIR__ . '/config/icse_publisher_scraper.php';
$h = IcsePublisherScraper::http('https://selinapublishers.in/check-my-book/');
preg_match_all('/<option[^>]*value="(\d+)"[^>]*>([^<]{0,120})<\/option>/i', $h, $m, PREG_SET_ORDER);
echo "options=" . count($m) . "\n";
foreach ($m as $o) echo "  [{$o[1]}] '" . trim($o[2]) . "'\n";
