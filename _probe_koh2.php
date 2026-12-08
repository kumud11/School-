<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$k = IcsePublisherScraper::http('https://kohinoorpublications.com/price-list-2025-26/', null, 30);
preg_match_all('#<table[\s\S]*?</table>#i', $k, $tables);
echo "tables: " . count($tables[0]) . "\n";
foreach ($tables[0] as $i => $tb) {
    preg_match_all('#<tr[^>]*>([\s\S]*?)</tr>#i', $tb, $rows);
    echo "table $i rows=" . count($rows[1]) . "\n";
    foreach (array_slice($rows[1], 0, 4) as $r) {
        preg_match_all('#<t[dh][^>]*>([\s\S]*?)</t[dh]>#i', $r, $c);
        echo "   " . implode(' | ', array_map(fn($x)=>IcsePublisherScraper::clean($x), $c[1])) . "\n";
    }
}

// Selina publications listing
$s = IcsePublisherScraper::http('https://selinapublishers.com/online-test/public/publications', null, 30);
$txt = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<(style|script)[\s\S]*?</\1>#i','',$s)), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
echo "\nselina pub text: " . substr($txt, 0, 1500) . "\n";
preg_match_all('#href="([^"]*)"[^>]*>([^<]{5,120})</a>#i', $s, $a, PREG_SET_ORDER);
echo "\nselina pub anchors: " . count($a) . "\n";
foreach (array_slice($a, 0, 20) as $x) echo "  [{$x[1]}] " . IcsePublisherScraper::clean($x[2]) . "\n";
