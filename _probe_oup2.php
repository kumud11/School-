<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

foreach ([
  'https://india.oup.com/section/school-edu/se-mathematics/',
  'https://india.oup.com/series/school-edu/',
] as $u) {
    $h = IcsePublisherScraper::http($u, null, 40);
    echo "\n===== $u len=" . strlen($h) . "\n";
    preg_match_all('#href="([^"]*)"[^>]*>([^<]{3,160})</a>#i', $h, $m, PREG_SET_ORDER);
    $prod = []; $ser = [];
    foreach ($m as $x) {
        if (strpos($x[1], '/product/') !== false) $prod[$x[1]] = IcsePublisherScraper::clean($x[2]);
        if (preg_match('#/series/#', $x[1])) $ser[$x[1]] = IcsePublisherScraper::clean($x[2]);
    }
    echo "products: " . count($prod) . "\n";
    foreach (array_slice($prod, 0, 12, true) as $uu => $tt) echo "  $tt => $uu\n";
    echo "series: " . count($ser) . "\n";
    foreach (array_slice($ser, 0, 10, true) as $uu => $tt) echo "  $tt => $uu\n";
    // pagination
    preg_match_all('#href="([^"]*(?:page=|start=)[^"]*)"#i', $h, $pg);
    echo "pagination: " . implode(' | ', array_slice(array_unique($pg[1]), 0, 6)) . "\n";
}
