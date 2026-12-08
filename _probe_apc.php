<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

// APC school books category paginated
$total = 0; $samples = [];
for ($page = 1; $page <= 11; $page++) {
    $j = IcsePublisherScraper::http("https://apcbooks.co.in/wp-json/wc/store/v1/products?per_page=100&page=$page&category=45&orderby=title&order=asc", null, 40);
    $arr = json_decode($j, true);
    if (!is_array($arr) || !$arr) break;
    $total += count($arr);
    foreach (array_slice($arr, 0, 3) as $p) $samples[] = $p['name'];
}
echo "APC school books total=$total\nsamples: " . implode(' | ', array_slice($samples, 0, 6)) . "\n";

// Ratna Sagar extra MainIDs
foreach (['TTA5','TTg4','TTg5'] as $id) {
    $h = IcsePublisherScraper::http("https://www.ratnasagar.com/books/bookindex.aspx?MainID=$id", null, 30);
    $t = preg_replace('/\s+/', ' ', strip_tags($h));
    echo "\nRS $id len=" . strlen($h) . " => " . substr($t, 0, 400) . "\n";
    preg_match_all('#href="([^"]*bookdetail[^"]+)"#i', $h, $m);
    echo "  details: " . implode(' | ', array_slice(array_unique($m[1]), 0, 8)) . "\n";
}
