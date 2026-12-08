<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';

// This is a JSON API endpoint: an unauthenticated/unauthorized request must
// return a JSON error (not an HTML redirect), otherwise the browser's fetch()
// follows the redirect to the login page, receives HTML, and resp.json() throws
// — surfacing a misleading "Error connecting to AI API" to the user.
function apiRequireAuth() {
    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Your session has expired. Please log in again.', 'auth' => false]);
        exit();
    }
}

function apiRequireTeacher() {
    if (!isTeacher()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'You do not have permission to use this feature.', 'auth' => false]);
        exit();
    }
}

apiRequireAuth();
apiRequireTeacher();

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
    exit();
}

function findPythonExecutable() {
    $local_app_data = getenv('LOCALAPPDATA') ?: '';
    $paths = [
        $local_app_data . '\\Programs\\Python\\Python313\\python.exe',
        $local_app_data . '\\Programs\\Python\\Python314\\python.exe',
        $local_app_data . '\\Programs\\Python\\Python312\\python.exe',
        $local_app_data . '\\Programs\\Python\\Python311\\python.exe',
        $local_app_data . '\\Programs\\Python\\Launcher\\py.exe',
        $local_app_data . '\\Microsoft\\WindowsApps\\python3.exe',
        'C:\\Python313\\python.exe',
        'C:\\Python314\\python.exe',
        'C:\\Python312\\python.exe',
        'C:\\Python311\\python.exe',
        'C:\\Program Files\\Python313\\python.exe',
        'C:\\Program Files\\Python312\\python.exe',
    ];

    foreach ($paths as $path) {
        if ($path !== '' && is_file($path)) {
            $args = basename($path) === 'py.exe' ? ['-3'] : [];
            return ['path' => $path, 'args' => $args];
        }
    }

    // Scan common install roots for any Python 3.x
    $scanRoots = array_filter([
        $local_app_data . '\\Programs\\Python',
        'C:\\',
        'C:\\Program Files',
    ]);
    foreach ($scanRoots as $root) {
        $matches = glob(rtrim($root, '\\') . '\\Python3*\\python.exe');
        if ($matches) {
            return ['path' => $matches[0], 'args' => []];
        }
    }

    $commands = [
        ['python3.exe', []],
        ['python.exe', []],
        ['py.exe', ['-3']],
    ];
    foreach ($commands as $command) {
        $where = shell_exec('where.exe ' . escapeshellarg($command[0]) . ' 2>nul');
        foreach (preg_split('/\r\n|\r|\n/', trim((string)$where)) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '' && is_file($candidate)) {
                return ['path' => $candidate, 'args' => $command[1]];
            }
        }
    }

    return null;
}

$action = $input['action'] ?? 'lesson_plan';
$topic = $input['topic'] ?? '';
$subject = $input['subject'] ?? $topic;
$class_name = $input['class_name'] ?? '';
$grade = $input['grade'] ?? '';
$board = $input['board'] ?? 'general';
$chapter_name = trim((string)($input['chapter_name'] ?? ''));
$instructions = $input['instructions'] ?? '';
$format_id = (int)($input['format_id'] ?? 0);
$num_questions = (int)($input['num_questions'] ?? 10);
$class_id = (int)($input['class_id'] ?? 0);
$subject_id = (int)($input['subject_id'] ?? 0);
$chapter_id = (int)($input['chapter_id'] ?? 0);
$board_id = (int)($input['board_id'] ?? 0);
$lesson_plan_id = (int)($input['lesson_plan_id'] ?? 0);

if ($action !== 'save_quiz' && empty($topic)) {
    echo json_encode(['success' => false, 'error' => 'Please provide a topic.']);
    exit();
}

if ($action === 'save_quiz') {
    $quiz_title = trim((string)($input['quiz_title'] ?? ''));
    $class_id = (int)($input['class_id'] ?? 0);
    $subject_id = (int)($input['subject_id'] ?? 0);
    $subject_name = trim((string)($input['subject_name'] ?? ''));
    $chapter_id = (int)($input['chapter_id'] ?? 0);
    $chapter_name = trim((string)($input['chapter_name'] ?? ''));
    $board_id = (int)($input['board_id'] ?? 0);
    $lesson_plan_id = (int)($input['lesson_plan_id'] ?? 0);
    $description = trim((string)($input['description'] ?? ''));
    $duration_minutes = max(1, min(180, (int)($input['duration_minutes'] ?? 10)));
    $pass_percentage = max(0, min(100, (float)($input['pass_percentage'] ?? 40)));
    $questions_input = $input['questions'] ?? [];
    $questions = is_array($questions_input) ? $questions_input : [];

    $lesson_plan = null;
    if ($lesson_plan_id) {
        $plan_stmt = $pdo->prepare("SELECT class_id, subject_id, subject_name, chapter_id, chapter_name, objectives, materials, activities, assessment FROM lesson_plans WHERE id = ? AND teacher_id = ?");
        $plan_stmt->execute([$lesson_plan_id, (int)($_SESSION['user_id'] ?? 0)]);
        $lesson_plan = $plan_stmt->fetch();
        if (!$lesson_plan) {
            echo json_encode(['success' => false, 'error' => 'The selected lesson plan was not found.']);
            exit();
        }
        $class_id = $class_id ?: (int)($lesson_plan['class_id'] ?? 0);
        $subject_id = $subject_id ?: (int)($lesson_plan['subject_id'] ?? 0);
        $subject_name = $subject_name ?: trim((string)($lesson_plan['subject_name'] ?? ''));
        $chapter_id = $chapter_id ?: (int)($lesson_plan['chapter_id'] ?? 0);
        $chapter_name = $chapter_name ?: trim((string)($lesson_plan['chapter_name'] ?? ''));
    }

    if ($quiz_title === '' || !$class_id || (!$subject_name && !$subject_id) || count($questions) < 1 || count($questions) > 50) {
        echo json_encode(['success' => false, 'error' => 'Quiz title, class, subject, and 1-50 questions are required.']);
        exit();
    }

    $subject = resolveSubjectRecord($class_id, $subject_name, $subject_id);
    $subject_id = (int)($subject['id'] ?? 0);
    if ($subject_id) {
        $subject_name = $subject['subject_name'];
    }

    if (!$subject || !teacherHasSubjectAccess((int)($_SESSION['user_id'] ?? 0), $class_id, (int)$subject['id'], $board_id > 0 ? $board_id : null)) {
        echo json_encode(['success' => false, 'error' => 'You do not have access to this class and subject combination.']);
        exit();
    }

    $chapter = null;
    if ($chapter_id) {
        $chapter_stmt = $pdo->prepare("SELECT id, chapter_name FROM chapters WHERE id = ? AND subject_id = ? ORDER BY id LIMIT 1");
        $chapter_stmt->execute([$chapter_id, (int)$subject['id']]);
        $chapter = $chapter_stmt->fetch();
        if (!$chapter && $chapter_name !== '') {
            $chapter_stmt = $pdo->prepare("SELECT id, chapter_name FROM chapters WHERE subject_id = ? AND LOWER(chapter_name) = LOWER(?) ORDER BY id LIMIT 1");
            $chapter_stmt->execute([(int)$subject['id'], $chapter_name]);
            $chapter = $chapter_stmt->fetch();
        }
    } elseif ($chapter_name !== '') {
        $chapter_stmt = $pdo->prepare("SELECT id, chapter_name FROM chapters WHERE subject_id = ? AND LOWER(chapter_name) = LOWER(?) ORDER BY id LIMIT 1");
        $chapter_stmt->execute([(int)$subject['id'], $chapter_name]);
        $chapter = $chapter_stmt->fetch();
    }
    $chapter_id = $chapter ? (int)$chapter['id'] : 0;

    $normalized_questions = [];
    foreach ($questions as $question) {
        if (!is_array($question) || !isset($question['options']) || !is_array($question['options']) || count($question['options']) !== 4) {
            echo json_encode(['success' => false, 'error' => 'Every quiz question must have exactly four options.']);
            exit();
        }

        $question_text = trim((string)($question['question'] ?? ''));
        $options = array_map(static function ($option) {
            return trim((string)$option);
        }, $question['options']);
        $correct_index = (int)($question['correct_index'] ?? -1);

        if ($question_text === '' || in_array('', $options, true) || $correct_index < 0 || $correct_index > 3) {
            echo json_encode(['success' => false, 'error' => 'Quiz questions, options, and correct answers must not be empty.']);
            exit();
        }

        $normalized_questions[] = [
            'question' => $question_text,
            'options' => $options,
            'correct_option' => ['a', 'b', 'c', 'd'][$correct_index],
        ];
    }

    $save_plan_context = is_array($lesson_plan) ? $lesson_plan : (is_array($input['lesson_plan'] ?? null) ? $input['lesson_plan'] : []);
    $relation_topic = trim((string)($save_plan_context['title'] ?? $quiz_title));
    $relation_tokens = array_values(array_filter(preg_split('/[\s\-_\/]+/', strtolower($relation_topic)) ?: [], static function ($token) {
        return strlen($token) >= 3 && !in_array($token, ['the', 'and', 'for', 'with', 'from', 'chapter'], true);
    }));
    foreach ($normalized_questions as $normalized_question) {
        $question_text = strtolower($normalized_question['question'] . ' ' . implode(' ', $normalized_question['options']));
        $matches_topic = !$relation_tokens || array_reduce($relation_tokens, static function ($matches, $token) use ($question_text) {
            return $matches || strpos($question_text, $token) !== false;
        }, false);
        if (!$matches_topic) {
            echo json_encode(['success' => false, 'error' => 'Every quiz question must be related to the lesson-plan topic.']);
            exit();
        }
    }

    $quiz_columns = ['title', 'class_id', 'subject_id', 'chapter_id', 'created_by'];
    $quiz_values = [
        $quiz_title,
        $class_id,
        (int)$subject['id'],
        $chapter_id ?: null,
        (int)($_SESSION['user_id'] ?? 0),
    ];
    if (databaseTableHasColumn('quizzes', 'description')) {
        $quiz_columns[] = 'description';
        $quiz_values[] = $description;
    }
    if (databaseTableHasColumn('quizzes', 'duration_minutes')) {
        $quiz_columns[] = 'duration_minutes';
        $quiz_values[] = $duration_minutes;
    } elseif (databaseTableHasColumn('quizzes', 'duration')) {
        $quiz_columns[] = 'duration';
        $quiz_values[] = $duration_minutes;
    }
    if (databaseTableHasColumn('quizzes', 'total_marks')) {
        $quiz_columns[] = 'total_marks';
        $quiz_values[] = count($normalized_questions);
    }
    if (databaseTableHasColumn('quizzes', 'pass_percentage')) {
        $quiz_columns[] = 'pass_percentage';
        $quiz_values[] = $pass_percentage;
    }
    if (databaseTableHasColumn('quizzes', 'is_published')) {
        $quiz_columns[] = 'is_published';
        $quiz_values[] = 0;
    } elseif (databaseTableHasColumn('quizzes', 'is_active')) {
        $quiz_columns[] = 'is_active';
        $quiz_values[] = 0;
    }
    $quiz_columns_sql = implode(', ', array_map(static function ($column) {
        return '`' . $column . '`';
    }, $quiz_columns));
    $quiz_placeholders = implode(', ', array_fill(0, count($quiz_values), '?'));

    try {
        $pdo->beginTransaction();
        $quiz_stmt = $pdo->prepare("INSERT INTO quizzes ($quiz_columns_sql) VALUES ($quiz_placeholders)");
        $quiz_stmt->execute($quiz_values);
        $quiz_id = (int)$pdo->lastInsertId();

        $question_stmt = $pdo->prepare("
            INSERT INTO quiz_questions
                (quiz_id, question, option_a, option_b, option_c, option_d, correct_option, marks)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, 1)
        ");
        foreach ($normalized_questions as $generated_question) {
            $question_stmt->execute([
                $quiz_id,
                $generated_question['question'],
                $generated_question['options'][0],
                $generated_question['options'][1],
                $generated_question['options'][2],
                $generated_question['options'][3],
                $generated_question['correct_option'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'error' => 'Could not save the generated quiz.']);
        exit();
    }

    echo json_encode(['success' => true, 'quiz_id' => $quiz_id, 'message' => 'Quiz saved as a draft.']);
    exit();
}

// Load format template if specified
$format_content = null;
$format_name = 'Standard';
if ($format_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM lesson_plan_formats WHERE id = ?");
        $stmt->execute([$format_id]);
        $fmt = $stmt->fetch();
        if ($fmt) {
            $format_content = $fmt['format_content'];
            $format_name = $fmt['format_name'];
        }
    } catch (Exception $e) {
        // ignore
    }
}

// Load the lesson-plan content that quiz questions must follow.
$lesson_plan_context = null;
if ($action === 'quiz') {
    if ($lesson_plan_id) {
        $plan_stmt = $pdo->prepare("
            SELECT lp.*, c.class_name,
                COALESCE(NULLIF(lp.subject_name, ''), s.subject_name) as resolved_subject_name,
                ch.chapter_name as resolved_chapter_name,
                b.board_code as resolved_board_code
            FROM lesson_plans lp
            JOIN classes c ON c.id = lp.class_id
            LEFT JOIN subjects s ON s.id = lp.subject_id
            LEFT JOIN chapters ch ON ch.id = lp.chapter_id
            LEFT JOIN educational_boards b ON b.id = lp.board_id
            WHERE lp.id = ? AND lp.teacher_id = ?
        ");
        $plan_stmt->execute([$lesson_plan_id, (int)($_SESSION['user_id'] ?? 0)]);
        $plan_row = $plan_stmt->fetch();
        if (!$plan_row) {
            echo json_encode(['success' => false, 'error' => 'The selected lesson plan was not found.']);
            exit();
        }
        $topic = trim((string)($plan_row['title'] ?: $topic));
        $class_id = $class_id ?: (int)($plan_row['class_id'] ?? 0);
        $subject_id = $subject_id ?: (int)($plan_row['subject_id'] ?? 0);
        $subject = trim((string)($plan_row['resolved_subject_name'] ?: $subject));
        $chapter_id = $chapter_id ?: (int)($plan_row['chapter_id'] ?? 0);
        $chapter_name = trim((string)($plan_row['resolved_chapter_name'] ?? ''));
        $board = trim((string)($plan_row['resolved_board_code'] ?: $board)) ?: 'general';
        $class_name = trim((string)($plan_row['class_name'] ?: $class_name));
        $lesson_plan_context = [
            'id' => (int)$plan_row['id'],
            'title' => $topic,
            'subject_name' => $subject,
            'class_name' => $class_name,
            'chapter_name' => $chapter_name,
            'objectives' => (string)($plan_row['objectives'] ?? ''),
            'materials' => (string)($plan_row['materials'] ?? ''),
            'activities' => (string)($plan_row['activities'] ?? ''),
            'assessment' => (string)($plan_row['assessment'] ?? ''),
        ];
    } else {
        $draft_plan = is_array($input['lesson_plan'] ?? null) ? $input['lesson_plan'] : [];
        $lesson_plan_context = [
            'id' => 0,
            'title' => $topic,
            'subject_name' => $subject,
            'class_name' => $class_name,
            'chapter_name' => trim((string)($input['chapter_name'] ?? '')),
            'objectives' => (string)($draft_plan['objectives'] ?? ''),
            'materials' => (string)($draft_plan['materials'] ?? ''),
            'activities' => (string)($draft_plan['activities'] ?? ''),
            'assessment' => (string)($draft_plan['assessment'] ?? ''),
        ];
    }

    $has_plan_content = array_filter([
        $lesson_plan_context['objectives'],
        $lesson_plan_context['materials'],
        $lesson_plan_context['activities'],
        $lesson_plan_context['assessment'],
    ], static function ($value) { return trim((string)$value) !== ''; });
    if (!$topic || !$class_id || !$subject || !$has_plan_content) {
        echo json_encode(['success' => false, 'error' => 'Generate or complete a lesson plan before creating quiz questions.']);
        exit();
    }
}

// Build input for Python
$python_input = [
    'action' => $action,
    'topic' => $topic,
    'subject' => $subject,
    'class_id' => $class_id,
    'subject_id' => $subject_id,
    'chapter_id' => $chapter_id,
    'board_id' => $board_id,
    'lesson_plan_id' => $lesson_plan_id,
    'lesson_plan' => $lesson_plan_context ?: [],
    'class_name' => $class_name,
    'grade' => $grade,
    'board' => $board,
    'instructions' => $instructions,
    'format_id' => $format_id,
    'format_content' => $format_content,
    'format_name' => $format_name,
    'num_questions' => $num_questions,
    'teacher_name' => $_SESSION['user_name'] ?? 'Teacher'
];

$json_input = json_encode($python_input);

$python = findPythonExecutable();
if (!$python) {
    echo json_encode(['success' => false, 'error' => 'Python not found. Please install Python 3.']);
    exit();
}

// Call Python script
$script_dir = __DIR__ . '/../../ai/';
$script = $script_dir . 'generate.py';
if (!file_exists($script)) {
    echo json_encode(['success' => false, 'error' => 'AI script not found.']);
    exit();
}

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w']
];

$process = proc_open(array_merge([$python['path']], $python['args'], [$script]), $descriptors, $pipes, $script_dir);

if (!is_resource($process)) {
    echo json_encode(['success' => false, 'error' => 'Failed to start Python process.']);
    exit();
}

fwrite($pipes[0], $json_input);
fclose($pipes[0]);

$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);

$errors = stream_get_contents($pipes[2]);
fclose($pipes[2]);

$exit_code = proc_close($process);

    if ($exit_code !== 0 && empty($output)) {
        echo json_encode(['success' => false, 'error' => 'Python execution failed: ' . $errors]);
        exit();
    }

    $result = json_decode($output, true);
    if (!$result) {
        echo json_encode(['success' => false, 'error' => 'Invalid Python output.']);
        exit();
    }

    // Validate quiz questions if action is quiz
    if ($action === 'quiz' && isset($result['success']) && $result['success'] && isset($result['quiz']['questions'])) {
        $validation_error = validateQuizQuestions($result['quiz']['questions']);
        if ($validation_error) {
            echo json_encode(['success' => false, 'error' => $validation_error]);
            exit();
        }
    }

    echo json_encode($result);


function validateQuizQuestions($questions) {
    if (!is_array($questions)) {
        return 'Quiz questions must be an array.';
    }
    
    $seen_questions = [];
    $question_count = count($questions);
    
    if ($question_count < 1 || $question_count > 50) {
        return 'Quiz must have between 1 and 50 questions.';
    }
    
    foreach ($questions as $index => $question) {
        if (!is_array($question)) {
            return "Question at index $index is not a valid object.";
        }
        
        // Validate question text
        $question_text = trim((string)($question['question'] ?? ''));
        if ($question_text === '') {
            return "Question at index $index has empty question text.";
        }
        
        // Check for duplicate questions
        $question_key = strtolower($question_text);
        if (isset($seen_questions[$question_key])) {
            return "Duplicate question detected at index $index: '$question_text'";
        }
        $seen_questions[$question_key] = true;
        
        // Validate options
        $options = $question['options'] ?? [];
        if (!is_array($options) || count($options) !== 4) {
            return "Question at index $index must have exactly 4 options.";
        }
        
        $seen_options = [];
        foreach ($options as $opt_index => $option) {
            $option_text = trim((string)$option);
            if ($option_text === '') {
                return "Question at index $index, option $opt_index is empty.";
            }
            
            $option_key = strtolower($option_text);
            if (isset($seen_options[$option_key])) {
                return "Duplicate option detected in question at index $index: '$option_text'";
            }
            $seen_options[$option_key] = true;
        }
        
        // Validate correct index
        $correct_index = $question['correct_index'] ?? $question['correct_answer'] ?? -1;
        if (!is_numeric($correct_index) || $correct_index < 0 || $correct_index > 3) {
            return "Question at index $index has invalid correct_index: $correct_index";
        }
    }
    
    return null;
}
