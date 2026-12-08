<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

// MTG: sweep pages, count ICSE titles and class coverage
$icse = 0; $total = 0; $examples = [];
for ($page = 1; $page <= 6; $page++) {
    $j = IcsePublisherScraper::http("https://mtg.in/wp-json/wc/store/v1/products?per_page=100&page=$page&orderby=title&order=asc", null, 40);
    $arr = json_decode($j, true);
    if (!is_array($arr) || !$arr) break;
    $total += count($arr);
    foreach ($arr as $p) {
        $title = $p['name'] ?? '';
        $cats = implode(',', array_map(fn($c)=>$c['name'], $p['categories'] ?? []));
        if (stripos($title,'ICSE') !== false || stripos($cats,'ICSE') !== false) {
            $icse++;
            if (count($examples) < 8) $examples[] = "$title  [$cats]";
        }
    }
}
echo "MTG total=$total icse=$icse\n";
foreach ($examples as $e) echo "  $e\n";

// MTG: does searching "ICSE" give 0? try url variants
foreach (['ICSE','icse','Class 10','Class 9'] as $q) {
    $j = IcsePublisherScraper::http('https://mtg.in/wp-json/wc/store/v1/products?per_page=1&search=' . urlencode($q), null, 30);
    $d = json_decode($j, true);
    echo "MTG search '$q' => " . (is_array($d) ? count($d) : 'err') . "\n";
}
