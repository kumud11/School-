<?php
// Simple AI simulation endpoint for generating lesson plans from form input
// POST parameters expected: class_id, subject_id, chapter, duration_minutes, objectives, student_level

header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

$input = [
    'class_id' => $_POST['class_id'] ?? null,
    'subject_id' => $_POST['subject_id'] ?? null,
    'chapter' => $_POST['chapter'] ?? null,
    'duration_minutes' => $_POST['duration_minutes'] ?? 30,
    'objectives' => $_POST['objectives'] ?? '',
    'student_level' => $_POST['student_level'] ?? 'mixed'
];

if (!$input['class_id'] || !$input['subject_id'] || !$input['chapter']) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required fields: class_id, subject_id, chapter']);
    exit();
}

// Generate three variants: concise, detailed, activity_focused
$variants = [];

$variants[] = [
    'type' => 'concise',
    'title' => "Concise plan for {$input['chapter']}",
    'duration' => $input['duration_minutes'],
    'steps' => [
        ['time' => '0-5', 'activity' => 'Quick recap and objectives overview'],
        ['time' => '5-20', 'activity' => 'Core concept explanation with examples'],
        ['time' => '20-30', 'activity' => 'Short assessment and recap']
    ]
];

$variants[] = [
    'type' => 'detailed',
    'title' => "Detailed plan for {$input['chapter']}",
    'duration' => $input['duration_minutes'],
    'steps' => [
        ['time' => '0-10', 'activity' => 'Warm-up: Prior knowledge and concept map'],
        ['time' => '10-25', 'activity' => 'Detailed walkthrough with guided practice'],
        ['time' => '25-35', 'activity' => 'Group discussion and reflection'],
        ['time' => '35-45', 'activity' => 'Summative activity or quiz']
    ]
];

$variants[] = [
    'type' => 'activity_focused',
    'title' => "Activity-focused plan for {$input['chapter']}",
    'duration' => $input['duration_minutes'],
    'steps' => [
        ['time' => '0-5', 'activity' => 'Hook activity to engage students'],
        ['time' => '5-30', 'activity' => 'Hands-on activity in small groups'],
        ['time' => '30-40', 'activity' => 'Share-out and assessment rubric']
    ]
];

// Attempt to insert into ai_insights table if it exists
try {
    $stmt = $pdo->prepare("SELECT 1 FROM ai_insights LIMIT 1");
    $stmt->execute();
    $hasTable = true;
} catch (Exception $e) {
    $hasTable = false;
}

$inserted = false;
if ($hasTable) {
    try {
        $json = json_encode($variants);
        $ins = $pdo->prepare("INSERT INTO ai_insights (class_id, subject_id, chapter, generated_at, data_json) VALUES (?, ?, ?, NOW(), ?)");
        $ins->execute([$input['class_id'], $input['subject_id'], $input['chapter'], $json]);
        $inserted = true;
    } catch (Exception $e) {
        // ignore insert errors
    }
}

$out = ['variants' => $variants, 'inserted' => $inserted];
echo json_encode($out);
