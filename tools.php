<?php
require_once 'config/database.php';
requireAuth();

$message = '';
$error = '';

// Only allow students and teachers
if (!isStudent() && !isTeacher()) {
    redirect('../index.php');
}

$user_role = $_SESSION['user_role'];
$user_name = $_SESSION['user_name'] ?? 'User';

// Get class info based on role
$active_class_id = 0;
$active_class_name = '';
$students = [];

if (isTeacher()) {
    $teacher_session = $_SESSION['teacher_session'] ?? null;
    $active_class_id = (int)($teacher_session['class_id'] ?? 0);
    if ($active_class_id) {
        $stmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = ?");
        $stmt->execute([$active_class_id]);
        $active_class_name = $stmt->fetchColumn() ?: '';
        
        $stmt = $pdo->prepare("
            SELECT u.id, u.name, u.email, u.student_id, u.created_at,
                GROUP_CONCAT(c.class_name SEPARATOR ', ') as classes,
                MAX(e.section) as section
            FROM users u
            LEFT JOIN student_enrollments e ON u.id=e.student_id
            LEFT JOIN classes c ON e.class_id=c.id
            WHERE u.role='student' AND e.class_id=?
            GROUP BY u.id ORDER BY u.name
        ");
        $stmt->execute([$active_class_id]);
        $students = $stmt->fetchAll();
    }
} elseif (isStudent()) {
    $student_session = $_SESSION['student_session'] ?? null;
    $active_class_id = (int)($student_session['class_id'] ?? 0);
    if ($active_class_id) {
        $stmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = ?");
        $stmt->execute([$active_class_id]);
        $active_class_name = $stmt->fetchColumn() ?: '';
    }
}

// Handle mood save (teachers only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mood']) && isTeacher()) {
    $mood = sanitize($_POST['mood']);
    $mood_scale = (int)$_POST['mood_scale'];
    $mood_note = sanitize($_POST['mood_note']);
    
    if (!empty($mood) && $active_class_id) {
        $stmt = $pdo->prepare("INSERT INTO student_mood_logs (teacher_id, class_id, mood, mood_scale, mood_note) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $active_class_id, $mood, $mood_scale, $mood_note]);
        logActivity($_SESSION['user_id'], "Recorded class mood: $mood", 'tools.php');
        $message = 'Mood recorded successfully!';
    }
}

// Get recent mood logs (teachers only)
$mood_logs = [];
if (isTeacher() && $active_class_id) {
    $stmt = $pdo->prepare("SELECT m.*, c.class_name FROM student_mood_logs m LEFT JOIN classes c ON m.class_id=c.id WHERE m.teacher_id=? AND m.class_id=? ORDER BY m.recorded_at DESC LIMIT 20");
    $stmt->execute([$_SESSION['user_id'], $active_class_id]);
    $mood_logs = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quick Actions - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .tool-card {
            transition: all 0.2s;
            border: 1px solid #e8ecf1;
            border-radius: 12px;
            cursor: pointer;
        }
        .tool-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: #556ee6;
        }
        .tool-icon {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .signal-light {
            background: #1f232e;
            border: 3px solid #2e323e;
            border-radius: 50%;
            width: 72px;
            height: 72px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .signal-light:hover { transform: scale(1.05); }
        .light-bulb {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: block;
            transition: all 0.3s;
        }
        .red-light .light-bulb { background: #c0392b; }
        .yellow-light .light-bulb { background: #d4a72c; }
        .green-light .light-bulb { background: #27ae60; }
        .red-light.active .light-bulb {
            background: #f46a6a;
            box-shadow: 0 0 18px 6px rgba(244,106,106,0.7), inset 0 0 6px rgba(255,255,255,0.4);
        }
        .yellow-light.active .light-bulb {
            background: #f1b44c;
            box-shadow: 0 0 18px 6px rgba(241,180,76,0.7), inset 0 0 6px rgba(255,255,255,0.4);
        }
        .green-light.active .light-bulb {
            background: #34c38f;
            box-shadow: 0 0 18px 6px rgba(52,195,143,0.7), inset 0 0 6px rgba(255,255,255,0.4);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-mortarboard"></i> KK Guru
                <small class="opacity-75"><?php echo ucfirst($user_role); ?></small>
            </a>
            <span class="navbar-text"><i class="bi bi-tools me-1"></i> Quick Actions</span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="<?php echo isTeacher() ? 'teacher/select_session.php' : 'index.php'; ?>" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left"></i> Dashboard
                </a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-right"></i>
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="bi bi-tools me-2"></i>Quick Actions</h2>
                <p class="text-muted mb-0">
                    Interactive classroom tools for <?php echo ucfirst($user_role); ?>s
                    <?php if ($active_class_name): ?>
                    <span class="badge bg-primary ms-2"><i class="bi bi-building me-1"></i><?php echo sanitize($active_class_name); ?></span>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <?php if (!$active_class_id && isTeacher()): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Please select a class from your session to use these tools.
            <a href="teacher/select_session.php" class="alert-link">Select Class</a>
        </div>
        <?php endif; ?>

        <!-- Tools Grid -->
        <div class="row g-4">
            <!-- Traffic Light Signals -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-traffic-light me-2"></i>Class Signals</h5></div>
                    <div class="muse-card-body text-center">
                        <p class="small text-muted mb-3">Click a light to set class signal. Click again to turn off.</p>
                        <div class="d-flex justify-content-center gap-4 mb-3">
                            <div class="text-center">
                                <button class="signal-light red-light" id="sigRed" onclick="setSignal('red')">
                                    <span class="light-bulb"></span>
                                </button>
                                <small class="d-block mt-1 text-muted">Stop</small>
                            </div>
                            <div class="text-center">
                                <button class="signal-light yellow-light" id="sigYellow" onclick="setSignal('yellow')">
                                    <span class="light-bulb"></span>
                                </button>
                                <small class="d-block mt-1 text-muted">Wait</small>
                            </div>
                            <div class="text-center">
                                <button class="signal-light green-light" id="sigGreen" onclick="setSignal('green')">
                                    <span class="light-bulb"></span>
                                </button>
                                <small class="d-block mt-1 text-muted">Go</small>
                            </div>
                        </div>
                        <div class="alert alert-info mb-0 d-none" id="signalLabel">
                            <i class="bi bi-lightbulb me-1"></i> <span id="signalText">—</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Random Name Picker -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-person-lines-fill me-2"></i>Random Name Picker</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="border rounded p-4 mb-3 bg-light" style="min-height:120px;display:flex;align-items:center;justify-content:center;">
                            <div>
                                <div class="display-4 fw-bold text-primary" id="pickerName">Ready</div>
                                <small class="text-muted" id="pickerHint">Click Pick to select a random student</small>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-primary w-100" onclick="pickRandomStudent()" <?php echo (isTeacher() && empty($students)) ? 'disabled' : ''; ?>>
                                <i class="bi bi-shuffle"></i> Pick Student
                            </button>
                            <button class="btn btn-outline-secondary" onclick="resetPicker()">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Activity Timer -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-stopwatch me-2"></i>Activity Timer</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="display-3 fw-bold text-primary" id="timerDisplay">05:00</div>
                        <div class="text-muted mb-3">Countdown Timer</div>
                        <div class="row g-2 mb-3">
                            <div class="col-4">
                                <label class="form-label small">Min</label>
                                <input type="number" class="form-control form-control-sm text-center" id="timerMin" value="5" min="0" max="120">
                            </div>
                            <div class="col-4">
                                <label class="form-label small">Sec</label>
                                <input type="number" class="form-control form-control-sm text-center" id="timerSec" value="0" min="0" max="59">
                            </div>
                            <div class="col-4">
                                <label class="form-label small">Label</label>
                                <input type="text" class="form-control form-control-sm text-center" id="timerLabel" value="Activity" placeholder="Activity">
                            </div>
                        </div>
                        <div class="d-flex gap-2 justify-content-center">
                            <button class="btn btn-success" onclick="startTimer()"><i class="bi bi-play"></i> Start</button>
                            <button class="btn btn-warning" onclick="pauseTimer()"><i class="bi bi-pause"></i> Pause</button>
                            <button class="btn btn-danger" onclick="resetTimer()"><i class="bi bi-arrow-counterclockwise"></i></button>
                        </div>
                        <div class="alert alert-success mt-3 mb-0 d-none" id="timerAlert"><i class="bi bi-bell"></i> Time's up!</div>
                    </div>
                </div>
            </div>

            <!-- Noise Detection Meter -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-volume-up me-2"></i>Noise Detection</h5>
                        <span class="badge bg-secondary" id="noiseState"><i class="bi bi-mic-mute"></i> Mic Off</span>
                    </div>
                    <div class="muse-card-body text-center">
                        <div class="display-3 fw-bold" id="noiseValue">0</div>
                        <div class="text-muted mb-2">dB</div>
                        <div class="progress" style="height:22px;">
                            <div class="progress-bar" id="noiseFill" role="progressbar" style="width:0%;background:#34c38f;"></div>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mt-1 mb-3">
                            <span>0 dB</span><span>50 dB</span><span>100 dB</span>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">Threshold</label>
                                <input type="range" class="form-range" id="noiseThreshold" min="40" max="90" value="70">
                                <div class="small fw-bold" id="noiseThresholdVal">70 dB</div>
                            </div>
                            <div class="col-6 d-flex align-items-end">
                                <button class="btn btn-primary w-100" id="noiseStartBtn" onclick="startNoiseMonitor()"><i class="bi bi-mic"></i> Start</button>
                                <button class="btn btn-danger w-100 d-none" id="noiseStopBtn" onclick="stopNoiseMonitor()"><i class="bi bi-stop"></i> Stop</button>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-2">Uses your microphone to gauge classroom noise.</small>
                    </div>
                </div>
            </div>

            <!-- Class Mood Tracker -->
            <?php if (isTeacher()): ?>
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-emoji-smile me-2"></i>Class Mood</h5></div>
                    <div class="muse-card-body">
                        <form method="POST" class="mb-3">
                            <div class="mb-2">
                                <label class="form-label small">How is the class feeling?</label>
                                <div class="d-flex gap-2 flex-wrap">
                                    <button type="button" class="btn btn-outline-success mood-btn" data-mood="happy" onclick="selectMood(this,'happy')"><i class="bi bi-emoji-smile"></i> Happy</button>
                                    <button type="button" class="btn btn-outline-secondary mood-btn" data-mood="neutral" onclick="selectMood(this,'neutral')"><i class="bi bi-emoji-neutral"></i> Neutral</button>
                                    <button type="button" class="btn btn-outline-warning mood-btn" data-mood="confused" onclick="selectMood(this,'confused')"><i class="bi bi-emoji-frown"></i> Confused</button>
                                    <button type="button" class="btn btn-outline-danger mood-btn" data-mood="sad" onclick="selectMood(this,'sad')"><i class="bi bi-emoji-dizzy"></i> Sad</button>
                                </div>
                                <input type="hidden" name="mood" id="moodInput" value="neutral">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">Mood Scale (1-5)</label>
                                <input type="range" class="form-range" name="mood_scale" id="moodScale" min="1" max="5" value="3">
                                <div class="d-flex justify-content-between small text-muted"><span>Low</span><span id="moodScaleVal">3</span><span>High</span></div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">Note</label>
                                <input type="text" class="form-control form-control-sm" name="mood_note" placeholder="e.g., Engaged in group activity">
                            </div>
                            <button type="submit" name="save_mood" class="btn btn-primary w-100"><i class="bi bi-pencil-square"></i> Record Mood</button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Subject Library Link -->
            <div class="col-lg-4 col-md-6">
                <a href="teacher/subject_library.php" class="text-decoration-none">
                    <div class="tool-card p-4 h-100">
                        <div class="d-flex align-items-start justify-content-between">
                            <div class="d-flex align-items-center gap-3">
                                <div class="tool-icon bg-primary bg-opacity-10 text-primary">
                                    <i class="bi bi-book-half"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1 text-dark">Subject Library</h5>
                                    <p class="small text-muted mb-0">Notes, notebooks, and web import</p>
                                </div>
                            </div>
                            <i class="bi bi-chevron-right text-muted"></i>
                        </div>
                    </div>
                </a>
            </div>

            <!-- Edu Resources Link -->
            <div class="col-lg-4 col-md-6">
                <a href="teacher/edu_resources.php" class="text-decoration-none">
                    <div class="tool-card p-4 h-100">
                        <div class="d-flex align-items-start justify-content-between">
                            <div class="d-flex align-items-center gap-3">
                                <div class="tool-icon bg-success bg-opacity-10 text-success">
                                    <i class="bi bi-globe2"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1 text-dark">Edu Resources</h5>
                                    <p class="small text-muted mb-0">Board-wise educational content</p>
                                </div>
                            </div>
                            <i class="bi bi-chevron-right text-muted"></i>
                        </div>
                    </div>
                </a>
            </div>

            <!-- Tool Utilities -->
            <div class="col-lg-4 col-md-6">
                <a href="teacher/tools_util.php" class="text-decoration-none">
                    <div class="tool-card p-4 h-100">
                        <div class="d-flex align-items-start justify-content-between">
                            <div class="d-flex align-items-center gap-3">
                                <div class="tool-icon bg-warning bg-opacity-10 text-warning">
                                    <i class="bi bi-wrench"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1 text-dark">Tool Utilities</h5>
                                    <p class="small text-muted mb-0">Dice, Coin, Groups, QR, Pomodoro</p>
                                </div>
                            </div>
                            <i class="bi bi-chevron-right text-muted"></i>
                        </div>
                    </div>
                </a>
            </div>

            <!-- Student Logs Link (Teachers only) -->
            <?php if (isTeacher()): ?>
            <div class="col-lg-4 col-md-6">
                <a href="teacher/student_logs.php" class="text-decoration-none">
                    <div class="tool-card p-4 h-100">
                        <div class="d-flex align-items-start justify-content-between">
                            <div class="d-flex align-items-center gap-3">
                                <div class="tool-icon bg-info bg-opacity-10 text-info">
                                    <i class="bi bi-journal-text"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1 text-dark">Student Logs</h5>
                                    <p class="small text-muted mb-0">Login logs and attendance</p>
                                </div>
                            </div>
                            <i class="bi bi-chevron-right text-muted"></i>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // ===== Traffic Light Signals =====
    const signalLabels = { red: 'Stop', yellow: 'Wait', green: 'Go' };
    function setSignal(color) {
        const lights = ['red', 'yellow', 'green'];
        const activeLight = lights.find(l => document.getElementById('sig' + l.charAt(0).toUpperCase() + l.slice(1)).classList.contains('active'));
        
        if (activeLight === color) {
            document.getElementById('sig' + color.charAt(0).toUpperCase() + color.slice(1)).classList.remove('active');
            document.getElementById('signalLabel').classList.add('d-none');
        } else {
            lights.forEach(l => document.getElementById('sig' + l.charAt(0).toUpperCase() + l.slice(1)).classList.remove('active'));
            document.getElementById('sig' + color.charAt(0).toUpperCase() + color.slice(1)).classList.add('active');
            document.getElementById('signalText').textContent = signalLabels[color] || color;
            document.getElementById('signalLabel').classList.remove('d-none');
        }
    }

    // ===== Random Name Picker =====
    const classStudents = <?php echo json_encode(array_column($students ?? [], 'name')); ?>;
    function pickRandomStudent() {
        if (!classStudents.length) {
            document.getElementById('pickerName').textContent = 'No students';
            document.getElementById('pickerHint').textContent = 'Add students to your class first';
            return;
        }
        const idx = Math.floor(Math.random() * classStudents.length);
        const name = classStudents[idx];
        const el = document.getElementById('pickerName');
        el.style.transition = 'none';
        el.style.opacity = '0';
        setTimeout(() => {
            el.textContent = name;
            el.style.transition = 'opacity 0.3s';
            el.style.opacity = '1';
        }, 150);
        document.getElementById('pickerHint').textContent = 'Picked ' + new Date().toLocaleTimeString();
    }
    function resetPicker() {
        document.getElementById('pickerName').textContent = 'Ready';
        document.getElementById('pickerHint').textContent = 'Click Pick to select a random student';
    }

    // ===== Activity Timer =====
    let timerInterval = null;
    let timerRunning = false;
    let timerSeconds = 300;
    function updateTimerDisplay() {
        const m = Math.floor(timerSeconds / 60).toString().padStart(2, '0');
        const s = (timerSeconds % 60).toString().padStart(2, '0');
        document.getElementById('timerDisplay').textContent = m + ':' + s;
    }
    function startTimer() {
        if (timerRunning) return;
        timerRunning = true;
        const min = parseInt(document.getElementById('timerMin').value) || 0;
        const sec = parseInt(document.getElementById('timerSec').value) || 0;
        timerSeconds = min * 60 + sec;
        if (timerSeconds <= 0) timerSeconds = 300;
        updateTimerDisplay();
        document.getElementById('timerAlert').classList.add('d-none');
        timerInterval = setInterval(() => {
            if (timerSeconds <= 0) {
                clearInterval(timerInterval);
                timerRunning = false;
                document.getElementById('timerAlert').classList.remove('d-none');
                return;
            }
            timerSeconds--;
            updateTimerDisplay();
        }, 1000);
    }
    function pauseTimer() {
        if (timerInterval) clearInterval(timerInterval);
        timerRunning = false;
    }
    function resetTimer() {
        pauseTimer();
        timerSeconds = 300;
        updateTimerDisplay();
        document.getElementById('timerAlert').classList.add('d-none');
    }

    // ===== Noise Monitor =====
    let noiseContext = null, noiseAnalyser = null, noiseStream = null, noiseDataArray = null, noiseInterval = null;
    function startNoiseMonitor() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('Microphone not supported in this browser.');
            return;
        }
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                noiseStream = stream;
                noiseContext = new (window.AudioContext || window.webkitAudioContext)();
                const source = noiseContext.createMediaStreamSource(stream);
                noiseAnalyser = noiseContext.createAnalyser();
                noiseAnalyser.fftSize = 256;
                source.connect(noiseAnalyser);
                noiseDataArray = new Uint8Array(noiseAnalyser.frequencyBinCount);
                document.getElementById('noiseState').innerHTML = '<i class="bi bi-mic"></i> Mic Active';
                document.getElementById('noiseState').className = 'badge bg-success fs-6';
                document.getElementById('noiseStartBtn').classList.add('d-none');
                document.getElementById('noiseStopBtn').classList.remove('d-none');
                noiseInterval = setInterval(updateNoise, 150);
            })
            .catch(err => alert('Microphone access denied. ' + err.message));
    }
    function updateNoise() {
        noiseAnalyser.getByteFrequencyData(noiseDataArray);
        let sum = 0;
        for (let i = 0; i < noiseDataArray.length; i++) sum += noiseDataArray[i];
        const avg = sum / noiseDataArray.length;
        const db = Math.round((avg / 255) * 100);
        document.getElementById('noiseValue').textContent = db;
        const fill = document.getElementById('noiseFill');
        fill.style.width = db + '%';
        const threshold = parseInt(document.getElementById('noiseThreshold').value);
        if (db >= threshold) {
            fill.style.background = '#f46a6a';
        } else if (db >= threshold - 15) {
            fill.style.background = '#f1b44c';
        } else {
            fill.style.background = '#34c38f';
        }
    }
    function stopNoiseMonitor() {
        if (noiseInterval) clearInterval(noiseInterval);
        if (noiseStream) noiseStream.getTracks().forEach(t => t.stop());
        if (noiseContext) noiseContext.close();
        document.getElementById('noiseState').innerHTML = '<i class="bi bi-mic-mute"></i> Mic Off';
        document.getElementById('noiseState').className = 'badge bg-secondary fs-6';
        document.getElementById('noiseStartBtn').classList.remove('d-none');
        document.getElementById('noiseStopBtn').classList.add('d-none');
        document.getElementById('noiseValue').textContent = '0';
        document.getElementById('noiseFill').style.width = '0%';
    }

    // ===== Mood Selector =====
    function selectMood(btn, mood) {
        document.querySelectorAll('.mood-btn').forEach(b => {
            b.classList.remove('active');
            b.classList.remove('btn-success', 'btn-warning', 'btn-danger', 'btn-secondary');
            b.classList.add('btn-outline-success', 'btn-outline-warning', 'btn-outline-danger', 'btn-outline-secondary');
        });
        btn.classList.add('active');
        document.getElementById('moodInput').value = mood;
    }

    document.getElementById('moodScale')?.addEventListener('input', function() {
        document.getElementById('moodScaleVal').textContent = this.value;
    });
    document.getElementById('noiseThreshold')?.addEventListener('input', function() {
        document.getElementById('noiseThresholdVal').textContent = this.value + ' dB';
    });
    </script>
</body>
</html>
