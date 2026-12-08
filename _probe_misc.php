<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b),0,300));
    return $b;
}

t('apc-all-woo', 'https://apcbooks.co.in/wp-json/wc/store/v1/products?per_page=5');
t('apc-cats',    'https://apcbooks.co.in/wp-json/wc/store/v1/products/categories?per_page=100');
t('selina-publications', 'https://selinapublishers.com/online-test/public/publications');
t('selina-in-store', 'https://selinapublishers.in/store/');
t('schand-wc',   'https://www.schandpublishing.com/wp-json/wc/store/v1/products?per_page=3');
t('evergreen-wc','https://shop.evergreenpublications.in/products.json?limit=3');
t('ratnasagar-catalogue', 'https://www.ratnasagar.com/catalogue.aspx');
t('goyalpub-home', 'https://goyalpublishers.com/');

// APC get categories and count per category
$j = IcsePublisherScraper::http('https://apcbooks.co.in/wp-json/wc/store/v1/products/categories?per_page=100', null, 30);
$d = json_decode($j, true);
if (is_array($d)) { echo "\nAPC categories:\n"; foreach ($d as $c) echo "  {$c['id']} {$c['name']} ({$c['count']}) slug={$c['slug']}\n"; }

// Ratna Sagar catalogue links
$h = t('rs-catalogue', 'https://www.ratnasagar.com/catalogue.aspx');
preg_match_all('#href="([^"]*bookindex\.aspx[^"]*)"#i', $h, $m);
echo "\nRS bookindex: " . implode(' | ', array_slice(array_unique($m[1]),0,15)) . "\n";
