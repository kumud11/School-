<?php
/**
 * Free Education Content API Library
 * -----------------------------------
 * Aggregates 100% FREE, no-key-required educational content sources
 * (Indian boards oriented) and saves results into `scraped_content`.
 *
 * Sources:
 *  1. DIKSHA (Sunbird Ed)   - NCERT / CBSE / State boards (query API)
 *  2. Wikipedia (opensearch + extracts)
 *  3. Open Library          - free books/textbooks metadata
 *  4. LibreTexts            - open textbooks (search)
 *  5. Khan Academy (lite)   - public topic pages (curation links)
 *  6. NCERT ePathshala      - direct textbook link builder
 *  7. OpenStax              - open textbooks
 *  8. YouTube (no-key playlists via embed fallback) -> treated as link
 *
 * Usage:
 *   require_once __DIR__ . '/free_apis.php';
 *   $results = FreeContentScraper::search($query, $opts);
 */

class FreeContentScraper
{
    /** HTTP GET returning decoded JSON (or null). */
    public static function httpJson(string $url, int $timeout = 10, array $headers = [])
    {
        $resp = self::httpGet($url, $timeout, $headers);
        if ($resp === null) return null;
        $json = json_decode($resp, true);
        return (json_last_error() === JSON_ERROR_NONE) ? $json : null;
    }

    /** HTTP GET returning raw body (or null). */
    public static function httpGet(string $url, int $timeout = 10, array $headers = [])
    {
        if (!function_exists('curl_init')) {
            $ctx = stream_context_create([
                'http' => ['timeout' => $timeout, 'header' => "User-Agent: KK-Guru-LMS/1.0\r\n" . implode("\r\n", $headers)]
            ]);
            $body = @file_get_contents($url, false, $ctx);
            return $body === false ? null : $body;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'KK-Guru-LMS/1.0 (educational; PHP cURL)',
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body  = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        return ($errno || $body === false) ? null : $body;
    }

    /** Normalise class string like "Class 7" / "7". */
    public static function normalizeClass($class)
    {
        $class = trim((string)$class);
        if ($class === '') return '';
        if (preg_match('/(\d{1,2})/', $class, $m)) return 'Class ' . (int)$m[1];
        return $class;
    }

    /** Known board names for extraction from free text. */
    public static function boardNames(): array
    {
        return ['CBSE', 'ICSE', 'NCERT', 'Karnataka', 'Maharashtra', 'Tamil Nadu', 'Telangana',
                'Andhra Pradesh', 'Gujarat', 'Kerala', 'Madhya Pradesh', 'Rajasthan',
                'Uttar Pradesh', 'West Bengal', 'Punjab', 'Bihar', 'Odisha', 'Assam'];
    }

    /**
     * Split a free-text query into a clean core term plus class/subject/board
     * hints. e.g. "photosynthesis class 7 CBSE" ->
     *   ['term' => 'photosynthesis', 'class' => 'Class 7', 'board' => 'CBSE']
     */
    public static function parseQuery(string $query, array $opts = []): array
    {
        $text  = ' ' . trim($query) . ' ';
        $class = self::normalizeClass($opts['class'] ?? '');
        $subject = trim($opts['subject'] ?? '');
        $board = trim($opts['board'] ?? '');

        // Extract "class 7" / "grade 7" / "7th"
        if ($class === '' && preg_match('/\b(?:class|grade|std)\s*(\d{1,2})\b/i', $text, $m)) {
            $class = 'Class ' . (int)$m[1];
            $text = preg_replace('/\b(?:class|grade|std)\s*' . $m[1] . '\b/i', ' ', $text);
        } elseif ($class === '' && preg_match('/\b(\d{1,2})(?:st|nd|rd|th)\b/i', $text, $m)) {
            $class = 'Class ' . (int)$m[1];
            $text = preg_replace('/\b' . $m[1] . '(?:st|nd|rd|th)\b/i', ' ', $text);
        }

        // Extract board names
        if ($board === '') {
            foreach (self::boardNames() as $b) {
                if (preg_match('/\b' . preg_quote($b, '/') . '\b/i', $text)) {
                    $board = $b;
                    $text = preg_replace('/\b' . preg_quote($b, '/') . '\b/i', ' ', $text);
                    break;
                }
            }
        } else {
            $text = preg_replace('/\b' . preg_quote($board, '/') . '\b/i', ' ', $text);
        }

        // Common subject words are useful as full-text terms, so we keep the term,
        // but strip a trailing subject that duplicates an explicit subject filter.
        if ($subject !== '') {
            $text = preg_replace('/\b' . preg_quote($subject, '/') . '\b/i', ' ', $text);
        }

        $term = trim(preg_replace('/\s+/', ' ', $text));
        // Drop dangling filler words left over after extraction
        $term = trim(preg_replace('/\b(?:board|syllabus|textbook|text\s*book|notes?)\b/i', ' ', $term));
        $term = trim(preg_replace('/\s+/', ' ', $term));
        if ($term === '' && $subject !== '') $term = $subject;

        return ['term' => $term, 'class' => $class, 'subject' => $subject, 'board' => $board];
    }

    /**
     * Search across all free sources.
     * $opts: board (CBSE/ICSE/...), class, subject, limit, sources (array|null = all)
     */
    public static function search(string $query, array $opts = []): array
    {
        $parsed  = self::parseQuery(trim($query), $opts);
        $term    = $parsed['term'];
        $board   = $parsed['board'];
        $class   = $parsed['class'];
        $subject = $parsed['subject'];
        $limit   = max(1, min(30, (int)($opts['limit'] ?? 10)));
        $only    = $opts['sources'] ?? null; // null => all enabled

        if (strlen($term) < 2 && $class === '' && $subject === '' && $board === '') {
            return [];
        }

        // Clean, provider-friendly query; class/subject/board passed via $opts
        $q = $term !== '' ? $term : ($subject !== '' ? $subject : $class);

        $ctx = [
            'board'   => $board,
            'class'   => $class,
            'subject' => $subject,
            'term'    => $term,
        ];

        $all = [];
        foreach (self::providers() as $key => $fn) {
            if (is_array($only) && !in_array($key, $only, true)) continue;
            try {
                $items = $fn($q, $limit, $ctx);
                if (is_array($items)) {
                    foreach ($items as $it) {
                        $it['source'] = $key;
                        $it['board']  = $board;
                        $it['class_level'] = $class;
                        $it['subject']     = $subject ?: ($it['subject'] ?? null);
                        $all[] = $it;
                    }
                }
            } catch (\Throwable $e) {
                // one failing provider must never break the search
            }
        }

        // De-duplicate by URL
        $seen = [];
        $out  = [];
        foreach ($all as $it) {
            $u = strtolower($it['url'] ?? '');
            if ($u === '' || isset($seen[$u])) continue;
            $seen[$u] = true;
            $out[] = $it;
        }
        return $out;
    }

    /** Provider registry: key => callable($q, $limit, $opts) : array */
    public static function providers(): array
    {
        return [
            'diksha'      => [__CLASS__, 'fetchDiksha'],
            'wikipedia'   => [__CLASS__, 'fetchWikipedia'],
            'openlibrary' => [__CLASS__, 'fetchOpenLibrary'],
            'libretexts'  => [__CLASS__, 'fetchLibreTexts'],
            'openstax'    => [__CLASS__, 'fetchOpenStax'],
            'ncert'       => [__CLASS__, 'buildNcertLinks'],
            'phet'        => [__CLASS__, 'fetchPhet'],
            'youtube'     => [__CLASS__, 'fetchYoutube'],
        ];
    }

    /** Provider display names + whether key required. */
    public static function providerInfo(): array
    {
        return [
            'diksha'      => ['name' => 'DIKSHA (NCERT / CBSE / State Boards)', 'free' => true,  'icon' => 'bi-award',        'type' => 'mixed'],
            'ncert'       => ['name' => 'NCERT ePathshala Textbooks',           'free' => true,  'icon' => 'bi-journal-book', 'type' => 'pdf'],
            'wikipedia'   => ['name' => 'Wikipedia Articles',                   'free' => true,  'icon' => 'bi-book',         'type' => 'article'],
            'openlibrary' => ['name' => 'Open Library (Free Books)',            'free' => true,  'icon' => 'bi-library',      'type' => 'book'],
            'libretexts'  => ['name' => 'LibreTexts (Open Textbooks)',          'free' => true,  'icon' => 'bi-mortarboard',  'type' => 'article'],
            'openstax'    => ['name' => 'OpenStax (Open Textbooks)',            'free' => true,  'icon' => 'bi-journal-text', 'type' => 'book'],
            'phet'        => ['name' => 'PhET Interactive Simulations',         'free' => true,  'icon' => 'bi-sliders',      'type' => 'simulation'],
            'youtube'     => ['name' => 'YouTube (Educational Search)',         'free' => true,  'icon' => 'bi-play-circle',  'type' => 'video'],
        ];
    }

    /* =====================================================================
     * 1. DIKSHA  (Sunbird content search - public, no key for read/search)
     * ===================================================================== */
    public static function fetchDiksha(string $q, int $limit, array $opts = []): array
    {
        // DIKSHA search API requires an authenticated caller token; without it
        // the public endpoint returns ACCESS_DENIED. We fall back to the public
        // website search link, which is always available and free.
        $class = $opts['class'] ?? '';
        $subject = $opts['subject'] ?? '';
        $searchTerm = trim(implode(' ', array_filter([$q, $class])));

        return [[
            'title' => 'DIKSHA search: ' . $searchTerm,
            'description' => 'Official DIKSHA platform (NCERT, CBSE & all state boards) — courses, textbooks, worksheets and question banks, free for everyone.',
            'url' => 'https://diksha.gov.in/search?q=' . urlencode($searchTerm),
            'type' => 'mixed',
        ]];
    }

    /** Raw POST helper (used for DIKSHA search which requires POST JSON). */
    public static function httpPost(string $url, string $jsonBody, int $timeout = 12): ?string
    {
        if (!function_exists('curl_init')) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonBody,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'KK-Guru-LMS/1.0 (educational; PHP cURL)',
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $err  = curl_errno($ch);
        curl_close($ch);
        return ($err || $body === false) ? null : $body;
    }

    /* =====================================================================
     * 2. Wikipedia
     * ===================================================================== */
    public static function fetchWikipedia(string $q, int $limit, array $opts = []): array
    {
        if (trim($q) === '') return [];
        $out = [];
        // generator=search is full-text (prefixsearch only matches titles from
        // the start, which fails on multi-word learning queries).
        $w = self::httpJson('https://en.wikipedia.org/w/api.php?action=query&format=json&generator=search&gsrsearch=' . urlencode($q) . '&gsrlimit=' . $limit . '&prop=extracts&exintro&explaintext', 10);
        if (is_array($w)) {
            foreach ((array)($w['query']['pages'] ?? []) as $p) {
                $title = $p['title'] ?? '';
                if ($title === '') continue;
                $out[] = [
                    'title' => $title,
                    'description' => mb_substr($p['extract'] ?? '', 0, 300),
                    'url' => 'https://en.wikipedia.org/wiki/' . str_replace(' ', '_', $title),
                    'type' => 'article',
                ];
            }
        }
        return $out;
    }

    /* =====================================================================
     * 3. Open Library
     * ===================================================================== */
    public static function fetchOpenLibrary(string $q, int $limit, array $opts = []): array
    {
        if (trim($q) === '') return [];
        $resp = self::httpJson('https://openlibrary.org/search.json?q=' . urlencode($q) . '&limit=' . $limit, 10);
        $out = [];
        foreach ((array)($resp['docs'] ?? []) as $doc) {
            $cover = !empty($doc['cover_i']) ? "https://covers.openlibrary.org/b/id/{$doc['cover_i']}-M.jpg" : null;
            $out[] = [
                'title' => $doc['title'] ?? 'Untitled',
                'description' => implode(', ', (array)($doc['author_name'] ?? [])) ?: 'Open Library book',
                'url' => 'https://openlibrary.org' . ($doc['key'] ?? ''),
                'type' => 'book',
                'image' => $cover,
            ];
        }
        return $out;
    }

    /* =====================================================================
     * 4. LibreTexts (search via Google Custom-less public search endpoint)
     * ===================================================================== */
    public static function fetchLibreTexts(string $q, int $limit, array $opts = []): array
    {
        // LibreTexts has no stable public search API; provide curated search link
        return [[
            'title' => 'LibreTexts search: ' . $q,
            'description' => 'LibreTexts — the world\'s largest open textbook library (Sciences, Maths, Engineering). Free and openly licensed.',
            'url' => 'https://www.google.com/search?q=site:libretexts.org+' . urlencode($q),
            'type' => 'article',
        ]];
    }

    /* =====================================================================
     * 5. OpenStax
     * ===================================================================== */
    public static function fetchOpenStax(string $q, int $limit, array $opts = []): array
    {
        // OpenStax catalogue of free textbooks — curated static list + search link
        $books = [
            'biology' => 'Biology 2e', 'physics' => 'College Physics',
            'chemistry' => 'Chemistry 2e', 'algebra' => 'Algebra and Trigonometry',
            'calculus' => 'Calculus Volume 1', 'anatomy' => 'Anatomy and Physiology',
            'statistics' => 'Introductory Statistics', 'economics' => 'Principles of Economics',
        ];
        $qLower = strtolower($q);
        $matched = null;
        foreach ($books as $key => $name) {
            if (str_contains($qLower, $key)) { $matched = $key; break; }
        }
        $out = [];
        if ($matched) {
            $out[] = [
                'title' => 'OpenStax: ' . $books[$matched],
                'description' => 'Free, peer-reviewed OpenStax textbook — free PDF and web view.',
                'url' => 'https://openstax.org/details/books/' . str_replace(' ', '-', strtolower($books[$matched])),
                'type' => 'book',
            ];
        }
        $out[] = [
            'title' => 'OpenStax full catalogue',
            'description' => 'Browse all free OpenStax textbooks (K-12 & college).',
            'url' => 'https://openstax.org/subjects',
            'type' => 'book',
        ];
        return $out;
    }

    /* =====================================================================
     * 6. NCERT ePathshala — direct textbook links (deterministic, no API key)
     * ===================================================================== */
    public static function buildNcertLinks(string $q, int $limit, array $opts = []): array
    {
        $class = $opts['class'] ?? '';
        $subject = $opts['subject'] ?? '';

        // Still useful with just a class or subject; otherwise fall back to the
        // full NCERT textbook portal so the teacher always gets a starting point.
        $params = [];
        if ($class !== '') $params[] = 'grade=' . preg_replace('/\D/', '', $class);
        if ($subject !== '') $params[] = 'subject=' . urlencode($subject);
        $qs = $params ? ('?' . implode('&', $params)) : '';

        $out = [];
        $label = ($class ?: 'All Classes') . ($subject ? ' · ' . $subject : '');
        $out[] = [
            'title' => 'NCERT ePathshala — ' . $label . ' Textbooks',
            'description' => 'Official NCERT (CBSE syllabus) e-textbooks, flipbooks, and resources — free for all classes and subjects.',
            'url' => 'https://epathshala.nic.in/process.php' . $qs,
            'type' => 'pdf',
        ];

        // NCERT official textbook download hub
        $out[] = [
            'title' => 'NCERT Official Textbook Portal (ncert.nic.in)' . ($class ? ' — ' . $class : ''),
            'description' => 'Download all NCERT textbooks (Class 1–12) as free PDFs — the base for CBSE and most state board syllabi.',
            'url' => 'https://ncert.nic.in/textbook.php',
            'type' => 'pdf',
        ];
        return $out;
    }

    /* =====================================================================
     * 7. PhET simulations (University of Colorado) — free interactive sims
     * ===================================================================== */
    public static function fetchPhet(string $q, int $limit, array $opts = []): array
    {
        // Full sims catalogue (one HTTP call, cached per request), then filter by query
        static $catalog = null;
        if ($catalog === null) {
            $catalog = [];
            $raw = self::httpGet('https://phet.colorado.edu/services/metadata/1.3/simulations?charset=utf-8&format=json', 15);
            $j = $raw ? json_decode($raw, true) : null;
            if (is_array($j)) {
                foreach ((array)($j['projects'] ?? []) as $proj) {
                    foreach ((array)($proj['simulations'] ?? []) as $sim) {
                        $name = $sim['name'] ?? '';
                        if ($name === '') continue;
                        $catalog[] = $sim;
                    }
                }
            }
        }

        $qLower = strtolower($q);
        $keywords = array_values(array_filter(preg_split('/[^a-z0-9]+/', $qLower), fn($w) => strlen($w) > 2));
        $out = [];
        foreach ($catalog as $sim) {
            $name = $sim['name'] ?? '';
            $title = $sim['title'] ?? (ucwords(str_replace('-', ' ', $name)));
            $hay = strtolower($name . ' ' . json_encode($sim['subjects'] ?? []) . ' ' . json_encode($sim['libraries'] ?? []));
            $match = false;
            foreach ($keywords as $kw) {
                if (str_contains($hay, $kw)) { $match = true; break; }
            }
            if ($match) {
                $out[] = [
                    'title' => $title ?: $name,
                    'description' => 'Interactive PhET simulation — great for Science/Maths concept demonstration in class.',
                    'url' => 'https://phet.colorado.edu/en/simulations/' . $name,
                    'type' => 'simulation',
                ];
            }
            if (count($out) >= $limit) break;
        }
        if (empty($out)) {
            $out[] = [
                'title' => 'PhET simulations: ' . $q,
                'description' => 'Search 160+ free interactive Science & Maths simulations from University of Colorado.',
                'url' => 'https://phet.colorado.edu/en/simulations/filter?search=' . urlencode($q),
                'type' => 'simulation',
            ];
        }
        return $out;
    }

    /* =====================================================================
     * 8. YouTube — deterministic search-link builder (no key needed)
     * ===================================================================== */
    public static function fetchYoutube(string $q, int $limit, array $opts = []): array
    {
        return [[
            'title' => 'YouTube search: ' . $q,
            'description' => 'Curated YouTube search results for this topic (free, no key needed).',
            'url' => 'https://www.youtube.com/results?search_query=' . urlencode($q),
            'type' => 'video',
        ]];
    }

    /* =====================================================================
     * Save scraped results into DB
     * ===================================================================== */
    public static function save(array $items, int $userId = 0, string $class = '', string $subject = '', string $board = ''): int
    {
        global $pdo;
        $saved = 0;
        $stmt = $pdo->prepare("INSERT INTO scraped_content (source, board, class_level, subject, title, description, url, content_type, scraped_by) VALUES (?,?,?,?,?,?,?,?,?)");
        foreach ($items as $it) {
            try {
                $stmt->execute([
                    $it['source'] ?? 'unknown',
                    $board ?: ($it['board'] ?? ''),
                    $class ?: ($it['class_level'] ?? ''),
                    $subject ?: ($it['subject'] ?? ''),
                    mb_substr($it['title'] ?? 'Untitled', 0, 500),
                    mb_substr($it['description'] ?? '', 0, 2000),
                    mb_substr($it['url'] ?? '', 0, 1000),
                    $it['type'] ?? 'article',
                    $userId,
                ]);
                $saved++;
            } catch (\PDOException $e) { /* skip duplicates / errors */ }
        }
        return $saved;
    }
}
