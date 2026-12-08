<?php
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_name'] = 'Test Teacher';
$_SESSION['user_role'] = 'teacher';

require_once __DIR__ . '/config/database.php';

// Simulate the exact payload from JavaScript
$payload = [
    'action' => 'quiz',
    'topic' => 'Fractions',
    'subject' => 'Mathematics',
    'class_id' => 1,
    'subject_id' => 1,
    'chapter_id' => 0,
    'chapter_name' => '',
    'board_id' => 0,
    'lesson_plan_id' => 0,
    'lesson_plan' => [
        'title' => 'Fractions',
        'subject_name' => 'Mathematics',
        'class_name' => 'Class 6',
        'chapter_name' => '',
        'objectives' => 'Students will understand fractions',
        'materials' => 'Fraction worksheets',
        'activities' => 'Practice fraction problems',
        'assessment' => 'Quiz on fractions',
    ],
    'class_name' => 'Class 6',
    'grade' => '6',
    'board' => 'cbse',
    'instructions' => '',
    'format_id' => 0,
    'num_questions' => 10,
    'teacher_name' => 'Test Teacher'
];

$json_input = json_encode($payload);
$tempFile = sys_get_temp_dir() . '/quiz_test_input2.json';
file_put_contents($tempFile, $json_input);

$phpPath = 'C:\xampp\php\php.exe';
$scriptPath = __DIR__ . '/api/v1/ai.php';

$descriptors = [
    0 => ['file', $tempFile, 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
];

$process = proc_open([$phpPath, $scriptPath], $descriptors, $pipes);
$output = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
$exit_code = proc_close($process);

echo "Exit code: $exit_code\n";
echo "Output:\n$output\n";
echo "Errors:\n$errors\n";