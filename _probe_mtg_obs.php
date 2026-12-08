<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function head(string $label, string $url): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n===== %s len=%d\n%s\n", $label, strlen($b), substr($b, 0, 400));
    return $b;
}

// MTG: how many products, and can we filter class 9/10?
$all = IcsePublisherScraper::http('https://mtg.in/wp-json/wc/store/v1/products?per_page=100&page=1');
$j = json_decode($all, true);
echo "MTG page1 products: " . (is_array($j) ? count($j) : 0) . "\n";
if (is_array($j)) {
    foreach (array_slice($j, 0, 5) as $p) {
        echo "  - " . $p['name'] . " | sku=" . ($p['sku'] ?? '') . " | cats=" . implode(',', array_map(fn($c)=>$c['name'], $p['categories'] ?? [])) . "\n";
    }
    $keys = array_keys($j[0] ?? []);
    echo "  keys: " . implode(',', $keys) . "\n";
}
// search 'class 10'
$s = IcsePublisherScraper::http('https://mtg.in/wp-json/wc/store/v1/products?per_page=3&search=' . urlencode('class 10'));
echo "\nMTG search class10: " . substr($s, 0, 300) . "\n";

// OBS school catalogue index
$h = IcsePublisherScraper::http('https://orientblackswan.com/');
preg_match_all('#href="(/Catalogues/[^"]*)"#i', $h, $m);
$cats = array_values(array_unique($m[1]));
echo "\nOBS catalogue links (" . count($cats) . "):\n";
foreach (array_slice($cats, 0, 40) as $c) echo "  $c\n";
