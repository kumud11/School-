<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function probe(string $label, string $url): string {
    $body = IcsePublisherScraper::http($url, null, 30);
    printf("\n===== %s  len=%d\n%s\n", $label, strlen($body), substr(preg_replace('/\s+/', ' ', $body), 0, 700));
    return $body;
}

probe('mtg-woo-icse', 'https://mtg.in/wp-json/wc/store/v1/products?per_page=5&search=ICSE');
probe('mtg-woo-all',  'https://mtg.in/wp-json/wc/store/v1/products?per_page=5');
probe('mtg-sitemap',  'https://mtg.in/product-sitemap.xml');
probe('obs-woo',      'https://orientblackswan.com/wp-json/wc/store/v1/products?per_page=5&search=ICSE');
probe('obs-search2',  'https://orientblackswan.com/?s=ICSE&post_type=product');
probe('obs-icse',     'https://orientblackswan.com/icse/');

// Inspect orient blackswan product links on search
$s = IcsePublisherScraper::http('https://orientblackswan.com/?s=ICSE&post_type=product', null, 30);
preg_match_all('#href="([^"]*)"#i', $s, $m);
$u = array_values(array_unique(array_filter($m[1], fn($h)=>stripos($h,'product')!==false||stripos($h,'book')!==false)));
echo "\nOBS links: " . implode(' | ', array_slice($u,0,30)) . "\n";

// MTG product links
$s = IcsePublisherScraper::http('https://mtg.in/?s=ICSE&post_type=product', null, 30);
preg_match_all('#href="([^"]*)"#i', $s, $m);
$u = array_values(array_unique(array_filter($m[1], fn($h)=>stripos($h,'/product')!==false)));
echo "\nMTG product links: " . implode(' | ', array_slice($u,0,30)) . "\n";
