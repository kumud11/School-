<?php
require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/plain');

echo "=== Checking required tables ===\n\n";

$tables = [
    'users' => 'User accounts',
    'classes' => 'Classes',
    'subjects' => 'Subjects',
    'chapters' => 'Chapters',
    'content' => 'Content',
    'attendance' => 'Attendance',
    'student_enrollments' => 'Student Enrollments',
    'teacher_classes' => 'Teacher Class Assignments',
    'student_feedback' => 'Student Feedback',
    'activity_logs' => 'Activity Logs',
    'whiteboard_sessions' => 'Whiteboard Sessions',
    'whiteboard_pages' => 'Whiteboard Pages',
    'lesson_plans' => 'Lesson Plans',
    'lesson_plan_formats' => 'Lesson Plan Formats',
    'quizzes' => 'Quizzes',
    'quiz_questions' => 'Quiz Questions',
    'quiz_attempts' => 'Quiz Attempts',
    'quiz_answers' => 'Quiz Answers',
    'noise_logs' => 'Noise Logs',
    'student_ai_tracker' => 'Student AI Tracker',
    'educational_boards' => 'Educational Boards',
    'teacher_sessions' => 'Teacher Sessions'
];

foreach ($tables as $table => $desc) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
        $exists = $stmt->fetch() ? 'EXISTS' : 'MISSING';
        echo sprintf("%-25s %-10s %s\n", $table, $exists, $desc);
    } catch (PDOException $e) {
        echo sprintf("%-25s %-10s %s\n", $table, 'ERROR', $desc);
    }
}

echo "\n=== Checking key columns ===\n\n";

$checks = [
    'attendance.subject_id' => "SHOW COLUMNS FROM attendance LIKE 'subject_id'",
    'lesson_plans.board_id' => "SHOW COLUMNS FROM lesson_plans LIKE 'board_id'",
    'lesson_plans.board' => "SHOW COLUMNS FROM lesson_plans LIKE 'board'",
    'lesson_plans.board_name' => "SHOW COLUMNS FROM lesson_plans LIKE 'board_name'",
    'teacher_classes.is_class_teacher' => "SHOW COLUMNS FROM teacher_classes LIKE 'is_class_teacher'",
    'users.student_id' => "SHOW COLUMNS FROM users LIKE 'student_id'",
];

foreach ($checks as $col => $sql) {
    try {
        $stmt = $pdo->query($sql);
        $result = $stmt->fetch();
        if ($result) {
            echo "$col: {$result['Type']} (Null: {$result['Null']})\n";
        } else {
            echo "$col: MISSING\n";
        }
    } catch (PDOException $e) {
        echo "$col: ERROR - {$e->getMessage()}\n";
    }
}

echo "\n=== Done ===\n";
