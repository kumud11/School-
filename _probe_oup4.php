<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$h = IcsePublisherScraper::http('https://india.oup.com/wp-sitemap.xml', null, 30);
preg_match_all('#<loc>([^<]+)</loc>#i', $h, $m);
echo "sitemaps: " . implode(' | ', array_slice($m[1], 0, 30)) . "\n";

$t = IcsePublisherScraper::http('https://india.oup.com/wp-json/wp/v2/types', null, 30);
$d = json_decode($t, true);
echo "\ntypes: " . (is_array($d) ? implode(', ', array_keys($d)) : substr($t, 0, 200)) . "\n";

// try product endpoint
$p = IcsePublisherScraper::http('https://india.oup.com/wp-json/wp/v2/product?per_page=2', null, 30);
echo "\nproduct api: " . substr($p, 0, 600) . "\n";
