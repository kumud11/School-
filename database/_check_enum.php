<?php
require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/plain');

echo "=== Checking ENUM columns ===\n\n";

$tables = ['users', 'classes', 'subjects', 'chapters', 'content', 'attendance', 'lesson_plans', 'quizzes', 'quiz_questions', 'quiz_attempts', 'quiz_answers', 'student_enrollments', 'teacher_classes', 'student_feedback', 'whiteboard_sessions', 'whiteboard_pages', 'activity_logs', 'noise_logs', 'student_ai_tracker', 'educational_boards', 'teacher_sessions', 'lesson_plan_formats'];

foreach ($tables as $table) {
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
        $columns = $stmt->fetchAll();
        foreach ($columns as $col) {
            if (stripos($col['Type'], 'enum') !== false) {
                echo "$table.{$col['Field']}: {$col['Type']}\n";
            }
        }
    } catch (PDOException $e) {
        echo "$table: ERROR - {$e->getMessage()}\n";
    }
}

echo "\n=== Done ===\n";

