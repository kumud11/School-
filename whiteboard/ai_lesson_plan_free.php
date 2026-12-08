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
$class_id = (int)($_POST['class_id'] ?? 0);
$subject_id = (int)($_POST['subject_id'] ?? 0);
$chapter_id = (int)($_POST['chapter_id'] ?? 0);

if (empty($topic)) {
    echo json_encode(['success' => false, 'error' => 'Please provide a lesson topic.']);
    exit();
}

// Translate board_id to board_code if board is empty
if (!$board && $board_id) {
    $stmt = $pdo->prepare("SELECT board_code FROM educational_boards WHERE id = ?");
    $stmt->execute([$board_id]);
    $board = strtolower($stmt->fetchColumn() ?: '');
}
if (!$board) {
    $board = 'general';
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
// GENERATE LESSON PLAN USING FREE AI (Google Gemini / Hugging Face)
// ============================================
$ai_content = generateFreeAILessonPlan($topic, $subject, $class_name, $grade, $board, $instructions, $format);

if (!$ai_content['success']) {
    // Fallback to template-based generation
    $fallback = generateTemplateLessonPlan($topic, $subject, $class_name, $grade, $board, $instructions, $format, $pdo, $class_id, $subject_id, $chapter_id);
    echo json_encode($fallback);
    exit();
}

$formatted_plan = null;
$format_name = 'Standard';

if ($format && !empty($format['format_content'])) {
    $format_name = $format['format_name'];
    $template = $format['format_content'];

    $replacements = [
        '{Topic}' => $topic,
        '{Duration}' => $ai_content['duration'] ?? '40 minutes',
        '{Class}' => $class_name ?: 'the class',
        '{Subject}' => $subject ?: 'General',
        '{Chapter}' => $topic,
        '{Objectives}' => $ai_content['objectives'] ?? '',
        '{Materials}' => $ai_content['materials'] ?? '',
        '{Activities}' => $ai_content['activities'] ?? '',
        '{Assessment}' => $ai_content['assessment'] ?? '',
        '{Grade}' => $grade ?: ($class_name ?: 'the class'),
        '{Date}' => date('d M Y'),
        '{Teacher}' => $_SESSION['user_name'] ?? 'Teacher',
        '{Board}' => $board ?: 'General',
        '{AI_Resources}' => $ai_content['resources_text'] ?? ''
    ];

    if (!empty($instructions)) {
        $template = "Teacher Instructions: $instructions\n\n" . $template;
    }

    $formatted_plan = str_replace(array_keys($replacements), array_values($replacements), $template);
}

echo json_encode([
    'success' => true,
    'category' => 'ai',
    'topic' => $topic,
    'subject' => $subject,
    'grade' => $grade ?: ($class_name ?: 'the class'),
    'duration' => $ai_content['duration'] ?? '40 minutes',
    'board' => $board ?: 'general',
    'api_resources_count' => count($ai_content['resources'] ?? []),
    'format_id' => $format ? (int)$format['id'] : 0,
    'format_name' => $format_name,
    'objectives' => $ai_content['objectives'] ?? '',
    'materials' => $ai_content['materials'] ?? '',
    'activities' => $ai_content['activities'] ?? '',
    'assessment' => $ai_content['assessment'] ?? '',
    'formatted_plan' => $formatted_plan,
    'api_sources' => array_map(function($r) {
        return ['type' => $r['type'] ?? 'web', 'title' => $r['title'] ?? '', 'source' => $r['source'] ?? 'AI', 'url' => $r['url'] ?? ''];
    }, array_slice($ai_content['resources'] ?? [], 0, 6))
]);

function generateFreeAILessonPlan($topic, $subject, $class_name, $grade, $board, $instructions, $format) {
    // Try Google Gemini free API first
    $gemini_result = callGeminiAPI($topic, $subject, $class_name, $grade, $board, $instructions);
    if ($gemini_result['success']) {
        return $gemini_result;
    }

    // Fallback to Hugging Face free API
    $hf_result = callHuggingFaceAPI($topic, $subject, $class_name, $grade, $board, $instructions);
    if ($hf_result['success']) {
        return $hf_result;
    }

    return ['success' => false, 'error' => 'Both AI services unavailable'];
}

function callGeminiAPI($topic, $subject, $class_name, $grade, $board, $instructions) {
    // Google Gemini Free API endpoint (requires API key)
    // For free usage, you can use: https://makersuite.google.com/app/apikey
    // Set GEMINI_API_KEY in your environment or .env file
    $api_key = getenv('GEMINI_API_KEY') ?: '';
    
    if (empty($api_key)) {
        return ['success' => false, 'error' => 'No Gemini API key'];
    }

    $grade_label = $grade ?: ($class_name ?: 'the class');
    $prompt = buildAdvancedLessonPlanPrompt($topic, $subject, $grade_label, $board, $instructions);

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=$api_key";
    
    $data = [
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'temperature' => 0.6,
            'maxOutputTokens' => 4096,
            'topP' => 0.95,
            'topK' => 40
        ],
        'safetySettings' => [
            ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE']
        ]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 45);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code !== 200) {
        return ['success' => false, 'error' => "Gemini API error: $http_code"];
    }

    $result = json_decode($response, true);
    
    if (!isset($result['candidates'][0]['content']['parts'][0]['text'])) {
        return ['success' => false, 'error' => 'Invalid Gemini response'];
    }

    $ai_text = $result['candidates'][0]['content']['parts'][0]['text'];
    return parseAIResponse($ai_text);
}

function callHuggingFaceAPI($topic, $subject, $class_name, $grade, $board, $instructions) {
    // Hugging Face Inference API (free tier: 30k requests/month)
    // Models: meta-llama/Llama-2-7b-chat-hf, mistralai/Mistral-7B-Instruct-v0.2, etc.
    $api_key = getenv('HF_API_KEY') ?: '';
    
    if (empty($api_key)) {
        return ['success' => false, 'error' => 'No HF API key'];
    }

    $grade_label = $grade ?: ($class_name ?: 'the class');
    $prompt = buildAdvancedLessonPlanPrompt($topic, $subject, $grade_label, $board, $instructions);

    // Using a free model - try multiple models with fallback
    $models = [
        'mistralai/Mistral-7B-Instruct-v0.2',
        'HuggingFaceH4/zephyr-7b-beta',
        'meta-llama/Llama-2-7b-chat-hf'
    ];

    foreach ($models as $model) {
        $url = "https://api-inference.huggingface.co/models/$model";
        
        $data = [
            'inputs' => $prompt,
            'parameters' => [
                'max_new_tokens' => 2048,
                'temperature' => 0.6,
                'top_p' => 0.9,
                'return_full_text' => false,
                'do_sample' => true
            ]
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $api_key
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code === 200) {
            $result = json_decode($response, true);
            
            if (isset($result[0]['generated_text'])) {
                $ai_text = $result[0]['generated_text'];
                return parseAIResponse($ai_text);
            }
        } elseif ($http_code === 503) {
            // Model loading, try next
            sleep(2);
            continue;
        }
    }

    return ['success' => false, 'error' => 'All HF models unavailable'];
}

function buildAdvancedLessonPlanPrompt($topic, $subject, $grade, $board, $instructions) {
    $board_text = $board && $board !== 'general' ? " following $board board curriculum standards" : '';
    $inst_text = $instructions ? "\n\nTEACHER INSTRUCTIONS (must follow): $instructions" : '';
    
    // Grade-appropriate complexity
    $complexity_guide = '';
    if (stripos($grade, '1') !== false || stripos($grade, '2') !== false || stripos($grade, '3') !== false) {
        $complexity_guide = "\nCOMPLEXITY: Primary/Elementary level - use simple language, concrete examples, hands-on activities, lots of visual aids, short attention spans.";
    } elseif (stripos($grade, '4') !== false || stripos($grade, '5') !== false || stripos($grade, '6') !== false) {
        $complexity_guide = "\nCOMPLEXITY: Upper elementary - use clear explanations, guided practice, group work, real-world connections, developing abstract thinking.";
    } elseif (stripos($grade, '7') !== false || stripos($grade, '8') !== false || stripos($grade, '9') !== false) {
        $complexity_guide = "\nCOMPLEXITY: Middle school - use analytical thinking, inquiry-based learning, peer discussion, real-world applications, critical thinking.";
    } else {
        $complexity_guide = "\nCOMPLEXITY: High school - use advanced concepts, independent research, synthesis, evaluation, college/career readiness.";
    }

    return <<<PROMPT
You are an EXPERT CURRICULUM DESIGNER and MASTER TEACHER with 20+ years experience creating world-class lesson plans. Create a COMPREHENSIVE, HIGH-QUALITY lesson plan that exceeds board standards.

LESSON DETAILS:
- Topic: $topic
- Subject: $subject
- Grade/Class: $grade
- Board/Curriculum: $board_text
$complexity_guide
$inst_text

REQUIREMENTS:
1. Create a lesson plan that a MASTER TEACHER would be proud to deliver
2. Align with $board board learning outcomes and competencies
3. Include Bloom's Taxonomy levels (Remember, Understand, Apply, Analyze, Evaluate, Create)
4. Differentiate for diverse learners (visual, auditory, kinesthetic)
5. Include formative assessment throughout, not just at the end
6. Make it ENGAGING, PRACTICAL, and STUDENT-CENTERED
7. Connect to real-world applications and 21st-century skills

OUTPUT FORMAT - Use EXACTLY these section headers:

=== LEARNING OBJECTIVES (5-7 measurable, specific objectives) ===
[Write 5-7 objectives using Bloom's verbs: define, explain, calculate, analyze, design, evaluate, create. Each objective must be observable and measurable.]

=== MATERIALS NEEDED (comprehensive list) ===
[List ALL materials: teacher materials, student materials, technology, manipulatives, handouts, safety equipment, differentiation materials]

=== LESSON SEQUENCE (step-by-step with timing) ===
[Format each step as: TIME - ACTIVITY NAME - TEACHER ACTIONS - STUDENT ACTIONS - DIFFERENTIATION NOTES]
Example:
10 min - Hook/Engage - Show video clip of fractions in cooking - Students observe and discuss - Visual learners: video; ELL: visual context

=== FORMATIVE ASSESSMENT (ongoing checks) ===
[List 4-5 specific techniques: exit tickets, think-pair-share, whiteboard checks, observation checklists, questioning strategies, peer assessment]

=== SUMMATIVE ASSESSMENT (end-of-lesson evaluation) ===
[Describe the final assessment: quiz, project, performance task, rubric criteria, alignment to objectives]

=== DIFFERENTIATION STRATEGIES ===
[Struggling learners: scaffolded worksheets, manipulatives, peer buddy, extra time
Advanced learners: extension problems, real-world application, peer teaching, choice board
ELL students: vocabulary pre-teaching, sentence frames, bilingual resources, visual supports]

=== 21ST CENTURY SKILLS INTEGRATION ===
[Critical thinking, collaboration, communication, creativity, digital literacy, global awareness - specific examples]

=== ESTIMATED DURATION ===
[Total time in minutes, e.g., "45 minutes"]

=== HOMEWORK/EXTENSION ===
[Meaningful practice or extension activity for home or next class]

Write the COMPLETE lesson plan now. Be thorough, specific, and practical.
PROMPT;
}

function buildLessonPlanPrompt($topic, $subject, $grade, $board, $instructions) {
    // Fallback to simpler prompt for smaller models
    $board_text = $board && $board !== 'general' ? " following $board board curriculum" : '';
    $inst_text = $instructions ? "\nTeacher Instructions: $instructions" : '';
    
    return <<<PROMPT
You are an expert teacher creating a detailed lesson plan. Generate a complete lesson plan for:

Topic: $topic
Subject: $subject
Grade/Class: $grade
Board: $board_text
$inst_text

Please create a comprehensive lesson plan with these sections:
1. LEARNING OBJECTIVES (5-7 specific, measurable objectives using Bloom's verbs)
2. MATERIALS NEEDED (comprehensive list)
3. ACTIVITIES (step-by-step numbered activities with timing)
4. ASSESSMENT (formative and summative assessment methods)
5. DIFFERENTIATION (for struggling, advanced, and ELL learners)
6. 21ST CENTURY SKILLS (critical thinking, collaboration, etc.)
7. ESTIMATED DURATION

Format the response clearly with section headers. Include estimated duration at the end.
PROMPT;
}

function parseAIResponse($text) {
    // Parse the AI response into structured lesson plan components
    $sections = [
        'objectives' => '',
        'materials' => '',
        'activities' => '',
        'assessment' => '',
        'duration' => '45 minutes',
        'resources' => [],
        'resources_text' => '',
        'differentiation' => '',
        'skills' => '',
        'homework' => ''
    ];

    // Extract duration if mentioned
    if (preg_match('/(\d+\s*(?:minutes?|hours?))/i', $text, $m)) {
        $sections['duration'] = $m[1];
    }

    // Try to extract each section using the new format
    $patterns = [
        'objectives' => '/=== LEARNING OBJECTIVES.*?===/is',
        'materials' => '/=== MATERIALS NEEDED.*?===/is',
        'activities' => '/=== LESSON SEQUENCE.*?===/is',
        'assessment' => '/=== (?:FORMATIVE|SUMMATIVE) ASSESSMENT.*?===/is',
        'differentiation' => '/=== DIFFERENTIATION STRATEGIES.*?===/is',
        'skills' => '/=== 21ST CENTURY SKILLS.*?===/is',
        'homework' => '/=== HOMEWORK.*?===/is'
    ];

    foreach ($patterns as $key => $pattern) {
        if (preg_match($pattern, $text, $matches)) {
            // Clean up the section header
            $content = preg_replace('/=== .*? ===/', '', $matches[0]);
            $sections[$key] = trim($content);
        }
    }

    // Fallback: try simpler patterns if new format not found
    if (empty($sections['objectives'])) {
        $fallback_patterns = [
            'objectives' => '/(?:LEARNING\s+OBJECTIVES?|OBJECTIVES?)[:\s]*\n?(.*?)(?=\n\s*(?:MATERIALS|ACTIVITIES|ASSESSMENT|LESSON|$))/is',
            'materials' => '/(?:MATERIALS?\s*(?:NEEDED|REQUIRED)?)[:]\s*\n?(.*?)(?=\n\s*(?:ACTIVITIES|ASSESSMENT|OBJECTIVES|LESSON|$))/is',
            'activities' => '/(?:ACTIVITIES?|STEPS?|PROCEDURES?|LESSON\s+SEQUENCE)[:\s]*\n?(.*?)(?=\n\s*(?:ASSESSMENT|EVALUATION|OBJECTIVES|MATERIALS|DIFFERENTIATION|$))/is',
            'assessment' => '/(?:ASSESSMENT|EVALUATION|GRADING)[:\s]*\n?(.*?)(?=\n\s*(?:OBJECTIVES|MATERIALS|ACTIVITIES|DIFFERENTIATION|$))/is',
            'differentiation' => '/(?:DIFFERENTIATION)[:\s]*\n?(.*?)(?=\n\s*(?:21ST|SKILLS|HOMEWORK|$))/is',
            'skills' => '/(?:21ST\s+CENTURY\s+SKILLS|SKILLS)[:\s]*\n?(.*?)(?=\n\s*(?:HOMEWORK|ESTIMATED|$))/is',
            'homework' => '/(?:HOMEWORK|EXTENSION)[:\s]*\n?(.*?)(?=\n\s*(?:ESTIMATED|DURATION|$))/is'
        ];

        foreach ($fallback_patterns as $key => $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $sections[$key] = trim($matches[1]);
            }
        }
    }

    // If sections still not found, use the whole text for objectives
    if (empty($sections['objectives']) && empty($sections['materials'])) {
        $sections['objectives'] = $text;
        $sections['materials'] = 'Materials will be determined based on the lesson topic and grade level.';
        $sections['activities'] = 'Activities will be generated by the AI based on the topic and student needs.';
        $sections['assessment'] = 'Assessment methods will be aligned with the lesson objectives and board standards.';
    }

    // Combine assessment sections if both formative and summative found
    $assessment_parts = [];
    if (!empty($sections['assessment'])) $assessment_parts[] = $sections['assessment'];
    $sections['assessment'] = implode("\n\n", $assessment_parts);

    $sections['resources_text'] = '';
    return ['success' => true] + $sections;
}

function generateTemplateLessonPlan($topic, $subject, $class_name, $grade, $board, $instructions, $format, $pdo, $class_id, $subject_id, $chapter_id) {
    // Simple template-based fallback
    $grade_label = $grade ?: ($class_name ?: 'the class');
    $board_text = $board && $board !== 'general' ? " ($board Board)" : '';
    $category = 'general';
    $topic_lower = strtolower($topic);
    $subject_lower = strtolower($subject);
    
    if (strpos($subject_lower, 'math') !== false || preg_match('/number|count|add|subtract|multipl|divide|geometry|fraction|equation|algebra/i', $topic_lower)) {
        $category = 'math';
    } elseif (strpos($subject_lower, 'science') !== false || preg_match('/plant|animal|body|water|energy|force|light|sound|magnet|weather|ecosystem|cell|space|earth/i', $topic_lower)) {
        $category = 'science';
    } elseif (strpos($subject_lower, 'english') !== false || preg_match('/grammar|noun|verb|letter|word|story|writing|reading|alphabet|sentence/i', $topic_lower)) {
        $category = 'english';
    } elseif (strpos($subject_lower, 'social') !== false || preg_match('/history|geography|civic|map|country|culture|ancient|state|diversity/i', $topic_lower)) {
        $category = 'social';
    }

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
    $duration = rand(30, 45) . ' minutes';

    // Build formatted plan if format exists
    $formatted_plan = null;
    $format_name = 'Standard';
    if ($format && !empty($format['format_content'])) {
        $format_name = $format['format_name'];
        $template = $format['format_content'];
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
            '{Teacher}' => 'Teacher',
            '{Board}' => $board ?: 'General',
            '{API_Resources}' => ''
        ];
        if (!empty($instructions)) {
            $template = "Teacher Instructions: $instructions\n\n" . $template;
        }
        $formatted_plan = str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    return [
        'success' => true,
        'category' => $category,
        'topic' => $topic,
        'subject' => $subject,
        'grade' => $grade_label,
        'duration' => $duration,
        'board' => $board ?: 'general',
        'api_resources_count' => 0,
        'format_id' => $format ? (int)$format['id'] : 0,
        'format_name' => $format_name,
        'objectives' => $data['objectives'],
        'materials' => $data['materials'],
        'activities' => $data['activities'],
        'assessment' => $data['assessment'],
        'formatted_plan' => $formatted_plan,
        'api_sources' => [],
        'resources' => [],
        'resources_text' => ''
    ];
}