<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function cards(string $label, string $html): void {
    preg_match_all('#<div class="card-product-item[\s\S]*?</div>\s*</div>#i', $html, $m);
    echo "$label cards=" . count($m[0]) . "\n";
    if (!empty($m[0][0])) echo substr($m[0][0], 0, 700) . "\n";
}

// Selina: page 1 and page 2 (Laravel paginate)
$p1 = IcsePublisherScraper::http('https://selinapublishers.com/online-test/public/publications', null, 30);
cards('selina p1', $p1);
$p2 = IcsePublisherScraper::http('https://selinapublishers.com/online-test/public/publications?page=2', null, 30);
cards('selina p2', $p2);
echo "p1 titles: " . substr_count($p1,'card-product-item') . " | p2 titles: " . substr_count($p2,'card-product-item') . "\n";
// find next page marker
echo "next markers: " . (stripos($p1,'Next Page')!==false?'yes':'no') . "\n";
preg_match('#href="([^"]*page=\d+[^"]*)"#i', $p1, $pg); echo "page link: " . ($pg[1] ?? '-') . "\n";

// OUP school query — test a likely URL that returns only school
foreach ([
  'https://india.oup.com/contentlisting/?s=school&listingType=Subject&numResultsPerPage=30&start=0&page=0&sortfield=relevance',
  'https://india.oup.com/contentlisting/?s=Class+10&listingType=Subject&numResultsPerPage=30&start=0&page=0&sortfield=relevance',
  'https://india.oup.com/contentlisting/?s=ICSE&listingType=Subject&numResultsPerPage=30&start=0&page=0&sortfield=relevance',
] as $u) {
    $h = IcsePublisherScraper::http($u, null, 30);
    preg_match_all('#href="([^"]*/product/[^"]+)"[^>]*>([^<]{3,200})</a>#i', $h, $m, PREG_SET_ORDER);
    echo "\nOUP $u => " . count($m) . " products\n";
    foreach (array_slice($m, 0, 5) as $x) echo "   " . IcsePublisherScraper::clean($x[2]) . "  [{$x[1]}]\n";
}
