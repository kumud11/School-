<?php
require_once __DIR__ . '/ncert_chapter_titles.php';

/**
 * NCERT Textbook Scraper (ncert.nic.in)
 * -------------------------------------
 * Scrapes official NCERT (CBSE) textbooks straight from the real site.
 *
 * Verified URL structure:
 *   Catalogue/JS map : https://ncert.nic.in/textbook.php
 *                      (one big HTML file; books are assigned in JS as
 *                       document.test.tbook.options[n].text="Book"; .value="textbook.php?CODE=0-N")
 *   Chapter PDF      : https://ncert.nic.in/textbook/pdf/{CODE}{NN}.pdf
 *                      verified: jemh101.pdf -> HTTP 206, application/pdf
 *
 * Chapter titles are NOT published as text on the site (the index only says
 * "Chapter 1", "Chapter 2" ...), so we combine the book title with the chapter
 * number. That is exactly what NCERT itself exposes.
 *
 * No API key. No JavaScript engine needed.
 */
class NcertScraper
{
    const BASE = 'https://ncert.nic.in/';

    private static $catalogueHtml = null;

    /* ------------------------------------------------------------------ */
    /* HTTP                                                                */
    /* ------------------------------------------------------------------ */

    public static function fetch(string $url, int $timeout = 40, bool $binary = false): ?string
    {
        if (!function_exists('curl_init')) {
            $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'userAgent' => 'Mozilla/5.0']]);
            $b = @file_get_contents($url, false, $ctx);
            return $b === false ? null : $b;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false, // ncert.nic.in serves an incomplete chain on some hosts
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36',
            CURLOPT_HTTPHEADER     => ['Accept: text/html,application/xhtml+xml,application/pdf', 'Accept-Language: en-IN,en;q=0.9'],
        ]);
        if (!$binary) {
            curl_setopt($ch, CURLOPT_ENCODING, '');
        }
        $body  = curl_exec($ch);
        $errno = curl_errno($ch);
        $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($errno || $body === false || $code >= 400) return null;
        return $body;
    }

    /** Is this a real, downloadable PDF? (HTTP + %PDF magic bytes) */
    public static function pdfExists(string $url): bool
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0',
            CURLOPT_RANGE          => '0-1023', // first KB is enough for the magic number
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return in_array($code, [200, 206], true) && strncmp((string)$body, '%PDF-', 5) === 0;
    }

    /* ------------------------------------------------------------------ */
    /* Catalogue                                                           */
    /* ------------------------------------------------------------------ */

    /** Always take the catalogue from a book page — it embeds the whole mapping. */
    public static function catalogueHtml(): ?string
    {
        if (self::$catalogueHtml !== null) return self::$catalogueHtml;

        // The catalogue page is ~600 KB and takes several seconds to fetch, so it
        // is cached to disk; otherwise every page load that shows the import form
        // would block for 10-30 s.
        $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ncert_catalogue.html';
        $maxAge    = 7 * 24 * 3600; // refresh weekly

        if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $maxAge) {
            $cached = @file_get_contents($cacheFile);
            if (is_string($cached) && strlen($cached) > 10000) {
                return self::$catalogueHtml = $cached;
            }
        }

        $html = self::fetch(self::BASE . 'textbook.php?jemh1=0-14', 60);
        if ($html !== null && strlen($html) > 10000) {
            @file_put_contents($cacheFile, $html);
            return self::$catalogueHtml = $html;
        }

        // Fetch failed: fall back to a stale cache rather than showing nothing.
        if (is_file($cacheFile)) {
            $cached = @file_get_contents($cacheFile);
            if (is_string($cached) && strlen($cached) > 10000) {
                return self::$catalogueHtml = $cached;
            }
        }
        return null;
    }

    /** In-memory cache of the parsed catalogue for this request. */
    private static $parsedCatalogue = null;

    /**
     * Parse every book in the site's JS map.
     * Returns: classNum => subjectName => [ ['code'=>..,'title'=>..,'last'=>N], ... ]
     *
     * The map is a chain of:
     *   else if((document.test.tclass.value==10) && (document.test.tsubject.options[sind].text=="Mathematics"))
     *   {
     *       document.test.tbook.options[1].text="Mathematics";
     *       document.test.tbook.options[1].value="textbook.php?jemh1=0-14"
     *       ...
     */
    public static function parseCatalogue(): array
    {
        if (self::$parsedCatalogue !== null) return self::$parsedCatalogue;

        $html = self::catalogueHtml();
        if ($html === null) return [];

        $out = [];
        // Real markup:
        //   else if((document.test.tclass.value==10) && (document.test.tsubject.options[sind].text=="Mathematics"))
        //   {
        //     document.test.tbook.options[0].text="..Select Book Title..";
        //     document.test.tbook.options[1].text="Mathematics";
        //     document.test.tbook.options[1].value="textbook.php?jemh1=0-14"
        //     ...
        //   }
        $pattern = '/tclass\.value\s*==\s*(\d+)\)\s*&&\s*\(document\.test\.tsubject\.options\[sind\]\.text\s*==\s*"([^"]+)"\s*\)\s*\)?\s*\{/i';
        if (!preg_match_all($pattern, $html, $m, PREG_OFFSET_CAPTURE)) return [];

        $count = count($m[0]);
        for ($i = 0; $i < $count; $i++) {
            $classNum = (int)$m[1][$i][0];
            $subject  = trim($m[2][$i][0]);
            $start    = $m[0][$i][1] + strlen($m[0][$i][0]);
            $end      = ($i + 1 < $count) ? $m[0][$i + 1][1] : $start + 12000;
            $block    = substr($html, $start, max(0, $end - $start));

            // Each book is TWO statements, e.g.
            //   document.test.tbook.options[1].text="Mathematics";
            //   document.test.tbook.options[1].value="textbook.php?jemh1=0-14"
            // Pair them by their option index so nothing is skipped.
            $idxTitles = [];
            if (preg_match_all('/\.options\[(\d+)\]\.text\s*=\s*"([^"]*)"/i', $block, $tm, PREG_SET_ORDER)) {
                foreach ($tm as $t) $idxTitles[(int)$t[1]] = $t[2];
            }
            if (preg_match_all('/\.options\[(\d+)\]\.value\s*=\s*"textbook\.php\?([a-zA-Z0-9]+)=(\d+)-(\d+)"/i', $block, $vm, PREG_SET_ORDER)) {
                foreach ($vm as $v) {
                    $idx   = (int)$v[1];
                    $title = trim(html_entity_decode($idxTitles[$idx] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $code  = strtolower($v[2]);
                    $first = (int)$v[3];
                    $last  = (int)$v[4];
                    if ($title === '' || mb_stripos($title, 'Select Book') !== false || $last < 1) continue;
                    if (isset($out[$classNum][$subject][$code])) continue;
                    $out[$classNum][$subject][$code] = [
                        'code'  => $code,
                        'title' => $title,
                        'first' => $first,
                        'last'  => $last,
                    ];
                }
            }
        }

        $clean = [];
        foreach ($out as $c => $subs) {
            ksort($subs);
            foreach ($subs as $s => $books) {
                $clean[$c][$s] = array_values($books);
            }
        }
        ksort($clean);
        return $clean;
    }

    /** Human-readable class label. */
    public static function classLabel(int $n): string
    {
        $map = [
            1 => 'Class 1', 2 => 'Class 2', 3 => 'Class 3', 4 => 'Class 4', 5 => 'Class 5',
            6 => 'Class 6', 7 => 'Class 7', 8 => 'Class 8', 9 => 'Class 9', 10 => 'Class 10',
            11 => 'Class 11', 12 => 'Class 12', 13 => 'Class 11 & 12',
        ];
        return $map[$n] ?? ('Class ' . $n);
    }

    /* ------------------------------------------------------------------ */
    /* Chapters                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Build the chapter list for one book.
     * $last = highest chapter number (from the catalogue, e.g. jemh1 -> 14).
     * $titles = optional [1=>'Real Numbers', ...]; when omitted the built-in
     *           chapter-title map for this book code is used.
     */
    public static function chapters(string $code, string $bookTitle, int $last, array $titles = []): array
    {
        if (empty($titles)) {
            $titles = NcertChapterTitles::forBook($code);
        }

        $list = [];
        for ($i = 1; $i <= $last; $i++) {
            $name = $titles[$i] ?? ('Chapter ' . $i);
            $list[] = [
                'no'    => $i,
                'name'  => $name,
                'title' => $bookTitle . ' — ' . $name,
                'pdf'   => self::BASE . 'textbook/pdf/' . $code . str_pad((string)$i, 2, '0', STR_PAD_LEFT) . '.pdf',
                'page'  => self::BASE . 'textbook.php?' . $code . '=' . $i . '-' . $last,
            ];
        }
        return $list;
    }

    /**
     * Language variants in the catalogue are inconsistent: some titles carry
     * an explicit suffix like "Kriti-I (Hindi)", others are just a Hindi/Urdu
     * title with no marker ("Vigyan", "Ganita Prakash").
     * Returns one of: English | Hindi | Urdu | Sanskrit | Tamil | ... | '' (unknown)
     */
    public static function languageOf(string $title): string
    {
        // 1. Explicit suffix wins.
        if (preg_match('/\(([^)]+)\)\s*$/', $title, $m)) {
            $lang = trim($m[1]);
            if (stripos($lang, 'English') !== false) return 'English';
            if (stripos($lang, 'Hindi')   !== false) return 'Hindi';
            if (stripos($lang, 'Urdu')    !== false) return 'Urdu';
            if (stripos($lang, 'Sanskrit') !== false) return 'Sanskrit';
            return $lang;
        }

        // 2. Known Hindi/Urdu title words (NCERT uses these as titles).
        //    Note: "Ganita Prakash" is the *English-medium* Maths book, so it is
        //    deliberately absent from this list.
        $hindi = ['vigyan','ganit','vasant','durva','kriti','kaushal','samaj','bharat',
                  'hamare','zameen','riyazi','apni','zuban','jismani','taleem','mazi','siyasi',
                  'khel','khilone','jigyasa','hindi','tajassus'];
        $lower = mb_strtolower($title);
        foreach ($hindi as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . '\b/', $lower)) return 'Hindi';
        }

        // 2b. Urdu titles that carry no explicit suffix.
        if (preg_match('/\b(riyazi|tajassus|urdu)\b/', $lower)) return 'Urdu';

        // 3. Other Indian-language scripts / names.
        foreach (['kannada','malayalam','marathi','nepali','punjabi','santhali','tamil','telugu','bengali','gujarati','odisha','odia'] as $w) {
            if (strpos($lower, $w) !== false) return ucfirst($w);
        }

        // 4. Otherwise treat as the default English edition.
        return 'English';
    }

    /** If a subject name is itself a language, return it (else ''). */
    public static function subjectLanguage(string $subject): string
    {
        $s = mb_strtolower(trim($subject));
        foreach (['hindi','urdu','sanskrit','tamil','telugu','kannada','malayalam','marathi',
                  'nepali','punjabi','bengali','gujarati','odia','odisha','santhali','assamese',
                  'kashmiri','sindhi','konkani','manipuri','bodo','dogri','maithili'] as $lang) {
            if ($s === $lang) return ucfirst($lang);
        }
        if ($s === 'english') return 'English';
        return '';
    }

    /** Strip the language suffix so books group cleanly by title. */
    public static function baseTitle(string $title): string
    {
        return trim(preg_replace('/\s*\([^)]+\)\s*$/', '', $title));
    }

    /**
     * Scrape into flat rows ready for `scraped_content`.
     *
     * $opts:
     *   class    int|string  restrict to one class (e.g. 10)
     *   subject  string      subject filter (case-insensitive substring)
     *   limit_books    int   max books (default 6)
     *   limit_chapters int   max chapters per book (default 20)
     *   verify         bool  HEAD-check each PDF is real (slower, default false)
     */
    public static function scrape(array $opts = []): array
    {
        $cat = self::parseCatalogue();
        if (empty($cat)) return [];

        $class   = $opts['class'] ?? null;
        $subject = trim((string)($opts['subject'] ?? ''));
        $language = trim((string)($opts['language'] ?? 'English'));
        $maxBooks    = max(1, min(40, (int)($opts['limit_books'] ?? 6)));
        $maxChapters = max(1, min(40, (int)($opts['limit_chapters'] ?? 20)));
        $verify      = !empty($opts['verify']);

        $rows = [];
        $booksDone = 0;
        $pending = [];

        foreach ($cat as $classNum => $subjects) {
            if ($class !== null && $class !== '' && (string)$classNum !== (string)$class) continue;
            foreach ($subjects as $subjName => $books) {
                if ($subject !== '' && mb_stripos($subjName, $subject) === false) continue;

                // If the SUBJECT itself is a language ("Hindi", "Urdu", "Kannada"...),
                // every book under it belongs to that language.
                $subjectLang = self::subjectLanguage($subjName);

                foreach ($books as $book) {
                    $titleLang = self::languageOf($book['title']);
                    $resolved  = $subjectLang !== '' ? $subjectLang : $titleLang;
                    $wantLang  = $language === '' ? '' : $language;
                    if (mb_strtolower($resolved) !== mb_strtolower($wantLang)) continue;

                    // Main textbooks first, then exemplars / supplements.
                    $display = self::baseTitle($book['title']);
                    $isExtra = (bool)preg_match('/exemplar|supplement|answer|lab\s*manual|practical|\bclass\s*\d+\b/i', $display);
                    $bucket  = $isExtra ? 'extra' : 'main';
                    // Within a bucket, books we have real chapter titles for rank first.
                    $hasTitles = !empty(NcertChapterTitles::forBook($book['code']));
                    $pending[$classNum][$subjName][$bucket][] = [
                        'book' => $book, 'display' => $display, 'rank' => $hasTitles ? 0 : 1,
                    ];
                }
            }
        }

        foreach ($pending as $classNum => $subjects) {
            ksort($subjects);
            foreach ($subjects as $subjName => $buckets) {
                $seenTitles = [];
                foreach (['main', 'extra'] as $bucket) {
                    $entries = $buckets[$bucket] ?? [];
                    usort($entries, function ($a, $b) {
                        return ($a['rank'] ?? 1) <=> ($b['rank'] ?? 1);
                    });
                    foreach ($entries as $entry) {
                        if ($booksDone >= $maxBooks) break 3;
                        // The catalogue lists some books twice under different codes
                        // (e.g. Honeysuckle = fepr1 and fehl1). Keep the first only.
                        $key = mb_strtolower($entry['display']);
                        if (isset($seenTitles[$key])) continue;
                        $seenTitles[$key] = true;

                        $book    = $entry['book'];
                        $display = $entry['display'];
                        $chs = self::chapters($book['code'], $display, $book['last']);
                        // Avoid "Science — Science": when the book title just repeats the
                        // subject, show the chapter name on its own.
                        $sameAsSubject = mb_strtolower($display) === mb_strtolower($subjName);
                        foreach (array_slice($chs, 0, $maxChapters) as $ch) {
                            if ($verify && !self::pdfExists($ch['pdf'])) continue;
                            $rows[] = [
                                'source'      => 'ncert',
                                'board'       => 'CBSE',
                                'class_level' => self::classLabel((int)$classNum),
                                'subject'     => $subjName,
                                'title'       => $sameAsSubject ? $ch['name'] : $ch['title'],
                                'description' => sprintf('NCERT %s %s — %s, chapter %d. Official PDF from ncert.nic.in.',
                                                 self::classLabel((int)$classNum), $subjName,
                                                 $sameAsSubject ? 'Textbook' : $display, $ch['no']),
                                'url'         => $ch['pdf'],
                                'type'        => 'pdf',
                            ];
                        }
                        $booksDone++;
                    }
                }
            }
        }
        return $rows;
    }

    /** Compact list for the UI dropdown: classes and their subjects/book counts. */
    public static function summary(): array
    {
        $cat = self::parseCatalogue();
        $out = [];
        foreach ($cat as $classNum => $subjects) {
            $bookCount = 0;
            foreach ($subjects as $books) $bookCount += count($books);
            $out[(int)$classNum] = [
                'label'    => self::classLabel((int)$classNum),
                'subjects' => array_keys($subjects),
                'books'    => $bookCount,
            ];
        }
        ksort($out);
        return $out;
    }
}
