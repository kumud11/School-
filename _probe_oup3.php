<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

foreach ([
  'https://india.oup.com/sitemap.xml',
  'https://india.oup.com/robots.txt',
] as $u) {
    $h = IcsePublisherScraper::http($u, null, 30);
    echo "\n===== $u len=" . strlen($h) . "\n" . substr($h, 0, 1500) . "\n";
}
