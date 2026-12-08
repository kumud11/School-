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

// Write to a temp file and pipe it
$json = json_encode($input);
$tempFile = sys_get_temp_dir() . '/quiz_test_input.json';
file_put_contents($tempFile, $json);

// Use proc_open to simulate the request
$descriptors = [
    0 => ['file', $tempFile, 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
];

$phpPath = 'C:\xampp\php\php.exe';
$scriptPath = __DIR__ . '/api/v1/ai.php';

$process = proc_open([$phpPath, $scriptPath], $descriptors, $pipes);
$output = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
proc_close($process);

echo "OUTPUT:\n$output\n";
echo "ERRORS:\n$errors\n";