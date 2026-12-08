<?php
/**
 * Idempotent migration: align quiz_questions with the columns the app expects.
 * Safe to run multiple times. Non-destructive.
 *
 * Usage: php database/apply_quiz_migration.php
 */
require_once __DIR__ . '/../config/database.php';

function column_exists($pdo, $table, $column) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

$wanted = [
    // quizzes: teacher/quiz.php + api/v1/ai.php write these
    'quizzes' => [
        'description'      => "ADD COLUMN `description` TEXT NULL",
        'duration_minutes' => "ADD COLUMN `duration_minutes` INT DEFAULT 10",
        'total_marks'      => "ADD COLUMN `total_marks` INT DEFAULT 0",
        'pass_percentage'  => "ADD COLUMN `pass_percentage` DECIMAL(5,2) DEFAULT 40",
        'is_published'     => "ADD COLUMN `is_published` TINYINT(1) DEFAULT 0",
    ],
    'quiz_questions' => [
        'question'       => "ADD COLUMN `question` TEXT NULL",
        'option_a'       => "ADD COLUMN `option_a` VARCHAR(500) NULL",
        'option_b'       => "ADD COLUMN `option_b` VARCHAR(500) NULL",
        'option_c'       => "ADD COLUMN `option_c` VARCHAR(500) NULL",
        'option_d'       => "ADD COLUMN `option_d` VARCHAR(500) NULL",
        'correct_option' => "ADD COLUMN `correct_option` ENUM('a','b','c','d') NULL",
        'marks'          => "ADD COLUMN `marks` INT DEFAULT 1",
        'correct_marks'  => "ADD COLUMN `correct_marks` INT DEFAULT 1",
    ],
    // quiz_attempts: student/quiz.php writes total_marks, percentage, status
    'quiz_attempts' => [
        'total_marks'   => "ADD COLUMN `total_marks` INT DEFAULT 0",
        'percentage'    => "ADD COLUMN `percentage` DECIMAL(5,2) DEFAULT 0",
        'status'        => "ADD COLUMN `status` ENUM('in_progress','completed','failed','passed') DEFAULT 'in_progress'",
    ],
    // quiz_answers: student/quiz.php writes selected_option
    'quiz_answers' => [
        'selected_option' => "ADD COLUMN `selected_option` ENUM('a','b','c','d') NULL",
    ],
];

$added = [];
foreach ($wanted as $table => $columns) {
    foreach ($columns as $col => $ddl) {
        if (!column_exists($pdo, $table, $col)) {
            $pdo->exec("ALTER TABLE `$table` $ddl");
            $added[] = "$table.$col";
        }
    }
}
echo "Added columns: " . ($added ? implode(', ', $added) : '(none - already present)') . "\n";

// Backfill quiz_attempts from legacy columns
if (column_exists($pdo, 'quiz_attempts', 'total_questions') && column_exists($pdo, 'quiz_attempts', 'total_marks')) {
    $pdo->exec("UPDATE quiz_attempts SET total_marks = total_questions WHERE (total_marks IS NULL OR total_marks = 0) AND total_questions IS NOT NULL");
    echo "Backfilled quiz_attempts.total_marks from total_questions\n";
}
if (column_exists($pdo, 'quiz_attempts', 'correct_answers') && column_exists($pdo, 'quiz_attempts', 'score')) {
    $pdo->exec("UPDATE quiz_attempts SET score = correct_answers WHERE (score IS NULL OR score = 0) AND correct_answers IS NOT NULL");
    echo "Backfilled quiz_attempts.score from correct_answers\n";
}
// Backfill quiz_answers from legacy column
if (column_exists($pdo, 'quiz_answers', 'student_answer') && column_exists($pdo, 'quiz_answers', 'selected_option')) {
    $pdo->exec("UPDATE quiz_answers SET selected_option = LOWER(student_answer) WHERE selected_option IS NULL AND LOWER(student_answer) IN ('a','b','c','d')");
    echo "Backfilled quiz_answers.selected_option from student_answer\n";
}

// Backfill from legacy columns if present
$legacyMap = [
    'question'       => 'question_text',
    'correct_option' => 'correct_answer', // may hold text; only copy if enum-compatible
];
if (column_exists($pdo, 'quiz_questions', 'question_text') && column_exists($pdo, 'quiz_questions', 'question')) {
    $pdo->exec("UPDATE quiz_questions SET question = question_text WHERE (question IS NULL OR question = '') AND question_text IS NOT NULL");
    echo "Backfilled question from question_text\n";
}
if (column_exists($pdo, 'quiz_questions', 'options') && column_exists($pdo, 'quiz_questions', 'option_a')) {
    $rows = $pdo->query("SELECT id, options FROM quiz_questions WHERE options IS NOT NULL AND (option_a IS NULL OR option_a = '')")->fetchAll();
    $upd = $pdo->prepare("UPDATE quiz_questions SET option_a=?, option_b=?, option_c=?, option_d=? WHERE id=?");
    $n = 0;
    foreach ($rows as $r) {
        $opts = json_decode($r['options'], true);
        if (is_array($opts) && count($opts) >= 4) {
            $upd->execute([$opts[0], $opts[1], $opts[2], $opts[3], $r['id']]);
            $n++;
        }
    }
    echo "Backfilled options from JSON options column: $n rows\n";
}
if (column_exists($pdo, 'quiz_questions', 'correct_answer') && column_exists($pdo, 'quiz_questions', 'correct_option')) {
    // correct_answer may be 'a'..'d' or a full text; only copy single-letter values
    $pdo->exec("UPDATE quiz_questions SET correct_option = LOWER(correct_answer) WHERE correct_option IS NULL AND LOWER(correct_answer) IN ('a','b','c','d')");
    echo "Backfilled correct_option from correct_answer where single-letter\n";
}

echo "Migration complete. Current quiz subsystem columns:\n";
foreach (['quizzes', 'quiz_questions', 'quiz_attempts', 'quiz_answers'] as $t) {
    echo "[$t]\n";
    foreach ($pdo->query("SHOW COLUMNS FROM `$t`") as $c) {
        echo "  {$c['Field']} | {$c['Type']} | null={$c['Null']}\n";
    }
}
