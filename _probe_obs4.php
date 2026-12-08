<?php
require __DIR__ . '/config/icse_publisher_scraper.php';
$sm = IcsePublisherScraper::http('https://orientblackswan.com/sitemap.xml', null, 30);
preg_match_all('#<loc>([^<]+)</loc>#i', $sm, $m);
$locs = $m[1];
echo "total loc=" . count($locs) . "\n";
$books = array_values(array_filter($locs, fn($u)=>preg_match('#(book|isbn|product|title|detail)#i',$u)));
echo "book-ish=" . count($books) . "\n";
foreach (array_slice($books, 0, 25) as $b) echo "  $b\n";
$school = array_values(array_filter($locs, fn($u)=>stripos($u,'school')!==false));
echo "\nschool-ish=" . count($school) . "\n";
foreach (array_slice($school, 0, 25) as $b) echo "  $b\n";
