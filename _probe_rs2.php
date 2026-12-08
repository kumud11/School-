<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$h = IcsePublisherScraper::http('https://www.ratnasagar.com/catalogue.aspx', null, 30);
preg_match_all('#bookindex\.aspx\?MainID=([^"&\']+)#i', $h, $m);
$ids = array_values(array_unique($m[1]));
$total = 0; $details = 0;
$sample = [];
foreach ($ids as $id) {
    $p = IcsePublisherScraper::http("https://www.ratnasagar.com/books/bookindex.aspx?MainID=$id", null, 25);
    if ($p === '') continue;
    // series name from the nav heading
    preg_match('#<h1[^>]*>([^<]*)</h1>#i', $p, $h1);
    $series = IcsePublisherScraper::clean($h1[1] ?? '');
    preg_match_all('#href="([^"]*bookdetail[^"]+)"#i', $p, $d);
    $dl = array_values(array_unique(array_map(fn($x)=>html_entity_decode($x, ENT_QUOTES), $d[1])));
    foreach (array_slice($dl, 0, 3) as $dd) {
        $u = 'https://www.ratnasagar.com/books/' . ltrim($dd, '/');
        $u = str_replace('https://www.ratnasagar.com/books/../', 'https://www.ratnasagar.com/', $u);
        $txt = IcsePublisherScraper::http($u, null, 30);
        $t = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($txt), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
        if (preg_match_all('#(97[89]\d{10})\s+(.+?)\s+Rs\s+([\d.,]+)#i', $t, $tm, PREG_SET_ORDER)) {
            $total += count($tm);
            $details++;
            if (count($sample) < 6) $sample[] = "$id/$series => {$tm[0][2]} ({$tm[0][1]}) Rs {$tm[0][3]}";
        }
    }
}
echo "details parsed=$details books=$total\n";
foreach ($sample as $s) echo "  $s\n";
