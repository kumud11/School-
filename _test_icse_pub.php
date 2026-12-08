<?php
require __DIR__ . '/config/board_scraper.php';

echo "=== boards() ===\n";
foreach (BoardScraper::boards() as $code => $b) {
    echo "  $code => {$b['name']}  [{$b['source']}]\n";
}
echo "\nicsePublishers: " . count(BoardScraper::icsePublishers()) . "\n";
echo "summary('icse') classes: " . count(BoardScraper::summary('icse')) . "\n\n";

$cases = [
    ['icse_pub_selina', ['publisher' => 'all', 'class' => 10, 'limit' => 20]],
    ['icse_pub_schand', ['class' => 9, 'subject' => 'English', 'limit' => 10]],
    ['icse_pub_apc', ['class' => '', 'subject' => 'Mathematics', 'limit' => 10]],
    ['icse_pub_evergreen', ['class' => 10, 'limit' => 15]],
    ['icse_pub_fullmarks', ['class' => 10, 'subject' => 'Physics', 'limit' => 10]],
    ['icse_pub_oup', ['class' => 8, 'limit' => 10]],
    ['icse_pub_ratnasagar', ['limit' => 10]],
    ['icse_pub_pearson', ['limit' => 5]],
    ['icse', ['publisher' => 'all', 'class' => 10, 'limit' => 80]],
];
foreach ($cases as [$board, $opts]) {
    $t0 = microtime(true);
    $rows = BoardScraper::scrape($board, $opts);
    $ms = round((microtime(true) - $t0) * 1000);
    printf("\n== %s %s -> %d rows (%d ms)\n", $board, json_encode($opts), count($rows), $ms);
    foreach (array_slice($rows, 0, 3) as $r) {
        printf("   %-9s %-22s %s\n", $r['class_level'] ?: '-', $r['subject'], mb_substr($r['title'], 0, 70));
    }
    // validate row shape for scraped_content
    foreach ($rows as $r) {
        foreach (['source', 'board', 'class_level', 'subject', 'title', 'description', 'url', 'type'] as $k) {
            if (!array_key_exists($k, $r)) { echo "   !! missing $k\n"; break 2; }
        }
        if ($r['url'] === '' || $r['title'] === '') { echo "   !! empty title/url\n"; break; }
        if (mb_strlen($r['title']) > 500) { echo "   !! title too long\n"; break; }
    }
}
