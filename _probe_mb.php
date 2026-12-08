<?php
require __DIR__ . '/config/icse_publisher_scraper.php';

function t(string $label, string $url, ?array $post = null, int $n = 700): string {
    $b = IcsePublisherScraper::http($url, $post, 30);
    printf("\n== %s len=%d\n%s\n", $label, strlen($b), substr(preg_replace('/\s+/',' ',$b), 0, $n));
    return $b;
}

// Madhubun: find AJAX endpoints
$mb = IcsePublisherScraper::http('https://madhubunbooks.com/books-list/ICSE/english', null, 30);
preg_match_all('#(?:url|action)\s*[:=]\s*["\']([^"\']+)["\']#i', $mb, $m);
echo "madhubun url/action: " . implode(' | ', array_slice(array_unique($m[1]),0,25)) . "\n";
preg_match_all('#<script[^>]*src=["\']([^"\']+)["\']#i', $mb, $s);
echo "madhubun scripts: " . implode(' | ', array_slice($s[1],0,15)) . "\n";
// ajax*.php
preg_match_all('#[\w/\.-]*ajax[\w/\.-]*#i', $mb, $a);
echo "ajax hints: " . implode(' | ', array_slice(array_unique($a[0]),0,20)) . "\n";

// Try the page with a key term to see if books appear in raw
echo "\nmadhubun 'New' occurrences: " . substr_count($mb, 'New ');
preg_match_all('#<(h[2-6]|a|div)[^>]*class="[^"]*(product__title|book-title|product-title|title)[^"]*"[^>]*>([^<]{5,120})#i', $mb, $tt);
echo "madhubun titles: " . implode(' | ', array_slice(array_map('trim',$tt[3]),0,10)) . "\n";

// Macmillan: subject page text (skip CSS)
$mcn = IcsePublisherScraper::http('https://macmillaneducation.in/english/', null, 30);
$txt = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<style[\s\S]*?</style>#i','',$mcn)), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
echo "\nmacmillan english text: " . substr($txt, 0, 1500) . "\n";
