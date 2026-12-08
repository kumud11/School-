<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

// Find asp.net endpoints in OBS catalogue page
$h = IcsePublisherScraper::http('https://orientblackswan.com/Catalogues/SchoolEducation?id=home', null, 35);
preg_match_all('#<form[^>]*>#i', $h, $f); echo "forms: " . implode(' | ', array_slice($f[0],0,3)) . "\n";
preg_match_all('#name="([^"]+)"[^>]*value="([^"]*)"#i', $h, $inp, PREG_SET_ORDER);
echo "inputs: "; $n=0; foreach ($inp as $i){ if($n++<25) echo $i[1].'='.substr($i[2],0,20).' | '; } echo "\n";
preg_match_all('#(https?://[^"\']*\.aspx[^"\']*)#i', $h, $a); echo "aspx: " . implode(' | ', array_slice(array_unique($a[1]),0,15)) . "\n";

// Childrens / school book listing page with id param
$s = IcsePublisherScraper::http('https://orientblackswan.com/Catalogues/SchoolEducation/books?id=1&sid=0&pid=0', null, 30);
echo "\nschool books id=1 len=" . strlen($s) . "\n";
preg_match_all('#href="(details\?obsin=\d+)"[^>]*>([^<]{0,80})#i', $s, $m, PREG_SET_ORDER);
echo "detail+title pairs on that page: " . count($m) . "\n";
foreach (array_slice($m,0,10) as $x) echo "  {$x[1]} => " . IcsePublisherScraper::clean($x[2]) . "\n";

// single detail page
$d = IcsePublisherScraper::http('https://www.orientblackswan.com/details?obsin=1', null, 30);
echo "\ndetail obsin=1 len=" . strlen($d) . "\n";
echo substr(preg_replace('/\s+/',' ', strip_tags($d)), 0, 900) . "\n";
