<?php
/**
 * ICSE / ISC publisher book scraper.
 * ----------------------------------------------------------------------------
 * Selina Publishers, S. Chand, APC, Evergreen, Full Marks, Oxford University
 * Press India and Ratna Sagar do NOT give away full textbook PDFs for free
 * (unlike NCERT / Balbharati), so this adapter scrapes their real, live book
 * catalogues instead: title, class, subject, ISBN, price, cover image and the
 * official product page where the book can be bought / read.
 *
 * Every source protocol below was verified against the live sites:
 *
 *   selina      https://selinapublishers.in/check-my-book/       (server-rendered book list)
 *   schand      https://www.schandpublishing.com/WebHome/BooksAutocomplateSearch   (JSON POST)
 *   apc         https://apcbooks.co.in/wp-json/wc/store/v1/products     (WooCommerce Store API)
 *   evergreen   https://shop.evergreenpublications.in/collections/{handle}/products.json  (Shopify)
 *   fullmarks   https://www.fmpl.in/collections/{handle}/products.json  (Shopify)
 *   oup         https://india.oup.com/contentlisting/?s=..&subjectSeriesCode=..   (HTML)
 *   ratnasagar  https://www.ratnasagar.com/books/bookindex.aspx?MainID=..         (HTML)
 *   openlibrary Open Library book index — used for the publisher-wide sweep
 *
 * All requests are plain HTTP with cURL: no API key, no JS engine.
 *
 * Contract (same as the other adapters in board_scraper.php):
 *   ::sources()               -> [ code => ['name'=>, 'site'=>, 'note'=>] ]
 *   ::scrape($opts)           -> rows ready for `scraped_content`
 *   ::forPublisher($code,$o)  -> alias of scrape(['publisher'=>$code])
 */
class IcsePublisherScraper
{
    const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36';

    /* ------------------------------------------------------------------ */
    /* Source registry                                                     */
    /* ------------------------------------------------------------------ */

    /** Supported publishers: code => label, homepage and what the adapter returns. */
    public static function sources(): array
    {
        return [
            'selina' => [
                'name' => 'Selina Publishers (Concise series)',
                'site' => 'selinapublishers.in',
                'note' => 'ICSE Classes 6–10 — Concise Physics / Chemistry / Biology / Maths + workbooks.',
            ],
            'schand' => [
                'name' => 'S. Chand & Company (Prakashan)',
                'site' => 'schandpublishing.com',
                'note' => 'ICSE & ISC school books from the S. Chand live catalogue.',
            ],
            'apc' => [
                'name' => 'APC Books (Avichal Publishing)',
                'site' => 'apcbooks.co.in',
                'note' => 'ICSE titles across Classes 1–10 from the APC store.',
            ],
            'evergreen' => [
                'name' => 'Evergreen Publications',
                'site' => 'shop.evergreenpublications.in',
                'note' => 'ICSE / ISC / CBSE titles, workbooks and lab manuals.',
            ],
            'fullmarks' => [
                'name' => 'Full Marks (FM Publishing)',
                'site' => 'fmpl.in',
                'note' => 'ICSE / ISC study guides, sample papers, Olympiad books.',
            ],
            'oup' => [
                'name' => 'Oxford University Press India',
                'site' => 'india.oup.com',
                'note' => 'Oxford school series (ICSE-aligned) from the OUP India catalogue.',
            ],
            'ratnasagar' => [
                'name' => 'Ratna Sagar',
                'site' => 'ratnasagar.com',
                'note' => 'English, Maths, Science & Social Science school series.',
            ],
            'pearson' => [
                'name' => 'Pearson (via Open Library index)',
                'site' => 'in.pearson.com',
                'note' => 'Pearson India school editions indexed in the Open Library catalogue.',
            ],
            'goyal' => [
                'name' => 'Goyal Brother Prakashan',
                'site' => 'goyalpublishers.com',
                'note' => 'Goyal Brothers ICSE guides indexed in the Open Library catalogue.',
            ],
            'openlibrary' => [
                'name' => 'Open Library (all ICSE publishers)',
                'site' => 'openlibrary.org',
                'note' => 'Publisher-wide sweep of every ICSE book indexed in Open Library.',
            ],
        ];
    }

    /** Publishers whose own site is scraped directly. */
    public static function liveSources(): array
    {
        return ['selina', 'schand', 'apc', 'evergreen', 'fullmarks', 'oup', 'ratnasagar'];
    }

    /** Map a publisher code to its Open Library `publisher:` facet value. */
    public static function openLibraryPublisher(string $code): string
    {
        $map = [
            'selina'     => 'Selina Publishers',
            'schand'     => 'S. Chand',
            'apc'        => 'Avichal Publishing Company',
            'evergreen'  => 'Evergreen Publications',
            'fullmarks'  => 'Full Marks',
            'oup'        => 'Oxford University Press',
            'ratnasagar' => 'Ratna Sagar',
            'pearson'    => 'Pearson Education',
            'goyal'      => 'Goyal Brothers Prakashan',
        ];
        return $map[$code] ?? '';
    }

    /**
     * The ICSE subjects most schools order, in board priority order.
     * Used when `$opts['subject']` is empty, so every class sweep is complete.
     */
    const SUBJECTS = [
        'English', 'English Literature', 'Mathematics', 'Physics', 'Chemistry',
        'Biology', 'Science', 'History & Civics', 'Geography', 'Computer Applications',
        'Commercial Studies', 'Economics', 'Hindi', 'Social Science',
    ];

    /** ICSE / ISC classes actually offered by these publishers. */
    const CLASSES = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];

    /** Target class names used on the OUP listing (grades 1–12). */
    const OUP_SERIES = [
        'se-mathematics', 'se-science', 'se-socialscience', 'se-language',
        'se-computerscience', 'generalknowledge', 'englishlanguageteaching',
        'hindi-language', 'school-edu',
    ];

    /**
     * Ratna Sagar series pages (bookindex.aspx?MainID=). The numeric suffix on real
     * book listings is the class ("MY BOOK OF 21ST CENTURY SKILLS SCIENCE 3"), and the
     * ISBN/price table lives on the series' bookdetail page. Index IDs are taken from
     * the live catalogue links (ratnasagar.com/catalogue.aspx).
     */
    const RATNASAGAR = [
        'TTEx' => 'English', 'TTg3' => 'English', 'TTc3' => 'Environmental Studies',
        'TTAx' => 'Science', 'TTgz' => 'English', 'TTg1' => 'Mathematics', 'TTg2' => 'Mathematics',
    ];

    /* ------------------------------------------------------------------ */
    /* HTTP                                                                */
    /* ------------------------------------------------------------------ */

    public static function http(string $url, ?array $post = null, int $timeout = 40, array $headers = []): string
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false,   // a few Indian publisher hosts ship broken cert chains
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => self::UA,
        ];
        if ($headers) $opts[CURLOPT_HTTPHEADER] = $headers;
        if ($post !== null) {
            $opts[CURLOPT_POST]       = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        curl_close($ch);
        return $body === false ? '' : (string)$body;
    }

    private static function json(string $url, int $timeout = 40, ?array $post = null): ?array
    {
        $headers = ['Accept: application/json, text/javascript, */*; q=0.01', 'X-Requested-With: XMLHttpRequest'];
        $body = self::http($url, $post, $timeout, $headers);
        $j = json_decode($body, true);
        return is_array($j) ? $j : null;
    }

    /* ------------------------------------------------------------------ */
    /* HTML helpers                                                        */
    /* ------------------------------------------------------------------ */

    /** Decode HTML entities + collapse whitespace. */
    public static function clean(string $s): string
    {
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /* ------------------------------------------------------------------ */
    /* Class / subject detection                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Read a class number out of a book title / handle.
     * Handles "Class 10", "class-X", "grade 1", "Book 7", "Classes 1 to 5", "ICSE 10".
     * Returns '' when no class is present.
     */
    public static function detectClass(string $text): string
    {
        $t = strlen($text) <= 200 ? preg_replace('/\s+/', ' ', $text) : $text;
        // "Classes 1 to 5" / "Class 1-5" -> keep the first class in the range
        if (preg_match('/\bclasses?\s*(\d{1,2})\s*(?:to|-|–|&)\s*(\d{1,2})\b/i', $t, $m)) {
            return 'Class ' . (int)$m[1];
        }
        // explicit "Class X" / "class-X" / "class 10" / "Class IX"
        if (preg_match('/\bclass[\s\-_]*(XII|XI|X|IX|VIII|VII|VI|IV|V|III|II|I|\d{1,2})(?:\s*(?:&|and|,)\s*(XII|XI|X|IX|VIII|VII|VI|IV|V|III|II|I|\d{1,2}))?\b/i', $t, $m)) {
            return self::classFromRaw($m[1]);
        }
        // "grade 6"  / "book 3"
        if (preg_match('/\b(?:grade|std|standard|book)\s*-?\s*(\d{1,2})\b/i', $t, $m)) {
            return 'Class ' . (int)$m[1];
        }
        // Published titles often end with just the class number: "Concise Physics 6",
        // "Full Marks ICSE Mathematics 10" — accept that when no other hint exists.
        if (preg_match('/\b(\d{1,2})\s*$/', $t, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12) {
            return 'Class ' . (int)$m[1];
        }
        // Selina style: class as a bare Roman numeral ("Concise Physics X", "Concise Biology IX"),
        // optionally followed by a year ("Concise Physics X 2026"). A Roman numeral that
        // follows "Part"/"Vol" is a book part, not a class ("Julius Caesar Workbook Part II").
        $tokens = preg_split('/[\s,_\-\/]+/', $t);
        $roman  = '/^(XII|XI|X|IX|VIII|VII|VI|IV|V|III|II|I)$/i';
        foreach ($tokens as $i => $tok) {
            if (!preg_match($roman, $tok)) continue;
            $prev = strtolower((string)($tokens[$i - 1] ?? ''));
            if (in_array($prev, ['part', 'vol', 'volume', 'book', 'semester', 'term'], true)) continue;
            return self::classFromRaw($tok);
        }
        return '';
    }

    /** Read a class from a URL handle, e.g. "icse-physics-class-10" or "...-ebook/56/10/Physics/...". */
    public static function detectClassFromHandle(string $handle): string
    {
        $direct = self::detectClass($handle);
        if ($direct !== '') return $direct;
        // Path segment that is exactly a class number (Selina store: /ebook/56/10/Physics/...)
        if (preg_match('#/(\d{1,2})/#', $handle, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12) {
            return 'Class ' . (int)$m[1];
        }
        if (preg_match('/-(\d{1,2})$/', $handle, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12) {
            return 'Class ' . (int)$m[1];
        }
        return '';
    }

    /** Normalise "IX" / "x" / "11" to "Class N". */
    private static function classFromRaw(string $raw): string
    {
        $raw = strtoupper(preg_replace('/\s+/', '', $raw));
        $raw = preg_replace('/^CLASS[-_]?/', '', $raw);
        if ($raw === '' ) return '';
        if (ctype_digit($raw)) return 'Class ' . (int)$raw;
        $roman = ['I'=>1, 'II'=>2, 'III'=>3, 'IV'=>4, 'V'=>5, 'VI'=>6, 'VII'=>7, 'VIII'=>8, 'IX'=>9, 'X'=>10, 'XI'=>11, 'XII'=>12];
        if (isset($roman[$raw])) return 'Class ' . $roman[$raw];
        return '';
    }

    /** Work out the ICSE subject from a book title. */
    public static function detectSubject(string $title, string $fallback = ''): string
    {
        $t = mb_strtolower($title);
        $rules = [
            // Most specific first
            'Computer Applications' => ['computer applications', 'computer application', 'computer studies', 'computer science', 'computers'],
            'Commercial Studies'    => ['commercial studies', 'commercial', 'commerce'],
            'Economics'             => ['economics', 'economic'],
            'Social Science'        => ['social science', 'social studies', 'social-science'],
            'History & Civics'      => ['history', 'civics', 'history & civics', 'history and civics'],
            'Geography'             => ['geography'],
            'Environmental Studies' => ['environmental', 'evs'],
            'Physical Education'    => ['physical education', 'health', 'wellness'],
            'English Literature'    => ['english literature', 'literature', 'treasure chest', 'julius caesar', 'merchant of venice', 'poems', 'short stories'],
            'Physics'               => ['physics'],
            'Chemistry'             => ['chemistry'],
            'Biology'               => ['biology', 'botany', 'zoology'],
            'Mathematics'           => ['mathematics', 'maths', 'math', 'geometr', 'algebra', 'arithmetic'],
            'Science'               => ['science', 'physics, chemistry', 'science lab', 'science -'],
            'Hindi'                 => ['hindi', 'हिन्दी', 'हिंदी'],
            'Sanskrit'              => ['sanskrit'],
            'General Knowledge'     => ['general knowledge', 'gk', 'awareness'],
            'English'               => ['english', 'grammar', 'composition', 'reader', 'workbook', 'communicate'],
            'Arts Education'        => ['arts education', 'art', 'drawing', 'craft'],
        ];
        foreach ($rules as $subject => $needles) {
            foreach ($needles as $n) {
                if ($n !== '' && mb_stripos($t, $n) !== false) return $subject;
            }
        }
        return $fallback !== '' ? $fallback : 'General';
    }

    /** Does this subject filter match the book subject? (empty filter = match all) */
    private static function subjectMatches(string $subject, string $filter): bool
    {
        if ($filter === '') return true;
        $f = mb_strtolower(trim($filter));
        $s = mb_strtolower($subject);
        if ($s === $f) return true;
        if (mb_stripos($s, $f) !== false || mb_stripos($f, $s) !== false) return true;
        // "Science" filter should also catch "Science Lab Manual" but not "Social Science"
        if ($f === 'science' && preg_match('/\bscience\b/', $s)) return true;
        return false;
    }

    /** Extract the first 13-digit ISBN from a string. */
    public static function detectIsbn(string $text): string
    {
        if (preg_match('/\b(97[89]\d{10})\b/', $text, $m)) return $m[1];
        if (preg_match('/\b(\d{10})\b/', $text, $m))  return $m[1];
        return '';
    }

    /* ------------------------------------------------------------------ */
    /* Per-publisher adapters — each returns raw book arrays:              */
    /*   ['title','url','image','isbn','price','author','class','subject'] */
    /* ------------------------------------------------------------------ */

    /** Selina Publishers: the e-book/check-my-book page lists every current title. */
    public static function selina(): array
    {
        // 1. Store listing = Selina's live ICSE catalogue: /store/ebook/{id}/{class}/{subject}/{slug}
        $books = [];
        $store = self::http('https://selinapublishers.in/store/', null, 30);
        if ($store !== '' && preg_match_all('#href="([^"]*?/store/ebook/(\d+)/(\d{1,2})/[^"]*)"[^>]*>(.*?)</a>#is', $store, $m, PREG_SET_ORDER)) {
            foreach ($m as $s) {
                $title = self::clean($s[4]);
                if ($title === '' || mb_strlen($title) < 3) continue;
                $class = (int)$s[3] >= 1 && (int)$s[3] <= 12 ? 'Class ' . (int)$s[3] : '';
                $subject = self::detectSubject($title);
                $books[] = [
                    'title'   => $title,
                    'url'     => self::abs('https://selinapublishers.in', $s[1]),
                    'image'   => '',
                    'isbn'    => '',
                    'price'   => '',
                    'author'  => '',
                    'class'   => $class ?: self::detectClass($title),
                    'subject' => $subject,
                ];
            }
        }

        // 2. The check-my-book page lists every book with a digital edition inside its
        //    "Select Book" <select> (name="book"). Only that list is used — the page also
        //    has a "Select Class" <select> whose options are bare numbers ("10", "6", ...).
        $html = self::http('https://selinapublishers.in/check-my-book/', null, 30);
        if ($html !== '' && preg_match('#<select[^>]*name="book"[^>]*>(.*?)</select>#is', $html, $sm)) {
            $known = [];
            foreach ($books as $b) $known[mb_strtolower($b['title'])] = true;
            if (preg_match_all('/<option[^>]*value="(\d+)"[^>]*>([^<]{3,120})<\/option>/i', $sm[1], $m2, PREG_SET_ORDER)) {
                foreach ($m2 as $o) {
                    $title = self::clean($o[2]);
                    if (!self::isBookTitle($title)) continue;
                    if (isset($known[mb_strtolower($title)])) continue;
                    $known[mb_strtolower($title)] = true;
                    $books[] = [
                        'title' => $title,
                        'url'   => 'https://selinapublishers.in/store/',
                        'image' => '', 'isbn' => '', 'price' => '', 'author' => '',
                        'class' => self::detectClass($title),
                    ];
                }
            }
        }
        return $books;
    }

    /** S. Chand: JSON autocomplete endpoint used by its site search box. */
    public static function schand(string $query = 'ICSE', int $limit = 100): array
    {
        $rows = [];
        $queries = array_unique(array_filter([$query, 'ICSE', 'ISC']));
        foreach ($queries as $q) {
            $j = self::json('https://www.schandpublishing.com/WebHome/BooksAutocomplateSearch', 30, ['Book' => $q]);
            if (!$j) continue;
            foreach ($j as $r) {
                $name = (string)($r['BookName'] ?? '');
                if ($name === '') continue;
                // "ICSE Absolute English for class IX (9789369583607) - Meena Singh"
                $isbn  = self::detectIsbn($name);
                $title = trim(preg_replace('/\s*\(\s*(?:97[89])?\d{9,12}\s*\)\s*/', '', $name));
                $author = '';
                if (preg_match('/\s+-\s+([^-]+)$/', $title, $am)) { $author = trim($am[1]); $title = trim(substr($title, 0, strpos($title, ' - ' . $am[1]))); }
                $url   = (string)($r['BookURL'] ?? '');
                // Verified URL shape: /books/{school-books|higher-education}/{subject}/{slug}/{isbn}/
                if ($url === '') continue;
                if (!preg_match('#/books/school-books/#i', $url) && mb_stripos($name, 'ICSE') === false && mb_stripos($name, 'ISC') === false) continue;
                $rows[] = [
                    'title'   => $title,
                    'url'     => $url,
                    'image'   => (string)($r['BookImage'] ?? ''),
                    'isbn'    => $isbn,
                    'price'   => '',
                    'author'  => $author,
                    'class'   => self::detectClass($title),
                ];
                if (count($rows) >= $limit) break 2;
            }
        }
        return $rows;
    }

    /** APC Books: WooCommerce Store API (public read). */
    public static function apc(string $query = 'ICSE', int $limit = 100): array
    {
        $rows = [];
        $searches = array_unique(array_filter([$query, 'ICSE']));
        foreach ($searches as $q) {
            $j = self::json('https://apcbooks.co.in/wp-json/wc/store/v1/products?per_page=100&search=' . urlencode($q));
            if (!$j) continue;
            foreach ($j as $p) {
                $title = self::clean((string)($p['name'] ?? ''));
                if ($title === '') continue;
                $rows[] = [
                    'title'  => $title,
                    'url'    => (string)($p['permalink'] ?? ''),
                    'image'  => (string)($p['images'][0]['src'] ?? ''),
                    'isbn'   => self::detectIsbn($title),
                    'price'  => self::priceOf($p),
                    'author' => '',
                    'class'  => self::detectClass($title),
                ];
            }
        }
        return array_slice($rows, 0, $limit);
    }

    /** Shopify storefront adapter: works for Evergreen and Full Marks. */
    public static function shopify(string $host, array $collections, int $limit = 250): array
    {
        $rows = [];
        foreach ($collections as $col) {
            $j = self::json("https://{$host}/collections/{$col}/products.json?limit=250", 40);
            if (!$j || empty($j['products'])) continue;
            foreach ($j['products'] as $p) {
                $title = self::clean((string)($p['title'] ?? ''));
                if ($title === '') continue;
                $image = (string)($p['images'][0]['src'] ?? '');
                $handle = (string)($p['handle'] ?? '');
                $url  = $handle !== '' ? "https://{$host}/products/{$handle}" : "https://{$host}/collections/{$col}";
                $desc = self::clean((string)($p['body_html'] ?? ''));
                $isbn = self::detectIsbn($desc) ?: self::detectIsbn($title);
                $rows[] = [
                    'title'  => $title,
                    'url'    => $url,
                    'image'  => $image,
                    'isbn'   => $isbn,
                    'price'  => self::priceOf($p),
                    'author' => '',
                    'class'  => self::detectClass($title) ?: self::detectClassFromHandle($handle),
                ];
                if (count($rows) >= $limit) return $rows;
            }
        }
        return $rows;
    }

    public static function evergreen(int $limit = 250): array
    {
        return self::shopify('shop.evergreenpublications.in', ['icse-books', 'isc-books'], $limit);
    }

    public static function fullmarks(int $limit = 250): array
    {
        $rows = self::shopify('www.fmpl.in', ['icse-books', 'icse-class-10', 'icse-class-9', 'complete-study-material'], $limit);
        // Keep only ICSE / ISC titles
        $rows = array_values(array_filter($rows, function ($r) {
            return preg_match('/\bICSE\b|\bISC\b/i', $r['title']) === 1;
        }));
        return $rows;
    }

    /** OUP India: content listing pages, parsed server-side. */
    public static function oup(string $query = 'ICSE', int $limit = 120): array
    {
        $rows = [];
        foreach (self::OUP_SERIES as $series) {
            // Advanced search (GET /?s=..) matches the "ICSE" in the product description;
            // then cross-check the user's class on the product handle / title.
            $url = 'https://india.oup.com/contentlisting/?s=' . urlencode($query)
                 . '&listingType=Subject&subjectSeriesCode=' . $series
                 . '&numResultsPerPage=30&start=0&page=0&sortfield=relevance';
            $html = self::http($url, null, 40);
            if ($html === '') continue;

            // OUP redirects a bare "?s=ICSE" back to its home page; when that happens,
            // follow the same "contentlisting/?s=ICSE..." URL the site itself emits.
            if (stripos($html, 'id="result-list') === false
                && preg_match('#href="(?:https?://india\.oup\.com)?(/contentlisting/\?s=ICSE[^"]*)"#i', $html, $lm)) {
                $html = self::http(self::abs('https://india.oup.com', $lm[1]), null, 40) ?: $html;
            }

            // <a href="/product/{slug}-{isbn}">Title</a>
            if (preg_match_all('#href="([^"]*/product/[^"]+)"[^>]*>([^<]{3,200})</a>#i', $html, $m, PREG_SET_ORDER)) {
                foreach ($m as $p) {
                    $title = self::clean($p[2]);
                    if ($title === '') continue;
                    if (preg_match('/^(advanced search|view all|home|product)$/i', $title)) continue;
                    $isbn = self::detectIsbn($p[1]);
                    $single = self::detectClass($title);
                    $class  = $single !== '' ? $single : self::detectClassFromHandle($p[1]);
                    $rows[] = [
                        'title'  => $title,
                        'url'    => self::abs('https://india.oup.com', $p[1]),
                        'image'  => '',
                        'isbn'   => $isbn,
                        'price'  => '',
                        'author' => '',
                        'class'  => $class,
                    ];
                }
            }
            if (count($rows) >= $limit) break;
        }
        // De-dupe by URL
        $seen = []; $out = [];
        foreach ($rows as $r) { if (isset($seen[$r['url']])) continue; $seen[$r['url']] = 1; $out[] = $r; }
        return array_slice($out, 0, $limit);
    }

    /** Ratna Sagar: bookindex pages list series; each series' bookdetail page carries the ISBN table. */
    public static function ratnasagar(int $limit = 200): array
    {
        $rows  = [];
        $seen  = [];
        $maxDetailPerSeries = 8; // polite cap: a series page holds its full ISBN/price table

        foreach (self::RATNASAGAR as $mainId => $subject) {
            $html = self::http('https://www.ratnasagar.com/books/bookindex.aspx?MainID=' . $mainId, null, 40);
            if ($html === '') continue;

            // 1. Collect this series' bookdetail pages (one per sub-category/series).
            $details = [];
            if (preg_match_all('#href="([^"]*bookdetail[^"]+)"#i', $html, $m)) {
                foreach ($m[1] as $href) {
                    $url = self::abs('https://www.ratnasagar.com/books/bookindex.aspx', $href);
                    $details[$url] = true;
                }
            }
            $details = array_slice(array_keys($details), 0, $maxDetailPerSeries);

            // 2. Read the ISBN · Book Name · Price table from each detail page.
            foreach ($details as $detailUrl) {
                $d = self::http($detailUrl, null, 40);
                if ($d === '') continue;
                // Prices are separated by &nbsp; (U+00A0) after entity decoding, which
                // PHP's \s does not match — normalise it to a plain space first.
                $text = str_replace(["\xC2\xA0", "\xA0"], ' ', html_entity_decode(strip_tags($d), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $text = preg_replace('/\s+/', ' ', $text);
                if (!preg_match_all('#(97[89]\d{10})\s+(.+?)\s+Rs\s+([\d.,]+)#i', $text, $tm, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($tm as $t) {
                    $title = self::clean($t[2]);
                    $isbn  = $t[1];
                    if ($title === '' || mb_strlen($title) < 3) continue;
                    $key = mb_strtolower($title . '|' . $isbn);
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    $rows[] = [
                        'title'   => $title,
                        'url'     => $detailUrl,
                        'image'   => '',
                        'isbn'    => $isbn,
                        'price'   => '₹' . $t[3],
                        'author'  => '',
                        'class'   => self::detectClass($title),
                        'subject' => $subject,
                    ];
                    if (count($rows) >= $limit) return $rows;
                }
            }
        }
        return $rows;
    }

    /**
     * Open Library: catalogue index for one publisher, or the whole ICSE corpus.
     * $schoolOnly = true (default) drops higher-education titles (a Pearson "Marketing
     * Management" is not a school book) — it keeps ICSE/Junior/Dictionary/book titles.
     */
    public static function openLibrary(string $publisher = '', int $limit = 100, bool $schoolOnly = true): array
    {
        $q = '';
        if ($publisher !== '') {
            $q = 'publisher:"' . $publisher . '"';
            if ($schoolOnly) {
                $q .= ' AND (title:ICSE OR title:ISC OR title:Junior OR title:school OR title:english OR title:physics OR title:chemistry OR title:mathematics OR title:science OR title:geography OR title:history OR title:computer)';
            }
        } else {
            $q = '(title:ICSE OR title:ISC OR title:"Indian Certificate of Secondary Education")';
        }
        $url = 'https://openlibrary.org/search.json?q=' . urlencode($q)
             . '&fields=key,title,author_name,cover_i,isbn,first_publish_year,publisher,edition_key'
             . '&limit=' . max(1, min(100, $limit));
        $j = self::json($url, 30);
        if (!$j || empty($j['docs'])) return [];

        $rows = [];
        foreach ($j['docs'] as $d) {
            $title = self::clean((string)($d['title'] ?? ''));
            if ($title === '') continue;
            if ($schoolOnly && $publisher !== '' && !self::looksLikeSchoolBook($title)) continue;
            $work = (string)($d['key'] ?? '');
            $cover = !empty($d['cover_i']) ? 'https://covers.openlibrary.org/b/id/' . (int)$d['cover_i'] . '-M.jpg' : '';
            $isbn = '';
            if (!empty($d['isbn'])) {
                foreach ((array)$d['isbn'] as $i) { if (preg_match('/^97[89]\d{10}$/', (string)$i)) { $isbn = (string)$i; break; } }
            }
            $rows[] = [
                'title'  => $title,
                'url'    => $work !== '' ? 'https://openlibrary.org' . $work : 'https://openlibrary.org/search?q=' . urlencode($title),
                'image'  => $cover,
                'isbn'   => $isbn,
                'price'  => '',
                'author' => implode(', ', (array)($d['author_name'] ?? [])),
                'class'  => self::detectClass($title),
                'publisher' => implode(', ', array_slice((array)($d['publisher'] ?? []), 0, 2)),
            ];
        }
        return $rows;
    }

    /* ------------------------------------------------------------------ */
    /* Utilities                                                           */
    /* ------------------------------------------------------------------ */

    /** Heuristic: is this an ICSE/school-level title rather than a university textbook? */
    public static function looksLikeSchoolBook(string $title): bool
    {
        $t = mb_strtolower($title);
        foreach (['icse', 'isc', 'class', 'grade', 'junior', 'school', 'book 1', 'book 2', 'primary', 'middle',
                  'english', 'mathematics', 'maths', 'physics', 'chemistry', 'biology', 'science', 'history',
                  'geography', 'civics', 'computer', 'commerce', 'economics', 'hindi', 'sanskrit', 'arithmetic',
                  'grammar', 'workbook', 'reader', 'social'] as $needle) {
            if (mb_stripos($t, $needle) !== false) return true;
        }
        return false;
    }

    /**
     * Guard against UI junk picked up from dropdowns / buttons:
     * bare numbers or class labels ("10", "10 th"), navigation words ("View"),
     * and strings with no letters at all are never book titles.
     */
    public static function isBookTitle(string $title): bool
    {
        $t = trim($title);
        if (mb_strlen($t) < 6) return false;
        if (!preg_match('/[A-Za-z]{3,}/', $t)) return false;
        if (preg_match('/^(view|detail|details|more info|read more|buy now|add to cart|select|home|store|login)$/i', $t)) return false;
        if (preg_match('/^(\d{1,2}|\d{1,2}\s*th|class\s*\d{1,2}|grade\s*\d{1,2})$/i', $t)) return false;
        return true;
    }

    /** Absolute URL from a possibly-relative href (resolves ./ and ../ segments). */
    private static function abs(string $base, string $href): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES));
        if (preg_match('#^https?://#i', $href)) return $href;
        if (strpos($href, '//') === 0) return 'https:' . $href;

        $origin = preg_replace('#^(https?://[^/]+).*#', '$1', $base);
        $path   = preg_replace('#^(https?://[^/]+)#', '', $base);
        if ($href[0] === '/') return $origin . $href;

        // Resolve ../ against the base directory (Ratna Sagar links look like
        // "../bookdetail/x.aspx" from "/books/bookindex.aspx" -> "/bookdetail/x.aspx").
        $dir = rtrim(preg_replace('#[^/]*$#', '', $path), '/');
        foreach (explode('/', $href) as $seg) {
            if ($seg === '..') { $dir = rtrim(preg_replace('#/[^/]*$#', '', $dir), '/'); }
            elseif ($seg !== '.' && $seg !== '') { $dir .= '/' . $seg; }
        }
        return $origin . '/' . ltrim($dir, '/');
    }

    /** Read the price out of a Shopify product / WooCommerce product array. */
    private static function priceOf(array $p): string
    {
        // WooCommerce Store API: prices are minor units with a currency
        if (isset($p['prices']['price'])) {
            $minor = (int)$p['prices']['price'];
            $dec   = (int)($p['prices']['currency_minor_unit'] ?? 2);
            return number_format($minor / pow(10, $dec), 0, '.', '') . ' ' . ($p['prices']['currency_code'] ?? 'INR');
        }
        // Shopify products.json: variants[0].price
        if (isset($p['variants'][0]['price'])) return '₹' . $p['variants'][0]['price'];
        return '';
    }

    /* ------------------------------------------------------------------ */
    /* Public scrape entry point                                           */
    /* ------------------------------------------------------------------ */

    /** Cap on rows fetched per publisher before class/subject filtering (not the final limit). */
    const FETCH_PER_PUBLISHER = 600;

    /**
     * Scrape a publisher (or all publishers) into rows for `scraped_content`.
     *
     * $opts:
     *   publisher  string   source code (default 'all' = sweep every publisher)
     *   class      int|string  'Class 10' or 10; 0/'' = every class
     *   subject    string   ICSE subject filter (fuzzy)
     *   limit      int      max rows (default 120, max 400)
     *   verify     bool     drop rows whose product page does not answer (slow)
     */
    public static function scrape(array $opts = []): array
    {
        $publisher = strtolower(trim((string)($opts['publisher'] ?? 'all')));
        $class     = self::detectClass((string)($opts['class'] ?? ''));
        $subject   = trim((string)($opts['subject'] ?? ''));
        $limit     = max(1, min(400, (int)($opts['limit'] ?? 120)));
        $verify    = !empty($opts['verify']);

        $sources = self::sources();
        $codes   = ($publisher === '' || $publisher === 'all') ? array_keys($sources) : [$publisher];
        if (!isset($sources[$publisher]) && $publisher !== 'all' && $publisher !== '') {
            $codes = [$publisher];
        }

        // With a class/subject filter the adapter must hand us enough raw rows to
        // filter down, otherwise "Class 10" silently returns only the first page.
        $fetch = ($class !== '' || $subject !== '') ? self::FETCH_PER_PUBLISHER : $limit;

        $rows = [];
        $seen = []; // dedupe: normalised title + isbn + class

        foreach ($codes as $code) {
            $raw = self::booksFrom($code, $subject, $fetch);
            $publisherName = $sources[$code]['name'] ?? ucfirst($code);

            foreach ($raw as $b) {
                $title = trim((string)($b['title'] ?? ''));
                if ($title === '') continue;

                $bookClass = (string)($b['class'] ?? '');
                if ($class !== '' && $bookClass !== '' && $bookClass !== $class) continue;
                if ($class !== '' && $bookClass === '') continue; // a class filter is on, skip unknown

                $subjectName = (string)($b['subject'] ?? '');
                if ($subjectName === '') $subjectName = self::detectSubject($title, $subject !== '' ? $subject : 'General');
                if (!self::subjectMatches($subjectName, $subject)) continue;

                $key = mb_strtolower($title . '|' . ($b['isbn'] ?? '') . '|' . $bookClass);
                if (isset($seen[$key])) continue;
                $seen[$key] = 1;
                $url = (string)($b['url'] ?? '');
                if ($url === '') continue;
                if ($verify && !self::reachable($url)) continue;

                $price = trim((string)($b['price'] ?? ''));
                $desc  = sprintf(
                    '%s — %s %s. Official publisher page%s%s. %s',
                    $publisherName,
                    $bookClass !== '' ? $bookClass : 'ICSE',
                    $subjectName !== '' ? $subjectName : 'book',
                    $b['isbn'] ? ' · ISBN ' . $b['isbn'] : '',
                    $price ? ' · ' . $price : '',
                    'Catalogue entry scraped from ' . ($sources[$code]['site'] ?? $code) . '.'
                );

                $rows[] = [
                    'source'      => 'icse_' . $code,
                    'board'       => preg_match('/\bISC\b/i', $title) ? 'ISC' : 'ICSE',
                    'class_level' => $bookClass,
                    'subject'     => $subjectName,
                    'title'       => $title,
                    'description' => $desc,
                    'url'         => $url,
                    'type'        => 'book',
                ];
                if (count($rows) >= $limit) return $rows;
            }
        }
        return $rows;
    }

    /** Dispatch to the right adapter. */
    private static function booksFrom(string $code, string $subject, int $limit): array
    {
        $subjectQuery = $subject !== '' ? $subject : 'ICSE';
        switch ($code) {
            case 'selina':    return self::selina();
            case 'schand':    return self::schand($subjectQuery, $limit);
            case 'apc':       return self::apc($subjectQuery, $limit);
            case 'evergreen': return self::evergreen(max($limit, 250));
            case 'fullmarks': return self::fullmarks(max($limit, 250));
            case 'oup':       return self::oup($subjectQuery, $limit);
            case 'ratnasagar':return self::ratnasagar($limit);
            case 'pearson':   return self::openLibrary(self::openLibraryPublisher('pearson'), $limit);
            case 'goyal':     return self::openLibrary(self::openLibraryPublisher('goyal'), $limit);
            case 'openlibrary':
                return self::openLibrary('', $limit);
            default:          return [];
        }
    }

    /** HEAD the product page: HTTP < 400. */
    public static function reachable(string $url): bool
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => self::UA,
        ]);
        $ok = curl_exec($ch) !== false;
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $ok && $code > 0 && $code < 400;
    }

    /** Class-by-class summary for the UI (rows are counted lazily per publisher). */
    public static function summary(): array
    {
        $out = [];
        foreach (self::CLASSES as $n) {
            $out[$n] = [
                'label'    => 'Class ' . $n,
                'subjects' => self::SUBJECTS,
                'books'    => 0,
            ];
        }
        return $out;
    }
}
