<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$h = IcsePublisherScraper::http('https://www.ratnasagar.com/catalogue.aspx', null, 30);
preg_match_all('#bookindex\.aspx\?MainID=([^"&\']+)#i', $h, $m);
$ids = array_values(array_unique($m[1]));
echo "MainIDs (" . count($ids) . "): " . implode(',', $ids) . "\n";

// For each, fetch bookindex, look at the page heading + how many details + count books in detail 1
foreach (array_slice($ids, 0, 40) as $id) {
    $p = IcsePublisherScraper::http("https://www.ratnasagar.com/books/bookindex.aspx?MainID=$id", null, 25);
    if ($p === '') { echo "$id EMPTY\n"; continue; }
    preg_match('#<title>([^<]*)</title>#i', $p, $tt);
    preg_match_all('#href="([^"]*bookdetail[^"]+)"#i', $p, $d);
    printf("%-8s len=%-6d details=%-3d title=%s\n", $id, strlen($p), count(array_unique($d[1])), trim($tt[1] ?? ''));
}
