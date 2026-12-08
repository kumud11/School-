<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$cats = json_decode(IcsePublisherScraper::http('https://india.oup.com/wp-json/wp/v2/product_cat?per_page=100', null, 40), true);
echo "cats top-level:\n";
foreach ($cats as $c) {
    if ((int)($c['parent'] ?? 0) === 0) printf("  [%d] %-45s count=%-5d slug=%s\n", $c['id'], $c['name'], $c['count'], $c['slug']);
}
// all cats containing 'school'
echo "\nschool-ish:\n";
foreach ($cats as $c) {
    if (stripos($c['name'], 'school') !== false || stripos($c['slug'], 'school') !== false) printf("  [%d] %-45s count=%-5d parent=%d slug=%s\n", $c['id'], $c['name'], $c['count'], $c['parent'], $c['slug']);
}

// product with school cat
$p = json_decode(IcsePublisherScraper::http('https://india.oup.com/wp-json/wp/v2/product?per_page=3&product_cat=187', null, 40), true);
echo "\ncategory filter test:\n" . (is_array($p) ? implode(', ', array_map(fn($x)=>$x['title']['rendered'], $p)) : substr((string)$p, 0, 200)) . "\n";
// raw json of one product's product_cat
$one = json_decode(IcsePublisherScraper::http('https://india.oup.com/wp-json/wp/v2/product?per_page=1', null, 40), true);
echo "\nproduct_cat raw: " . json_encode($one[0]['product_cat'] ?? null) . "\n";
echo "acf: " . substr(json_encode($one[0]['acf'] ?? null), 0, 600) . "\n";
echo "slug: " . ($one[0]['slug'] ?? '') . "\n";
