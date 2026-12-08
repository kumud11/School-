<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');

$query = sanitize($_GET['q'] ?? '');
$type = sanitize($_GET['type'] ?? 'all'); // all, video, article, image
$board = sanitize($_GET['board'] ?? '');
$limit = min(20, (int)($_GET['limit'] ?? 10));

if (strlen($query) < 3) {
    echo json_encode(['success' => false, 'error' => 'Please enter at least 3 characters to search.']);
    exit();
}

// Build a board-aware search query
$board_suffix = '';
if ($board && $board !== 'general') {
    $board_suffix = ' ' . $board;
}

$results = [];

// ============================================
// 1. Wikipedia / WikiQuery - articles & images
// ============================================
if ($type === 'all' || $type === 'article' || $type === 'image') {
    try {
        $wiki_url = 'https://en.wikipedia.org/w/api.php?action=opensearch&format=json&search=' . urlencode($query . $board_suffix) . '&limit=' . $limit;
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $wiki_raw = @file_get_contents($wiki_url, false, $ctx);
        if ($wiki_raw) {
            $data = json_decode($wiki_raw, true);
            if (is_array($data) && isset($data[1])) {
                foreach ($data[1] as $i => $title) {
                    $desc = $data[2][$i] ?? '';
                    $link = $data[3][$i] ?? '';
                    $results[] = [
                        'type' => 'article',
                        'title' => $title,
                        'description' => $desc,
                        'url' => $link,
                        'source' => 'Wikipedia',
                        'icon' => 'bi-book'
                    ];
                    // Fetch a thumbnail if available
                    if ($type === 'all' || $type === 'image') {
                        $thumb = getWikiThumbnail($title);
                        if ($thumb) {
                            $results[] = [
                                'type' => 'image',
                                'title' => $title . ' (Image)',
                                'description' => 'Image from Wikipedia',
                                'url' => $thumb,
                                'source' => 'Wikipedia',
                                'icon' => 'bi-image'
                            ];
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {}
}

// ============================================
// 2. OpenStax - free textbooks (articles)
// ============================================
if (($type === 'all' || $type === 'article') && empty($results)) {
    try {
        $openstax_url = 'https://openstax.org/apps/archive/20220601/json/contents?q=' . urlencode($query);
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $os_raw = @file_get_contents($openstax_url, false, $ctx);
        if ($os_raw) {
            $data = json_decode($os_raw, true);
            $items = $data['results']['items'] ?? [];
            foreach (array_slice($items, 0, $limit) as $item) {
                $results[] = [
                    'type' => 'article',
                    'title' => $item['title'] ?? 'Untitled',
                    'description' => $item['abstract'] ?? 'Free textbook content from OpenStax',
                    'url' => 'https://openstax.org' . ($item['path'] ?? $item['href'] ?? ''),
                    'source' => 'OpenStax',
                    'icon' => 'bi-journal-text'
                ];
            }
        }
    } catch (Exception $e) {}
}

// ============================================
// 3. DuckDuckGo Instant Answer (definition/summary)
// ============================================
if ($type === 'all' || $type === 'article') {
    try {
        $ddg_url = 'https://api.duckduckgo.com/?q=' . urlencode($query . $board_suffix) . '&format=json&no_html=1&skip_disambig=1';
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $ddg_raw = @file_get_contents($ddg_url, false, $ctx);
        if ($ddg_raw) {
            $data = json_decode($ddg_raw, true);
            if (isset($data['AbstractText']) && $data['AbstractText']) {
                $results[] = [
                    'type' => 'summary',
                    'title' => $data['Heading'] ?? 'Quick Summary',
                    'description' => substr($data['AbstractText'], 0, 300),
                    'url' => $data['AbstractURL'] ?? 'https://duckduckgo.com/?q=' . urlencode($query),
                    'source' => 'DuckDuckGo',
                    'icon' => 'bi-lightbulb'
                ];
            }
            if (isset($data['RelatedTopics']) && is_array($data['RelatedTopics'])) {
                foreach (array_slice($data['RelatedTopics'], 0, 3) as $topic) {
                    if (isset($topic['Text'])) {
                        $results[] = [
                            'type' => 'article',
                            'title' => is_array($topic['FirstURL']) ? $query : basename(parse_url($topic['Text'], PHP_URL_PATH)),
                            'description' => substr($topic['Text'], 0, 250),
                            'url' => $topic['FirstURL'] ?? '#',
                            'source' => 'DuckDuckGo',
                            'icon' => 'bi-link'
                        ];
                    }
                }
            }
        }
    } catch (Exception $e) {}
}

// ============================================
// 4. YouTube search (videos) - metadata only
// ============================================
if ($type === 'all' || $type === 'video') {
    try {
        $yt_url = 'https://www.youtube.com/results?search_query=' . urlencode($query . ' ' . $board . ' educational');
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $yt_html = @file_get_contents($yt_url, false, $ctx);
        if ($yt_html && preg_match_all('/"videoId":"([^"]+)"/', $yt_html, $matches)) {
            $ids = array_unique($matches[1]);
            foreach (array_slice($ids, 0, $limit) as $vid) {
                $results[] = [
                    'type' => 'video',
                    'title' => 'Educational Video',
                    'description' => 'Watch on YouTube: ' . $query,
                    'url' => 'https://www.youtube.com/watch?v=' . $vid,
                    'embed' => 'https://www.youtube.com/embed/' . $vid,
                    'source' => 'YouTube',
                    'icon' => 'bi-play-circle'
                ];
            }
        }
    } catch (Exception $e) {}
}

// Deduplicate by URL
$seen = [];
$unique = [];
foreach ($results as $r) {
    $key = $r['url'];
    if (!isset($seen[$key])) {
        $seen[$key] = true;
        $unique[] = $r;
    }
}

echo json_encode(['success' => true, 'query' => $query, 'count' => count($unique), 'results' => array_slice($unique, 0, $limit * 3)]);
exit();

function getWikiThumbnail($title) {
    try {
        $url = 'https://en.wikipedia.org/w/api.php?action=query&titles=' . urlencode($title) . '&prop=pageimages&format=json&pithumbsize=400';
        $ctx = stream_context_create(['http' => ['timeout' => 6, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw) {
            $data = json_decode($raw, true);
            $pages = $data['query']['pages'] ?? [];
            foreach ($pages as $p) {
                if (isset($p['thumbnail']['source'])) return $p['thumbnail']['source'];
            }
        }
    } catch (Exception $e) {}
    return null;
}
