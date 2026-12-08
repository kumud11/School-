<?php
require __DIR__ . '/config/icse_publisher_scraper.php';
$facets = [
 'Pearson Education India','Dorling Kindersley India','Cambridge University Press India','Cambridge University Press India Private Limited',
 'Macmillan Publishers India','Macmillan Education','Bharti Bhawan','Bharati Bhawan Publishers & Distributors','Bharati Bhawan',
 'Sultan Chand','Kalyani Publishers','Viva Books','Kohinoor Publications','Madhubun','Madhubun Educational Books','Saraswati House',
 'New Saraswati House','Arihant Publications','Arihant','Disha Publications','Orient BlackSwan','Orient Longman','Cordova',
 'Evergreen Publications','Full Marks','Goyal Brothers Prakashan','S. Chand','Selina Publishers','Ratna Sagar','Avichal Publishing Company','Oxford University Press India',
];
foreach ($facets as $f) {
    $q = 'publisher:"' . addslashes($f) . '"';
    $j = json_decode(IcsePublisherScraper::http('https://openlibrary.org/search.json?q=' . urlencode($q) . '&fields=title&limit=1', null, 25), true);
    printf("%-48s %d\n", $f, (int)($j['numFound'] ?? 0));
}
