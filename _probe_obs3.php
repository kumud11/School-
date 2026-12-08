<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$h = IcsePublisherScraper::http('https://orientblackswan.com/Catalogues/SchoolEducation?id=home', null, 35);
echo "len=" . strlen($h) . "\n";
// any ajax/api endpoints?
preg_match_all('#(?:ajax|api|json|\.js)[^"\']{0,80}#i', $h, $m);
$u = array_values(array_unique($m[0]));
echo "ajax hints: " . implode(' | ', array_slice($u, 0, 40)) . "\n\n";

// find <script src>
preg_match_all('#<script[^>]*src=["\']([^"\']+)["\']#i', $h, $s);
echo "scripts: " . implode(' | ', array_slice($s[1], 0, 20)) . "\n\n";

// sitemap
$sm = IcsePublisherScraper::http('https://orientblackswan.com/sitemap.xml', null, 30);
echo "sitemap len=" . strlen($sm) . "\n" . substr($sm, 0, 1200) . "\n";
