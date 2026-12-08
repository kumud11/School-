<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');
$class_id = (int)($_GET['class_id'] ?? 0);

if ($class_id) {
    $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE class_id = ? ORDER BY subject_name");
    $stmt->execute([$class_id]);
    echo json_encode($stmt->fetchAll());
} else {
    echo json_encode([]);
}

