<?php
// Session handling.
// On Windows/XAMPP a transient locked or stale session file in the shared
// C:\xampp\tmp directory can make session_start() emit a "Permission denied"
// warning into the page. Harden this: ensure a writable save path, and route
// any session warning to the error log instead of the HTTP response.
if (session_status() === PHP_SESSION_NONE) {
    $savePath = ini_get('session.save_path');
    if (empty($savePath) || !is_dir($savePath) || !is_writable($savePath)) {
        $fallback = rtrim(sys_get_temp_dir(), "\\/") . DIRECTORY_SEPARATOR . 'lan_sessions';
        if (!is_dir($fallback)) {
            @mkdir($fallback, 0777, true);
        }
        if (is_dir($fallback) && is_writable($fallback) && !headers_sent()) {
            @session_save_path($fallback);
        }
    }

    $started = @session_start();
    if ($started === false) {
        // A stale/locked session file can cause this. Log it, then retry once
        // with a fresh id so the request still works instead of failing.
        error_log('session_start() failed; retrying with a new session id. save_path=' . ini_get('session.save_path'));
        @session_id(bin2hex(random_bytes(16)));
        @session_start();
    }
}

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'lms_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// Base URL - dynamically detect host so it works on localhost AND from other LAN machines
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$BASE_PATH = '/LAN';
// Build scheme based on request (http/https), defaulting to http
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
define('BASE_URL', $scheme . '://' . $host . $BASE_PATH);
define('UPLOAD_DIR', __DIR__ . '/../uploads/');

// Timezone
date_default_timezone_set('Asia/Kolkata');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => true
        ]
    );
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Authentication Helper Functions
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

function isAdmin() {
    return isLoggedIn() && $_SESSION['user_role'] === 'admin';
}

function isTeacher() {
    return isLoggedIn() && $_SESSION['user_role'] === 'teacher';
}

function requireAuth() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/login.php');
        exit();
    }
    
    // Check software license (skip for license page)
    $request_uri = $_SERVER['REQUEST_URI'] ?? '';
    $page = isset($_GET['page']) ? sanitize($_GET['page']) : '';
    if ($page !== 'license' && strpos($request_uri, 'login.php') === false) {
        $license = checkSoftwareLicense();
        if (!$license['active']) {
            requireLicense();
        }
    }
}

function requireAdmin() {
    requireAuth();
    if (!isAdmin()) {
        if (isTeacher()) header('Location: ' . BASE_URL . '/teacher/');
        else header('Location: ' . BASE_URL . '/login.php');   
        exit();
    }
}

function requireTeacher() {
    requireAuth();
    if (!isTeacher()) {
        if (isAdmin()) header('Location: ' . BASE_URL . '/admin/');
        else header('Location: ' . BASE_URL . '/login.php');
        exit();
    }
}

function isStudent() {
    return isLoggedIn() && $_SESSION['user_role'] === 'student';
}

function requireStudent() {
    requireAuth();
    if (!isStudent()) {
        if (isTeacher()) header('Location: ' . BASE_URL . '/teacher/');
        else header('Location: ' . BASE_URL . '/login.php');
        exit();
    }
}

// Get student's enrolled class
function getStudentClass($student_id) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT c.* FROM classes c 
        JOIN student_enrollments e ON c.id = e.class_id 
        WHERE e.student_id = ? AND e.academic_year = '2026-2027'
        LIMIT 1
    ");
    $stmt->execute([$student_id]);
    return $stmt->fetch();
}

function getStudentClasses($student_id) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT DISTINCT c.* FROM classes c
        JOIN student_enrollments e ON c.id = e.class_id
        WHERE e.student_id = ?
        ORDER BY c.class_name
    ");
    $stmt->execute([$student_id]);
    return $stmt->fetchAll();
}

// Get attendance stats for a student
function getStudentAttendanceStats($student_id, $class_id) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
        FROM attendance 
        WHERE student_id = ? AND class_id = ?
    ");
    $stmt->execute([$student_id, $class_id]);
    return $stmt->fetch();
}

function redirect($url) {
    header('Location: ' . $url);
    exit();
}

function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB'];
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    return round($bytes, $precision) . ' ' . $units[$i];
}

function logActivity($user_id, $activity, $page) {
    global $pdo;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, activity, page, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $activity, $page, $ip]);
    } catch (PDOException $e) {
        // Silently fail if DB connection is down to prevent fatal errors
    }
}

function getClientIP() {
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function getTeacherAssignedClasses($teacher_id) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT DISTINCT c.id, c.class_name
        FROM teacher_classes tc
        JOIN classes c ON tc.class_id = c.id
        WHERE tc.teacher_id = ?
        ORDER BY c.class_name
    ");
    $stmt->execute([$teacher_id]);
    return $stmt->fetchAll();
}

function getTeacherAssignedSubjects($teacher_id, $class_id = 0, $board_id = null) {
    global $pdo;
    $query = "
        SELECT DISTINCT s.id, s.subject_name, tc.class_id, tc.board_id
        FROM teacher_classes tc
        JOIN subjects s ON tc.subject_id = s.id
        WHERE tc.teacher_id = ?
    ";
    $params = [$teacher_id];
    if ($class_id) {
        $query .= " AND tc.class_id = ?";
        $params[] = $class_id;
    }
    if ($board_id !== null && $board_id !== '') {
        $board_id = (int)$board_id;
        if ($board_id > 0) {
            $query .= " AND tc.board_id = ?";
            $params[] = $board_id;
        } else {
            $query .= " AND (tc.board_id IS NULL OR tc.board_id = 0)";
        }
    }
    $query .= " ORDER BY s.subject_name";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getTeacherAssignedBoards($teacher_id) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT DISTINCT b.id, b.board_name, b.board_code
        FROM teacher_classes tc
        JOIN educational_boards b ON tc.board_id = b.id
        WHERE tc.teacher_id = ?
        ORDER BY b.board_name
    ");
    $stmt->execute([$teacher_id]);
    return $stmt->fetchAll();
}

function teacherHasClassAccess($teacher_id, $class_id, $board_id = null) {
    global $pdo;
    $query = "SELECT COUNT(*) as cnt FROM teacher_classes WHERE teacher_id = ? AND class_id = ?";
    $params = [$teacher_id, $class_id];

    if ($board_id !== null && $board_id !== '') {
        $board_id = (int)$board_id;
        if ($board_id > 0) {
            $query .= " AND board_id = ?";
            $params[] = $board_id;
        } else {
            $query .= " AND (board_id IS NULL OR board_id = 0)";
        }
    }

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetch()['cnt'] > 0;
}

function teacherHasSubjectAccess($teacher_id, $class_id, $subject_id, $board_id = null) {
    global $pdo;
    $query = "SELECT COUNT(*) as cnt FROM teacher_classes WHERE teacher_id = ? AND class_id = ? AND subject_id = ?";
    $params = [$teacher_id, $class_id, $subject_id];

    if ($board_id !== null && $board_id !== '') {
        $board_id = (int)$board_id;
        if ($board_id > 0) {
            $query .= " AND board_id = ?";
            $params[] = $board_id;
        } else {
            $query .= " AND (board_id IS NULL OR board_id = 0)";
        }
    }

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetch()['cnt'] > 0;
}

function databaseTableHasColumn($table, $column) {
    global $pdo;
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        return false;
    }
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return (bool)$stmt->fetch();
}

function resolveSubjectRecord($class_id, $subject_name, $subject_id = 0) {
    global $pdo;
    $class_id = (int)$class_id;
    $subject_id = (int)$subject_id;
    $subject_name = trim((string)$subject_name);

    if ($subject_id) {
        if (databaseTableHasColumn('subjects', 'class_id')) {
            $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE id = ? AND class_id = ? ORDER BY id LIMIT 1");
            $stmt->execute([$subject_id, $class_id]);
        } else {
            $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE id = ? ORDER BY id LIMIT 1");
            $stmt->execute([$subject_id]);
        }
        $subject = $stmt->fetch();
        if ($subject) {
            return ['id' => (int)$subject['id'], 'subject_name' => $subject['subject_name']];
        }
    }

    if ($subject_name === '') {
        return ['id' => 0, 'subject_name' => ''];
    }

    $subject_base = trim(preg_replace('/\s*\([^)]*\)$/', '', $subject_name));
    if (databaseTableHasColumn('subjects', 'class_id')) {
        $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE class_id = ? AND (LOWER(subject_name) = LOWER(?) OR LOWER(subject_name) = LOWER(?)) ORDER BY id LIMIT 1");
        $stmt->execute([$class_id, $subject_name, $subject_base]);
    } else {
        $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE LOWER(subject_name) = LOWER(?) OR LOWER(subject_name) = LOWER(?) ORDER BY id LIMIT 1");
        $stmt->execute([$subject_name, $subject_base]);
    }
    $subject = $stmt->fetch();
    return $subject ? ['id' => (int)$subject['id'], 'subject_name' => $subject['subject_name']] : ['id' => 0, 'subject_name' => ''];
}

function getTeacherDefaultClass($teacher_id) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT c.id, c.class_name
        FROM teacher_classes tc
        JOIN classes c ON tc.class_id = c.id
        WHERE tc.teacher_id = ?
        ORDER BY tc.is_class_teacher DESC, tc.created_at ASC
        LIMIT 1
    ");
    $stmt->execute([$teacher_id]);
    return $stmt->fetch();
}

// Flash message helper
function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// CSRF Token
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Software license/activation check
function checkSoftwareLicense() {
    global $pdo;
    try {
        // Check if table exists first
        $stmt = $pdo->query("SHOW TABLES LIKE 'software_license'");
        if (!$stmt->fetch()) {
            return ['active' => false, 'message' => 'License system not initialized. Please run database setup.'];
        }

        $stmt = $pdo->query("SELECT * FROM software_license WHERE id = 1 LIMIT 1");
        $license = $stmt->fetch();
        if (!$license) {
            return ['active' => false, 'message' => 'License not found. Please activate the software.'];
        }

        if ($license['status'] === 'inactive') {
            return ['active' => false, 'message' => 'Software is deactivated. Please contact administrator.'];
        }

        if ($license['status'] === 'expired' || ($license['expires_at'] && strtotime($license['expires_at']) < time())) {
            return ['active' => false, 'message' => 'License expired on ' . date('M d, Y', strtotime($license['expires_at'])) . '. Please renew.'];
        }

        $remaining = null;
        if ($license['expires_at']) {
            $remaining = ceil((strtotime($license['expires_at']) - time()) / (60 * 60 * 24));
        }

        return [
            'active' => true,
            'plan' => $license['plan_type'],
            'expires_at' => $license['expires_at'],
            'remaining_days' => $remaining,
            'activated_at' => $license['activated_at'],
            'message' => 'Active'
        ];
    } catch (PDOException $e) {
        // If table doesn't exist or other DB error, allow access but log
        error_log("License check error: " . $e->getMessage());
        return ['active' => true, 'message' => 'License check skipped'];
    }
}

function requireLicense() {
    $license = checkSoftwareLicense();
    if (!$license['active']) {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Software Inactive - KK Guru</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
            <style>
                body { background: #f8f9fa; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
                .license-card { max-width: 480px; width: 92%; }
            </style>
        </head>
        <body>
            <div class="card license-card shadow-lg border-0">
                <div class="card-body text-center p-5">
                    <i class="bi bi-shield-exclamation display-1 text-warning mb-3"></i>
                    <h3 class="text-warning mb-3">Software Inactive</h3>
                    <p class="text-muted mb-4"><?php echo sanitize($license['message']); ?></p>
                    <?php if (isAdmin()): ?>
                    <a href="admin/index.php?page=license" class="btn btn-primary">
                        <i class="bi bi-gear me-2"></i>Go to Activation
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit();
    }
}
