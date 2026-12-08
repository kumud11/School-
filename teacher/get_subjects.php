<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');
$class_id = (int)($_GET['class_id'] ?? 0);
$board_id = (int)($_GET['board_id'] ?? 0);
$teacher_only = isset($_GET['teacher_only']) && $_GET['teacher_only'] == '1';

if ($class_id) {
    if ($teacher_only) {
        $query = "
            SELECT DISTINCT s.id, s.subject_name
            FROM subjects s
            JOIN teacher_classes tc ON s.id = tc.subject_id
            WHERE tc.teacher_id = ? AND tc.class_id = ?
        ";
        $params = [$_SESSION['user_id'], $class_id];

        if ($board_id > 0) {
            $query .= " AND tc.board_id = ?";
            $params[] = $board_id;
        } else {
            $query .= " AND (tc.board_id IS NULL OR tc.board_id = 0)";
        }

        $query .= " ORDER BY s.subject_name";
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare("SELECT DISTINCT s.id, s.subject_name FROM subjects s JOIN teacher_classes tc ON s.id = tc.subject_id WHERE tc.class_id = ? ORDER BY s.subject_name");
        $stmt->execute([$class_id]);
    }
    echo json_encode($stmt->fetchAll());
} else {
    echo json_encode([]);
}
