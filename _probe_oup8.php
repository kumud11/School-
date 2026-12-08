<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$all = [];
for ($p = 1; $p <= 6; $p++) {
    $c = json_decode(IcsePublisherScraper::http("https://india.oup.com/wp-json/wp/v2/product_cat?per_page=100&page=$p", null, 40), true);
    if (!is_array($c) || !$c) break;
    $all = array_merge($all, $c);
}
echo "Schools subcats:\n";
foreach ($all as $c) if ((int)$c['parent'] === 14393) printf("  [%d] %-40s count=%-3d slug=%s\n", $c['id'], $c['name'], $c['count'], $c['slug']);

$prods = json_decode(IcsePublisherScraper::http('https://india.oup.com/wp-json/wp/v2/product?per_page=40&product_cat=14393', null, 45), true);
echo "\nschool products=" . (is_array($prods) ? count($prods) : 'err') . "\n";
foreach (array_slice((array)$prods, 0, 12) as $p) {
    echo "  " . ($p['title']['rendered'] ?? '?') . "\n     slug=" . $p['slug'] . "\n     link=" . $p['link'] . "\n     acf=" . json_encode($p['acf'] ?? []) . "\n     excerpt=" . substr(strip_tags($p['excerpt']['rendered'] ?? ''), 0, 80) . "\n";
}
