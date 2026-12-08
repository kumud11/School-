<?php
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_name'] = 'Test Teacher';
$_SESSION['user_role'] = 'teacher';

require_once __DIR__ . '/config/database.php';

$input = [
    'action' => 'quiz',
    'topic' => 'Fractions',
    'subject' => 'Mathematics',
    'class_name' => 'Class 6',
    'grade' => '6',
    'board' => 'CBSE',
    'num_questions' => 10,
    'lesson_plan' => [
        'objectives' => 'Students will understand fractions',
        'activities' => 'Practice fraction problems',
        'assessment' => 'Quiz on fractions',
        'materials' => 'Fraction worksheets'
    ]
];

$_POST = ['json' => json_encode($input)];
$_SERVER['REQUEST_METHOD'] = 'POST';

ob_start();
require_once __DIR__ . '/api/v1/ai.php';
$output = ob_get_clean();

echo $output;