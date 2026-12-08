<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, ?array $post = null, int $n = 1200): string {
    $b = IcsePublisherScraper::http($url, $post, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

t('mb-booklist', 'https://madhubunbooks.com/ajax/book-list');
t('mb-booklist-post', 'https://madhubunbooks.com/ajax/book-list', ['board'=>'ICSE','category'=>'english']);
t('mb-custom', 'https://madhubunbooks.com/js/custom.js', null, 3000);
