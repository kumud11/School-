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

$python_input = [
    'action' => 'quiz',
    'topic' => 'Fractions',
    'subject' => 'Mathematics',
    'class_id' => 1,
    'subject_id' => 1,
    'chapter_id' => 0,
    'board_id' => 0,
    'lesson_plan_id' => 0,
    'lesson_plan' => [
        'id' => 0,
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
    'format_content' => '',
    'format_name' => 'Standard',
    'num_questions' => 10,
    'teacher_name' => 'Test Teacher'
];

$json_input = json_encode($python_input);
echo "JSON Input: $json_input\n";

$python_path = 'C:\Users\Sense-Board\AppData\Local\Programs\Python\Python313\python.exe';
$script_dir = __DIR__ . '/ai/';
$script = $script_dir . 'generate.py';

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
];

echo "Starting Python process...\n";
$process = proc_open([$python_path, $script], $descriptors, $pipes, $script_dir);

if (!is_resource($process)) {
    echo "Failed to start Python process\n";
    exit();
}

echo "Writing input...\n";
fwrite($pipes[0], $json_input);
fclose($pipes[0]);

echo "Reading output...\n";
$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);

echo "Reading errors...\n";
$errors = stream_get_contents($pipes[2]);
fclose($pipes[2]);

echo "Closing process...\n";
$exit_code = proc_close($process);

echo "Exit code: $exit_code\n";
echo "Output length: " . strlen($output) . "\n";
echo "Errors: $errors\n";
echo "Output (first 500): " . substr($output, 0, 500) . "\n";

$result = json_decode($output, true);
if (!$result) {
    echo "Invalid Python output\n";
} else {
    echo "Success: " . ($result['success'] ?? 'N/A') . "\n";
    if (isset($result['quiz']['questions'])) {
        echo "Questions: " . count($result['quiz']['questions']) . "\n";
    }
}