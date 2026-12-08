<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, int $n = 500): string {
    $b = IcsePublisherScraper::http($url, null, 35);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

// Pearson India WP?
t('pearson-types', 'https://in.pearson.com/wp-json/wp/v2/types', 900);
t('pearson-products', 'https://in.pearson.com/wp-json/wp/v2/product?per_page=2', 500);
// Pearson school catalogue pages
$h = IcsePublisherScraper::http('https://in.pearson.com/', null, 35);
preg_match_all('#href="([^"]+)"[^>]*>([^<]{2,80})</a>#i', $h, $m, PREG_SET_ORDER);
$links = [];
foreach ($m as $x) if (preg_match('#(school|catalog|series|product|book|icse|curricul)#i', $x[1])) $links[$x[1]] = IcsePublisherScraper::clean($x[2]);
echo "\npearson links (" . count($links) . "):\n";
foreach (array_slice($links, 0, 25, true) as $u=>$tt) echo "  $tt => $u\n";

// Goyal Brothers Prakashan (real ICSE publisher)
foreach (['goyalbrothersprakashan.com','www.goyalbrothersprakashan.com','goyalbrothers.com'] as $h2) {
    t("goyal-$h2", "https://$h2/", 300);
}
