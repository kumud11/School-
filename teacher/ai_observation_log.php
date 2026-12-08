<?php
require_once '../config/database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
    exit();
}

$action = $input['action'] ?? '';

if ($action === 'log_observation') {
    requireAuth();
    requireTeacher();

    $student_id = (int)($input['student_id'] ?? 0);
    $class_id = (int)($input['class_id'] ?? 0);
    $subject_id = (int)($input['subject_id'] ?? 0);
    $method = sanitize($input['method'] ?? 'manual');
    $confidence = (float)($input['confidence'] ?? 75);
    $note = sanitize($input['note'] ?? '');
    $tracking_type = sanitize($input['tracking_type'] ?? $method);

    if (!$student_id) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Student ID is required']);
        exit();
    }

    $tracking_date = date('Y-m-d');

    // Check for existing tracker entry for today
    $stmt = $pdo->prepare("SELECT id FROM student_ai_tracker WHERE student_id=? AND class_id=? AND subject_id=? AND tracking_date=?");
    $stmt->execute([$student_id, $class_id, $subject_id, $tracking_date]);
    $existing = $stmt->fetch();

    if ($existing) {
        $update_fields = "participation_count = participation_count + 1, ai_notes = CONCAT(ai_notes, '\n', ?)";
        $update_params = [$note];

        if ($method === 'face') {
            $update_fields .= ", engagement_score = (engagement_score + ?) / 2, confidence_score = (confidence_score + ?) / 2";
            $update_params[] = $confidence;
            $update_params[] = $confidence;
        } elseif ($method === 'voice') {
            $update_fields .= ", behavior_score = (behavior_score + ?) / 2, confidence_score = (confidence_score + ?) / 2";
            $update_params[] = $confidence;
            $update_params[] = $confidence * 0.9;
        } elseif ($method === 'activity') {
            $update_fields .= ", activity_level = ?, attention_score = (attention_score + ?) / 2";
            $update_params[] = $confidence;
            $update_params[] = $confidence;
        } elseif ($method === 'attendance') {
            $update_fields .= ", attendance_correlation = 1";
        } elseif ($method === 'quiz') {
            $update_fields .= ", quiz_performance = ?";
            $update_params[] = $confidence;
        }

        $update_params[] = $existing['id'];
        $stmt = $pdo->prepare("UPDATE student_ai_tracker SET $update_fields WHERE id = ?");
        $stmt->execute($update_params);
        $tracker_id = $existing['id'];
    } else {
        $engagement = $method === 'voice' ? 0 : $confidence;
        $behavior = $method === 'face' ? 0 : $confidence * 0.9;
        $confidence_score = $confidence * 0.85;
        $attention = $method === 'activity' ? $confidence : 0;
        $activity = $method === 'activity' ? $confidence : 0;
        $attendance_corr = $method === 'attendance' ? 1 : 0;
        $quiz_perf = $method === 'quiz' ? $confidence : 0;

        $stmt = $pdo->prepare("INSERT INTO student_ai_tracker
            (student_id, class_id, subject_id, tracking_type, engagement_score, behavior_score, confidence_score, attention_score, activity_level, attendance_correlation, quiz_performance, ai_notes, tracking_date, participation_count)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1)");
        $stmt->execute([$student_id, $class_id, $subject_id, $tracking_type, $engagement, $behavior, $confidence_score, $attention, $activity, $attendance_corr, $quiz_perf, $note, $tracking_date]);
        $tracker_id = $pdo->lastInsertId();
    }

    logActivity($_SESSION['user_id'], "AI observation logged for student #$student_id via $method ($tracking_type)", 'teacher/ai_observation_log.php');

    echo json_encode([
        'success' => true,
        'tracker_id' => $tracker_id,
        'message' => 'Observation logged successfully'
    ]);

} elseif ($action === 'get_observations') {
    requireAuth();
    requireTeacher();

    $student_id = (int)($input['student_id'] ?? 0);
    $class_id = (int)($input['class_id'] ?? 0);

    if (!$student_id) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Student ID is required']);
        exit();
    }

    $stmt = $pdo->prepare("SELECT * FROM student_ai_tracker WHERE student_id=? AND class_id=? ORDER BY tracking_date DESC LIMIT 30");
    $stmt->execute([$student_id, $class_id]);
    $observations = $stmt->fetchAll();

    echo json_encode(['success' => true, 'data' => $observations]);

} elseif ($action === 'toggle_tracking') {
    requireAuth();
    requireTeacher();

    $student_id = (int)($input['student_id'] ?? 0);
    $class_id = (int)($input['class_id'] ?? 0);
    $is_enabled = (int)($input['is_enabled'] ?? 1);

    if (!$student_id || !$class_id) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Student ID and Class ID are required']);
        exit();
    }

    $stmt = $pdo->prepare("INSERT INTO student_tracking_config (student_id, class_id, enabled_by_teacher_id, is_enabled, tracking_types) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE is_enabled=?, updated_at=NOW()");
    $types = json_encode(['face', 'voice', 'activity', 'attendance', 'quiz']);
    $stmt->execute([$student_id, $class_id, $_SESSION['user_id'], $is_enabled, $types, $is_enabled]);

    logActivity($_SESSION['user_id'], "Tracking " . ($is_enabled ? 'enabled' : 'disabled') . " for student #$student_id in class $class_id", 'teacher/ai_observation_log.php');

    echo json_encode(['success' => true, 'message' => 'Tracking ' . ($is_enabled ? 'enabled' : 'disabled') . ' for all teachers']);

} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unknown action']);
}
