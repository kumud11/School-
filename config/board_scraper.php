<?php
/**
 * Multi-board textbook scraper.
 * ----------------------------------------------------------------------------
 * One interface for every Indian board whose textbooks can be scraped:
 *
 *   NcertBooks::class   -> CBSE  (ncert.nic.in)        — implemented in ncert_scraper.php
 *   BalbharatiBooks     -> Maharashtra State Board      — this file
 *   IcsePublisherScraper-> ICSE / ISC publisher catalogues (Selina, S. Chand, APC,
 *                          Evergreen, Full Marks, OUP India, Ratna Sagar, Open Library)
 *                          — implemented in icse_publisher_scraper.php
 *
 * Every adapter exposes the same contract so the UI can treat boards uniformly:
 *   ::boards()                  -> [ ['code'=>'cbse','name'=>'CBSE (NCERT)','source'=>'ncert.nic.in'], ... ]
 *   ::summary($board)           -> [ classNum => ['label'=>, 'subjects'=>[], 'books'=>N] ]
 *   ::scrape($board, $opts)     -> rows ready for `scraped_content`
 */
require_once __DIR__ . '/ncert_scraper.php';
require_once __DIR__ . '/icse_publisher_scraper.php';

/* ============================================================================
 * Maharashtra State Board — e-Balbharati (books.ebalbharati.in)
 * ----------------------------------------------------------------------------
 * The site is an ASP.NET WebForms page whose grid is filled by an
 * UpdatePanel postback. Protocol verified against the live site:
 *
 *   ScriptManager1      = upMain|upBtn
 *   __EVENTTARGET       = upBtn
 *   __EVENTARGUMENT     = "<filter ids>#<page>"
 *   txtSelected         = "<filter ids>"
 *   rdbYear / txtyear   = syllabus year (2026)
 *
 * Filter ids:  <class> <medium> <subject>  e.g. "210 303 402"
 *   210..212 -> standards 10..12      303 -> English medium
 *   402 -> Mathematics
 *
 * Each book row then carries:
 *   title  : class=divbooknm title='...'
 *   pdf    : https://ebooks.ebalbharati.in/pdfs/{ID}.pdf
 * ==========================================================================*/
class BalbharatiBooks
{
    const BASE  = 'https://books.ebalbharati.in/';
    const PDF   = 'https://ebooks.ebalbharati.in/pdfs/';
    const YEAR  = '2026';

    /** Standard number -> filter id */
    const CLASS_IDS = [1=>201, 2=>202, 3=>203, 4=>204, 5=>205, 6=>206, 7=>207, 8=>208, 9=>209, 10=>210, 11=>211, 12=>212];

    /** Medium -> filter id */
    const MEDIUM_IDS = ['Marathi'=>301, 'Hindi'=>302, 'English'=>303, 'Urdu'=>304, 'Kannada'=>305, 'Gujarati'=>306, 'Sindhi'=>307, 'Telugu'=>308];

    /** Subject -> filter id */
    const SUBJECT_IDS = [
        'Marathi' => 401, 'Hindi' => 401, 'English' => 401, 'Mathematics' => 402,
        'Science' => 403, 'Social Science' => 404, 'History' => 405, 'Geography' => 406,
        'Civics' => 407, 'Economics' => 408, 'Commerce' => 409, 'Book Keeping' => 410,
        'Physics' => 411, 'Chemistry' => 412, 'Biology' => 413, 'Drawing' => 414,
    ];

    private static $jar = null;

    /* ------------------------------------------------------------------ */
    private static function http(string $url, ?array $post = null, int $timeout = 60): string
    {
        if (self::$jar === null) self::$jar = tempnam(sys_get_temp_dir(), 'bal');

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR      => self::$jar,
            CURLOPT_COOKIEFILE     => self::$jar,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = curl_exec($ch);
        curl_close($ch);
        return (string)$body;
    }

    private static function hidden(string $html, string $id): string
    {
        if (preg_match('/name="' . preg_quote($id, '/') . '"[^>]*value="([^"]*)"/s', $html, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        return '';
    }

    /* ------------------------------------------------------------------ */
    /** Is the site reachable and does it look like the e-Balbharati grid? */
    public static function available(): bool
    {
        $html = self::http(self::BASE, null, 25);
        return strpos($html, 'txtSelected') !== false;
    }

    /**
     * Query one class/medium/subject and return the books.
     * Returns: [ ['id'=>..,'title'=>..,'pdf'=>..,'cover'=>..], ... ]
     */
    public static function books(?int $class = null, string $medium = 'English', string $subject = '', int $page = 1): array
    {
        $home = self::http(self::BASE);
        if ($home === '') return [];

        $filters = [];
        if ($class !== null && isset(self::CLASS_IDS[$class])) $filters[] = self::CLASS_IDS[$class];
        if (isset(self::MEDIUM_IDS[$medium]))                 $filters[] = self::MEDIUM_IDS[$medium];
        if ($subject !== '' && isset(self::SUBJECT_IDS[$subject])) $filters[] = self::SUBJECT_IDS[$subject];
        $sel = implode(' ', $filters);

        $post = [
            'ScriptManager1'       => 'upMain|upBtn',
            '__EVENTTARGET'        => 'upBtn',
            '__EVENTARGUMENT'      => $sel . '#' . max(1, $page),
            '__VIEWSTATE'          => self::hidden($home, '__VIEWSTATE'),
            '__VIEWSTATEGENERATOR' => self::hidden($home, '__VIEWSTATEGENERATOR'),
            '__EVENTVALIDATION'    => self::hidden($home, '__EVENTVALIDATION'),
            'rdbYear'              => self::YEAR,
            'txtyear'              => self::YEAR,
            'txtSelected'          => $sel,
        ];

        $html = self::http(self::BASE, $post, 90);
        return self::parseBooks($html);
    }

    /** Parse book cards out of a grid response. */
    public static function parseBooks(string $html): array
    {
        $out = [];
        // <div ... onclick='openpdf(ID)'> ... <div class=divbooknm title='TITLE'>
        if (preg_match_all("/openpdf\((\d+)\)/", $html, $m)) {
            $ids = array_values(array_unique($m[1]));
            foreach ($ids as $id) {
                // find the title that follows this id within its card
                $pattern = "/openpdf\(" . preg_quote($id, '/') . "\)[\s\S]{0,1200}?divbooknm[^>]*title='([^']*)'/";
                $title = '';
                if (preg_match($pattern, $html, $t)) {
                    $title = trim(html_entity_decode($t[1], ENT_QUOTES, 'UTF-8'));
                }
                if ($title === '') {
                    if (preg_match("/openpdf\(" . preg_quote($id, '/') . "\)[\s\S]{0,1200}?divbooknm[^>]*>([^<]+)</", $html, $t2)) {
                        $title = trim(html_entity_decode($t2[1], ENT_QUOTES, 'UTF-8'));
                    }
                }
                if ($title === '') continue;
                $out[$id] = [
                    'id'    => $id,
                    'title' => $title,
                    'pdf'   => self::PDF . $id . '.pdf',
                    'cover' => self::BASE . 'BookCovers/' . $id . '.jpg',
                ];
            }
        }
        return array_values($out);
    }

    /** Total number of pages in the last grid response. */
    public static function pageCount(string $html): int
    {
        if (preg_match('/id="lblNoOfPages"[^>]*>\s*(\d+)\s*</', $html, $m)) return max(1, (int)$m[1]);
        return 1;
    }

    /**
     * Work out the subject from a Balbharati book title.
     * Titles are in the state language (e.g. "१० वी गणित भाग - १ इंग्रजी"), so we
     * match on Marathi/Hindi keywords as well as the English subject name.
     */
    public static function detectSubject(string $title, string $fallback = ''): string
    {
        // Balbharati appends the MEDIUM to every title, e.g.
        //   "१० वी गणित भाग - १ इंग्रजी"  (Mathematics, English medium)
        // That suffix must not be mistaken for the subject, so remove it first.
        // BUT if the word before it is a book-series name (सुगमभारती, अक्षरभारती),
        // the language word IS the subject — keep it.
        $t = $title;
        $series = ['सुगमभारती', 'अक्षरभारती', 'कुमारभारती', 'बालभारती'];
        $isSeries = false;
        foreach ($series as $sname) {
            if (mb_stripos($title, $sname) !== false) { $isSeries = true; break; }
        }
        if (!$isSeries) {
            $mediumSuffix = ['इंग्रजी', 'मराठी', 'हिंदी', 'हिन्दी', 'उर्दू', 'कन्नड', 'गुजराती',
                             'तेलुगु', 'संस्कृत', 'संस्कृतम्', 'फ्रेंच', 'जर्मन', 'english', 'marathi', 'hindi'];
            foreach ($mediumSuffix as $ms) {
                $stripped = preg_replace('/\s*' . preg_quote($ms, '/') . '\s*(?:medium)?\s*$/iu', '', $t);
                if ($stripped !== $t && mb_strlen(trim($stripped)) > 3) {
                    $t = $stripped;
                    break;
                }
            }
        }

        $t = mb_strtolower($t);
        $rules = [
            // Language names first — more specific than the book-series names
            // (e.g. "सुगमभारती कन्नड" is a Kannada book, not Marathi).
            'Kannada'        => ['कन्नड', 'kannada'],
            'French'         => ['फ्रेंच', 'फ्रेन्च', 'french'],
            'German'         => ['जर्मन', 'german'],
            'Gujarati'       => ['गुजराती', 'gujarati'],
            'Telugu'         => ['तेलुगु', 'telugu'],
            'Urdu'           => ['उर्दू', 'urdu'],
            'Sanskrit'       => ['संस्कृत', 'sanskrit'],
            'Hindi'          => ['हिंदी', 'हिन्दी', 'hindi'],
            'English'        => ['इंग्रजी', 'english'],
            'Marathi'        => ['मराठी', 'marathi', 'बालभारती', 'सुगमभारती', 'अक्षरभारती', 'कुमारभारती'],
            // Subjects
            'Mathematics'    => ['गणित', 'mathematics', 'maths'],
            'Science'        => ['विज्ञान', 'विज्ञान व तंत्रज्ञान', 'science'],
            'History'        => ['इतिहास', 'history'],
            'Geography'      => ['भूगोल', 'geography'],
            'Civics'         => ['नागरिकशास्त्र', 'civics', 'नागरी'],
            'Economics'      => ['अर्थशास्त्र', 'economics'],
            'Commerce'       => ['वाणिज्य', 'commerce'],
            'Book Keeping'   => ['पुस्तकपालन', 'book keeping', 'book-keeping'],
            'Physics'        => ['भौतिक', 'physics'],
            'Chemistry'      => ['रसायन', 'chemistry'],
            'Biology'        => ['जीवशास्त्र', 'biology'],
            'Drawing'        => ['चित्रकला', 'drawing'],
        ];
        foreach ($rules as $subject => $needles) {
            foreach ($needles as $n) {
                if ($n !== '' && mb_stripos($t, $n) !== false) return $subject;
            }
        }
        return $fallback !== '' ? $fallback : 'General';
    }

    /* ------------------------------------------------------------------ */
    /**
     * Scrape every book for a class (all subjects), or one subject.
     * $opts: class (int, required), medium, subject, limit
     */
    public static function scrape(array $opts = []): array
    {
        $class   = isset($opts['class']) ? (int)$opts['class'] : 0;
        $medium  = $opts['medium'] ?? 'English';
        $subject = trim((string)($opts['subject'] ?? ''));
        $limit   = max(1, min(60, (int)($opts['limit'] ?? 40)));

        if ($class < 1) return [];

        // No subject given: sweep each known subject filter for this class.
        $subjects = $subject !== '' ? [$subject] : array_keys(self::SUBJECT_IDS);

        $rows  = [];
        $seen  = [];
        foreach ($subjects as $subj) {
            // Walk every page of this filter so a class listing is complete.
            $allBooks = [];
            $page = 1; $maxPages = 1;
            do {
                $home = self::http(self::BASE);
                if ($home === '') break;
                $filters = [];
                if (isset(self::CLASS_IDS[$class]))     $filters[] = self::CLASS_IDS[$class];
                if (isset(self::MEDIUM_IDS[$medium]))   $filters[] = self::MEDIUM_IDS[$medium];
                if (isset(self::SUBJECT_IDS[$subj]))    $filters[] = self::SUBJECT_IDS[$subj];
                $sel = implode(' ', $filters);

                $html = self::http(self::BASE, [
                    'ScriptManager1'       => 'upMain|upBtn',
                    '__EVENTTARGET'        => 'upBtn',
                    '__EVENTARGUMENT'      => $sel . '#' . $page,
                    '__VIEWSTATE'          => self::hidden($home, '__VIEWSTATE'),
                    '__VIEWSTATEGENERATOR' => self::hidden($home, '__VIEWSTATEGENERATOR'),
                    '__EVENTVALIDATION'    => self::hidden($home, '__EVENTVALIDATION'),
                    'rdbYear'              => self::YEAR,
                    'txtyear'              => self::YEAR,
                    'txtSelected'          => $sel,
                ], 90);

                $maxPages = self::pageCount($html);
                $page_books = self::parseBooks($html);
                if (empty($page_books)) break;
                $allBooks = array_merge($allBooks, $page_books);
                $page++;
            } while ($page <= min($maxPages, 10)); // cap at 10 pages per filter

            foreach ($allBooks as $b) {
                if (isset($seen[$b['id']])) continue;
                $seen[$b['id']] = true;

                $rows[] = [
                    'source'      => 'balbharati',
                    'board'       => 'Maharashtra State Board',
                    'class_level' => 'Class ' . $class,
                    'subject'     => self::detectSubject($b['title'], $subj),
                    'title'       => self::readableTitle($b['title'], $class, $medium, $subj),
                    'description' => sprintf('Maharashtra State Board (Balbharati) — %s, %s medium. Official PDF from ebalbharati.in.',
                                     'Class ' . $class, $medium),
                    'url'         => $b['pdf'],
                    'type'        => 'pdf',
                ];
                if (count($rows) >= $limit) return $rows;
            }
        }
        return $rows;
    }

    /**
     * Build a title that is useful to an English-speaking user.
     * Balbharati titles look like "१० वी गणित भाग-१ इंग्रजी" (Marathi script);
     * we keep the original in the title but lead with a readable English label.
     */
    public static function readableTitle(string $raw, int $class, string $medium, string $subject): string
    {
        $subject = self::detectSubject($raw, $subject);

        // Detect a "part" number, e.g. भाग - १ / भाग १, or "Part I"
        $part = '';
        $map  = ['१'=>'1','२'=>'2','३'=>'3','४'=>'4','५'=>'5','६'=>'6','७'=>'7','८'=>'8','९'=>'9','०'=>'0'];
        if (preg_match('/भाग\s*[-–]?\s*([१-९0-9]+)/u', $raw, $m)) {
            $part = ' Part ' . strtr($m[1], $map);
        } elseif (preg_match('/\bpart\s*([ivx1-9]+)/i', $raw, $m)) {
            $part = ' Part ' . strtoupper($m[1]);
        }

        $label = sprintf('Class %d %s%s', $class, $subject, $part);
        if ($medium !== 'English') $label .= ' (' . $medium . ' medium)';

        return $label . ' — ' . $raw;
    }

    /** Classes that actually have books (probe class 1..12 quickly). */
    public static function summary(): array
    {
        $out = [];
        foreach (self::CLASS_IDS as $n => $id) {
            $out[$n] = [
                'label'    => 'Class ' . $n,
                'subjects' => array_keys(self::SUBJECT_IDS),
                'books'    => 0,   // filled lazily by the UI on demand
            ];
        }
        return $out;
    }
}

/* ============================================================================
 * Unified facade used by the UI
 * ==========================================================================*/
class BoardScraper
{
    public static function boards(): array
    {
        $boards = [
            'cbse' => [
                'name'   => 'CBSE (NCERT)',
                'source' => 'ncert.nic.in',
                'note'   => 'Official NCERT textbooks, all classes and core subjects.',
            ],
            'maharashtra' => [
                'name'   => 'Maharashtra State Board',
                'source' => 'ebalbharati.in',
                'note'   => 'Balbharati textbooks (Marathi / English / Hindi medium).',
            ],
            'icse' => [
                'name'   => 'ICSE / ISC (Private Publishers)',
                'source' => 'selina · S. Chand · APC · Evergreen · OUP · Ratna Sagar',
                'note'   => 'Book catalogues of the Indian ICSE/ISC publishers. Pick a publisher in the form.',
            ],
        ];
        // Each publisher is also selectable on its own, so the UI dropdown can
        // list "ICSE · Selina", "ICSE · S. Chand", ... directly.
        foreach (IcsePublisherScraper::sources() as $code => $s) {
            $boards['icse_pub_' . $code] = [
                'name'     => 'ICSE · ' . $s['name'],
                'source'   => $s['site'],
                'note'     => $s['note'],
                'publisher'=> $code,
            ];
        }
        return $boards;
    }

    /** Public publishers available for the ICSE board. */
    public static function icsePublishers(): array
    {
        return IcsePublisherScraper::sources();
    }

    /** Class/subject summary for a board, in the shape the UI expects. */
    public static function summary(string $board): array
    {
        if ($board === 'maharashtra') return BalbharatiBooks::summary();
        if ($board === 'icse' || strpos($board, 'icse_pub_') === 0) return IcsePublisherScraper::summary();
        return NcertScraper::summary();
    }

    /** Unified scrape across boards. */
    public static function scrape(string $board, array $opts = []): array
    {
        if ($board === 'maharashtra') return BalbharatiBooks::scrape($opts);
        if ($board === 'icse') {
            $opts['publisher'] = $opts['publisher'] ?? 'all';
            return IcsePublisherScraper::scrape($opts);
        }
        if (strpos($board, 'icse_pub_') === 0) {
            $opts['publisher'] = substr($board, strlen('icse_pub_'));
            return IcsePublisherScraper::scrape($opts);
        }
        return NcertScraper::scrape($opts);
    }
}
