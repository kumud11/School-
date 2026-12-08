<?php
/**
 * LAN Log Import Cron Script
 * Can be run via cron job or scheduled task
 * Usage: php cron_lan_import.php
 */

require_once __DIR__ . '/config/database.php';

// Only allow CLI execution
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from command line.\n");
}

echo "LAN Log Import Script\n";
echo "=====================\n\n";

// Simulate router log import (ER605 compatible format)
$websites = ['google.com', 'youtube.com', 'github.com', 'wikipedia.org', 
             'stackoverflow.com', 'facebook.com', 'twitter.com', 'reddit.com', 
             'amazon.com', 'netflix.com', 'microsoft.com', 'apple.com'];

$imported = 0;
$errors = 0;

// Simulate 30 days of logs
for ($day = 30; $day >= 0; $day--) {
    $logs_per_day = rand(20, 100);
    
    for ($i = 0; $i < $logs_per_day; $i++) {
        $ip = '192.168.1.' . rand(1, 254);
        $website = $websites[array_rand($websites)];
        $usage_time = rand(10, 600);
        $timestamp = date('Y-m-d H:i:s', strtotime("-$day days " . rand(0, 23) . ":" . rand(0, 59)));
        
        try {
            $stmt = $pdo->prepare("INSERT INTO lan_logs (ip_address, website, usage_time, timestamp) VALUES (?, ?, ?, ?)");
            $stmt->execute([$ip, $website, $usage_time, $timestamp]);
            $imported++;
        } catch (Exception $e) {
            $errors++;
        }
    }
}

echo "Import completed!\n";
echo "Successfully imported: $imported logs\n";
echo "Errors: $errors\n";

// Clean up old logs (older than 90 days)
$stmt = $pdo->exec("DELETE FROM lan_logs WHERE timestamp < DATE_SUB(NOW(), INTERVAL 90 DAY)");
echo "Cleaned up old logs: $stmt deleted\n";

echo "\nDone!\n";
