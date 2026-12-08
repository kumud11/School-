<?php
require_once 'database.php';

// Auto-logout inactive users after 8 hours
if (isset($_SESSION['last_activity']) && isLoggedIn() && (time() - $_SESSION['last_activity'] > 28800)) {
    session_destroy();
    redirect('../login.php');
}
if (isLoggedIn()) {
    $_SESSION['last_activity'] = time();
}

// Regenerate session ID periodically for security
if (isLoggedIn()) {
    if (!isset($_SESSION['created'])) {
        $_SESSION['created'] = time();
    } elseif (time() - $_SESSION['created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['created'] = time();
    }
}

// Role-based redirect helper
function roleBasedRedirect() {
    if (isAdmin()) redirect('../admin/index.php');
    elseif (isTeacher()) redirect('../teacher/select_session.php');
    elseif (isStudent()) redirect('../student/index.php');
    redirect('../login.php');
}
