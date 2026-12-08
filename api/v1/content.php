<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

set_time_limit(60);
ini_set('default_socket_timeout', 8);

require_once __DIR__ . '/../../config/database.php';

// Simple API key check (optional for public reads, required for write)
$auth_header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$api_key = '';
if (stripos($auth_header, 'Bearer ') === 0) {
    $api_key = trim(substr($auth_header, 7));
}

// Parse request path for RESTful routing
$request_uri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($request_uri, PHP_URL_PATH);
$segments = array_values(array_filter(explode('/', $path)));

// Expected: /api/v1/content/class/{class_id}/subject/{subject_id}/chapter/{chapter_id}
$class_id = 0;
$subject_id = 0;
$chapter_id = 0;

// Find our segments
$found_content = false;
foreach ($segments as $i => $seg) {
    if ($seg === 'content' && isset($segments[$i+1]) && $segments[$i+1] === 'class') {
        $class_id = isset($segments[$i+2]) ? (int)$segments[$i+2] : 0;
        if (isset($segments[$i+3]) && $segments[$i+3] === 'subject') {
            $subject_id = isset($segments[$i+4]) ? (int)$segments[$i+4] : 0;
            if (isset($segments[$i+5]) && $segments[$i+5] === 'chapter') {
                $chapter_id = isset($segments[$i+6]) ? (int)$segments[$i+6] : 0;
            }
        }
        $found_content = true;
        break;
    }
}

// Fallback to query params
if (!$found_content) {
    $class_id = isset($_GET['class']) ? (int)$_GET['class'] : 0;
    $subject_id = isset($_GET['subject']) ? (int)$_GET['subject'] : 0;
    $chapter_id = isset($_GET['chapter']) ? (int)$_GET['chapter'] : 0;
}

// Query parameters
$language = sanitize($_GET['language'] ?? 'english');
$type = sanitize($_GET['type'] ?? '');
$board = sanitize($_GET['board'] ?? '');
$search = sanitize($_GET['q'] ?? '');
$topic = sanitize($_GET['topic'] ?? '');
$limit = min(30, (int)($_GET['limit'] ?? 15));

$results = [];
$errors = [];

// Get class/subject/chapter info from DB
$class_name = '';
$subject_name = '';
$chapter_name = '';

try {
    if ($class_id) {
        $stmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = ?");
        $stmt->execute([$class_id]);
        $class_name = $stmt->fetchColumn() ?: '';
    }

    if ($subject_id) {
        $stmt = $pdo->prepare("SELECT subject_name FROM subjects WHERE id = ?");
        $stmt->execute([$subject_id]);
        $subject_name = $stmt->fetchColumn() ?: '';
    }

    if ($chapter_id) {
        $stmt = $pdo->prepare("SELECT chapter_name FROM chapters WHERE id = ?");
        $stmt->execute([$chapter_id]);
        $chapter_name = $stmt->fetchColumn() ?: '';
    }
} catch (Exception $e) {
    $errors[] = 'Database lookup failed';
}

// Build search query
$search_query = $search;
if ($topic) {
    $search_query .= ' ' . $topic;
}
if (!$search_query) {
    $parts = array_filter([$chapter_name, $subject_name, $class_name]);
    $search_query = implode(' ', $parts);
}
if ($board && $board !== 'general') {
    $search_query .= ' ' . $board;
}

// ============================================
// 1. LOCAL DATABASE CONTENT
// ============================================
try {
    $local_query = "
        SELECT c.*, cl.class_name, s.subject_name, ch.chapter_name
        FROM content c
        JOIN classes cl ON c.class_id = cl.id
        LEFT JOIN subjects s ON c.subject_id = s.id
        LEFT JOIN chapters ch ON c.chapter_id = ch.id
        WHERE 1=1
    ";
    $local_params = [];

    if ($class_id) { $local_query .= " AND c.class_id = ?"; $local_params[] = $class_id; }
    if ($subject_id) { $local_query .= " AND c.subject_id = ?"; $local_params[] = $subject_id; }
    if ($chapter_id) { $local_query .= " AND c.chapter_id = ?"; $local_params[] = $chapter_id; }
    if ($type && $type !== 'all') { $local_query .= " AND c.file_type = ?"; $local_params[] = $type; }
    if ($search) { $local_query .= " AND (c.title LIKE ? OR c.description LIKE ?)"; $local_params[] = "%$search%"; $local_params[] = "%$search%"; }

    $local_query .= " ORDER BY c.created_at DESC LIMIT 20";
    $stmt = $pdo->prepare($local_query);
    $stmt->execute($local_params);
    $local_content = $stmt->fetchAll();

    foreach ($local_content as $item) {
        $results[] = [
            'type' => $item['file_type'],
            'title' => $item['title'],
            'description' => $item['description'] ?: '',
            'url' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/LAN/' . $item['file_path'],
            'source' => 'Local',
            'class' => $item['class_name'],
            'subject' => $item['subject_name'],
            'chapter' => $item['chapter_name'],
            'views' => (int)$item['access_count']
        ];
    }
} catch (Exception $e) {
    $errors[] = 'Local content fetch failed';
}

// If no search query and no local results, return early
if (empty($search_query) && empty($results)) {
    echo json_encode([
        'success' => false,
        'error' => 'Missing search query. Please enter a topic to search.',
        'local_count' => count($results)
    ]);
    exit();
}

// ============================================
// 2. WIKIPEDIA / WIKIMEDIA (articles + images)
// ============================================
if ($type === 'all' || $type === 'article' || $type === 'image' || !$type) {
    try {
        $wiki_query = urlencode($search_query . ' ' . $language);
        $wiki_url = "https://en.wikipedia.org/w/api.php?action=opensearch&format=json&search=$wiki_query&limit=$limit";
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $wiki_raw = @file_get_contents($wiki_url, false, $ctx);
        if ($wiki_raw) {
            $data = json_decode($wiki_raw, true);
            if (is_array($data) && isset($data[1])) {
                foreach ($data[1] as $i => $title) {
                    $desc = $data[2][$i] ?? '';
                    $link = $data[3][$i] ?? '';
                    if ($type === 'all' || $type === 'article') {
                        $results[] = [
                            'type' => 'article',
                            'title' => $title,
                            'description' => $desc,
                            'url' => $link,
                            'source' => 'Wikipedia',
                            'language' => $language
                        ];
                    }
                    if (($type === 'all' || $type === 'image') && $title) {
                        $thumb = getWikiImage($title);
                        if ($thumb) {
                            $results[] = [
                                'type' => 'image',
                                'title' => $title . ' - Image',
                                'description' => 'Image from Wikipedia',
                                'url' => $thumb,
                                'source' => 'Wikimedia Commons',
                                'language' => $language
                            ];
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        $errors[] = 'Wikipedia fetch failed';
    }
}

// ============================================
// 3. DUCKDUCKGO INSTANT ANSWERS
// ============================================
if ($type === 'all' || $type === 'article' || !$type) {
    try {
        $ddg_url = 'https://api.duckduckgo.com/?q=' . urlencode($search_query) . '&format=json&no_html=1&skip_disambig=1';
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $ddg_raw = @file_get_contents($ddg_url, false, $ctx);
        if ($ddg_raw) {
            $data = json_decode($ddg_raw, true);
            if (isset($data['AbstractText']) && $data['AbstractText']) {
                $results[] = [
                    'type' => 'summary',
                    'title' => $data['Heading'] ?? 'Quick Summary',
                    'description' => substr($data['AbstractText'], 0, 500),
                    'url' => $data['AbstractURL'] ?? 'https://duckduckgo.com/?q=' . urlencode($search_query),
                    'source' => 'DuckDuckGo',
                    'language' => $language
                ];
            }
            if (isset($data['RelatedTopics']) && is_array($data['RelatedTopics'])) {
                foreach (array_slice($data['RelatedTopics'], 0, 5) as $topic) {
                    if (isset($topic['Text']) && isset($topic['FirstURL'])) {
                        $results[] = [
                            'type' => 'article',
                            'title' => basename(parse_url($topic['Text'], PHP_URL_PATH)) ?: $topic['FirstURL'],
                            'description' => substr($topic['Text'], 0, 250),
                            'url' => $topic['FirstURL'],
                            'source' => 'DuckDuckGo',
                            'language' => $language
                        ];
                    }
                }
            }
        }
    } catch (Exception $e) {
        $errors[] = 'DuckDuckGo fetch failed';
    }
}

// ============================================
// 4. YOUTUBE EDUCATIONAL VIDEOS
// ============================================
if ($type === 'all' || $type === 'video' || !$type) {
    try {
        $yt_query = urlencode($search_query . ' ' . $board . ' educational');
        $yt_url = "https://www.youtube.com/results?search_query=$yt_query";
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: Mozilla/5.0']]);
        $yt_html = @file_get_contents($yt_url, false, $ctx);
        if ($yt_html && preg_match_all('/"videoId":"([^"]+)"/', $yt_html, $matches)) {
            $ids = array_unique($matches[1]);
            foreach (array_slice($ids, 0, ($type === 'video' ? $limit : 3)) as $vid) {
                $results[] = [
                    'type' => 'video',
                    'title' => 'Educational Video - ' . $search_query,
                    'description' => 'YouTube video for ' . $search_query,
                    'url' => 'https://www.youtube.com/watch?v=' . $vid,
                    'embed' => 'https://www.youtube.com/embed/' . $vid,
                    'source' => 'YouTube',
                    'duration' => '',
                    'language' => $language
                ];
            }
        }
    } catch (Exception $e) {
        $errors[] = 'YouTube fetch failed';
    }
}

// ============================================
// 5. BOARD-SPECIFIC TEXTBOOK RESOURCES
// ============================================
if ($type === 'all' || $type === 'pdf' || $type === 'article' || !$type) {
    try {
        $board_results = getBoardResources($board, $class_id, $subject_id, $chapter_id, $language, $type);
        foreach ($board_results as $res) {
            $results[] = $res;
        }
    } catch (Exception $e) {
        $errors[] = 'Board resources failed';
    }
}

// ============================================
// 6. NCERT / GOVERNMENT EDUCATIONAL RESOURCES
// ============================================
if ($type === 'all' || $type === 'pdf' || $type === 'article' || !$type) {
    try {
        $ncert_results = getNcertResources($class_id, $subject_id, $chapter_id, $board, $type);
        foreach ($ncert_results as $res) {
            $results[] = $res;
        }
    } catch (Exception $e) {
        $errors[] = 'NCERT resources failed';
    }
}

// ============================================
// 7. OPENSTAX FREE TEXTBOOKS
// ============================================
if ($type === 'all' || $type === 'article' || $type === 'pdf' || !$type) {
    try {
        $os_url = 'https://openstax.org/apps/archive/20220601/json/contents?q=' . urlencode($search_query);
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $os_raw = @file_get_contents($os_url, false, $ctx);
        if ($os_raw) {
            $data = json_decode($os_raw, true);
            $items = $data['results']['items'] ?? [];
            foreach (array_slice($items, 0, ($type === 'pdf' || $type === 'article' ? $limit : 3)) as $item) {
                $results[] = [
                    'type' => 'article',
                    'title' => $item['title'] ?? 'OpenStax Resource',
                    'description' => $item['abstract'] ?? 'Free textbook content from OpenStax',
                    'url' => 'https://openstax.org' . ($item['path'] ?? $item['href'] ?? ''),
                    'source' => 'OpenStax',
                    'language' => $language
                ];
            }
        }
    } catch (Exception $e) {
        $errors[] = 'OpenStax fetch failed';
    }
}

// ============================================
// 8. GOOGLE BOOKS / ACADEMIC PAPERS
// ============================================
if ($type === 'all' || $type === 'pdf' || $type === 'article' || !$type) {
    try {
        $gb_url = 'https://www.googleapis.com/books/v1/volumes?q=' . urlencode($search_query) . '&maxResults=' . min(5, $limit) . '&printType=books';
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $gb_raw = @file_get_contents($gb_url, false, $ctx);
        if ($gb_raw) {
            $data = json_decode($gb_raw, true);
            $items = $data['items'] ?? [];
            foreach ($items as $item) {
                $info = $item['volumeInfo'] ?? [];
                $results[] = [
                    'type' => 'article',
                    'title' => $info['title'] ?? 'Book',
                    'description' => ($info['description'] ?? '') . ' by ' . implode(', ', $info['authors'] ?? []),
                    'url' => $info['infoLink'] ?? '',
                    'source' => 'Google Books',
                    'language' => $language,
                    'preview' => $info['imageLinks']['thumbnail'] ?? ''
                ];
            }
        }
    } catch (Exception $e) {
        $errors[] = 'Google Books fetch failed';
    }
}

// Deduplicate by URL
$seen = [];
$unique = [];
foreach ($results as $r) {
    $key = ($r['url'] ?? '') . '|' . ($r['type'] ?? '');
    if (!isset($seen[$key])) {
        $seen[$key] = true;
        $unique[] = $r;
    }
}

// Build response
$response = [
    'success' => true,
    'query' => $search_query,
    'topic' => $topic,
    'class_id' => $class_id,
    'class_name' => $class_name,
    'subject_id' => $subject_id,
    'subject_name' => $subject_name,
    'chapter_id' => $chapter_id,
    'chapter_name' => $chapter_name,
    'board' => $board ?: 'general',
    'language' => $language,
    'count' => count($unique),
    'resources' => array_slice($unique, 0, $limit * 2)
];

if (!empty($errors) && empty($unique)) {
    $response['success'] = false;
    $response['error'] = 'External sources unavailable. ' . implode(', ', $errors);
} elseif (!empty($errors)) {
    $response['warnings'] = $errors;
}

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit();