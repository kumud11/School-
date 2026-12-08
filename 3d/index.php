<?php
require_once '../config/database.php';
requireAuth();

$model_id = (int)($_GET['model'] ?? 0);
$selected_subject = (int)($_GET['subject'] ?? 0);

// Get model info if ID provided
$model = null;
if ($model_id) {
    $stmt = $pdo->prepare("SELECT c.*, s.subject_name FROM content c JOIN subjects s ON c.subject_id = s.id WHERE c.id = ? AND c.is_3d_model = 1");
    $stmt->execute([$model_id]);
    $model = $stmt->fetch();
}

// Get subjects with 3D models
$stmt = $pdo->query("
    SELECT DISTINCT s.id, s.subject_name, c.class_id, cl.class_name 
    FROM content c 
    JOIN subjects s ON c.subject_id = s.id 
    JOIN classes cl ON c.class_id = cl.id 
    WHERE c.is_3d_model = 1 OR c.file_type = 'link'
    ORDER BY s.subject_name
");
$subjects_3d = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>3D Model Viewer - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        #three-container {
            width: 100%;
            height: 70vh;
            background: #1a1a2e;
            border-radius: 12px;
            overflow: hidden;
            position: relative;
        }
        .model-controls {
            position: absolute;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 10;
            background: rgba(0,0,0,0.7);
            padding: 10px 20px;
            border-radius: 30px;
            backdrop-filter: blur(10px);
        }
        .model-controls button {
            background: none;
            border: 1px solid rgba(255,255,255,0.3);
            color: #fff;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin: 0 5px;
            transition: all 0.3s;
        }
        .model-controls button:hover {
            background: rgba(255,255,255,0.2);
        }
        .subject-card-3d {
            cursor: pointer;
            transition: all 0.3s;
        }
        .subject-card-3d:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        .model-info {
            position: absolute;
            top: 20px;
            left: 20px;
            z-index: 10;
            color: #fff;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="bi bi-bounding-box-circles"></i> 3D Model Viewer</a>
            <div class="ms-auto">
                <span class="text-white me-3"><?php echo sanitize($_SESSION['user_name']); ?></span>
                <a href="../<?php echo isAdmin()?'admin/index.php':(isTeacher()?'teacher/select_session.php':'student/index.php'); ?>" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <div class="row g-4">
            <div class="col-lg-3">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="bi bi-collection"></i> Subjects</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <a href="?subject=0" class="list-group-item list-group-item-action <?php echo !$selected_subject ? 'active':''; ?>">
                                <i class="bi bi-stars me-2"></i> Demo Models
                            </a>
                            <?php foreach ($subjects_3d as $s): ?>
                            <a href="?subject=<?php echo $s['id']; ?>" class="list-group-item list-group-item-action <?php echo $selected_subject == $s['id'] ? 'active':''; ?>">
                                <i class="bi bi-book me-2"></i> <?php echo sanitize($s['subject_name']); ?>
                                <small class="d-block text-muted"><?php echo sanitize($s['class_name']); ?></small>
                            </a>
                            <?php endforeach; ?>
                            <?php if (empty($subjects_3d)): ?>
                            <div class="list-group-item text-center py-4 text-muted">
                                <i class="bi bi-stars display-6"></i>
                                <p class="mb-0 mt-2">Built-in Demo Models Available</p>
                                <small>Science: Solar System, Atom<br>Maths: Geometry Shapes<br>Geography: Earth</small>
                            </div>
                            <?php endif; ?>
                        </div>
                </div>
                
                <?php if ($model || !$selected_subject): ?>
                <div class="card border-0 shadow-sm mt-3">
                    <div class="card-header bg-white">
                        <h6 class="mb-0"><i class="bi bi-info-circle"></i> Controls</h6>
                    </div>
                    <div class="card-body">
                        <small class="d-block mb-2"><i class="bi bi-arrows-move"></i> Click & Drag to rotate</small>
                        <small class="d-block mb-2"><i class="bi bi-zoom-in"></i> Scroll to zoom</small>
                        <small class="d-block mb-2"><i class="bi bi-hand-index"></i> Right-click & drag to pan</small>
                        <?php if (!$selected_subject): ?>
                        <hr>
                        <button class="btn btn-outline-primary btn-sm w-100" onclick="addToWhiteboard()">
                            <i class="bi bi-palette"></i> Add to Whiteboard
                        </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-lg-9">
                <div id="three-container">
                    <div class="model-info">
                        <h4 id="modelTitle"><?php echo $model ? sanitize($model['title']) : 'Interactive 3D Viewer'; ?></h4>
                        <p id="modelSubtitle" class="mb-0"><?php echo $model ? sanitize($model['subject_name']) : 'Select a subject or explore demo models'; ?></p>
                    </div>
                    <div class="model-controls">
                        <button onclick="resetView()" title="Reset View"><i class="bi bi-arrow-counterclockwise"></i></button>
                        <button onclick="toggleWireframe()" title="Toggle Wireframe"><i class="bi bi-grid-3x3"></i></button>
                        <button onclick="toggleAutoRotate()" title="Auto Rotate"><i class="bi bi-arrow-repeat"></i></button>
                        <button onclick="takeScreenshot()" title="Screenshot"><i class="bi bi-camera"></i></button>
                    </div>
            </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/controls/OrbitControls.js"></script>
    <script src="../assets/js/3d-viewer.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const subjectId = <?php echo $selected_subject ?: 0; ?>;
            const demoModel = '<?php echo sanitize($_GET['demo'] ?? ''); ?>';
            initViewer('three-container');
            
            if (demoModel) {
                loadDemoModel(demoModel);
            } else if (subjectId > 0) {
                loadSubjectModel(subjectId);
            } else {
                // Demo: Show solar system by default
                loadDemoModel('solar-system');
            }
        });
    </script>
</body>
</html>
