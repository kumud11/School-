<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$active_tab = isset($_GET['tab']) ? sanitize($_GET['tab']) : 'register';

$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
$active_subject_id = (int)($_SESSION['teacher_session']['subject_id'] ?? 0);

if (!$active_class_id) {
    $error = 'Please select a class first from your session.';
}

// Get students for active class only
$students = [];
if ($active_class_id) {
    $stmt = $pdo->prepare("SELECT u.id, u.name, u.student_id FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.role='student' AND e.class_id=? ORDER BY u.name");
    $stmt->execute([$active_class_id]);
    $students = $stmt->fetchAll();
}

// Get selected student
$sel_student = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$student_info = null;
$existing_bio = null;
if ($sel_student) {
    $stmt = $pdo->prepare("SELECT u.id, u.name, u.student_id FROM users u WHERE u.id=? AND u.role='student'");
    $stmt->execute([$sel_student]);
    $student_info = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT * FROM student_biometrics WHERE student_id=?");
    $stmt->execute([$sel_student]);
    $existing_bio = $stmt->fetch();
}

// Handle manual observation log
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['log_observation'])) {
    $student_id = (int)$_POST['student_id'];
    $subject_id = (int)$_POST['subject_id'];
    $method = sanitize($_POST['method']);
    $engagement = (float)$_POST['engagement_score'];
    $behavior = (float)$_POST['behavior_score'];
    $confidence = (float)$_POST['confidence_score'];
    $note = sanitize($_POST['note']);

    if ($student_id) {
        $tracking_date = date('Y-m-d');
        $stmt = $pdo->prepare("SELECT id FROM student_ai_tracker WHERE student_id=? AND class_id=? AND subject_id=? AND tracking_date=?");
        $stmt->execute([$student_id, $active_class_id, $subject_id, $tracking_date]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE student_ai_tracker SET engagement_score=?, behavior_score=?, confidence_score=?, ai_notes=?, participation_count=participation_count+1 WHERE id=?");
            $stmt->execute([$engagement, $behavior, $confidence, $note, $existing['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO student_ai_tracker (student_id, class_id, subject_id, engagement_score, behavior_score, confidence_score, ai_notes, tracking_date, participation_count) VALUES (?,?,?,?,?,?,?,?,1)");
            $stmt->execute([$student_id, $active_class_id, $subject_id, $engagement, $behavior, $confidence, $note, $tracking_date]);
        }
        $message = 'AI observation logged successfully!';
        logActivity($_SESSION['user_id'], "Logged AI observation for student #$student_id", 'teacher/ai_detection.php');
    } else {
        $error = 'Please select a student.';
    }
}

// Get recent observations for active class only
$recent_obs = [];
if ($sel_student) {
    $stmt = $pdo->prepare("SELECT * FROM student_ai_tracker WHERE student_id=? AND class_id=? ORDER BY tracking_date DESC LIMIT 10");
    $stmt->execute([$sel_student, $active_class_id]);
    $recent_obs = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Detection - KK Guru Teacher</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .bio-card { border-radius: 12px; padding: 20px; background: #f8f9fc; border: 1px solid #e8ecf1; }
        .obs-score { width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.1rem; color: #fff; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="index.php?tab=aitracker" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Back to AI Tracker</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 fade-in-up">
        <div class="dashboard-greeting">
            <h2><i class="bi bi-shield-check me-2"></i>AI Biometric Detection</h2>
            <p>Register student biometrics and log AI observations for tracking engagement.</p>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <ul class="nav nav-pills dash-tabs mb-4 border-bottom pb-2">
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='register'?'active':''; ?>" href="?tab=register"><i class="bi bi-fingerprint"></i>Register Biometrics</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $active_tab==='observe'?'active':''; ?>" href="?tab=observe"><i class="bi bi-eye"></i>Log Observation</a></li>
        </ul>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-person-check me-2"></i>Select Student</h5></div>
                    <div class="muse-card-body">
                        <div class="mb-3">
                            <span class="badge bg-primary">Active Class: <?php echo $active_class_id ? 'Class ' . $active_class_id : 'Not Selected'; ?></span>
                        </div>
                        <form method="GET" class="mb-3">
                            <label class="form-label small">Student</label>
                            <select class="form-select form-select-sm" name="student_id" onchange="this.form.submit()">
                                <option value="">Choose Student...</option>
                                <?php foreach ($students as $s): ?>
                                <option value="<?php echo $s['id']; ?>" <?php echo $sel_student==$s['id']?'selected':''; ?>><?php echo sanitize($s['name']); ?> (<?php echo sanitize($s['student_id'] ?? '—'); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </form>

                        <?php if ($student_info): ?>
                        <hr>
                        <div class="bio-card">
                            <h6 class="fw-bold"><i class="bi bi-person-badge me-1"></i><?php echo sanitize($student_info['name']); ?></h6>
                            <p class="small text-muted mb-1">Roll: <?php echo sanitize($student_info['student_id'] ?? '—'); ?></p>
                            <?php if ($existing_bio): ?>
                            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Biometrics Registered</span>
                            <?php else: ?>
                            <span class="badge bg-warning"><i class="bi bi-exclamation-circle me-1"></i>No Biometrics</span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <?php if ($active_tab === 'register'): ?>
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-fingerprint me-2"></i>Register Biometrics</h5></div>
                    <div class="muse-card-body">
                        <?php if ($student_info): ?>
                        <div class="row g-4">
                            <div class="col-md-6">
                                <h6><i class="bi bi-camera me-1"></i>Face Registration</h6>
                                <div class="text-center p-3 border rounded" style="background:#f8f9fc;">
                                    <video id="bioFaceVideo" autoplay muted style="width:100%;max-height:200px;border-radius:8px;display:none;"></video>
                                    <canvas id="bioFaceCanvas" style="display:none;"></canvas>
                                    <div id="bioFacePlaceholder" class="py-4">
                                        <i class="bi bi-camera display-4 text-muted"></i>
                                        <p class="text-muted small mt-2">Click capture to register face</p>
                                    </div>
                                    <input type="hidden" id="bioFaceData">
                                    <input type="hidden" id="bioFaceDescriptor">
                                    <button type="button" class="btn btn-primary mt-2" id="bioFaceBtn" onclick="startBioFace()"><i class="bi bi-camera"></i> Capture</button>
                                    <button type="button" class="btn btn-outline-secondary mt-2 d-none" id="bioFaceClearBtn" onclick="clearBioFace()"><i class="bi bi-x"></i> Clear</button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h6><i class="bi bi-mic me-1"></i>Voice Registration</h6>
                                <div class="text-center p-3 border rounded" style="background:#f8f9fc;">
                                    <div id="bioVoicePlaceholder" class="py-4">
                                        <i class="bi bi-mic display-4 text-muted"></i>
                                        <p class="text-muted small mt-2">Click record to register voice</p>
                                    </div>
                                    <div id="bioVoiceStatus" class="py-4 d-none">
                                        <div class="display-4 text-primary" id="bioVoiceTimer">0</div>
                                        <p class="text-muted small">Recording...</p>
                                    </div>
                                    <div id="bioVoiceDone" class="py-4 d-none">
                                        <i class="bi bi-check-circle display-4 text-success"></i>
                                        <p class="text-muted small mt-2">Voice recorded!</p>
                                    </div>
                                    <input type="hidden" id="bioVoiceData">
                                    <input type="hidden" id="bioVoiceFeatures">
                                    <button type="button" class="btn btn-success mt-2" id="bioVoiceBtn" onclick="startBioVoice()"><i class="bi bi-mic"></i> Record</button>
                                    <button type="button" class="btn btn-outline-secondary mt-2 d-none" id="bioVoiceClearBtn" onclick="clearBioVoice()"><i class="bi bi-x"></i> Clear</button>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <button type="button" class="btn btn-primary" onclick="saveBiometrics()"><i class="bi bi-save"></i> Save Biometrics</button>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-person display-1"></i>
                            <p class="mt-2">Select a student to register biometrics.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php elseif ($active_tab === 'observe'): ?>
                <div class="muse-card">
                    <div class="muse-card-header"><h5><i class="bi bi-eye me-2"></i>Log AI Observation</h5></div>
                    <div class="muse-card-body">
                        <?php if ($student_info): ?>
                        <form method="POST">
                            <input type="hidden" name="student_id" value="<?php echo $sel_student; ?>">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small">Subject</label>
                                    <select class="form-select form-select-sm" name="subject_id" required>
                                        <option value="">Select Subject</option>
                                        <?php
                                        $subj_stmt = $pdo->prepare("SELECT DISTINCT s.id, s.subject_name FROM teacher_classes tc JOIN subjects s ON tc.subject_id=s.id WHERE tc.teacher_id=? AND tc.class_id=?");
                                        $subj_stmt->execute([$_SESSION['user_id'], $sel_class]);
                                        foreach ($subj_stmt->fetchAll() as $sub): ?>
                                        <option value="<?php echo $sub['id']; ?>"><?php echo sanitize($sub['subject_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Method</label>
                                    <select class="form-select form-select-sm" name="method">
                                        <option value="manual">Manual Entry</option>
                                        <option value="face">Face Detection</option>
                                        <option value="voice">Voice Analysis</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Note</label>
                                    <input type="text" class="form-control form-control-sm" name="note" placeholder="Observation note...">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Engagement (0-100)</label>
                                    <input type="number" class="form-control form-control-sm" name="engagement_score" min="0" max="100" value="75" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Behavior (0-100)</label>
                                    <input type="number" class="form-control form-control-sm" name="behavior_score" min="0" max="100" value="80" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Confidence (0-100)</label>
                                    <input type="number" class="form-control form-control-sm" name="confidence_score" min="0" max="100" value="70" required>
                                </div>
                                <div class="col-12">
                                    <button type="submit" name="log_observation" class="btn btn-primary"><i class="bi bi-save"></i> Log Observation</button>
                                </div>
                            </div>
                        </form>

                        <?php if (!empty($recent_obs)): ?>
                        <hr>
                        <h6 class="fw-bold"><i class="bi bi-clock-history me-1"></i>Recent Observations</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Date</th><th>Engage</th><th>Behavior</th><th>Confidence</th><th>Note</th></tr></thead>
                                <tbody>
                                    <?php foreach ($recent_obs as $obs): ?>
                                    <tr>
                                        <td><?php echo date('d M', strtotime($obs['tracking_date'])); ?></td>
                                        <td><span class="badge bg-primary"><?php echo $obs['engagement_score']; ?></span></td>
                                        <td><span class="badge bg-success"><?php echo $obs['behavior_score']; ?></span></td>
                                        <td><span class="badge bg-info"><?php echo $obs['confidence_score']; ?></span></td>
                                        <td><small><?php echo sanitize($obs['ai_notes'] ?? '—'); ?></small></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                        <?php else: ?>
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-person display-1"></i>
                            <p class="mt-2">Select a student to log observations.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Face biometric capture
    let bioFaceStream = null;
    function startBioFace() {
        const video = document.getElementById('bioFaceVideo');
        navigator.mediaDevices.getUserMedia({ video: { width: 320, height: 240 } })
            .then(stream => {
                bioFaceStream = stream;
                video.srcObject = stream;
                video.style.display = 'block';
                document.getElementById('bioFacePlaceholder').style.display = 'none';
                const btn = document.getElementById('bioFaceBtn');
                btn.innerHTML = '<i class="bi bi-camera"></i> Snap';
                btn.onclick = snapBioFace;
            })
            .catch(() => alert('Camera access denied.'));
    }
    function snapBioFace() {
        const video = document.getElementById('bioFaceVideo');
        const canvas = document.getElementById('bioFaceCanvas');
        canvas.width = video.videoWidth || 320;
        canvas.height = video.videoHeight || 240;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.style.display = 'block';
        video.style.display = 'none';
        if (bioFaceStream) bioFaceStream.getTracks().forEach(t => t.stop());
        document.getElementById('bioFaceData').value = canvas.toDataURL('image/jpeg', 0.85);
        // Simple descriptor
        try {
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
            const desc = [];
            for (let i = 0; i < imageData.length; i += (imageData.length / 64) | 0) desc.push(imageData[i]);
            document.getElementById('bioFaceDescriptor').value = JSON.stringify(desc.slice(0, 64));
        } catch(e) { document.getElementById('bioFaceDescriptor').value = '[]'; }
        const btn = document.getElementById('bioFaceBtn');
        btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Re-Capture';
        btn.onclick = startBioFace;
        document.getElementById('bioFaceClearBtn').classList.remove('d-none');
    }
    function clearBioFace() {
        document.getElementById('bioFaceData').value = '';
        document.getElementById('bioFaceDescriptor').value = '';
        document.getElementById('bioFaceVideo').style.display = 'none';
        document.getElementById('bioFaceCanvas').style.display = 'none';
        document.getElementById('bioFacePlaceholder').style.display = 'block';
        document.getElementById('bioFaceBtn').innerHTML = '<i class="bi bi-camera"></i> Capture';
        document.getElementById('bioFaceBtn').onclick = startBioFace;
        document.getElementById('bioFaceClearBtn').classList.add('d-none');
    }

    // Voice biometric capture
    let bioMediaRecorder = null, bioVoiceChunks = [], bioVoiceStream = null, bioVoiceTimer = null, bioVoiceSec = 0;
    function startBioVoice() {
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                bioVoiceStream = stream;
                bioMediaRecorder = new MediaRecorder(stream);
                bioVoiceChunks = [];
                bioMediaRecorder.ondataavailable = e => { if (e.data.size > 0) bioVoiceChunks.push(e.data); };
                bioMediaRecorder.onstop = () => {
                    const blob = new Blob(bioVoiceChunks, { type: 'audio/webm' });
                    const reader = new FileReader();
                    reader.onloadend = () => {
                        document.getElementById('bioVoiceData').value = reader.result;
                        document.getElementById('bioVoiceFeatures').value = JSON.stringify([blob.size]);
                        document.getElementById('bioVoiceStatus').classList.add('d-none');
                        document.getElementById('bioVoiceDone').classList.remove('d-none');
                        document.getElementById('bioVoiceClearBtn').classList.remove('d-none');
                    };
                    reader.readAsDataURL(blob);
                    if (bioVoiceStream) bioVoiceStream.getTracks().forEach(t => t.stop());
                };
                bioMediaRecorder.start();
                bioVoiceSec = 0;
                document.getElementById('bioVoicePlaceholder').classList.add('d-none');
                document.getElementById('bioVoiceDone').classList.add('d-none');
                document.getElementById('bioVoiceStatus').classList.remove('d-none');
                bioVoiceTimer = setInterval(() => {
                    bioVoiceSec++;
                    document.getElementById('bioVoiceTimer').textContent = bioVoiceSec;
                    if (bioVoiceSec >= 5) stopBioVoice();
                }, 1000);
                const btn = document.getElementById('bioVoiceBtn');
                btn.innerHTML = '<i class="bi bi-stop"></i> Stop';
                btn.onclick = stopBioVoice;
            })
            .catch(() => alert('Microphone access denied.'));
    }
    function stopBioVoice() {
        if (bioMediaRecorder && bioMediaRecorder.state !== 'inactive') bioMediaRecorder.stop();
        if (bioVoiceTimer) clearInterval(bioVoiceTimer);
        document.getElementById('bioVoiceBtn').innerHTML = '<i class="bi bi-mic"></i> Record';
        document.getElementById('bioVoiceBtn').onclick = startBioVoice;
    }
    function clearBioVoice() {
        document.getElementById('bioVoiceData').value = '';
        document.getElementById('bioVoiceFeatures').value = '';
        document.getElementById('bioVoicePlaceholder').classList.remove('d-none');
        document.getElementById('bioVoiceStatus').classList.add('d-none');
        document.getElementById('bioVoiceDone').classList.add('d-none');
        document.getElementById('bioVoiceClearBtn').classList.add('d-none');
        document.getElementById('bioVoiceBtn').innerHTML = '<i class="bi bi-mic"></i> Record';
        document.getElementById('bioVoiceBtn').onclick = startBioVoice;
    }

    // Save biometrics via AJAX
    function saveBiometrics() {
        const studentId = <?php echo $sel_student; ?>;
        const faceData = document.getElementById('bioFaceData').value;
        const faceDesc = document.getElementById('bioFaceDescriptor').value;
        const voiceData = document.getElementById('bioVoiceData').value;
        const voiceFeat = document.getElementById('bioVoiceFeatures').value;

        if (!faceData && !voiceData) {
            alert('Please capture face or voice data first.');
            return;
        }

        fetch('biometric_capture.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                student_id: studentId,
                face_photo: faceData,
                face_descriptor: faceDesc,
                voice_sample: voiceData,
                voice_features: voiceFeat
            })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('Biometrics saved successfully!');
                location.reload();
            } else {
                alert('Error: ' + (data.error || 'Failed to save'));
            }
        })
        .catch(() => alert('Network error. Please try again.'));
    }
    </script>
</body>
</html>
