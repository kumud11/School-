<?php
header('Content-Type: application/json');
echo json_encode([
    'name' => 'KK Guru LMS API',
    'version' => 'v1',
    'base_url' => '/LAN/api/v1',
    'endpoints' => [
        [
            'method' => 'GET',
            'path' => '/content/class/{class_id}/subject/{subject_id}/chapter/{chapter_id}',
            'description' => 'Get study materials for a specific class, subject, and chapter',
            'params' => [
                'class' => 'Class ID (required if no q param)',
                'subject' => 'Subject ID (required if no q param)',
                'chapter' => 'Chapter ID (optional)',
                'board' => 'Board filter (cbse, icse, state, general)',
                'language' => 'Language (english, hindi, etc.)',
                'type' => 'Content type filter (video, pdf, image, article, all)',
                'q' => 'Search query (alternative to class/subject)',
                'limit' => 'Max results (default 15, max 30)'
            ]
        ],
        [
            'method' => 'GET',
            'path' => '/content/class/{class_id}/subject/{subject_id}',
            'description' => 'Get study materials for class and subject'
        ],
        [
            'method' => 'GET',
            'path' => '/content/class/{class_id}',
            'description' => 'Get study materials for a class'
        ],
        [
            'method' => 'GET',
            'path' => '/content?q={search}',
            'description' => 'Search study materials by query'
        ]
    ],
    'example' => '/LAN/api/v1/content/class/6/subject/9/chapter/15?board=cbse&language=english&type=video',
    'sources' => ['Local DB', 'Wikipedia', 'Wikimedia Commons', 'DuckDuckGo', 'YouTube', 'NCERT', 'OpenStax', 'Google Books']
]);
