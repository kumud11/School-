<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function ol(string $label, string $q, int $limit = 6): void {
    $url = 'https://openlibrary.org/search.json?q=' . urlencode($q) . '&fields=title,author_name,isbn,publisher,first_publish_year&limit=' . $limit;
    $j = IcsePublisherScraper::http($url, null, 30);
    $d = json_decode($j, true);
    echo "\n== $label (#".( $d['numFound'] ?? 0).")\n";
    foreach (array_slice($d['docs'] ?? [], 0, $limit) as $t) {
        echo "  " . ($t['title'] ?? '?') . ' — ' . implode(',', array_slice((array)$t['author_name'], 0, 1)) . ' [' . implode(',', array_slice((array)$t['publisher'], 0, 2)) . "]\n";
    }
}

ol('OUP India school', 'publisher:"Oxford University Press India"');
ol('CAM India school', 'publisher:"Cambridge University Press India"');
ol('MCM India school', 'publisher:"Macmillan Publishers India"');
ol('PEARSON India', 'publisher:"Pearson Education India"');
ol('Orient Longman school', 'publisher:"Orient Longman" AND (title:english OR title:mathematics OR title:science OR title:history OR title:geography OR title:class)');
ol('Cordova ICSE', 'publisher:"Cordova" AND (title:ICSE OR title:class OR title:English OR title:Science OR title:Mathematics)');
ol('Saraswati', 'publisher:"Saraswati House"');
ol('Viva ICSE', 'publisher:"Viva Books" AND (title:ICSE OR title:class)');
ol('Pearson ICSE', 'publisher:(Pearson) AND title:ICSE');
ol('Cambridge ICSE', 'publisher:(Cambridge) AND title:ICSE');
ol('Frank ICSE', 'publisher:"Frank Brothers"');
ol('Bharati ICSE', 'publisher:"Bharati Bhawan" AND (title:ICSE OR title:class OR title:Maths OR title:Physics)');
