<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

// Ensure active session is set
if (empty($_SESSION['teacher_session'])) {
    header('Location: select_session.php');
    exit();
}

$ts = $_SESSION['teacher_session'];
$boards = $pdo->query("SELECT * FROM educational_boards ORDER BY id")->fetchAll();
$active_board_id = (int)$ts['board_id'];

// Handle board switch during session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_board'])) {
    $new_board = (int)$_POST['board_id'];
    $ts['board_id'] = $new_board;
    $stmt = $pdo->prepare("SELECT board_name FROM educational_boards WHERE id=?"); $stmt->execute([$new_board]);
    $ts['board_name'] = $stmt->fetch()['board_name'] ?? '';
    $_SESSION['teacher_session'] = $ts;
    // Update DB session
    $stmt = $pdo->prepare("UPDATE teacher_sessions SET board_id=? WHERE id=?");
    $stmt->execute([$new_board ?: null, $ts['id']]);
    header('Location: edu_resources.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edu Resources - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .resource-card { transition: all 0.2s; }
        .resource-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
        .resource-thumb { height: 140px; object-fit: cover; background: #f0f2f5; }
        .board-badge { cursor: pointer; }
        .session-banner { background: linear-gradient(135deg, var(--primary), #6f42c1); color: #fff; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <span class="navbar-text"><i class="bi bi-globe2"></i> Edu Resources</span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <!-- Active Session Banner -->
        <div class="session-banner rounded-3 p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="mb-1"><i class="bi bi-play-circle me-2"></i>Active Session</h5>
                <span class="badge bg-white text-primary me-2"><i class="bi bi-building"></i> <?php echo sanitize($ts['class_name'] ?? 'Class'); ?></span>
                <span class="badge bg-white text-success me-2"><i class="bi bi-book"></i> <?php echo sanitize($ts['subject_name'] ?? 'Subject'); ?></span>
                <span class="badge bg-white text-info"><i class="bi bi-mortarboard"></i> <?php echo sanitize($ts['board_name'] ?? 'General'); ?></span>
            </div>
            <form method="POST" class="d-flex align-items-center gap-2">
                <label class="small text-white-50 mb-0">Switch Board:</label>
                <select class="form-select form-select-sm" name="board_id" style="width:auto;">
                    <option value="0">General</option>
                    <?php foreach ($boards as $b): ?>
                    <option value="<?php echo $b['id']; ?>" <?php echo $active_board_id == $b['id'] ? 'selected':''; ?>><?php echo sanitize($b['board_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" name="switch_board" class="btn btn-light btn-sm">Apply</button>
            </form>
        </div>

        <h2 class="mb-4"><i class="bi bi-globe2 me-2"></i>Education Content Resources</h2>
        <p class="text-muted">Pull free educational content (videos, articles, images) from online sources based on your class, subject, and board.</p>

        <!-- Search Bar -->
        <div class="muse-card mb-4">
            <div class="muse-card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Search Topic</label>
                        <input type="text" class="form-control" id="searchQuery" placeholder="e.g., Photosynthesis, Fractions, Grammar..." value="<?php echo sanitize($ts['subject_name'] ?? ''); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Topic</label>
                        <input type="text" class="form-control" id="searchTopic" placeholder="e.g., Computer Science">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Type</label>
                        <select class="form-select" id="searchType">
                            <option value="all">All</option>
                            <option value="video">Videos</option>
                            <option value="article">Articles</option>
                            <option value="image">Images</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Board</label>
                        <select class="form-select" id="searchBoard">
                            <option value="0">General</option>
                            <?php foreach ($boards as $b): ?>
                            <option value="<?php echo $b['id']; ?>" <?php echo $active_board_id == $b['id'] ? 'selected':''; ?>><?php echo sanitize($b['board_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" onclick="searchResources()"><i class="bi bi-search me-1"></i> Search</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Loading -->
        <div id="loading" class="text-center py-5 d-none">
            <div class="spinner-border text-primary"></div>
            <p class="text-muted mt-2">Searching education resources...</p>
        </div>

        <!-- Results -->
        <div id="results" class="row g-4">
            <div class="col-12 text-center py-5 text-muted">
                <i class="bi bi-search display-1"></i>
                <p class="mt-3">Search for a topic to pull educational resources for your class.</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const boardIdToCode = <?php
        $map = [];
        foreach ($boards as $b) {
            $map[$b['id']] = strtolower($b['board_code']);
        }
        echo json_encode($map);
    ?>;
    const defaultBoardCode = '<?php echo sanitize($ts['board_code'] ?? 'general'); ?>';

    function searchResources() {
        const q = document.getElementById('searchQuery').value.trim();
        const topic = document.getElementById('searchTopic').value.trim();
        const type = document.getElementById('searchType').value;
        const boardSelect = document.getElementById('searchBoard');
        const boardId = boardSelect ? boardSelect.value : '0';
        const boardCode = boardIdToCode[boardId] || defaultBoardCode || 'general';
        
        if (q.length < 3 && topic.length < 3) { alert('Please enter at least 3 characters.'); return; }

        document.getElementById('loading').classList.remove('d-none');
        document.getElementById('results').innerHTML = '';

        const classId = '<?php echo $ts['class_id'] ?? ''; ?>';
        const subjectId = '<?php echo $ts['subject_id'] ?? ''; ?>';
        
        let searchQuery = q;
        if (!searchQuery && topic) {
            searchQuery = topic;
        } else if (topic) {
            searchQuery += ' ' + topic;
        }
        
        let apiUrl = '../api/v1/content.php?q=' + encodeURIComponent(searchQuery) + '&type=' + type + '&board=' + encodeURIComponent(boardCode) + '&language=english&limit=15';
        if (classId) apiUrl += '&class=' + classId;
        if (subjectId) apiUrl += '&subject=' + subjectId;

        fetch(apiUrl)
            .then(r => r.json())
            .then(data => {
                document.getElementById('loading').classList.add('d-none');
                if (!data.success) {
                    document.getElementById('results').innerHTML = '<div class="col-12 text-center py-5 text-danger"><i class="bi bi-exclamation-triangle display-1"></i><p class="mt-3">' + (data.error || 'No results found') + '</p></div>';
                    return;
                }
                if (!data.resources || !data.resources.length) {
                    document.getElementById('results').innerHTML = '<div class="col-12 text-center py-5 text-muted"><i class="bi bi-inbox display-1"></i><p class="mt-3">No results found. Try a different topic.</p></div>';
                    return;
                }
                let html = '<div class="col-12"><h6 class="mb-3">' + data.count + ' resources found for "' + (data.query || searchQuery) + '"</h6></div>';
                data.resources.forEach(r => {
                    html += buildCard(r);
                });
                document.getElementById('results').innerHTML = html;
            })
            .catch(err => {
                document.getElementById('loading').classList.add('d-none');
                document.getElementById('results').innerHTML = '<div class="col-12 text-center py-5 text-danger"><i class="bi bi-wifi-off display-1"></i><p class="mt-3">Network error. Check your internet connection.</p></div>';
            });
    }

    function buildCard(r) {
        const badgeColor = r.type === 'video' ? 'success' : (r.type === 'image' ? 'primary' : (r.type === 'summary' ? 'warning' : (r.type === 'pdf' ? 'danger' : 'info')));
        const icon = r.icon || (r.type === 'pdf' ? 'bi-file-earmark-pdf' : (r.type === 'video' ? 'bi-play-circle' : (r.type === 'image' ? 'bi-image' : 'bi-link')));
        let body = '';
        if (r.type === 'video' && r.embed) {
            body = '<div class="ratio ratio-16x9 resource-thumb"><iframe src="' + r.embed + '" title="' + r.title + '" allowfullscreen></iframe></div>';
        } else if (r.type === 'image' && (r.url || '').startsWith('http')) {
            body = '<img src="' + r.url + '" class="card-img-top resource-thumb" alt="" onerror="this.style.display=\'none\'">';
        } else if (r.type === 'pdf') {
            body = '<div class="resource-thumb d-flex align-items-center justify-content-center"><i class="bi bi-file-earmark-pdf display-2 text-danger"></i></div>';
        } else {
            body = '<div class="resource-thumb d-flex align-items-center justify-content-center"><i class="bi ' + icon + ' display-2 text-' + badgeColor + '"></i></div>';
        }
        return '<div class="col-lg-4 col-md-6">' +
            '<div class="card resource-card border-0 shadow-sm h-100">' +
            body +
            '<div class="card-body">' +
            '<div class="d-flex justify-content-between align-items-start mb-1">' +
            '<span class="badge bg-' + badgeColor + '">' + r.type.toUpperCase() + '</span>' +
            '<span class="badge bg-light text-dark border">' + (r.source || 'Web') + '</span>' +
            '</div>' +
            '<h6 class="card-title small mb-1">' + r.title + '</h6>' +
            '<p class="card-text small text-muted" style="min-height:40px;">' + (r.description || '') + '</p>' +
            (r.type === 'video' && r.embed ? '<button class="btn btn-sm btn-success w-100 mt-2" onclick="playInClass(\'' + r.embed + '\',\'' + (r.title||'').replace(/'/g,"") + '\')"><i class="bi bi-play-circle me-1"></i>Play in Class</button>' : '') +
            '</div>' +
            '<div class="card-footer bg-white border-0 d-flex gap-2">' +
            '<a href="' + (r.url || '#') + '" target="_blank" class="btn btn-sm btn-outline-primary flex-fill"><i class="bi bi-box-arrow-up-right me-1"></i>Open</a>' +
            '</div></div></div>';
    }

    function playInClass(embed, title) {
        const modal = new bootstrap.Modal(document.getElementById('videoModal'));
        document.getElementById('videoFrame').src = embed;
        document.getElementById('videoModalTitle').textContent = title || 'Educational Video';
        modal.show();
    }

    // Search on Enter
    document.getElementById('searchQuery').addEventListener('keydown', e => { if (e.key === 'Enter') searchResources(); });
    document.getElementById('searchTopic').addEventListener('keydown', e => { if (e.key === 'Enter') searchResources(); });
    </script>

    <!-- Video Modal -->
    <div class="modal fade" id="videoModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="videoModalTitle">Educational Video</h5>
                    <button class="btn-close" data-bs-dismiss="modal" onclick="document.getElementById('videoFrame').src=''"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="ratio ratio-16x9">
                        <iframe id="videoFrame" allowfullscreen></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
