<?php
// TEMPORARY verification helper — backs up the admin password hash, sets a known
// one, and restores the original. Never used by the application itself.
$action = $argv[1] ?? '';
$pdo = new PDO("mysql:host=localhost;dbname=lms_db;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$hash = '$2y$10$cSjfWNE/FXwzBF3haC/My.Ze3AEmYVosGEkpFFh.D2xC.VWxunyn2';
$backup = __DIR__ . '/_admin_pw_backup.txt';

if ($action === 'swap') {
    $cur = $pdo->query("SELECT password FROM users WHERE email='admin@school.local'")->fetchColumn();
    file_put_contents($backup, $cur);
    $pdo->prepare("UPDATE users SET password=? WHERE email='admin@school.local'")->execute([$hash]);
    echo "swapped (backup saved)\n";
} elseif ($action === 'restore') {
    if (is_file($backup)) {
        $pdo->prepare("UPDATE users SET password=? WHERE email='admin@school.local'")->execute([file_get_contents($backup)]);
        unlink($backup);
        echo "restored\n";
    } else {
        echo "no backup\n";
    }
}
