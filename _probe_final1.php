<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

// Tarun detail page
$d = IcsePublisherScraper::http('https://tarunpublications.com/icse-active-science-&#x2013;-3-p/369', null, 30);
echo "tarun detail len=" . strlen($d) . "\n";
$txt = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<(style|script)[\s\S]*?</\1>#i','',$d)), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
$p = strpos($txt, 'ICSE Active Science');
echo substr($txt, max(0,$p-200), 700) . "\n";
preg_match('#ISBN[^0-9]{0,10}(97[89][\d-]{10,17})#i', $txt, $isbn); echo "isbn: " . ($isbn[1] ?? '-') . "\n";
preg_match_all('#([\d,]+\.\d{2})#', $txt, $pr); echo "prices: " . implode(',', array_slice($pr[1],0,5)) . "\n";

// APC: a few names to check class detection
$prods = json_decode(IcsePublisherScraper::http('https://apcbooks.co.in/wp-json/wc/store/v1/products?per_page=15&page=3&category=45', null, 40), true);
echo "\nAPC sample names:\n";
foreach (array_slice((array)$prods, 0, 15) as $x) echo "  " . $x['name'] . " | class=" . IcsePublisherScraper::detectClass($x['name']) . "\n";
