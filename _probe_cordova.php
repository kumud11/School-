<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 700): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

foreach (['/Api/Api/','/Api/Api/swagger/index.html','/Api/Api/api/','/Api/Api/Book','/Api/Api/Books','/Api/Api/product','/Api/Api/Category'] as $p) {
    t('cordova'.$p, 'https://cordova.co.in' . $p, 400);
}

// Madhubun: product cards
$mb = IcsePublisherScraper::http('https://madhubunbooks.com/books-list/ICSE/english', null, 30);
preg_match_all('#<div class="products_show[^>]*>([\s\S]{0,1500}?)</div>#i', $mb, $m);
echo "\nmadhubun product cards: " . count($m[1]) . "\n";
echo substr($m[1][0] ?? '', 0, 800) . "\n";

// product-title anchors
preg_match_all('#href="([^"]*(?:product|book)[^"]*)"[^>]*>([^<]{5,140})</a>#i', $mb, $a, PREG_SET_ORDER);
echo "\nmadhubun anchors with text: " . count($a) . "\n";
foreach (array_slice($a, 0, 15) as $x) echo "  [{$x[1]}] " . IcsePublisherScraper::clean($x[2]) . "\n";
