<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 1000): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

// Macmillan ICSE page content — find series names
$j = t('mcn-icse-json', 'https://macmillaneducation.in/wp-json/wp/v2/pages/19896&_fields=content', 3000);
$d = json_decode($j, true);
$html = $d['content']['rendered'] ?? '';
echo "\nrendered len=" . strlen($html) . "\n";
echo substr(preg_replace('/\s+/',' ', strip_tags($html)), 0, 2500) . "\n";

// wp types
t('mcn-types', 'https://macmillaneducation.in/wp-json/wp/v2/types', 1200);
// Madhubun WP REST
t('mb-posts', 'https://madhubunbooks.com/wp-json/wp/v2/posts?per_page=2', 400);
