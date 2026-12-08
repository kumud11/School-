<?php
require_once 'config/database.php';

if (isLoggedIn()) {
    // Update logout time in login_logs
    $stmt = $pdo->prepare("
        UPDATE login_logs 
        SET logout_time = NOW(),
            session_duration = TIMESTAMPDIFF(SECOND, login_time, NOW())
        WHERE user_id = ? AND logout_time IS NULL
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$_SESSION['user_id']]);

    logActivity($_SESSION['user_id'], 'User logged out', 'logout.php');

    // Destroy session
    $_SESSION = [];
    session_destroy();

    // Clear remember me cookie
    if (isset($_COOKIE['user_remember'])) {
        setcookie('user_remember', '', time() - 3600, '/');
    }
}

redirect('login.php');
