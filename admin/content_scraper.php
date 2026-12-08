<?php
// Partial included by admin/index.php (page=content_scraper)
// __DIR__-based paths so this works regardless of the current working directory.
require_once __DIR__ . '/../config/free_apis.php';
require_once __DIR__ . '/../config/board_scraper.php';

$message = '';
$error = '';
$results = [];
$ncert_summary = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['scrape'])) {
    $query   = sanitize($_POST['query'] ?? '');
    $class   = sanitize($_POST['class'] ?? '');
    $subject = sanitize($_POST['subject'] ?? '');
    $board   = sanitize($_POST['board'] ?? '');
    $limit   = min(30, (int)($_POST['limit'] ?? 10));
    $save    = isset($_POST['save_results']);
    $only    = isset($_POST['sources']) && is_array($_POST['sources']) ? $_POST['sources'] : null;

    if (strlen($query) < 3 && $class === '' && $subject === '') {
        $error = 'Enter a search term (3+ chars) or pick a class/subject.';
    } else {
        $results = FreeContentScraper::search($query, [
            'class' => $class, 'subject' => $subject, 'board' => $board, 'limit' => $limit, 'sources' => $only,
        ]);
        if (empty($results)) {
            $error = 'No content found for this search. Try broader terms or different sources.';
        } elseif ($save) {
            $saved = FreeContentScraper::save($results, $_SESSION['user_id'], $class, $subject, $board);
            $message = "Found " . count($results) . " results — saved $saved to the scraped content library.";
            logActivity($_SESSION['user_id'], "Admin scraped & saved $saved free content items (query: $query)", 'admin/content_scraper.php');
        }
    }
}

// ---- NCERT textbook import (real chapters + PDF links from ncert.nic.in) ----
// ---- Textbook import for any supported board ----
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['scrape_board'])) {
    $b_board   = preg_replace('/[^a-z_]/', '', (string)($_POST['board_code'] ?? 'cbse'));
    $b_class   = (int)($_POST['board_class'] ?? 0);
    $b_subject = sanitize($_POST['board_subject'] ?? '');
    $b_medium  = sanitize($_POST['board_medium'] ?? 'English');
    $b_limit   = max(1, min(60, (int)($_POST['board_limit'] ?? 20)));
    $b_save    = isset($_POST['save_results']);

    $boards = BoardScraper::boards();
    if (!isset($boards[$b_board])) {
        $error = 'Unknown board selected.';
    } elseif ($b_class <= 0 && strpos($b_board, 'icse') !== 0) {
        $error = 'Choose a class.';
    } else {
        @set_time_limit(300);
        $t0 = microtime(true);
        if ($b_board === 'maharashtra') {
            $results = BoardScraper::scrape('maharashtra', [
                'class' => $b_class, 'medium' => $b_medium, 'subject' => $b_subject, 'limit' => $b_limit,
            ]);
        } elseif (strpos($b_board, 'icse') === 0) {
            // ICSE: scrape one publisher, or 'all' of them, from their live catalogues.
            $results = BoardScraper::scrape($b_board, [
                'publisher' => sanitize($_POST['icse_publisher'] ?? 'all'),
                'class'     => $b_class > 0 ? $b_class : '',
                'subject'   => $b_subject,
                'limit'     => max(10, min(400, (int)($_POST['board_limit'] ?? 120))),
            ]);
        } else {
            $results = BoardScraper::scrape('cbse', [
                'class' => $b_class, 'subject' => $b_subject, 'language' => $b_medium,
                'limit_books' => max(1, min(20, (int)($_POST['ncert_books'] ?? 6))), 'limit_chapters' => 40,
            ]);
        }
        $elapsed = round((microtime(true) - $t0) * 1000);
        if (empty($results)) {
            $error = 'No books found for that selection on ' . $boards[$b_board]['name'] . '.';
        } elseif ($b_save) {
            $saved = FreeContentScraper::save($results, $_SESSION['user_id'], '', $b_subject, $boards[$b_board]['name']);
            $message = $boards[$b_board]['name'] . ': ' . count($results) . " items found — saved $saved ({$elapsed} ms).";
            logActivity($_SESSION['user_id'], "Admin imported $saved items from {$boards[$b_board]['name']}", 'admin/content_scraper.php');
        } else {
            $message = $boards[$b_board]['name'] . ': ' . count($results) . " items found ({$elapsed} ms).";
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['scrape_ncert'])) {
    $n_class   = (int)($_POST['ncert_class'] ?? 0);
    $n_subject = sanitize($_POST['ncert_subject'] ?? '');
    $n_books   = max(1, min(20, (int)($_POST['ncert_books'] ?? 3)));
    $n_chaps   = max(1, min(40, (int)($_POST['ncert_chapters'] ?? 12)));
    $n_verify  = isset($_POST['ncert_verify']);
    $n_save    = isset($_POST['save_results']);

    if ($n_class <= 0) {
        $error = 'Choose a class for the NCERT import.';
    } else {
        @set_time_limit(300);
        $t0 = microtime(true);
        $results = NcertScraper::scrape([
            'class' => $n_class, 'subject' => $n_subject,
            'limit_books' => $n_books, 'limit_chapters' => $n_chaps, 'verify' => $n_verify,
            'language' => sanitize($_POST['ncert_language'] ?? 'English'),
        ]);
        $elapsed = round((microtime(true) - $t0) * 1000);
        if (empty($results)) {
            $error = 'No NCERT chapters found for that class/subject.';
        } else {
            if ($n_save) {
                $saved = FreeContentScraper::save($results, $_SESSION['user_id'], '', $n_subject, 'CBSE');
                $message = 'NCERT import: ' . count($results) . " chapters found — saved $saved ({$elapsed} ms).";
                logActivity($_SESSION['user_id'], "Admin imported $saved NCERT chapters (class $n_class)", 'admin/content_scraper.php');
            } else {
                $message = 'NCERT import: ' . count($results) . " chapters found ({$elapsed} ms).";
            }
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['delete_saved'])) {
    $id = (int)$_POST['saved_id'];
    $pdo->prepare("DELETE FROM scraped_content WHERE id = ?")->execute([$id]);
    $message = 'Saved item deleted.';
}

// NCERT catalogue summary for the import form (classes -> subjects)
try {
    $ncert_summary = NcertScraper::summary();
} catch (\Throwable $e) {
    $ncert_summary = [];
}
$textbook_boards = BoardScraper::boards();

// ICSE board state: which publisher list to show + the publishers themselves.
$icse_publishers = IcsePublisherScraper::sources();
$sel_board       = preg_replace('/[^a-z_]/', '', (string)($_POST['board_code'] ?? 'cbse'));
$sel_publisher   = preg_replace('/[^a-z]/', '', (string)($_POST['icse_publisher'] ?? 'all'));
$is_icse         = strpos($sel_board, 'icse') === 0;
if (strpos($sel_board, 'icse_pub_') === 0) {
    $sel_publisher = substr($sel_board, strlen('icse_pub_'));
}
if (!isset($icse_publishers[$sel_publisher])) $sel_publisher = 'all';

// Stats
$stats = $pdo->query("
    SELECT source, COUNT(*) as cnt FROM scraped_content GROUP BY source ORDER BY cnt DESC
")->fetchAll();
$total_saved = $pdo->query("SELECT COUNT(*) as c FROM scraped_content")->fetch()['c'];

// All saved items
$all_saved = $pdo->query("SELECT * FROM scraped_content ORDER BY created_at DESC LIMIT 50")->fetchAll();

$providers = FreeContentScraper::providerInfo();
$boards    = $pdo->query("SELECT board_name FROM educational_boards WHERE is_active = 1 ORDER BY board_name")->fetchAll();
?>
<div class="d-flex align-items-center justify-content-between mb-3">
    <h4 class="mb-0"><i class="bi bi-globe2 me-2"></i>Free Content Scraper</h4>
    <span class="badge bg-success">Free · No API key</span>
</div>
<div class="alert alert-info">
    <i class="bi bi-info-circle me-2"></i>
    <strong>100% free sources</strong> — DIKSHA (NCERT/CBSE/state boards), NCERT ePathshala, Wikipedia, Open Library, LibreTexts, OpenStax, PhET, YouTube. No API keys required. Teachers can access the same tool from their panel.
</div>

        <?php if ($message): ?><div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?php echo sanitize($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i><?php echo sanitize($error); ?></div><?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card text-center shadow-sm border-0">
                    <div class="card-body"><h3 class="mb-0"><?php echo number_format($total_saved); ?></h3><small class="text-muted">Total Saved Items</small></div>
                </div>
            </div>
            <?php foreach (array_slice($stats, 0, 3) as $s): ?>
            <div class="col-md-3">
                <div class="card text-center shadow-sm border-0">
                    <div class="card-body"><h3 class="mb-0"><?php echo (int)$s['cnt']; ?></h3><small class="text-muted">from <?php echo sanitize($s['source']); ?></small></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Textbook import — any supported board -->
        <div class="card shadow-sm mb-4 border-success">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="bi bi-journal-book me-2"></i>Import Board Textbooks</h5>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    CBSE downloads official NCERT textbook PDFs. Maharashtra downloads Balbharati PDFs.
                    ICSE / ISC boards have no free official PDFs, so the ICSE option scrapes the live
                    <strong>book catalogues</strong> of the major Indian publishers (Selina, S. Chand,
                    APC, Evergreen, Full Marks, Oxford University Press, Ratna Sagar, Pearson …) —
                    title, class, subject, ISBN, price and the official book page.
                    <?php $ncertBookCount = 0; foreach ($ncert_summary as $s) $ncertBookCount += $s['books']; ?>
                    CBSE catalogue: <strong><?php echo count($ncert_summary); ?> classes</strong>,
                    <strong><?php echo number_format($ncertBookCount); ?> books</strong>.
                    Maharashtra: <strong>Classes 1–12</strong>, all mediums.
                    ICSE: <strong><?php echo count($icse_publishers); ?> publishers</strong>.
                </p>
                <form method="POST" action="index.php?page=content_scraper" id="boardForm">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Board</label>
                            <select name="board_code" class="form-select" onchange="document.getElementById('boardForm').submit()">
                                <?php foreach ($textbook_boards as $code => $b): ?>
                                <option value="<?php echo $code; ?>" <?php echo ($sel_board === $code) ? 'selected' : ''; ?>>
                                    <?php echo sanitize($b['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_icse): ?>
                        <div class="col-md-3">
                            <label class="form-label">Publisher</label>
                            <select name="icse_publisher" class="form-select">
                                <option value="all" <?php echo $sel_publisher === 'all' ? 'selected' : ''; ?>>All publishers</option>
                                <?php foreach ($icse_publishers as $pcode => $p): ?>
                                <option value="<?php echo $pcode; ?>" <?php echo $sel_publisher === $pcode ? 'selected' : ''; ?>>
                                    <?php echo sanitize($p['name']); ?> (<?php echo sanitize($p['site']); ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                <?php echo sanitize($icse_publishers[$sel_publisher]['note'] ?? 'Sweeps every publisher catalogue.'); ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-2">
                            <label class="form-label">Class</label>
                            <select name="board_class" class="form-select" <?php echo $is_icse ? '' : 'required'; ?>>
                                <option value=""><?php echo $is_icse ? 'All classes' : 'Select…'; ?></option>
                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo ((int)($_POST['board_class'] ?? 0) === $i) ? 'selected' : ''; ?>>Class <?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Subject</label>
                            <input type="text" name="board_subject" class="form-control" list="boardSubjects"
                                   placeholder="Any" value="<?php echo sanitize($_POST['board_subject'] ?? ''); ?>">
                            <datalist id="boardSubjects">
                                <?php
                                $allSubjects = [];
                                if ($is_icse) {
                                    foreach (IcsePublisherScraper::SUBJECTS as $sn) $allSubjects[$sn] = true;
                                }
                                foreach ($ncert_summary as $info) foreach ($info['subjects'] as $sn) $allSubjects[$sn] = true;
                                foreach (['Mathematics','Science','English','Marathi','Hindi','Social Science','Physics','Chemistry','Biology','History','Geography','Computer Applications','History & Civics'] as $sn) $allSubjects[$sn] = true;
                                foreach (array_keys($allSubjects) as $sn): ?>
                                <option value="<?php echo sanitize($sn); ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <?php if (!$is_icse): ?>
                        <div class="col-md-2">
                            <label class="form-label">Language / Medium</label>
                            <select name="board_medium" class="form-select">
                                <?php foreach (['English','Hindi','Marathi','Urdu','Sanskrit'] as $lang): ?>
                                <option value="<?php echo $lang; ?>" <?php echo (($_POST['board_medium'] ?? 'English') === $lang) ? 'selected' : ''; ?>><?php echo $lang; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-2">
                            <label class="form-label">Max Items</label>
                            <select name="board_limit" class="form-select">
                                <?php foreach (($is_icse ? [20,40,60,100,200] : [10,20,30,40,60]) as $n): ?>
                                <option value="<?php echo $n; ?>" <?php echo ((int)($_POST['board_limit'] ?? ($is_icse ? 60 : 20)) === $n) ? 'selected' : ''; ?>><?php echo $n; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3 d-flex align-items-center gap-3">
                        <input type="hidden" name="scrape_board" value="1">
                        <button type="submit" class="btn btn-success" onclick="this.innerHTML='<span class=&quot;spinner-border spinner-border-sm me-2&quot;></span>Importing…';this.style.pointerEvents='none';">
                            <i class="bi bi-cloud-download me-2"></i>Import Textbooks
                        </button>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="save_results" id="boardSave" checked>
                            <label class="form-check-label" for="boardSave">Save to library</label>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Scrape form -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-search me-2"></i>Scrape Free Content</h5></div>
            <div class="card-body">
                <form method="POST" action="index.php?page=content_scraper">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Search Term</label>
                            <input type="text" name="query" class="form-control" placeholder="e.g. photosynthesis, algebra basics..." value="<?php echo sanitize($_POST['query'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Class</label>
                            <select name="class" class="form-select">
                                <option value="">Any</option>
                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="Class <?php echo $i; ?>" <?php echo (($_POST['class'] ?? '') === "Class $i") ? 'selected' : ''; ?>>Class <?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Subject</label>
                            <input type="text" name="subject" class="form-control" placeholder="e.g. Science" value="<?php echo sanitize($_POST['subject'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Board</label>
                            <select name="board" class="form-select">
                                <option value="">Any</option>
                                <?php foreach ($boards as $b): ?>
                                <option value="<?php echo sanitize($b['board_name']); ?>" <?php echo (($_POST['board'] ?? '') === $b['board_name']) ? 'selected' : ''; ?>><?php echo sanitize($b['board_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Max Results per Source</label>
                            <select name="limit" class="form-select">
                                <?php foreach ([5, 10, 15, 20, 30] as $n): ?>
                                <option value="<?php echo $n; ?>" <?php echo ((int)($_POST['limit'] ?? 10) === $n) ? 'selected' : ''; ?>><?php echo $n; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Sources (Ctrl+Click for multiple — leave empty for all)</label>
                            <select name="sources[]" multiple class="form-select" style="height:110px;">
                                <?php foreach ($providers as $key => $info): ?>
                                <option value="<?php echo $key; ?>" <?php echo (isset($_POST['sources']) && is_array($_POST['sources']) && in_array($key, $_POST['sources'])) ? 'selected' : ''; ?>>
                                    <?php echo sanitize($info['name']); ?> (free, no key)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex flex-column justify-content-end gap-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="save_results" id="saveResults" checked>
                                <label class="form-check-label" for="saveResults">Save results to library</label>
                            </div>
                            <button type="submit" name="scrape" value="1" class="btn btn-primary w-100">
                                <i class="bi bi-cloud-download me-2"></i>Scrape Content
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Results -->
        <?php if (!empty($results)): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-collection me-2"></i>Results (<?php echo count($results); ?>)</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th style="width:35%">Title</th><th>Source</th><th>Type</th><th style="width:30%">Description</th><th class="text-end">Open</th></tr></thead>
                        <tbody>
                            <?php foreach ($results as $r): ?>
                            <tr>
                                <td><strong><?php echo sanitize($r['title']); ?></strong></td>
                                <td><span class="badge bg-secondary"><?php echo sanitize($r['source']); ?></span></td>
                                <td><span class="badge bg-info text-dark"><?php echo sanitize($r['type']); ?></span></td>
                                <td class="small text-muted"><?php echo sanitize(mb_substr($r['description'] ?? '', 0, 120)); ?></td>
                                <td class="text-end"><a href="<?php echo sanitize($r['url']); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right"></i></a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Saved library -->
        <div class="card shadow-sm">
            <div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-database me-2"></i>Saved Content Library (latest 50)</h5></div>
            <div class="card-body p-0">
                <?php if (empty($all_saved)): ?>
                <div class="text-center text-muted py-4">Nothing saved yet. Run a scrape above.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Title</th><th>Source</th><th>Board</th><th>Class</th><th>Scraped By</th><th>Date</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($all_saved as $ri): ?>
                            <tr>
                                <td><?php echo sanitize($ri['title']); ?></td>
                                <td><span class="badge bg-secondary"><?php echo sanitize($ri['source']); ?></span></td>
                                <td><?php echo sanitize($ri['board'] ?? '-'); ?></td>
                                <td><?php echo sanitize($ri['class_level'] ?? '-'); ?></td>
                                <td class="small text-muted">
                                    <?php
                                    if ($ri['scraped_by']) {
                                        $u = $pdo->prepare("SELECT name FROM users WHERE id = ?"); $u->execute([$ri['scraped_by']]);
                                        echo sanitize($u->fetchColumn() ?: 'Unknown');
                                    } else echo '-';
                                    ?>
                                </td>
                                <td class="small text-muted"><?php echo sanitize(date('d M', strtotime($ri['created_at']))); ?></td>
                                <td class="text-end">
                                    <a href="<?php echo sanitize($ri['url']); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-up-right"></i></a>
                                    <form method="POST" action="index.php?page=content_scraper" class="d-inline" onsubmit="return confirm('Delete this saved item?');">
                                        <input type="hidden" name="saved_id" value="<?php echo (int)$ri['id']; ?>">
                                        <button type="submit" name="delete_saved" value="1" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
</div>
