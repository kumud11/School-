<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$all = [];
for ($p = 1; $p <= 6; $p++) {
    $c = json_decode(IcsePublisherScraper::http("https://india.oup.com/wp-json/wp/v2/product_cat?per_page=100&page=$p", null, 40), true);
    if (!is_array($c) || !$c) break;
    $all = array_merge($all, $c);
}
echo "total cats=" . count($all) . "\n";
foreach ($all as $c) {
    $par = (int)($c['parent'] ?? 0);
    if ($par === 14418 || $par === 0 || stripos($c['name'],'school')!==false || stripos($c['name'],'ICSE')!==false || stripos($c['name'],'ISC')!==false) {
        printf("  [%d] %-48s count=%-5d parent=%-6d slug=%s\n", $c['id'], $c['name'], $c['count'], $par, $c['slug']);
    }
}
