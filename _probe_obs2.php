<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function probe(string $label, string $url): string {
    $b = IcsePublisherScraper::http($url, null, 35);
    printf("\n===== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, 800));
    return $b;
}

$h = probe('obs-school', 'https://orientblackswan.com/Catalogues/SchoolEducation?id=home');
preg_match_all('#href="([^"]*)"#i', $h, $m);
$u = array_values(array_unique(array_filter($m[1], fn($x)=>stripos($x,'School')!==false || stripos($x,'ICSE')!==false || stripos($x,'books?id')!==false)));
echo "\nOBS school links (" . count($u) . "):\n";
foreach (array_slice($u,0,50) as $x) echo "  $x\n";

// Look for book listing markup / product detail links on the school page
preg_match_all('#href="([^"]*(?:bookdetails|bookdetail|/book/|/isbn/|BookDetails)[^"]*)"#i', $h, $mm);
echo "\nOBS detail-ish links: " . implode(' | ', array_slice(array_unique($mm[1]),0,20)) . "\n";
