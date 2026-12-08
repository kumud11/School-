<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function probe(string $label, string $url, ?array $post = null): string {
    $body = IcsePublisherScraper::http($url, $post, 30);
    printf("\n===== %s  len=%d\n%s\n", $label, strlen($body), substr(preg_replace('/\s+/', ' ', $body), 0, 600));
    return $body;
}

// Cambridge India
probe('cambridge-home', 'https://www.cambridgeindia.org/');
probe('cambridge-search', 'https://www.cambridgeindia.org/search?q=ICSE');
probe('cambridge-icse', 'https://www.cambridgeindia.org/catalogue/icse');
// Macmillan
probe('macmillan-home', 'https://www.macmillaneducation.in/');
probe('macmillan-sitemap', 'https://www.macmillaneducation.in/sitemap.xml');
// Orient Blackswan
probe('obs-home', 'https://orientblackswan.com/');
probe('obs-search', 'https://orientblackswan.com/search?q=ICSE');
// Goyal (Next.js)
$g = probe('goyal-home', 'https://goyalpublishers.com/');
preg_match_all('/href="([^"]*)"/', $g, $m);
$uniq = array_values(array_unique(array_filter($m[1], fn($h) => stripos($h, 'icse') !== false || stripos($h, 'catalogue') !== false || stripos($h, 'book') !== false)));
echo "goyal links: " . implode(' | ', array_slice($uniq, 0, 25)) . "\n";
probe('goyal-nextdata', 'https://goyalpublishers.com/_next/data/');
// Pearson India
probe('pearson-in', 'https://in.pearson.com/');
// Ratna Sagar woocommerce?
probe('rs-woo', 'https://www.ratnasagar.com/wp-json/wc/store/v1/products?per_page=5');
// MTG icse
probe('mtg-icse-search', 'https://mtg.in/?s=ICSE&post_type=product');
