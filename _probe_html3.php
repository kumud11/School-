<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 800): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

t('cordova-config', 'https://cordova.co.in/config.js', 1500);
t('macmillan-english', 'https://macmillaneducation.in/english/', 1500);

$mb = t('madhubun-icse-english', 'https://madhubunbooks.com/books-list/ICSE/english', 600);
preg_match_all('#href="([^"]*(?:book-detail|bookdetail|/book/|books/)[^"]*)"#i', $mb, $m);
echo "\nmadhubun detail links: " . implode(' | ', array_slice(array_unique($m[1]),0,15)) . "\n";
// Look for product card markup
preg_match_all('#class="([^"]*book[^"]*)"#i', $mb, $c);
echo "classes: " . implode(' | ', array_slice(array_unique($c[1]),0,20)) . "\n";
