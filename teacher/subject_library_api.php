<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');

$board_id = isset($_GET['board_id']) ? (int)$_GET['board_id'] : (int)($_SESSION['teacher_session']['board_id'] ?? 0);
$subject_id = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;
$chapter_id = isset($_GET['chapter_id']) ? (int)$_GET['chapter_id'] : 0;
$query = sanitize($_GET['q'] ?? '');
$type = sanitize($_GET['type'] ?? 'all');
$limit = min(20, (int)($_GET['limit'] ?? 10));

if (strlen($query) < 2) {
    echo json_encode(['success' => false, 'error' => 'Please enter at least 2 characters.']);
    exit();
}

$board_code = '';
$board_name = 'General';
if ($board_id > 0) {
    $stmt = $pdo->prepare("SELECT board_code, board_name FROM educational_boards WHERE id = ?");
    $stmt->execute([$board_id]);
    $row = $stmt->fetch();
    if ($row) {
        $board_code = strtolower($row['board_code']);
        $board_name = $row['board_name'];
    }
}

$chapter_name = '';
if ($chapter_id > 0) {
    $stmt = $pdo->prepare("SELECT chapter_name FROM chapters WHERE id = ?");
    $stmt->execute([$chapter_id]);
    $chapter_name = $stmt->fetchColumn() ?: '';
}

$subject_name = '';
if ($subject_id > 0) {
    $stmt = $pdo->prepare("SELECT subject_name FROM subjects WHERE id = ?");
    $stmt->execute([$subject_id]);
    $subject_name = $stmt->fetchColumn() ?: '';
}

$topic = sanitize($_GET['topic'] ?? '');

function kk_fetch($url, $timeout = 15) {
    if (function_exists('curl_version')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        if ($res !== false) return $res;
    }
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'header' => 'User-Agent: Mozilla/5.0']]);
        return @file_get_contents($url, false, $ctx);
    }
    return false;
}

$results = [];
$search = $query;
if ($topic) {
    $search .= ' ' . $topic;
}
if ($board_name && $board_name !== 'General') {
    $search .= ' ' . $board_name;
}
if ($subject_name) {
    $search .= ' ' . $subject_name;
}

$add_result = function($type, $title, $description, $url, $source, $icon = 'bi-link', $board_supported = 'All Boards', $extra = []) use (&$results) {
    $results[] = array_merge([
        'type' => $type,
        'title' => $title,
        'description' => $description,
        'url' => $url,
        'source' => $source,
        'icon' => $icon,
        'board_supported' => $board_supported
    ], $extra);
};

// Wikipedia for notes/articles/books
if ($type === 'all' || $type === 'notes' || $type === 'article' || $type === 'book') {
    $url = 'https://en.wikipedia.org/w/api.php?action=opensearch&format=json&search=' . urlencode($search) . '&limit=' . $limit . '&namespace=0';
    $raw = kk_fetch($url);
    if ($raw) {
        $data = json_decode($raw, true);
        if (is_array($data) && isset($data[1]) && is_array($data[1])) {
            for ($i = 0; $i < min(count($data[1]), $limit); $i++) {
                $title = $data[1][$i];
                $desc = $data[2][$i] ?? '';
                $url = $data[3][$i] ?? '';
                if ($url) {
                    $add_result('article', $title, $desc ?: 'Wikipedia article', $url, 'Wikipedia', 'bi-book', 'All Boards');
                }
            }
        }
    }
}

// DuckDuckGo for notes/summaries
if ($type === 'all' || $type === 'notes' || $type === 'article') {
    $url = 'https://api.duckduckgo.com/?q=' . urlencode($search) . '&format=json&no_html=1&skip_disambig=1';
    $raw = kk_fetch($url);
    if ($raw) {
        $ddg = json_decode($raw, true);
        if (!empty($ddg['AbstractText'])) {
            $add_result('notes', $ddg['Heading'] ?: $query, substr($ddg['AbstractText'], 0, 300), $ddg['AbstractURL'] ?: 'https://duckduckgo.com/?q=' . urlencode($query), 'DuckDuckGo', 'bi-lightbulb', 'All Boards');
        }
        if (!empty($ddg['RelatedTopics']) && is_array($ddg['RelatedTopics'])) {
            foreach (array_slice($ddg['RelatedTopics'], 0, 5) as $rt) {
                if (isset($rt['Text']) && !empty($rt['FirstURL'])) {
                    $title = is_string($rt['FirstURL']) ? ucwords(basename(parse_url($rt['Text'], PHP_URL_PATH))) : $query;
                    $add_result('article', $title, substr($rt['Text'], 0, 200), $rt['FirstURL'], 'DuckDuckGo', 'bi-link', 'All Boards');
                }
            }
        }
    }
}

// YouTube for videos
if ($type === 'all' || $type === 'video') {
    $url = 'https://www.youtube.com/results?search_query=' . urlencode($search . ' educational');
    $raw = kk_fetch($url);
    if ($raw && preg_match_all('/"videoId":"([^"]+)"/', $raw, $matches)) {
        $ids = array_unique($matches[1]);
        foreach (array_slice($ids, 0, $limit) as $vid) {
            $add_result('video', $subject_name ? "$subject_name - $chapter_name" : ($chapter_name ?: $query), 'Educational video from YouTube', 'https://www.youtube.com/watch?v=' . $vid, 'YouTube', 'bi-play-circle', 'All Boards', ['embed' => 'https://www.youtube.com/embed/' . $vid]);
        }
    }
}

// Internet Archive for books/notes
if ($type === 'all' || $type === 'notes' || $type === 'book') {
    $url = 'https://archive.org/advancedsearch.php?q=' . urlencode($search . ' education textbook') . '&fl%5B%5D=identifier,title,description,year&rows=' . $limit . '&output=json';
    $raw = kk_fetch($url);
    if ($raw) {
        $ia = json_decode($raw, true);
        $docs = $ia['response']['docs'] ?? [];
        foreach (array_slice($docs, 0, $limit) as $doc) {
            $add_result('book', $doc['title'] ?? 'Untitled', substr($doc['description'] ?? 'Free educational book from Internet Archive', 0, 200), 'https://archive.org/details/' . ($doc['identifier'] ?? ''), 'Internet Archive', 'bi-book', 'All Boards');
        }
    }
}

// CBSE NCERT sources for notes
if ($type === 'all' || $type === 'notes') {
    if ($board_code === 'cbse' || empty($board_code)) {
        $ncert_url = 'https://www.examfear.com/search.php?q=' . urlencode($query . ' ncert');
        $raw = kk_fetch($ncert_url);
        if ($raw && preg_match_all('/href="\/question\/(\d+)-([^"]+)"/', $raw, $m)) {
            foreach (array_slice($m[2], 0, 5) as $idx => $slug) {
                $title = str_replace(['-', '_'], ' ', $slug);
                $add_result('notes', ucwords($title) . ' - NCERT Solution', 'NCERT solution and notes from ExamFear', 'https://www.examfear.com/question/' . $m[1][$idx] . '-' . $slug, 'ExamFear', 'bi-journal-check', 'CBSE');
            }
        }
    }
}

// Deduplicate
$seen = [];
$unique = [];
foreach ($results as $r) {
    $key = $r['url'];
    if (!isset($seen[$key])) {
        $seen[$key] = true;
        $unique[] = $r;
    }
}

// Fallback if no results
if (empty($unique)) {
    $unique[] = [
        'type' => 'article',
        'title' => ucwords($query) . ' - Wikipedia',
        'description' => 'Search Wikipedia for ' . $query,
        'url' => 'https://en.wikipedia.org/wiki/Special:Search?search=' . urlencode($query),
        'source' => 'Wikipedia',
        'icon' => 'bi-book',
        'board_supported' => 'All Boards'
    ];
    $unique[] = [
        'type' => 'article',
        'title' => ucwords($query) . ' - Google Search',
        'description' => 'Search Google for ' . $query,
        'url' => 'https://www.google.com/search?q=' . urlencode($query),
        'source' => 'Google',
        'icon' => 'bi-link',
        'board_supported' => 'All Boards'
    ];
}

logActivity($_SESSION['user_id'], "Subject Library web import: $query ($board_name, $type)", 'teacher/subject_library_api.php');

echo json_encode([
    'success' => true,
    'query' => $query,
    'topic' => $topic,
    'board' => $board_name,
    'subject' => $subject_name,
    'chapter' => $chapter_name,
    'count' => count($unique),
    'results' => array_slice($unique, 0, $limit * 2)
]);
exit();
