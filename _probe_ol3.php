<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$pubs = [
    'Pearson Education' => 'pearson',
    'Cambridge University Press India' => 'cambridge',
    'Cambridge University Press' => 'cambridge2',
    'Macmillan Publishers India' => 'macmillan',
    'Bharti Bhawan' => 'bhartibhawan',
    'Bharati Bhawan' => 'bharatibhawan2',
    'Frank Brothers' => 'frank',
    'Madhubun' => 'madhubun',
    'Saraswati House' => 'saraswati',
    'New Saraswati House' => 'saraswati2',
    'Arihant Publications' => 'arihant',
    'Disha Publications' => 'disha',
    'Kalyani Publishers' => 'kalyani',
    'Sultan Chand' => 'sultan',
    'Viva Books' => 'viva',
    'Orient BlackSwan' => 'obs',
    'Orient Longman' => 'obs2',
    'Cordova' => 'cordova',
    'Tarun Publications' => 'tarun',
    'Dolphin Publishers' => 'dolphin',
    'Goyal Brothers Prakashan' => 'goyal',
    'Selina Publishers' => 'selina',
    'Evergreen Publications' => 'evergreen',
    'Full Marks' => 'fullmarks',
    'Avichal Publishing Company' => 'apc',
    'Ratna Sagar' => 'ratnasagar',
    'Oxford University Press India' => 'oup',
    'S. Chand' => 'schand',
];
foreach ($pubs as $facet => $code) {
    $rows = IcsePublisherScraper::openLibrary($facet, 30, true);
    printf("%-38s => %d rows\n", $facet, count($rows));
    foreach (array_slice($rows, 0, 3) as $r) printf("      %-45s %s\n", mb_substr($r['title'],0,44), $r['class']);
}
