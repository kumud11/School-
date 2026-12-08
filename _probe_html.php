<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function inspect(string $label, string $url, string $hintRe): void {
    $h = IcsePublisherScraper::http($url, null, 30);
    echo "\n== $label len=" . strlen($h) . "\n";
    preg_match_all('#href="([^"]{1,120})"#i', $h, $m);
    $u = array_values(array_unique(array_filter($m[1], fn($x)=>preg_match($hintRe, $x))));
    echo "links (" . count($u) . "):\n";
    foreach (array_slice($u, 0, 18) as $x) echo "  $x\n";
}

inspect('macmillan', 'http://macmillaneducation.in/', '#book|product|catalog|icse|series|shop#i');
inspect('cordova',  'https://cordova.co.in/', '#book|product|catalog|icse|series|shop|api#i');
inspect('kohinoor','https://kohinoorpublications.com/', '#book|product|catalog|icse|series|shop#i');
inspect('tarun',    'https://tarunpublications.com/', '#book|product|catalog|icse|series|shop#i');
inspect('madhubun','https://madhubunbooks.com/', '#book|product|catalog|icse|series|shop#i');
