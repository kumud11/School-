<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$h = IcsePublisherScraper::http('https://india.oup.com/', null, 30);
preg_match_all('#href="([^"]+)"[^>]*>([^<]{2,80})</a>#i', $h, $m, PREG_SET_ORDER);
$links = [];
foreach ($m as $x) {
    $u = $x[1];
    if (preg_match('#(contentlisting|school|series|curriculum|catalogue|listing)#i', $u)) {
        $links[$u] = IcsePublisherScraper::clean($x[2]);
    }
}
echo "OUP nav links (" . count($links) . "):\n";
foreach ($links as $u => $t) echo "  $t => $u\n";
