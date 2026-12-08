<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function try_get(string $label, string $url, ?array $post = null): void {
    $body = IcsePublisherScraper::http($url, $post, 25);
    printf("%-28s len=%-7d head=%s\n", $label, strlen($body), substr(preg_replace('/\s+/', ' ', $body), 0, 120));
}

$tests = [
    ['pearson-store',   'https://pearsonbookstore.in/wp-json/wc/store/v1/products?per_page=5&search=ICSE'],
    ['pearson-store2',  'https://pearsonbookstore.in/?s=ICSE'],
    ['inpearson-wc',    'https://in.pearson.com/wp-json/wc/store/v1/products?per_page=5'],
    ['goyal-wc',        'https://goyalpublishers.com/wp-json/wc/store/v1/products?per_page=5&search=ICSE'],
    ['goyal-home',      'https://goyalpublishers.com/'],
    ['goyal-catalogue', 'https://goyalpublishers.com/?s=ICSE&post_type=product'],
    ['frank-wc',        'https://frankedu.com/wp-json/wc/store/v1/products?per_page=5&search=ICSE'],
    ['frank-home',      'https://frankedu.com/'],
    ['bhartibhawan',    'https://www.bhartibhawan.in/'],
    ['bhartibhawan-wc', 'https://www.bhartibhawan.in/wp-json/wc/store/v1/products?per_page=5'],
    ['mtg-shopify',     'https://mtg.in/collections/all/products.json?limit=5'],
    ['mtg-home',        'https://mtg.in/'],
    ['orientblackswan', 'https://orientblackswan.com/'],
    ['macmillan',       'https://www.macmillaneducation.in/'],
    ['cambridge',       'https://www.cambridgeindia.org/'],
    ['cambridge-store', 'https://www.cambridgeindia.org/wp-json/wc/store/v1/products?per_page=5'],
    ['ratnasagar-shop', 'https://www.ratnasagar.com/products.json?limit=5'],
    ['schand-home',     'https://www.schandpublishing.com/'],
    ['sultan',          'https://www.sultanchandandsons.com/'],
    ['sultan-wc',       'https://www.sultanchandandsons.com/wp-json/wc/store/v1/products?per_page=5&search=ICSE'],
    ['kohinoor',        'https://kohinoorpublishers.com/'],
    ['dolphin',         'https://dolphinpublishers.com/'],
    ['nitika',          'https://nitikaprakashan.com/'],
    ['cordova',         'https://cordovapublications.com/'],
    ['cordova-wc',      'https://cordovapublications.com/wp-json/wc/store/v1/products?per_page=5&search=ICSE'],
    ['viva',            'https://vivadigital.com/'],
    ['viva-wc',         'https://vivadigital.com/wp-json/wc/store/v1/products?per_page=5'],
    ['sheth-publicati', 'https://www.shethpublishers.com/'],
    ['kalyani',         'https://www.kalyanipublishers.com/'],
    ['amazon',          'https://www.amazon.in/'],
];
foreach ($tests as [$l, $u]) try_get($l, $u);
