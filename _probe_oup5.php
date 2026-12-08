<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function page(string $label, string $url): void {
    $b = IcsePublisherScraper::http($url, null, 40);
    $d = json_decode($b, true);
    printf("\n== %s (%s) type=%s\n", $label, $url, gettype($d));
    if (!is_array($d)) { echo substr($b, 0, 300) . "\n"; return; }
    echo "count=" . count($d) . "\n";
    $first = $d[0] ?? [];
    echo "keys=" . implode(',', array_keys($first)) . "\n";
    foreach (array_slice($d, 0, 8) as $p) {
        $cats = array_map(fn($c)=>$c['slug'] ?? $c['name'] ?? '?', $p['product_cat'] ?? []);
        echo "  " . ($p['title']['rendered'] ?? '?') . " | cats=" . implode(',', $cats) . "\n";
    }
}

page('oup products', 'https://india.oup.com/wp-json/wp/v2/product?per_page=10');
page('oup product_cat', 'https://india.oup.com/wp-json/wp/v2/product_cat?per_page=100');
