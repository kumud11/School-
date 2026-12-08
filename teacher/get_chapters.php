<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');
$subject_id = (int)($_GET['subject_id'] ?? 0);

if ($subject_id) {
    $stmt = $pdo->prepare("SELECT id, chapter_name FROM chapters WHERE subject_id = ? ORDER BY order_index, chapter_name");
    $stmt->execute([$subject_id]);
    echo json_encode($stmt->fetchAll());
} else {
    echo json_encode([]);
}
