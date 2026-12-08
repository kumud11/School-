<?php
require_once 'config/database.php';
$sql = file_get_contents(__DIR__ . '/database/schema_update_boards.sql');
// Remove USE lms_db line since we already connect to it
$sql = preg_replace('/USE\s+lms_db;\s*/i', '', $sql);
try {
    $pdo->exec($sql);
    // Verify tables
    $tables = ['educational_boards', 'teacher_sessions'];
    foreach ($tables as $t) {
        $stmt = $pdo->query("SHOW TABLES LIKE '$t'");
        echo "Table $t: " . ($stmt->fetch() ? "OK" : "MISSING") . "\n";
    }
    // Verify subjects.board_id column
    $cols = $pdo->query("SHOW COLUMNS FROM subjects LIKE 'board_id'")->fetch();
    echo "subjects.board_id: " . ($cols ? "OK" : "MISSING") . "\n";
    echo "Schema applied successfully.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
