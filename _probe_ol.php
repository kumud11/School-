<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

$pubs = [
    'Pearson' => ['Pearson Education', 'Pearson', 'Pearson Education India', 'Dorling Kindersley India', 'Longman'],
    'Oxford'  => ['Oxford University Press', 'Oxford University Press India'],
    'Cambridge'=> ['Cambridge University Press', 'Cambridge University Press India'],
    'Macmillan'=> ['Macmillan', 'Macmillan Publishers India', 'Macmillan Education'],
    'Frank'   => ['Frank Brothers', 'Frank Educational Aids'],
    'BhartiBhawan'=> ['Bharti Bhawan', 'Bharati Bhawan', 'Bharti Bhawan Publishers'],
    'Goyal'   => ['Goyal Brothers Prakashan', 'Goyal Publishers'],
    'MTG'     => ['MTG Learning Media'],
    'OrientBlackSwan'=> ['Orient BlackSwan', 'Orient Longman', 'Orient Blackswan'],
    'Cordova' => ['Cordova Publications', 'Cordova'],
    'Viva'    => ['Viva Books', 'Viva Education'],
    'SultanChand'=> ['Sultan Chand', 'Sultan Chand & Sons'],
    'Kalyani' => ['Kalyani Publishers'],
    'RatnaSagar'=> ['Ratna Sagar'],
    'Selina'  => ['Selina Publishers'],
    'SChand'  => ['S. Chand', 'S Chand'],
    'FullMarks'=> ['Full Marks'],
    'Evergreen'=> ['Evergreen Publications'],
    'APC'     => ['Avichal Publishing Company'],
    'Madhubun'=> ['Madhubun', 'Madhubun Educational Books'],
    'EduHub'  => ['EduHub', 'EduHubSchool'],
    'Amrita'  => ['Amrita', 'Amrita Vishwa Vidyapeetham'],
    'Nageen'  => ['Nageen Prakashan'],
    'Arihant' => ['Arihant', 'Arihant Publications'],
    'Disha'   => ['Disha Publications'],
    'Saraswati'=> ['Saraswati House', 'New Saraswati House'],
    'Dolphin' => ['Dolphin Publishers'],
    'Kohinoor'=> ['Kohinoor Publications'],
    'Nitika'  => ['Nitika Prakashan'],
    'Tarun'   => ['Tarun Publications'],
    'Bharati' => ['Bharati Bhawan Publishers & Distributors'],
];
foreach ($pubs as $name => $variants) {
    $total = [];
    foreach ($variants as $v) {
        $q = 'publisher:"' . addslashes($v) . '"';
        $url = 'https://openlibrary.org/search.json?q=' . urlencode($q) . '&fields=title&limit=1';
        $j = IcsePublisherScraper::http($url, null, 25);
        $d = json_decode($j, true);
        $n = (int)($d['numFound'] ?? 0);
        if ($n > 0) $total[$v] = $n;
    }
    printf("%-16s %s\n", $name, $total ? json_encode($total) : 'NONE');
}
