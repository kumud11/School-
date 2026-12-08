<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_log'])) {
    $class_id = $active_class_id;
    $db_level = (float)$_POST['db_level'];
    $status = sanitize($_POST['status'] ?? 'quiet');
    if ($class_id) {
        $stmt = $pdo->prepare("INSERT INTO noise_logs (class_id, teacher_id, db_level, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$class_id, $_SESSION['user_id'], $db_level, $status]);
        $message = 'Noise log saved!';
        logActivity($_SESSION['user_id'], "Recorded noise level $db_level dB", 'teacher/noise.php');
    }
}

// Recent noise logs for active class
$stmt = $pdo->prepare("SELECT n.*, c.class_name FROM noise_logs n LEFT JOIN classes c ON n.class_id = c.id WHERE n.teacher_id = ? AND n.class_id = ? ORDER BY n.recorded_at DESC LIMIT 20");
$stmt->execute([$_SESSION['user_id'], $active_class_id]);
$logs = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Noise Monitor - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .noise-meter {
            width: 100%;
            height: 28px;
            background: #eef0f4;
            border-radius: 14px;
            overflow: hidden;
            position: relative;
        }
        .noise-meter-fill {
            height: 100%;
            width: 0%;
            border-radius: 14px;
            transition: width 0.1s ease, background 0.2s;
            background: #34c38f;
        }
        .noise-value {
            font-size: 3rem;
            font-weight: 800;
            color: var(--text-primary);
        }
        .noise-status {
            font-size: 1.2rem;
            font-weight: 600;
        }
        .alert-animate { animation: pulse 0.8s infinite; }
        @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:0.5;} }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
<a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <span class="navbar-text"><i class="bi bi-volume-up"></i> Noise Monitor</span>
            <div class="ms-auto">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-volume-up me-2"></i>Classroom Noise Monitor</h2>
            <span class="badge bg-info fs-6" id="micState"><i class="bi bi-mic-mute"></i> Mic Off</span>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Live Monitor -->
            <div class="col-lg-7">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-activity me-2"></i>Live Noise Level</h5>
                        <span class="badge bg-primary">Class <?php echo $active_class_id ? 'Active' : 'Not Selected'; ?></span>
                    </div>
                    <div class="muse-card-body text-center">
                        <div class="noise-value" id="noiseValue">0</div>
                        <div class="noise-status text-muted" id="noiseStatus">dB</div>
                        <div class="noise-meter mt-3">
                            <div class="noise-meter-fill" id="noiseFill"></div>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mt-1">
                            <span>0 dB</span><span>50 dB</span><span>100 dB</span>
                        </div>

                        <div class="row g-3 mt-2">
                            <div class="col-md-4">
                                <label class="form-label small">Noise Threshold</label>
                                <input type="range" class="form-range" id="threshold" min="40" max="90" value="70">
                                <div class="text-center fw-bold" id="thresholdVal">70 dB</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Alert Sound</label>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="alertSound" checked>
                                    <label class="form-check-label">On</label>
                                </div>
                            </div>
                            <div class="col-md-4 d-flex align-items-end justify-content-center">
                                <button class="btn btn-primary btn-lg" id="startBtn" onclick="startMonitor()">
                                    <i class="bi bi-mic"></i> Start Monitor
                                </button>
                                <button class="btn btn-danger btn-lg d-none" id="stopBtn" onclick="stopMonitor()">
                                    <i class="bi bi-stop"></i> Stop
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- History -->
            <div class="col-lg-5">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-clock-history me-2"></i>Recent Readings</h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <table class="modern-table mb-0">
                            <thead><tr><th>Time</th><th>Class</th><th>Level</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td><?php echo date('H:i:s', strtotime($l['recorded_at'])); ?></td>
                                    <td><?php echo $l['class_name'] ? sanitize($l['class_name']) : '—'; ?></td>
                                    <td><strong><?php echo $l['db_level']; ?> dB</strong></td>
                                    <td>
                                        <span class="badge bg-<?php echo $l['status']=='loud'?'danger':($l['status']=='moderate'?'warning':'success'); ?>">
                                            <?php echo ucfirst($l['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($logs)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">No readings yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    let audioContext, analyser, mediaStream, dataArray, monitorInterval;
    let isMonitoring = false;
    let currentDb = 0;
    let lastLogTime = 0;

    const thresholdSlider = document.getElementById('threshold');
    const thresholdVal = document.getElementById('thresholdVal');
    thresholdSlider.addEventListener('input', () => { thresholdVal.textContent = thresholdSlider.value + ' dB'; });

    const activeClassId = <?php echo json_encode($active_class_id); ?>;

    function startMonitor() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('Microphone not supported in this browser.');
            return;
        }
        if (!activeClassId) { alert('Please select a class first from your session.'); return; }

        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                mediaStream = stream;
                audioContext = new (window.AudioContext || window.webkitAudioContext)();
                const source = audioContext.createMediaStreamSource(stream);
                analyser = audioContext.createAnalyser();
                analyser.fftSize = 256;
                source.connect(analyser);
                dataArray = new Uint8Array(analyser.frequencyBinCount);

                isMonitoring = true;
                document.getElementById('micState').innerHTML = '<i class="bi bi-mic"></i> Mic Active';
                document.getElementById('micState').className = 'badge bg-success fs-6';
                document.getElementById('startBtn').classList.add('d-none');
                document.getElementById('stopBtn').classList.remove('d-none');

                monitorInterval = setInterval(() => {
                    analyser.getByteFrequencyData(dataArray);
                    let sum = 0;
                    for (let i = 0; i < dataArray.length; i++) sum += dataArray[i];
                    const avg = sum / dataArray.length;
                    currentDb = Math.round((avg / 255) * 100);
                    updateMeter(currentDb);
                }, 150);
            })
            .catch(err => {
                alert('Microphone access denied. ' + err.message);
            });
    }

    function updateMeter(db) {
        const fill = document.getElementById('noiseFill');
        const value = document.getElementById('noiseValue');
        const status = document.getElementById('noiseStatus');
        const threshold = parseInt(thresholdSlider.value);

        value.textContent = db;
        fill.style.width = db + '%';
        status.textContent = db >= threshold ? '⚠ TOO NOISY' : (db >= threshold - 15 ? 'MODERATE' : 'OK');

        if (db >= threshold) {
            fill.style.background = '#f46a6a';
            status.className = 'noise-status text-danger fw-bold alert-animate';
            if (document.getElementById('alertSound').checked) playAlert();
        } else if (db >= threshold - 15) {
            fill.style.background = '#f1b44c';
            status.className = 'noise-status text-warning fw-bold';
        } else {
            fill.style.background = '#34c38f';
            status.className = 'noise-status text-success fw-bold';
        }

        // Auto-save reading every 15 seconds
        const now = Date.now();
        if (now - lastLogTime > 15000) {
            lastLogTime = now;
            saveLog(db);
        }
    }

    function saveLog(db) {
        const classId = <?php echo json_encode($active_class_id); ?>;
        const status = db >= parseInt(thresholdSlider.value) ? 'loud' : (db >= parseInt(thresholdSlider.value) - 15 ? 'moderate' : 'quiet');
        fetch('noise.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'save_log=1&db_level=' + db + '&status=' + status
        });
    }

    let audioCtx;
    function playAlert() {
        if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.connect(gain);
        gain.connect(audioCtx.destination);
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.1, audioCtx.currentTime);
        osc.start();
        setTimeout(() => { osc.stop(); }, 200);
    }

    function stopMonitor() {
        if (monitorInterval) clearInterval(monitorInterval);
        if (mediaStream) mediaStream.getTracks().forEach(t => t.stop());
        if (audioContext) audioContext.close();
        isMonitoring = false;
        document.getElementById('micState').innerHTML = '<i class="bi bi-mic-mute"></i> Mic Off';
        document.getElementById('micState').className = 'badge bg-info fs-6';
        document.getElementById('startBtn').classList.remove('d-none');
        document.getElementById('stopBtn').classList.add('d-none');
        document.getElementById('noiseFill').style.width = '0%';
        document.getElementById('noiseValue').textContent = '0';
        document.getElementById('noiseStatus').textContent = 'dB';
    }
    </script>
</body>
</html>
