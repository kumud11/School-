<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$j = IcsePublisherScraper::http('https://macmillaneducation.in/wp-json/wp/v2/pages/19896', null, 30);
$d = json_decode($j, true);
echo "keys=" . implode(',', array_keys((array)$d)) . "\n";
$html = $d['content']['rendered'] ?? '';
echo "rendered len=" . strlen($html) . "\n";
echo html_entity_decode(substr(preg_replace('/\s+/',' ', $html), 0, 2000)) . "\n";
