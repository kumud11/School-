<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
$active_class_name = $_SESSION['teacher_session']['class_name'] ?? '';

// Get students for active class
$students = [];
if ($active_class_id) {
    $stmt = $pdo->prepare("SELECT u.id, u.name, u.student_id FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.role='student' AND e.class_id=? ORDER BY u.name");
    $stmt->execute([$active_class_id]);
    $students = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tool Utilities - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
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
        .dice-box {
            width: 80px;
            height: 80px;
            background: #fff;
            border: 3px solid #2e323e;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: 800;
            color: #2e323e;
            box-shadow: inset 0 0 10px rgba(0,0,0,0.1);
            transition: all 0.2s;
        }
        .dice-box.rolling {
            animation: diceShake 0.5s ease-in-out;
            border-color: #556ee6;
            color: #556ee6;
        }
        @keyframes diceShake {
            0%, 100% { transform: rotate(0deg) scale(1); }
            25% { transform: rotate(-15deg) scale(1.1); }
            50% { transform: rotate(15deg) scale(1.1); }
            75% { transform: rotate(-10deg) scale(1.05); }
        }
        .coin-box {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            border: 4px solid #2e323e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 1.2rem;
            color: #2e323e;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            transition: all 0.5s;
            transform-style: preserve-3d;
        }
        .coin-box.flipping {
            animation: coinFlip 0.6s ease-in-out;
        }
        @keyframes coinFlip {
            0% { transform: rotateY(0deg) scale(1); }
            50% { transform: rotateY(180deg) scale(1.2); }
            100% { transform: rotateY(360deg) scale(1); }
        }
        .qr-placeholder {
            background: #f8f9fc;
            border: 2px dashed #dee2e6;
            border-radius: 12px;
            padding: 40px;
            text-align: center;
        }
        .student-chip {
            display: inline-block;
            padding: 6px 12px;
            margin: 4px;
            background: #e8ecf1;
            border-radius: 20px;
            font-size: 0.9rem;
            transition: all 0.2s;
        }
        .student-chip:hover {
            background: #556ee6;
            color: #fff;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <span class="navbar-text"><i class="bi bi-tools me-1"></i> Tool Utilities</span>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="bi bi-tools me-2"></i>Tool Utilities</h2>
                <p class="text-muted mb-0">Classroom tools for <?php echo sanitize($active_class_name); ?></p>
            </div>
            <span class="badge bg-primary"><i class="bi bi-building me-1"></i>Class <?php echo $active_class_id; ?></span>
        </div>

        <!-- Tools Grid -->
        <div class="row g-4">
            <!-- Dice Roller -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-braces me-2"></i>Dice Roller</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="dice-box mx-auto mb-3" id="diceBox">?</div>
                        <div class="d-flex gap-2 justify-content-center">
                            <button class="btn btn-primary" onclick="rollDice()"><i class="bi bi-shuffle"></i> Roll Dice</button>
                            <button class="btn btn-outline-secondary" onclick="resetDice()"><i class="bi bi-arrow-counterclockwise"></i></button>
                        </div>
                        <p class="small text-muted mt-2">Click to roll a random number 1-6</p>
                    </div>
                </div>
            </div>

            <!-- Coin Flip -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-coin me-2"></i>Coin Flip</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="coin-box mx-auto mb-3" id="coinBox">HEADS</div>
                        <div class="d-flex gap-2 justify-content-center">
                            <button class="btn btn-primary" onclick="flipCoin()"><i class="bi bi-arrow-repeat"></i> Flip Coin</button>
                        </div>
                        <p class="small text-muted mt-2">Make a random decision</p>
                    </div>
                </div>
            </div>

            <!-- Random Group Generator -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-people me-2"></i>Random Groups</h5></div>
                    <div class="muse-card-body">
                        <div class="mb-3">
                            <label class="form-label small">Number of Groups</label>
                            <input type="number" class="form-control form-control-sm" id="groupCount" value="4" min="2" max="10">
                        </div>
                        <button class="btn btn-primary w-100 mb-3" onclick="generateGroups()"><i class="bi bi-shuffle"></i> Generate Groups</button>
                        <div id="groupResults"></div>
                    </div>
                </div>
            </div>

            <!-- Pomodoro Timer -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-stopwatch me-2"></i>Pomodoro Timer</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="display-4 fw-bold text-primary" id="pomodoroDisplay">25:00</div>
                        <div class="text-muted mb-3">Focus Session</div>
                        <div class="d-flex gap-2 justify-content-center mb-3">
                            <button class="btn btn-success" onclick="startPomodoro()"><i class="bi bi-play"></i> Start</button>
                            <button class="btn btn-warning" onclick="pausePomodoro()"><i class="bi bi-pause"></i> Pause</button>
                            <button class="btn btn-danger" onclick="resetPomodoro()"><i class="bi bi-arrow-counterclockwise"></i></button>
                        </div>
                        <div class="d-flex justify-content-center gap-3">
                            <button class="btn btn-sm btn-outline-primary" onclick="setPomodoroMode('focus')">Focus (25m)</button>
                            <button class="btn btn-sm btn-outline-success" onclick="setPomodoroMode('break')">Break (5m)</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- QR Code Generator -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-qr-code me-2"></i>QR Code Generator</h5></div>
                    <div class="muse-card-body">
                        <div class="mb-3">
                            <label class="form-label small">Text / URL</label>
                            <input type="text" class="form-control form-control-sm" id="qrText" placeholder="Enter text or URL..." value="http://localhost/LAN">
                        </div>
                        <button class="btn btn-primary w-100 mb-3" onclick="generateQR()"><i class="bi bi-qr-code"></i> Generate QR</button>
                        <div class="qr-placeholder" id="qrResult">
                            <i class="bi bi-qr-code display-4 text-muted"></i>
                            <p class="small text-muted mt-2">QR code will appear here</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Random Student Picker -->
            <div class="col-lg-4 col-md-6">
                <div class="muse-card h-100">
                    <div class="muse-card-header"><h5><i class="bi bi-person-lines-fill me-2"></i>Random Student</h5></div>
                    <div class="muse-card-body text-center">
                        <div class="border rounded p-4 mb-3 bg-light" style="min-height:120px;display:flex;align-items:center;justify-content:center;">
                            <div>
                                <div class="display-4 fw-bold text-primary" id="pickerName">Ready</div>
                                <small class="text-muted" id="pickerHint">Click Pick to select</small>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-primary w-100" onclick="pickRandomStudent()" <?php echo empty($students) ? 'disabled' : ''; ?>>
                                <i class="bi bi-shuffle"></i> Pick Student
                            </button>
                            <button class="btn btn-outline-secondary" onclick="resetPicker()">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
    <script>
    const classStudents = <?php echo json_encode(array_column($students ?? [], 'name')); ?>;

    // ===== Dice Roller =====
    function rollDice() {
        const box = document.getElementById('diceBox');
        box.classList.add('rolling');
        setTimeout(() => {
            const result = Math.floor(Math.random() * 6) + 1;
            box.textContent = result;
            box.classList.remove('rolling');
        }, 500);
    }
    function resetDice() {
        document.getElementById('diceBox').textContent = '?';
        document.getElementById('diceBox').classList.remove('rolling');
    }

    // ===== Coin Flip =====
    function flipCoin() {
        const box = document.getElementById('coinBox');
        box.classList.add('flipping');
        setTimeout(() => {
            const result = Math.random() < 0.5 ? 'HEADS' : 'TAILS';
            box.textContent = result;
            box.classList.remove('flipping');
        }, 600);
    }

    // ===== Random Group Generator =====
    function generateGroups() {
        const count = parseInt(document.getElementById('groupCount').value) || 4;
        const shuffled = [...classStudents].sort(() => Math.random() - 0.5);
        const groups = [];
        for (let i = 0; i < shuffled.length; i++) {
            const g = i % count;
            if (!groups[g]) groups[g] = [];
            groups[g].push(shuffled[i]);
        }
        let html = '<div class="row g-2">';
        groups.forEach((g, i) => {
            html += '<div class="col-md-6"><div class="border rounded p-2 bg-light"><strong>Group ' + (i+1) + '</strong><div class="mt-1">';
            g.forEach(s => { html += '<span class="student-chip">' + s + '</span>'; });
            html += '</div></div></div>';
        });
        html += '</div>';
        document.getElementById('groupResults').innerHTML = html;
    }

    // ===== Pomodoro Timer =====
    let pomodoroInterval = null;
    let pomodoroSeconds = 25 * 60;
    let pomodoroRunning = false;
    function updatePomodoroDisplay() {
        const m = Math.floor(pomodoroSeconds / 60).toString().padStart(2, '0');
        const s = (pomodoroSeconds % 60).toString().padStart(2, '0');
        document.getElementById('pomodoroDisplay').textContent = m + ':' + s;
    }
    function startPomodoro() {
        if (pomodoroRunning) return;
        pomodoroRunning = true;
        pomodoroInterval = setInterval(() => {
            if (pomodoroSeconds <= 0) {
                clearInterval(pomodoroInterval);
                pomodoroRunning = false;
                alert('Time is up!');
                return;
            }
            pomodoroSeconds--;
            updatePomodoroDisplay();
        }, 1000);
    }
    function pausePomodoro() {
        if (pomodoroInterval) clearInterval(pomodoroInterval);
        pomodoroRunning = false;
    }
    function resetPomodoro() {
        pausePomodoro();
        pomodoroSeconds = 25 * 60;
        updatePomodoroDisplay();
    }
    function setPomodoroMode(mode) {
        pausePomodoro();
        if (mode === 'focus') {
            pomodoroSeconds = 25 * 60;
        } else {
            pomodoroSeconds = 5 * 60;
        }
        updatePomodoroDisplay();
    }

    // ===== QR Code Generator =====
    function generateQR() {
        const text = document.getElementById('qrText').value.trim();
        if (!text) { alert('Please enter text or URL'); return; }
        const container = document.getElementById('qrResult');
        container.innerHTML = '<canvas id="qrCanvas"></canvas>';
        if (typeof QRCode !== 'undefined') {
            QRCode.toCanvas(document.getElementById('qrCanvas'), text, { width: 200, margin: 2 }, function(error) {
                if (error) { container.innerHTML = '<p class="text-danger small">Failed to generate QR</p>'; }
            });
        } else {
            container.innerHTML = '<p class="text-danger small">QR library not loaded</p>';
        }
    }

    // ===== Random Student Picker =====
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
        document.getElementById('pickerHint').textContent = 'Click Pick to select';
    }

    updatePomodoroDisplay();
    </script>
</body>
</html>
