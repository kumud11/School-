<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url): string {
    $b = IcsePublisherScraper::http($url, null, 30);
    printf("\n== %s (%s) len=%d\n%s\n", $label, $url, strlen($b), substr(preg_replace('/\s+/',' ',$b),0,260));
    return $b;
}

t('sultan-home', 'https://sultanchandandsons.com/');
t('sultan-wc',   'https://sultanchandandsons.com/wp-json/wc/store/v1/products?per_page=3');
t('sultan-search','https://sultanchandandsons.com/wp-json/wc/store/v1/products?per_page=3&search=ICSE');
t('macmillan-home', 'http://macmillaneducation.in/');
t('viva-woo',    'https://vivaeducation.com/wp-json/wc/store/v1/products?per_page=3');
t('viva-home',   'https://vivaeducation.com/');
t('cordova-home','https://cordova.co.in/');
t('cordova-wc',  'https://cordova.co.in/wp-json/wc/store/v1/products?per_page=3&search=ICSE');
t('sheth-home',  'https://shethpublishers.com/');
t('sheth-wc',    'https://shethpublishers.com/wp-json/wc/store/v1/products?per_page=3&search=ICSE');
t('kalyani-home','https://kalyani.com/');
t('kohinoor-home','https://kohinoorpublications.com/');
t('tarun-home',  'https://tarunpublications.com/');
t('madhubun-home','https://madhubunbooks.com/');
t('madhubun-wc','https://madhubunbooks.com/wp-json/wc/store/v1/products?per_page=3&search=ICSE');
