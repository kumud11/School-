<?php
require_once '../config/database.php';
requireAuth();

header('Content-Type: application/json');
$class_id = (int)($_GET['class_id'] ?? 0);
$board_id = isset($_GET['board_id']) ? (int)$_GET['board_id'] : null;

if (isAdmin()) {
    if ($class_id) {
        if (databaseTableHasColumn('subjects', 'class_id')) {
            if ($board_id !== null && $board_id > 0) {
                $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE class_id = ? AND (board_id = ? OR board_id IS NULL OR board_id = 0) ORDER BY subject_name");
                $stmt->execute([$class_id, $board_id]);
            } else {
                $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE class_id = ? ORDER BY subject_name");
                $stmt->execute([$class_id]);
            }
            echo json_encode($stmt->fetchAll());
        } else {
            echo json_encode([]);
        }
    } else {
        echo json_encode([]);
    }
    exit();
}

if (!isTeacher() || !$class_id) {
    echo json_encode([]);
    exit();
}

$query = "
    SELECT DISTINCT s.id, s.subject_name
    FROM teacher_classes tc
    JOIN subjects s ON s.id = tc.subject_id
    WHERE tc.teacher_id = ? AND tc.class_id = ?
";
$params = [$_SESSION['user_id'], $class_id];
if ($board_id !== null && $board_id !== '') {
    if ($board_id > 0) {
        $query .= " AND (tc.board_id = ? OR tc.board_id IS NULL OR tc.board_id = 0)";
        $params[] = $board_id;
    } else {
        $query .= " AND (tc.board_id IS NULL OR tc.board_id = 0)";
    }
}
$query .= " ORDER BY s.subject_name";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
echo json_encode($stmt->fetchAll());
