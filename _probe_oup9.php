<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$subs = ['14397'=>'ELT','15136'=>'Languages','14398'=>'Mathematics','14399'=>'Science','14400'=>'Social Science','14405'=>'Pre-Primary','14394'=>'Atlas'];
foreach ($subs as $id => $name) {
    $prods = json_decode(IcsePublisherScraper::http("https://india.oup.com/wp-json/wp/v2/product?per_page=100&product_cat=$id", null, 45), true);
    echo "\n== $name ($id) => " . (is_array($prods) ? count($prods) : 'err') . "\n";
    foreach (array_slice((array)$prods, 0, 8) as $p) {
        echo "   " . ($p['title']['rendered'] ?? '?') . "  [" . $p['slug'] . "]\n";
    }
}
