<?php
$pdo = new PDO('mysql:host=localhost;dbname=lms_db;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
// Remove the stray test quiz rows created during probing
$pdo->exec("DELETE FROM quizzes WHERE title LIKE 'E2E %'");
echo "Cleaned E2E test quizzes. Remaining quizzes: " . $pdo->query("SELECT COUNT(*) FROM quizzes")->fetchColumn() . "\n";
echo "Remaining quiz_questions: " . $pdo->query("SELECT COUNT(*) FROM quiz_questions")->fetchColumn() . "\n";
// Show current quizzes
foreach ($pdo->query("SELECT id, title, created_by FROM quizzes ORDER BY id")->fetchAll() as $r) {
    echo json_encode($r) . "\n";
}
