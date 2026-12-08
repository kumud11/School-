<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

header('Content-Type: application/json');

$topic = sanitize($_POST['topic'] ?? '');
$subject = sanitize($_POST['subject'] ?? '');
$class_name = sanitize($_POST['class_name'] ?? '');
$grade = sanitize($_POST['grade'] ?? '');
$format_id = (int)($_POST['format_id'] ?? 0);
$instructions = $_POST['instructions'] ?? '';
$board_id = (int)($_POST['board_id'] ?? 0);
$board = sanitize($_POST['board'] ?? '');

// Translate board_id to board_code if board is empty
if (!$board && $board_id) {
    $stmt = $pdo->prepare("SELECT board_code FROM educational_boards WHERE id = ?");
    $stmt->execute([$board_id]);
    $board = strtolower($stmt->fetchColumn() ?: '');
}
if (!$board) {
    $board = 'general';
}

$class_id = (int)($_POST['class_id'] ?? 0);
$subject_id = (int)($_POST['subject_id'] ?? 0);
$chapter_id = (int)($_POST['chapter_id'] ?? 0);

if (empty($topic)) {
    echo json_encode(['success' => false, 'error' => 'Please provide a lesson topic.']);
    exit();
}

// Load the selected lesson plan format
if ($format_id) {
    $stmt = $pdo->prepare("SELECT * FROM lesson_plan_formats WHERE id = ?");
    $stmt->execute([$format_id]);
    $format = $stmt->fetch();
} else {
    $stmt = $pdo->prepare("SELECT * FROM lesson_plan_formats ORDER BY created_at DESC LIMIT 1");
    $stmt->execute();
    $format = $stmt->fetch();
}

// ============================================
// FETCH REAL CONTENT FROM API
// ============================================
$api_content = [];
$api_error = '';

if ($class_id || $subject_id || $topic) {
    try {
        // Build API URL
        $api_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/LAN/api/v1/content.php';
        
        $params = [
            'q' => $topic,
            'board' => $board ?: 'general',
            'language' => 'english',
            'limit' => 10
        ];
        if ($class_id) $params['class'] = $class_id;
        if ($subject_id) $params['subject'] = $subject_id;
        if ($chapter_id) $params['chapter'] = $chapter_id;
        
        $api_url .= '?' . http_build_query($params);
        
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 10,
                'header' => 'User-Agent: KK-Guru-LMS/1.0'
            ]
        ]);
        
        $api_response = @file_get_contents($api_url, false, $ctx);
        if ($api_response) {
            $api_data = json_decode($api_response, true);
            if ($api_data && $api_data['success'] && !empty($api_data['resources'])) {
                $api_content = $api_data['resources'];
            }
        }
    } catch (Exception $e) {
        $api_error = $e->getMessage();
    }
}

// ============================================
// CATEGORY DETECTION
// ============================================
$topic_lower = strtolower($topic);
$subject_lower = strtolower($subject);

// Determine primary subject category
$category = 'general';
if (strpos($subject_lower, 'math') !== false || preg_match('/number|count|add|subtract|multipl|divide|geometry|fraction|equation|algebra/i', $topic_lower)) {
    $category = 'math';
} elseif (strpos($subject_lower, 'science') !== false || preg_match('/plant|animal|body|water|energy|force|light|sound|magnet|weather|ecosystem|cell|space|earth/i', $topic_lower)) {
    $category = 'science';
} elseif (strpos($subject_lower, 'english') !== false || preg_match('/grammar|noun|verb|letter|word|story|writing|reading|alphabet|sentence/i', $topic_lower)) {
    $category = 'english';
} elseif (strpos($subject_lower, 'social') !== false || preg_match('/history|geography|civic|map|country|culture|ancient|state|diversity/i', $topic_lower)) {
    $category = 'social';
}

// Build a friendly grade label
$grade_label = !empty($grade) ? ucfirst($grade) : (!empty($class_name) ? ucfirst($class_name) : 'the class');

// ============================================
// BUILD API-AWARE CONTENT (include library assets: images, videos, 3D models)
// ============================================
$api_resources_text = '';
$combined_resources = [];
// Add remote API content if present
if (!empty($api_content)) {
    foreach ($api_content as $res) {
        $combined_resources[] = [
            'type' => $res['type'] ?? 'web',
            'title' => $res['title'] ?? '',
            'description' => $res['description'] ?? '',
            'url' => $res['url'] ?? '',
            'source' => $res['source'] ?? 'Web'
        ];
    }
}

// Also fetch school library content that's relevant (images, video, 3d models, links)
try {
    $libQuery = "SELECT id, title, description, file_path, external_url, file_type, is_3d_model FROM content WHERE (class_id = ? OR class_id IS NULL OR class_id = 0) AND (subject_id = ? OR subject_id IS NULL OR subject_id = 0) AND (title LIKE ? OR description LIKE ?) ORDER BY id DESC LIMIT 8";
    $stmt = $pdo->prepare($libQuery);
    $like = '%' . $topic . '%';
    $stmt->execute([$class_id ?: 0, $subject_id ?: 0, $like, $like]);
    $lib_items = $stmt->fetchAll();
    foreach ($lib_items as $it) {
        $url = '';
        if (!empty($it['external_url'])) $url = $it['external_url'];
        elseif (!empty($it['file_path'])) $url = '../' . $it['file_path'];
        else $url = '';
        $type = $it['file_type'] ?? 'file';
        if (!empty($it['is_3d_model'])) $type = '3d';
        $combined_resources[] = [
            'type' => $type,
            'title' => $it['title'],
            'description' => $it['description'],
            'url' => $url,
            'source' => 'School Library'
        ];
    }
} catch (Exception $e) {
    // ignore library errors
}

// Build printable text summary of resources
if (!empty($combined_resources)) {
    $api_resources_text = "\n\n=== RECOMMENDED RESOURCES (API + Library) ===\n";
    foreach (array_slice($combined_resources, 0, 6) as $res) {
        $api_resources_text .= "• [" . strtoupper($res['type']) . "] " . ($res['title'] ?: 'Resource') . "\n";
        if (!empty($res['description'])) $api_resources_text .= "  " . substr($res['description'], 0, 140) . "\n";
        if (!empty($res['url'])) $api_resources_text .= "  Link: " . $res['url'] . "\n";
        $api_resources_text .= "\n";
    }
}

// Board-specific context
$board_context = '';
if ($board) {
    $board_context = "\n\nBoard: $board curriculum alignment required.";
}

// ============================================
// GENERATE LESSON PLAN COMPONENTS
// ============================================
$templates = [
    'math' => [
        'objectives' => "Lesson Topic: $topic\nBy the end of this lesson, students will be able to:\n• Understand and explain the core concepts of $topic\n• Apply mathematical reasoning to solve related problems\n• Demonstrate accuracy in step-by-step calculations\n• Connect $topic to real-life situations\n• Practice with board-specific examples and exercises",
        'materials' => "• Whiteboard / blackboard and markers or chalk\n• Mathematics textbook and practice worksheets\n• Counters, manipulatives or number cards\n• Graph paper and rulers\n• Projector with interactive examples\n• Online practice tools (if available)\n• Board-specific reference materials",
        'activities' => "1. Do-Now/Warm-up: Quick review questions on prior knowledge related to $topic.\n2. Direct Instruction: Explain the concept of $topic with worked examples on the board.\n3. Guided Practice: Solve 3-4 example problems together as a class.\n4. Group Activity: Students work in pairs/groups on a worksheet to reinforce $topic.\n5. Independent Practice: Individual problem set to check understanding.\n6. Wrap-up: Quick oral quiz and recap of key takeaways.\n7. Board-aligned practice: Solve examples from $board board materials.",
        'assessment' => "• Observation during guided and independent practice\n• Completed worksheet submitted for review\n• Short formative quiz (5 questions) at the end of class\n• Exit ticket: Solve one problem on $topic before leaving\n• Homework worksheet for reinforcement\n• Board-specific assessment criteria alignment"
    ],
    'science' => [
        'objectives' => "Lesson Topic: $topic\nBy the end of this lesson, students will be able to:\n• Describe the key characteristics and importance of $topic\n• Explain scientific principles and processes related to $topic\n• Conduct or observe a demonstration related to $topic safely\n• Relate $topic to everyday life and the environment\n• Connect findings to $board board curriculum standards",
        'materials' => "• Science textbook and reference notes\n• Whiteboard and markers\n• Diagram/model posters of $topic\n• Demonstration equipment or safe household items\n• Worksheets and lab observation sheets\n• Video clips of $topic in action (if available)\n• Board-specific lab manuals and guides",
        'activities' => "1. Engage: Show a picture/video or ask a thought-provoking question about $topic.\n2. Explore: Class discussion and demonstration of the key ideas of $topic.\n3. Explain: Teacher-led explanation with diagrams and examples.\n4. Elaborate: Small-group activity or simple hands-on experiment on $topic.\n5. Evaluate: Students record observations and share findings.\n6. Connect: Discuss how $topic applies to their daily lives.\n7. Board alignment: Review $board board prescribed experiments and activities.",
        'assessment' => "• Participation in discussion and demonstration\n• Observation sheet / lab record completion\n• Short quiz on key facts of $topic\n• Draw and label a diagram related to $topic\n• Oral questioning to check comprehension\n• Board-specific practical assessment (if applicable)"
    ],
    'english' => [
        'objectives' => "Lesson Topic: $topic\nBy the end of this lesson, students will be able to:\n• Identify and understand the key elements of $topic\n• Use $topic correctly in speaking and writing\n• Read and comprehend examples related to $topic\n• Create their own sentences or short passages using $topic\n• Apply $board board English language standards",
        'materials' => "• English textbook and reader\n• Flashcards and word cards for $topic\n• Whiteboard and markers\n• Worksheet with exercises on $topic\n• Story or passage samples\n• Audio/visual aids (optional)\n• Board-specific English language guides",
        'activities' => "1. Warm-up: Word game or quick review related to $topic.\n2. Presentation: Introduce $topic with clear examples on the board.\n3. Practice: Students complete guided exercises on $topic.\n4. Production: Pair work - create sentences/story using $topic.\n5. Reading: Read a short passage highlighting $topic.\n6. Review: Recap rules and clarify doubts.\n7. Board focus: Practice $board board prescribed language exercises.",
        'assessment' => "• Worksheet completion and accuracy\n• Oral responses during practice\n• Short written exercise using $topic\n• Sentence construction task\n• Peer review of a partner's work\n• Board-specific language assessment rubrics"
    ],
    'social' => [
        'objectives' => "Lesson Topic: $topic\nBy the end of this lesson, students will be able to:\n• Identify and explain the key facts about $topic\n• Understand the historical/geographical/civic significance of $topic\n• Locate or describe $topic on a map or timeline\n• Appreciate its relevance to the community and society\n• Connect to $board board social studies curriculum",
        'materials' => "• Social Studies textbook and atlas\n• World/India map and globe\n• Whiteboard and markers\n• Timeline or picture charts of $topic\n• Worksheets and discussion cards\n• Projector with related images/maps\n• Board-specific history/geography/civics materials",
        'activities' => "1. Introduction: Brainstorm what students already know about $topic.\n2. Presentation: Teacher explains $topic with maps/images/timeline.\n3. Discussion: Class discussion on the importance of $topic.\n4. Group Task: Students work in groups to research/annotate $topic.\n5. Sharing: Groups present their findings to the class.\n6. Reflection: Connect $topic to present-day life.\n7. Board focus: Study $board board prescribed historical/geographical facts.",
        'assessment' => "• Participation in discussion and group work\n• Map/timeline labeling activity on $topic\n• Short quiz on key facts\n• Oral presentation quality\n• Written reflection paragraph on $topic\n• Board-specific map work and project assessment"
    ],
    'general' => [
        'objectives' => "Lesson Topic: $topic\nBy the end of this lesson, students will be able to:\n• Define and explain the key concepts of $topic\n• Identify important facts and examples related to $topic\n• Apply their understanding in practical exercises\n• Discuss and reflect on the importance of $topic\n• Align with $board board learning outcomes",
        'materials' => "• Textbook and reference materials\n• Whiteboard and markers\n• Worksheets and activity sheets\n• Visual aids / charts on $topic\n• Presentation slides (if available)\n• Supplementary reading material\n• Board-specific guides and references",
        'activities' => "1. Introduction: Hook activity to generate interest in $topic.\n2. Instruction: Clear explanation of $topic with examples.\n3. Guided Practice: Work through examples together.\n4. Group Activity: Collaborative task on $topic.\n5. Independent Work: Individual exercise to consolidate learning.\n6. Conclusion: Summarize key points and answer questions.\n7. Board alignment: Cover $board board prescribed topics and competencies.",
        'assessment' => "• Class participation and engagement\n• Worksheet / exercise completion\n• Quick oral or written quiz on $topic\n• Exit ticket summarising what was learned\n• Homework assignment for practice\n• Board-specific competency-based assessment"
    ]
];

$data = $templates[$category];

// Append combined resources (API + library) into plan components
if (!empty($combined_resources)) {
    // Add a resources list to materials
    $res_lines = [];
    $imgs = [];
    $videos = [];
    $models3d = [];
    foreach (array_slice($combined_resources, 0, 8) as $res) {
        $line = '- [' . strtoupper($res['type']) . '] ' . ($res['title'] ?: 'Resource');
        if (!empty($res['url'])) $line .= ' — ' . $res['url'];
        $res_lines[] = $line;
        if (in_array($res['type'], ['image', 'img']) && !empty($res['url'])) $imgs[] = $res;
        if (in_array($res['type'], ['video', 'youtube', 'mp4']) && !empty($res['url'])) $videos[] = $res;
        if ($res['type'] === '3d' && !empty($res['url'])) $models3d[] = $res;
    }
    $data['materials'] .= "\n\nRecommended resources:\n" . implode("\n", $res_lines);

    // Enrich activities with resource-driven steps
    $activity_extra = "\n\nResource-based Activities:\n";
    if (!empty($imgs)) {
        $activity_extra .= "1) Show images to prompt discussion and observation. Use images: ";
        $activity_extra .= implode(', ', array_map(fn($r)=>($r['url']?:$r['title']), $imgs));
        $activity_extra .= "\n";
    }
    if (!empty($videos)) {
        $activity_extra .= "2) Play short video clips to demonstrate the concept. Videos: ";
        $activity_extra .= implode(', ', array_map(fn($r)=>($r['url']?:$r['title']), $videos));
        $activity_extra .= "\n";
    }
    if (!empty($models3d)) {
        $activity_extra .= "3) Explore 3D models interactively (link students to the model or project on the board): ";
        $activity_extra .= implode(', ', array_map(fn($r)=>($r['url']?:$r['title']), $models3d));
        $activity_extra .= "\n";
    }
    $data['activities'] .= $activity_extra;
}

// Add class/grade context and resources summary
$data['objectives'] = "Lesson Topic: $topic\n" . $data['objectives'] . "\nTarget: $grade_label" . ($board ? " ($board Board)" : "") . "\n" . ($api_resources_text ? "\n" . $api_resources_text : '');

// Suggested duration
$duration = rand(30, 45) . ' minutes';

// ============================================
// Build the formatted plan following the teacher's format template
// ============================================
$formatted_plan = null;
$format_name = 'Standard';

if ($format && !empty($format['format_content'])) {
    $format_name = $format['format_name'];
    $template = $format['format_content'];

    // Prepare replacement values
    $replacements = [
        '{Topic}' => $topic,
        '{Duration}' => $duration,
        '{Class}' => $class_name ?: 'the class',
        '{Subject}' => $subject ?: 'General',
        '{Chapter}' => $topic,
        '{Objectives}' => $data['objectives'],
        '{Materials}' => $data['materials'],
        '{Activities}' => $data['activities'],
        '{Assessment}' => $data['assessment'],
        '{Grade}' => $grade_label,
        '{Date}' => date('d M Y'),
        '{Teacher}' => $_SESSION['user_name'] ?? 'Teacher',
        '{Board}' => $board ?: 'General',
        '{API_Resources}' => $api_resources_text
    ];

    // Apply any teacher instructions as a prefix note in the plan
    if (!empty($instructions)) {
        $template = "Teacher Instructions: $instructions\n\n" . $template;
    }

    // Replace all placeholders
    $formatted_plan = str_replace(array_keys($replacements), array_values($replacements), $template);
}

echo json_encode([
    'success' => true,
    'category' => $category,
    'topic' => $topic,
    'subject' => $subject,
    'grade' => $grade_label,
    'duration' => $duration,
    'board' => $board ?: 'general',
    'api_resources_count' => count($combined_resources),
    'format_id' => $format ? (int)$format['id'] : 0,
    'format_name' => $format_name,
    'objectives' => $data['objectives'],
    'materials' => $data['materials'],
    'activities' => $data['activities'],
    'assessment' => $data['assessment'],
    'formatted_plan' => $formatted_plan,
    'api_sources' => array_map(function($r) {
        return ['type' => $r['type'] ?? 'web', 'title' => $r['title'] ?? '', 'source' => $r['source'] ?? 'Web', 'url' => $r['url'] ?? ''];
    }, array_slice($combined_resources, 0, 6))
]);
