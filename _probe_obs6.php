<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$d = IcsePublisherScraper::http('https://www.orientblackswan.com/details?obsin=1', null, 30);
// find title, class, subject, isbn
$txt = preg_replace('/\s+/',' ', html_entity_decode(strip_tags($d), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
foreach (['class','isbn','subject','pages','price','by','author','for'] as $k) {
    $pos = stripos($txt, $k);
    if ($pos !== false) echo "$k @ $pos: " . substr($txt, max(0,$pos-40), 140) . "\n";
}
// Find any title in <h1/h2> or the og:title
preg_match('#<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)#i', $d, $og); echo "\nog:title=" . ($og[1] ?? '') . "\n";
preg_match_all('#<h[12][^>]*>([^<]{3,150})</h[12]>#i', $d, $hh); echo "h: " . implode(' | ', array_map(fn($x)=>trim($x), array_slice($hh[1],0,6))) . "\n";

// check a specific known school book "New Gul Mohar" by orient blackswan on the site? 
// search via POST
$h = IcsePublisherScraper::http('https://orientblackswan.com/Catalogues/SchoolEducation?id=home', null, 30);
preg_match('/name="__VIEWSTATE"[^>]*value="([^"]*)"/i', $h, $vs);
preg_match('/name="__VIEWSTATEGENERATOR"[^>]*value="([^"]*)"/i', $h, $vsg);
preg_match('/name="__EVENTVALIDATION"[^>]*value="([^"]*)"/i', $h, $ev);
preg_match('/name="([^"]*txt[^"]*)"[^>]*/i', $h, $srch);
preg_match_all('#<input[^>]*name="([^"]+)"[^>]*>#i', $h, $all);
echo "\nall input names: " . implode(', ', array_unique($all[1])) . "\n";
