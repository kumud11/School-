<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 900): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

t('apc-school-page', 'https://apcbooks.co.in/school-books/');

$mb = IcsePublisherScraper::http('https://madhubunbooks.com/books-list/ICSE/english', null, 30);
preg_match_all('#href="([^"]*(?:book-details|book_details|bookdetail|detail|/book/)[^"]*)"#i', $mb, $m);
echo "\nmadhubun detail-ish: " . implode(' | ', array_slice(array_unique($m[1]),0,15)) . "\n";
preg_match_all('#<h[3-6][^>]*>([^<]{4,120})</h[3-6]>#i', $mb, $h);
echo "madhubun headings: " . implode(' | ', array_slice(array_map('trim',$h[1]),0,25)) . "\n";

// OCR / print catalogue PDF
t('obs-print', 'https://www.orientblackswan.com/Catalogues/SchoolEducation?id=home', 400);
