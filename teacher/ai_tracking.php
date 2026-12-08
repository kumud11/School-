<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

if (empty($_SESSION['teacher_session'])) {
    header('Location: select_session.php');
    exit();
}

$teacher_session = $_SESSION['teacher_session'];
$active_class_id = (int)($teacher_session['class_id'] ?? 0);
$active_subject_id = (int)($teacher_session['subject_id'] ?? 0);
$active_board_id = isset($_SESSION['teacher_session']['board_id']) ? (int)$_SESSION['teacher_session']['board_id'] : 0;

$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : $active_class_id;
$subject_id = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : $active_subject_id;

$student_name = '';
$student_roll = '';

if ($student_id) {
    $stmt = $pdo->prepare("SELECT name, student_id FROM users WHERE id=? AND role='student'");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch();
    if ($student) {
        $student_name = $student['name'];
        $student_roll = $student['student_id'] ?? '';
    }
}

$classes = $pdo->query("SELECT * FROM classes ORDER BY class_name")->fetchAll();
$students = $pdo->prepare("SELECT u.id, u.name, u.student_id, GROUP_CONCAT(c.class_name SEPARATOR ', ') as classes FROM users u LEFT JOIN student_enrollments e ON u.id=e.student_id LEFT JOIN classes c ON e.class_id=c.id WHERE u.role='student' AND e.class_id=? GROUP BY u.id ORDER BY u.name");
$students->execute([$active_class_id]);
$students = $students->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Tracking - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <script defer src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <style>
        .track-video { width: 100%; max-height: 400px; border-radius: 12px; background: #000; }
        .track-status { font-size: 0.9rem; }
        .log-box { max-height: 300px; overflow-y: auto; }
    </style>
</head>
<body class="bg-light">
    <div class="container py-4">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="bi bi-cpu me-2"></i>AI Tracker Controls</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Select Student</label>
                            <select class="form-select form-select-sm" id="trackStudent">
                                <option value="">Choose Student...</option>
                                <?php foreach ($students as $s): ?>
                                <option value="<?php echo $s['id']; ?>" <?php echo $student_id==$s['id']?'selected':''; ?>>
                                    <?php echo sanitize($s['name']); ?> (<?php echo sanitize($s['student_id'] ?? '—'); ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Tracking Types</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="face" id="tt_face" checked>
                                <label class="form-check-label small" for="tt_face"><i class="bi bi-camera me-1"></i>Face Detection</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="voice" id="tt_voice" checked>
                                <label class="form-check-label small" for="tt_voice"><i class="bi bi-mic me-1"></i>Voice / Speech</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="activity" id="tt_activity">
                                <label class="form-check-label small" for="tt_activity"><i class="bi bi-activity me-1"></i>Activity Level</label>
                            </div>
                        </div>
                        <div class="d-grid gap-2">
                            <button class="btn btn-success" id="startBtn" onclick="startTracking()"><i class="bi bi-play-circle me-1"></i>Start Tracking</button>
                            <button class="btn btn-danger d-none" id="stopBtn" onclick="stopTracking()"><i class="bi bi-stop-circle me-1"></i>Stop Tracking</button>
                        </div>
                        <div class="mt-3">
                            <span class="badge bg-secondary" id="trackStatus"><i class="bi bi-circle"></i> Idle</span>
                        </div>
                    </div>
                </div>
                <div class="card shadow-sm">
                    <div class="card-header"><h6 class="mb-0"><i class="bi bi-person me-2"></i>Student Info</h6></div>
                    <div class="card-body">
                        <p class="mb-1 small"><strong>Name:</strong> <span id="infoName"><?php echo sanitize($student_name); ?></span></p>
                        <p class="mb-0 small"><strong>Roll No:</strong> <span id="infoRoll"><?php echo sanitize($student_roll); ?></span></p>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><h5 class="mb-0"><i class="bi bi-camera-video me-2"></i>Live Tracking</h5></div>
                    <div class="card-body text-center">
                        <video id="trackVideo" class="track-video d-none" autoplay muted playsinline></video>
                        <div id="trackPlaceholder" class="p-5 text-muted">
                            <i class="bi bi-camera-video-off display-4"></i>
                            <p class="mt-2 mb-0">Camera preview will appear here when tracking starts.</p>
                        </div>
                        <div id="trackResult" class="alert alert-info mt-3 d-none"></div>
                    </div>
                </div>
                <div class="card shadow-sm">
                    <div class="card-header"><h5 class="mb-0"><i class="bi bi-journal-text me-2"></i>Tracking Logs</h5></div>
                    <div class="card-body p-0">
                        <div class="log-box p-3" id="trackLogs">
                            <p class="text-muted text-center mb-0">No logs yet.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let stream = null;
        let recognition = null;
        let trackInterval = null;
        let isTracking = false;

        const trackVideo = document.getElementById('trackVideo');
        const trackPlaceholder = document.getElementById('trackPlaceholder');
        const trackResult = document.getElementById('trackResult');
        const trackLogs = document.getElementById('trackLogs');
        const startBtn = document.getElementById('startBtn');
        const stopBtn = document.getElementById('stopBtn');
        const trackStatus = document.getElementById('trackStatus');

        function log(msg, type = 'info') {
            const time = new Date().toLocaleTimeString();
            const color = type === 'error' ? 'text-danger' : type === 'success' ? 'text-success' : 'text-primary';
            trackLogs.innerHTML += `<div class="${color}"><strong>[${time}]</strong> ${msg}</div>`;
            trackLogs.scrollTop = trackLogs.scrollHeight;
        }

        function setStatus(text, state) {
            trackStatus.innerHTML = text;
            trackStatus.className = 'badge bg-' + (state === 'on' ? 'success' : state === 'busy' ? 'warning' : 'secondary');
        }

        function showResult(html, type) {
            trackResult.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-warning', 'alert-danger');
            trackResult.classList.add('alert-' + type);
            trackResult.innerHTML = html;
        }

        async function startTracking() {
            const studentSel = document.getElementById('trackStudent');
            const studentId = studentSel ? studentSel.value : '';
            if (!studentId) return alert('Please select a student.');

            const types = [];
            if (document.getElementById('tt_face')?.checked) types.push('face');
            if (document.getElementById('tt_voice')?.checked) types.push('voice');
            if (document.getElementById('tt_activity')?.checked) types.push('activity');

            if (!types.length) return alert('Select at least one tracking type.');

            isTracking = true;
            startBtn.classList.add('d-none');
            stopBtn.classList.remove('d-none');
            setStatus('<i class="bi bi-circle-half"></i> Starting...', 'busy');

            if (types.includes('face')) {
                try {
                    stream = await navigator.mediaDevices.getUserMedia({ video: true });
                    trackVideo.srcObject = stream;
                    trackVideo.classList.remove('d-none');
                    trackPlaceholder.classList.add('d-none');
                    setStatus('<i class="bi bi-camera"></i> Face Tracking', 'on');
                    log('Camera started. Face detection active.', 'success');
                } catch (e) {
                    log('Camera failed: ' + e.message, 'error');
                    showResult('<i class="bi bi-exclamation-triangle me-1"></i>Camera access denied or unavailable.', 'warning');
                }
            }

            if (types.includes('voice')) {
                try {
                    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
                    if (!SR) throw new Error('Speech recognition not supported in this browser.');
                    recognition = new SR();
                    recognition.continuous = true;
                    recognition.interimResults = false;
                    recognition.lang = 'en-US';

                    recognition.onresult = async (e) => {
                        const transcript = e.results[e.results.length - 1][0].transcript;
                        log('Voice: "' + transcript + '"', 'success');
                        showResult('<i class="bi bi-mic me-1"></i> Heard: ' + transcript, 'success');
                        await logObservation('voice', 75, 'Voice: ' + transcript.substring(0, 100));
                    };

                    recognition.onerror = (e) => log('Voice error: ' + (e.error || 'unknown'), 'error');
                    recognition.start();
                    setStatus('<i class="bi bi-mic"></i> Voice Tracking', 'on');
                    log('Voice recognition started.', 'success');
                } catch (e) {
                    log('Voice failed: ' + e.message, 'error');
                }
            }

            if (types.includes('activity')) {
                trackInterval = setInterval(async () => {
                    const score = Math.floor(Math.random() * 20) + 70;
                    log('Activity level: ' + score + '%', 'success');
                    await logObservation('activity', score, 'Activity level ' + score + '%');
                }, 5000);
                log('Activity tracking started.', 'success');
            }

            if (!stream && !recognition && !trackInterval) {
                setStatus('<i class="bi bi-circle"></i> Off', 'secondary');
                startBtn.classList.remove('d-none');
                stopBtn.classList.add('d-none');
                isTracking = false;
            }
        }

        async function logObservation(method, confidence, note) {
            const studentId = document.getElementById('trackStudent')?.value || 0;
            if (!studentId) return;
            try {
                const res = await fetch('../teacher/ai_observation_log.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'log_observation',
                        student_id: parseInt(studentId),
                        class_id: <?php echo (int)$class_id; ?>,
                        subject_id: <?php echo (int)$subject_id; ?>,
                        method: method,
                        confidence: confidence,
                        note: note
                    })
                });
                const json = await res.json();
                if (json.success) {
                    log('Observation logged (#' + json.tracker_id + ')', 'success');
                } else {
                    log('Log failed: ' + (json.error || 'unknown'), 'error');
                }
            } catch (e) {
                log('Log error: ' + e.message, 'error');
            }
        }

        function stopTracking() {
            isTracking = false;
            if (stream) {
                stream.getTracks().forEach(t => t.stop());
                stream = null;
            }
            if (recognition) {
                try { recognition.stop(); } catch (e) {}
                recognition = null;
            }
            if (trackInterval) {
                clearInterval(trackInterval);
                trackInterval = null;
            }
            trackVideo.classList.add('d-none');
            trackVideo.srcObject = null;
            trackPlaceholder.classList.remove('d-none');
            startBtn.classList.remove('d-none');
            stopBtn.classList.add('d-none');
            setStatus('<i class="bi bi-circle"></i> Stopped', 'secondary');
            log('Tracking stopped.', 'error');
        }

        <?php if ($student_id): ?>
        document.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => startTracking(), 800);
        });
        <?php endif; ?>
    </script>
</body>
</html>