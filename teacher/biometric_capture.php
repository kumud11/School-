<?php
require_once '../config/database.php';
header('Content-Type: application/json');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}

// Require teacher authentication
requireAuth();
requireTeacher();

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
    exit();
}

$student_id = (int)($input['student_id'] ?? 0);
$face_photo = $input['face_photo'] ?? '';
$face_descriptor = $input['face_descriptor'] ?? '';
$voice_sample = $input['voice_sample'] ?? '';
$voice_features = $input['voice_features'] ?? '';

if (!$student_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Student ID is required']);
    exit();
}

// Verify student exists
$stmt = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='student'");
$stmt->execute([$student_id]);
if (!$stmt->fetch()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Student not found']);
    exit();
}

// Check if biometrics already exist for this student
$stmt = $pdo->prepare("SELECT id FROM student_biometrics WHERE student_id=?");
$stmt->execute([$student_id]);
$existing = $stmt->fetch();

// Prepare file paths for storage
$face_photo_path = null;
$voice_sample_path = null;

// Save face photo if provided
if ($face_photo && strpos($face_photo, 'data:image') === 0) {
    $face_data = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $face_photo));
    $face_filename = 'face_' . $student_id . '_' . time() . '.jpg';
    $face_dir = __DIR__ . '/../uploads/biometrics/faces/';
    if (!is_dir($face_dir)) mkdir($face_dir, 0755, true);
    file_put_contents($face_dir . $face_filename, $face_data);
    $face_photo_path = 'uploads/biometrics/faces/' . $face_filename;
}

// Save voice sample if provided
if ($voice_sample && strpos($voice_sample, 'data:audio') === 0) {
    $voice_data = base64_decode(preg_replace('#^data:audio/\w+;base64,#i', '', $voice_sample));
    $voice_filename = 'voice_' . $student_id . '_' . time() . '.webm';
    $voice_dir = __DIR__ . '/../uploads/biometrics/voice/';
    if (!is_dir($voice_dir)) mkdir($voice_dir, 0755, true);
    file_put_contents($voice_dir . $voice_filename, $voice_data);
    $voice_sample_path = 'uploads/biometrics/voice/' . $voice_filename;
}

if ($existing) {
    // Update existing biometrics
    $stmt = $pdo->prepare("UPDATE student_biometrics SET
        face_descriptor = COALESCE(NULLIF(?,''), face_descriptor),
        face_photo_path = COALESCE(?, face_photo_path),
        voice_sample_path = COALESCE(?, voice_sample_path),
        voice_features = COALESCE(NULLIF(?,''), voice_features)
        WHERE student_id = ?");
    $stmt->execute([$face_descriptor, $face_photo_path, $voice_sample_path, $voice_features, $student_id]);
} else {
    // Insert new biometrics
    $stmt = $pdo->prepare("INSERT INTO student_biometrics (student_id, face_descriptor, face_photo_path, voice_sample_path, voice_features) VALUES (?,?,?,?,?)");
    $stmt->execute([$student_id, $face_descriptor, $face_photo_path, $voice_sample_path, $voice_features]);
}

// Log activity
logActivity($_SESSION['user_id'], "Biometrics registered for student #$student_id", 'teacher/biometric_capture.php');

echo json_encode([
    'success' => true,
    'message' => 'Biometrics saved successfully',
    'face_saved' => !empty($face_photo_path),
    'voice_saved' => !empty($voice_sample_path)
]);
