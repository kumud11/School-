<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$session_id = (int)($_GET['session'] ?? 0);
$import_3d = isset($_GET['import_3d']);

// Save whiteboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_whiteboard'])) {
    $image_data = $_POST['whiteboard_data'] ?? '';
    $session_name = sanitize($_POST['session_name'] ?? 'Whiteboard Session');
    $class_id = (int)($_POST['class_id'] ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $chapter_id = (int)($_POST['chapter_id'] ?? 0);
    $page_type = sanitize($_POST['page_type'] ?? 'blank');
    $canvas_json = $_POST['canvas_json'] ?? '';
    
    if (!empty($image_data)) {
        $image_data = str_replace('data:image/png;base64,', '', $image_data);
        $image_data = str_replace(' ', '+', $image_data);
        $image_data = base64_decode($image_data);
        
        $filename = 'whiteboard_' . time() . '.png';
        $filepath = UPLOAD_DIR . 'images/' . $filename;
        
        if (file_put_contents($filepath, $image_data)) {
            $duration = (int)($_POST['duration'] ?? 0);
            
            if ($session_id) {
                $stmt = $pdo->prepare("UPDATE whiteboard_sessions SET image_path = ?, data_json = ?, duration = ?, is_active = 1 WHERE id = ?");
                $stmt->execute(['uploads/images/' . $filename, $canvas_json, $duration, $session_id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO whiteboard_sessions (user_id, session_name, class_id, subject_id, chapter_id, image_path, data_json, page_type, duration) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$_SESSION['user_id'], $session_name, $class_id, $subject_id, $chapter_id, 'uploads/images/' . $filename, $canvas_json, $page_type, $duration]);
                $session_id = $pdo->lastInsertId();
            }
            $message = 'Whiteboard saved successfully!';
            logActivity($_SESSION['user_id'], "Saved whiteboard: $session_name", 'whiteboard/index.php');
        }
    }
}

// Load existing session
$session = null;
$canvas_data = '';
if ($session_id) {
    $stmt = $pdo->prepare("SELECT * FROM whiteboard_sessions WHERE id = ? AND user_id = ?");
    $stmt->execute([$session_id, $_SESSION['user_id']]);
    $session = $stmt->fetch();
    if ($session && $session['data_json']) {
        $canvas_data = $session['data_json'];
    }
}

// Get classes and subjects for tagging
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();
$stmt = $pdo->query("SELECT * FROM subjects ORDER BY subject_name");
$all_subjects = $stmt->fetchAll();
$stmt = $pdo->query("SELECT * FROM chapters ORDER BY chapter_name");
$chapters = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Smart Whiteboard - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        #whiteboardCanvas {
            display: block;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            cursor: crosshair;
            touch-action: none;
            background: #fff;
            max-width: none;
            box-sizing: content-box;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .whiteboard-layout {
            position: relative;
        }
        .whiteboard-floating-toolbar {
            position: fixed;
            right: 18px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 1050;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            width: 72px;
            max-height: calc(100vh - 160px);
            overflow-y: auto;
            padding: 10px 8px;
            background: rgba(255,255,255,0.96);
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 10px 28px rgba(15,23,42,0.16);
            backdrop-filter: blur(10px);
        }
        .toolbar-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            width: 100%;
        }
        .toolbar-label {
            color: #64748b;
            font-size: 0.65rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .toolbar-divider {
            width: 34px;
            height: 1px;
            background: #e2e8f0;
        }
        .toolbar-btn {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            background: #fff;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 1.05rem;
            flex: 0 0 auto;
        }
        .toolbar-btn:hover, .toolbar-btn.active {
            background: #0d6efd;
            color: #fff;
            border-color: #0d6efd;
            transform: translateY(-1px);
        }
        .color-swatch {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            border: 3px solid #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            cursor: pointer;
            transition: all 0.2s;
            flex: 0 0 auto;
        }
        .color-swatch:hover, .color-swatch.active {
            transform: scale(1.15);
            border-color: #333;
        }
        .size-dot {
            border-radius: 50%;
            background: #333;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.2s;
            flex: 0 0 auto;
        }
        .size-dot.active {
            border-color: #0d6efd;
        }
        .page-type-btn {
            width: 54px;
            min-height: 34px;
            padding: 5px 6px;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            background: #fff;
            cursor: pointer;
            font-size: 0.65rem;
            line-height: 1.1;
            transition: all 0.2s;
            flex: 0 0 auto;
        }
        .page-type-btn.active {
            background: #0d6efd;
            color: #fff;
            border-color: #0d6efd;
        }
        .zoom-value {
            color: #334155;
            font-size: 0.68rem;
            font-weight: 700;
            min-height: 18px;
        }
        .canvas-scroll {
            overflow: auto;
            max-height: calc(100vh - 220px);
            min-height: 520px;
            padding: 24px;
            background: #f1f5f9;
        }
        .canvas-stage {
            position: relative;
            width: max-content;
            min-width: 100%;
            margin: 0 auto;
        }
        .page-indicator {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: rgba(0,0,0,0.6);
            color: #fff;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 0.8rem;
            z-index: 5;
        }
        @media (max-width: 768px) {
            .whiteboard-floating-toolbar {
                right: auto;
                left: 50%;
                top: auto;
                bottom: 12px;
                transform: translateX(-50%);
                width: auto;
                max-width: calc(100vw - 20px);
                max-height: 140px;
                overflow-x: auto;
                overflow-y: hidden;
                flex-direction: row;
                align-items: center;
                padding: 8px 10px;
                gap: 8px;
            }
            .toolbar-section {
                flex-direction: row;
                align-items: center;
                gap: 6px;
                padding: 0 4px;
            }
            .toolbar-label {
                display: none;
            }
            .toolbar-divider {
                width: 1px;
                height: 34px;
                background: #e2e8f0;
            }
            .toolbar-btn {
                width: 38px;
                height: 38px;
                font-size: 1rem;
            }
            .color-swatch {
                width: 24px;
                height: 24px;
            }
            .size-dot {
                width: 14px !important;
                height: 14px !important;
            }
            .page-type-btn {
                width: auto;
                min-width: 48px;
                padding: 4px 8px;
                font-size: 0.6rem;
            }
            .zoom-value {
                font-size: 0.65rem;
                min-width: 40px;
                text-align: center;
            }
            .canvas-scroll {
                max-height: calc(100vh - 260px);
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="../teacher/select_session.php"><i class="bi bi-mortarboard"></i> KK Guru</a>
            <span class="navbar-text text-white-50"><i class="bi bi-palette me-1"></i> Smart Whiteboard</span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <span class="text-white d-none d-md-inline"><?php echo sanitize($_SESSION['user_name']); ?></span>
                <a href="sessions.php" class="btn btn-outline-light btn-sm"><i class="bi bi-clock-history"></i> My Boards</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-3">
        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="whiteboard-layout">
            <aside class="whiteboard-floating-toolbar" aria-label="Whiteboard tools">
                <div class="toolbar-section">
                    <span class="toolbar-label">Tools</span>
                    <button class="toolbar-btn active" id="penBtn" onclick="setTool('pen')" title="Pen"><i class="bi bi-pencil"></i></button>
                    <button class="toolbar-btn" id="markerBtn" onclick="setTool('marker')" title="Marker"><i class="bi bi-pencil-square"></i></button>
                    <button class="toolbar-btn" id="highlighterBtn" onclick="setTool('highlighter')" title="Highlighter"><i class="bi bi-highlighter"></i></button>
                    <button class="toolbar-btn" id="eraserBtn" onclick="setTool('eraser')" title="Eraser"><i class="bi bi-eraser"></i></button>
                    <button class="toolbar-btn" id="textBtn" onclick="setTool('text')" title="Text"><i class="bi bi-fonts"></i></button>
                    <button class="toolbar-btn" id="stickyBtn" onclick="setTool('sticky')" title="Sticky Note"><i class="bi bi-sticky"></i></button>
                    <button class="toolbar-btn" id="laserBtn" onclick="setTool('laser')" title="Laser Pointer (fading)"><i class="bi bi-broadcast"></i></button>
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Shapes</span>
                    <button class="toolbar-btn" id="rectBtn" onclick="setTool('rect')" title="Rectangle"><i class="bi bi-square"></i></button>
                    <button class="toolbar-btn" id="circleBtn" onclick="setTool('circle')" title="Circle"><i class="bi bi-circle"></i></button>
                    <button class="toolbar-btn" id="lineBtn" onclick="setTool('line')" title="Line"><i class="bi bi-slash-lg"></i></button>
                    <button class="toolbar-btn" id="arrowBtn" onclick="setTool('arrow')" title="Arrow"><i class="bi bi-arrow-right"></i></button>
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Color</span>
                    <div class="color-swatch active" style="background:#000" onclick="setColor('#000000', this)" title="Black"></div>
                    <div class="color-swatch" style="background:#ff0000" onclick="setColor('#ff0000', this)" title="Red"></div>
                    <div class="color-swatch" style="background:#0000ff" onclick="setColor('#0000ff', this)" title="Blue"></div>
                    <div class="color-swatch" style="background:#00aa00" onclick="setColor('#00aa00', this)" title="Green"></div>
                    <div class="color-swatch" style="background:#ffaa00" onclick="setColor('#ffaa00', this)" title="Orange"></div>
                    <div class="color-swatch" style="background:#800080" onclick="setColor('#800080', this)" title="Purple"></div>
                    <input type="color" class="color-swatch" id="customColor" value="#000000" onchange="setColor(this.value, this)" title="Custom color">
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Opacity</span>
                    <button class="opacity-preset toolbar-btn" style="font-size:.62rem;" onclick="setOpacity('0.35', this)" title="35%">35%</button>
                    <button class="opacity-preset toolbar-btn" style="font-size:.62rem;" onclick="setOpacity('0.6', this)" title="60%">60%</button>
                    <button class="opacity-preset toolbar-btn active" style="font-size:.62rem;" onclick="setOpacity('1', this)" title="100%">100%</button>
                    <span class="zoom-value" id="opacityValue">100%</span>
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Size</span>
                    <div class="size-dot" style="width:10px;height:10px" onclick="setSize(2, this)" title="Small"></div>
                    <div class="size-dot active" style="width:16px;height:16px" onclick="setSize(4, this)" title="Medium"></div>
                    <div class="size-dot" style="width:24px;height:24px" onclick="setSize(7, this)" title="Large"></div>
                    <div class="size-dot" style="width:32px;height:32px" onclick="setSize(10, this)" title="Extra large"></div>
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Actions</span>
                    <button class="toolbar-btn" onclick="undo()" title="Undo"><i class="bi bi-arrow-counterclockwise"></i></button>
                    <button class="toolbar-btn" onclick="redo()" title="Redo"><i class="bi bi-arrow-clockwise"></i></button>
                    <button class="toolbar-btn" onclick="clearBoard()" title="Clear"><i class="bi bi-trash"></i></button>
                    <button class="toolbar-btn" onclick="openMediaLibrary()" title="Education Media Library (images & 3D)"><i class="bi bi-collection-play"></i></button>
                    <button class="toolbar-btn" onclick="showShortcuts()" title="Keyboard Shortcuts (?)"><i class="bi bi-keyboard"></i></button>
                    <button class="toolbar-btn" onclick="insertImage()" title="Insert Image"><i class="bi bi-image"></i></button>
                    <button class="toolbar-btn" onclick="saveAsPDF()" title="Save as PDF"><i class="bi bi-file-earmark-pdf"></i></button>
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Page</span>
                    <button class="page-type-btn active" onclick="setPageType('blank')" title="Blank">Blank</button>
                    <button class="page-type-btn" onclick="setPageType('line')" title="One Line">1 Line</button>
                    <button class="page-type-btn" onclick="setPageType('two-line')" title="Two Line">2 Line</button>
                    <button class="page-type-btn" onclick="setPageType('four-line')" title="Four Line">4 Line</button>
                    <button class="page-type-btn" onclick="setPageType('graph')" title="Graph">Graph</button>
                    <button class="page-type-btn" onclick="setPageType('math')" title="Math">Math</button>
                </div>
                <div class="toolbar-divider"></div>
                <div class="toolbar-section">
                    <span class="toolbar-label">Zoom</span>
                    <button class="toolbar-btn" onclick="zoomOut()" title="Zoom out"><i class="bi bi-zoom-out"></i></button>
                    <span class="zoom-value" id="zoomValue">100%</span>
                    <button class="toolbar-btn" onclick="zoomIn()" title="Zoom in"><i class="bi bi-zoom-in"></i></button>
                    <button class="toolbar-btn" onclick="resetZoom()" title="Reset zoom"><i class="bi bi-arrows-fullscreen"></i></button>
                </div>
            </aside>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="canvas-scroll" id="canvasScroll">
                        <div class="canvas-stage canvas-container" id="canvasStage">
                            <canvas id="whiteboardCanvas"></canvas>
                            <div class="page-indicator" id="pageIndicator">Page 1</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <!-- Bottom Save Bar -->
        <div class="card border-0 shadow-sm mt-3">
            <div class="card-body py-2">
                <form method="POST" class="row g-2 align-items-center" id="saveForm">
                    <input type="hidden" name="whiteboard_data" id="whiteboardData">
                    <input type="hidden" name="canvas_json" id="canvasJson">
                    <input type="hidden" name="duration" id="duration">
                    <input type="hidden" name="page_type" id="pageTypeInput" value="blank">
                    <?php if ($session_id): ?>
                    <input type="hidden" name="session_id" value="<?php echo $session_id; ?>">
                    <?php endif; ?>
                    
                    <div class="col-md-3">
                        <input type="text" class="form-control form-control-sm" name="session_name" 
                               placeholder="Session name..." value="<?php echo $session ? sanitize($session['session_name']) : 'Whiteboard Session'; ?>">
                    </div>
                    <div class="col-md-2">
                        <select class="form-select form-select-sm" name="class_id">
                            <option value="">Class</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo ($session && $session['class_id'] == $c['id']) ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-select form-select-sm" name="subject_id">
                            <option value="">Subject</option>
                            <?php foreach ($all_subjects as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo ($session && $session['subject_id'] == $s['id']) ? 'selected':''; ?>><?php echo sanitize($s['subject_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-select form-select-sm" name="chapter_id">
                            <option value="">Chapter</option>
                            <?php foreach ($chapters as $ch): ?>
                            <option value="<?php echo $ch['id']; ?>" <?php echo ($session && $session['chapter_id'] == $ch['id']) ? 'selected':''; ?>><?php echo sanitize($ch['chapter_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-auto">
                        <button type="submit" name="save_whiteboard" class="btn btn-success btn-sm"><i class="bi bi-save"></i> Save</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="saveAsImage()"><i class="bi bi-download"></i> PNG</button>
                        <button type="button" class="btn btn-outline-info btn-sm" onclick="previewBoard()"><i class="bi bi-eye"></i> Preview</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="../assets/js/whiteboard.js"></script>
    <script src="../assets/js/media_library.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            initWhiteboard('whiteboardCanvas', {
                tool: 'pen',
                color: '#000000',
                size: 4,
                canvasData: <?php echo $canvas_data ? json_encode($canvas_data) : 'null'; ?>,
                import3d: <?php echo $import_3d ? 'true' : 'false'; ?>
            });
        });

        // Auto-save every 60 seconds
        let autoSaveTimer = 0;
        setInterval(() => {
            autoSaveTimer += 60;
            document.getElementById('duration').value = autoSaveTimer;
            // In a real scenario, we'd auto-save via AJAX
        }, 60000);
    </script>
</body>
</html>
