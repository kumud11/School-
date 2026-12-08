<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();
header('Content-Type: application/json');

try {
    $stats = [];
    
    // Total teachers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'teacher'");
    $stats['teachers'] = $stmt->fetch()['total'];
    
    // Today's logins
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM login_logs WHERE DATE(login_time) = CURDATE()");
    $stats['today_logins'] = $stmt->fetch()['total'];
    
    // Total content
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM content");
    $stats['content'] = $stmt->fetch()['total'];
    
    // Total LAN logs
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lan_logs");
    $stats['lan_logs'] = $stmt->fetch()['total'];
    
    echo json_encode(['success' => true, 'data' => $stats]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
