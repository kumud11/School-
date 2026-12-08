<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');

$action = sanitize($_GET['action'] ?? $_POST['action'] ?? 'search');

function kk_http_get($url, $timeout = 10) {
    if (function_exists('curl_version')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => 'KK-Guru-LMS/1.0',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2
        ]);
        $res = curl_exec($ch);
        if ($res !== false) { curl_close($ch); return $res; }
        $err = curl_error($ch);
        curl_close($ch);
        error_log('AI Tutor cURL error: ' . $err . ' for URL: ' . $url);
    }
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'header' => 'User-Agent: KK-Guru-LMS/1.0']]);
        $res = @file_get_contents($url, false, $ctx);
        if ($res !== false) return $res;
    }
    return false;
}

// Search the web for teaching content using Wikipedia public API (no key required)
if ($action === 'search') {
    $query = sanitize($_GET['q'] ?? $_POST['q'] ?? '');
    $query = trim($query);
    
    error_log('AI Tutor search query: ' . $query);
    
    if (empty($query)) {
        echo json_encode(['success' => false, 'message' => 'Please enter a search query.']);
        exit();
    }

    // Search Wikipedia
    $search_url = "https://en.wikipedia.org/w/api.php?action=opensearch&search=" . urlencode($query) . "&limit=5&namespace=0&format=json";
    error_log('AI Tutor Wikipedia URL: ' . $search_url);
    $search_result = kk_http_get($search_url);
    error_log('AI Tutor Wikipedia result length: ' . ($search_result !== false ? strlen($search_result) : 'false'));
    $results = [];

    if ($search_result !== false) {
        $data = json_decode($search_result, true);
        error_log('AI Tutor Wikipedia decoded: ' . (isset($data[1]) ? 'yes, count=' . count($data[1]) : 'no'));
        if (isset($data[1]) && is_array($data[1])) {
            for ($i = 0; $i < count($data[1]); $i++) {
                $title = $data[1][$i];
                $desc = $data[2][$i] ?? '';
                $url = $data[3][$i] ?? '';
                $results[] = [
                    'title' => $title,
                    'description' => $desc,
                    'url' => $url
                ];
            }
        }
    }

    // If Wikipedia returned nothing, try DuckDuckGo instant answer API
    if (empty($results)) {
        $ddg_url = "https://api.duckduckgo.com/?q=" . urlencode($query) . "&format=json&no_html=1&skip_disambig=1";
        error_log('AI Tutor DDG URL: ' . $ddg_url);
        $ddg_result = kk_http_get($ddg_url);
        error_log('AI Tutor DDG result length: ' . ($ddg_result !== false ? strlen($ddg_result) : 'false'));
        if ($ddg_result !== false) {
            $ddg = json_decode($ddg_result, true);
            error_log('AI Tutor DDG decoded: ' . (isset($ddg['AbstractText']) ? 'yes' : 'no'));
            if (!empty($ddg['AbstractText'])) {
                $results[] = [
                    'title' => $ddg['Heading'] ?: $query,
                    'description' => $ddg['AbstractText'],
                    'url' => $ddg['AbstractURL'] ?: 'https://en.wikipedia.org'
                ];
            }
            if (!empty($ddg['RelatedTopics']) && is_array($ddg['RelatedTopics'])) {
                foreach ($ddg['RelatedTopics'] as $rt) {
                    if (isset($rt['Text'])) {
                        $results[] = [
                            'title' => $rt['FirstURL'] ?: $query,
                            'description' => $rt['Text'],
                            'url' => $rt['FirstURL'] ?: 'https://duckduckgo.com'
                        ];
                    }
                    if (count($results) >= 6) break;
                }
            }
        }
    }

    // If still no results, try OpenStax
    if (empty($results)) {
        $os_url = 'https://openstax.org/apps/archive/20220601/json/contents?q=' . urlencode($query);
        error_log('AI Tutor OpenStax URL: ' . $os_url);
        $os_result = kk_http_get($os_url);
        error_log('AI Tutor OpenStax result length: ' . ($os_result !== false ? strlen($os_result) : 'false'));
        if ($os_result !== false) {
            $os_data = json_decode($os_result, true);
            error_log('AI Tutor OpenStax decoded: ' . (isset($os_data['results']['items']) ? 'yes, count=' . count($os_data['results']['items']) : 'no'));
            if (isset($os_data['results']['items']) && is_array($os_data['results']['items'])) {
                foreach (array_slice($os_data['results']['items'], 0, 5) as $item) {
                    $results[] = [
                        'title' => $item['title'] ?? 'Untitled',
                        'description' => $item['abstract'] ?? 'Free textbook content from OpenStax',
                        'url' => 'https://openstax.org' . ($item['path'] ?? $item['href'] ?? '')
                    ];
                }
            }
        }
    }

    error_log('AI Tutor total results: ' . count($results));

    // If still no results, provide a local fallback so the teacher always sees something useful
    if (empty($results)) {
        $results[] = [
            'title' => ucwords($query),
            'description' => 'No web summary available right now. Try searching the term directly on Wikipedia or Google.',
            'url' => 'https://en.wikipedia.org/wiki/Special:Search?search=' . urlencode($query)
        ];
        $results[] = [
            'title' => 'Google Search: ' . ucwords($query),
            'description' => 'Open a Google search for this term to find videos, articles, and images.',
            'url' => 'https://www.google.com/search?q=' . urlencode($query)
        ];
        $results[] = [
            'title' => 'YouTube: ' . ucwords($query),
            'description' => 'Search YouTube for educational videos about this topic.',
            'url' => 'https://www.youtube.com/results?search_query=' . urlencode($query . ' education')
        ];
    }

    // Log the search
    logActivity($_SESSION['user_id'], "AI Tutor web search: $query", 'teacher/ai_tutor_api.php');

    echo json_encode(['success' => true, 'results' => $results]);
    exit();
}

// Get a concise summary for a topic (simplified)
if ($action === 'summary') {
    $topic = sanitize($_GET['topic'] ?? $_POST['topic'] ?? '');
    if (empty($topic)) {
        echo json_encode(['success' => false, 'message' => 'No topic provided.']);
        exit();
    }

    $extract_url = "https://en.wikipedia.org/api/rest_v1/page/summary/" . urlencode($topic);
    $extract_result = kk_http_get($extract_url);
    if ($extract_result !== false) {
        $data = json_decode($extract_result, true);
        if (isset($data['extract'])) {
            echo json_encode([
                'success' => true,
                'title' => $data['title'] ?? $topic,
                'summary' => $data['extract'],
                'url' => $data['content_urls']['desktop']['page'] ?? 'https://en.wikipedia.org'
            ]);
            exit();
        }
    }

    echo json_encode(['success' => false, 'message' => 'Could not fetch summary for this topic.']);
    exit();
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
