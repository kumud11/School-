<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$mb = IcsePublisherScraper::http('https://madhubunbooks.com/js/active.js', null, 30);
echo "active.js len=" . strlen($mb) . "\n";
foreach (['book-list','ajax','books-list','board'] as $k) {
    $p = stripos($mb, $k);
    if ($p !== false) echo "$k @ $p: " . substr($mb, max(0,$p-200), 500) . "\n\n";
}
$cust = IcsePublisherScraper::http('https://madhubunbooks.com/js/custom.js', null, 30);
foreach (['book-list','ajax/book','books-list'] as $k) {
    $p = stripos($cust, $k);
    if ($p !== false) echo "custom $k @ $p: " . substr($cust, max(0,$p-300), 700) . "\n\n";
}

$mcn = IcsePublisherScraper::http('https://macmillaneducation.in/icse/', null, 30);
preg_match_all('#href="(https://macmillaneducation\.in/[^"]+)"#i', $mcn, $m);
$u = array_values(array_unique($m[1]));
echo "\nmacmillan icse links (" . count($u) . "):\n";
foreach (array_slice($u, 0, 40) as $x) echo "  $x\n";
