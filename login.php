<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'config/database.php';

$error = '';
$success = '';

if (isLoggedIn()) {
    if (isAdmin()) redirect('admin/index.php');
    elseif (isTeacher()) redirect('teacher/select_session.php');
    elseif (isStudent()) redirect('student/content.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = sanitize($_POST['role'] ?? '');
    $remember = isset($_POST['remember']);

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Verify role matches if specified
            if (!empty($role) && $user['role'] !== $role) {
                $error = 'Invalid role selected for this account';
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['last_activity'] = time();
                $_SESSION['created'] = time();

                // Log login
                $stmt = $pdo->prepare("INSERT INTO login_logs (user_id, login_time, ip_address, user_agent) VALUES (?, NOW(), ?, ?)");
                $stmt->execute([$user['id'], getClientIP(), $_SERVER['HTTP_USER_AGENT'] ?? '']);
                logActivity($user['id'], 'User logged in', 'login.php');

                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    setcookie('remember_token', $token, time() + (86400 * 30), '/', '', false, true);
                    setcookie('remember_user', base64_encode($user['id'] . ':' . $user['email']), time() + (86400 * 30), '/');
                    
                    $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                    $stmt->execute([password_hash($token, PASSWORD_DEFAULT), $user['id']]);
                }

                if ($user['role'] === 'admin') redirect('admin/index.php');
                elseif ($user['role'] === 'teacher') redirect('teacher/select_session.php');
                elseif ($user['role'] === 'student') redirect('student/content.php');
            }
        } else {
            $error = 'Invalid email or password';
        }
    }
}

// Auto-login from QR or IP
$auto_login = false;
$lan_ip = getClientIP();
if (isset($_GET['qrauth'])) {
    // QR code authentication - token based
    $qr_token = sanitize($_GET['qrauth']);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE remember_token IS NOT NULL AND id IN (SELECT user_id FROM login_logs WHERE ip_address = ? ORDER BY login_time DESC LIMIT 1)");
    $stmt->execute([$lan_ip]);
    // Simplified QR auto-login
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>KK Guru - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-md-6 col-lg-4">
                <div class="card shadow-lg border-0">
                    <div class="card-body p-4">
<div class="text-center mb-4">
                            <div class="bg-primary text-white d-inline-flex align-items-center justify-content-center rounded-3 mb-3" style="width:72px;height:72px;">
                                <i class="bi bi-mortarboard display-5"></i>
                            </div>
                            <h3 class="fw-bold mb-0">KK Guru</h3>
                            <p class="text-muted small mb-1">Smart Learning Management System</p>
                            <p class="text-muted small mb-0">Sign in to your account</p>
                        </div>

                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show py-2">
                                <i class="bi bi-exclamation-circle me-1"></i> <?php echo $error; ?>
                                <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show py-2">
                                <?php echo $success; ?>
                                <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="login.php">
                            <div class="mb-4">
                                <label class="form-label small fw-semibold text-muted">I am a <span class="text-danger">*</span></label>
                                <div class="d-flex gap-2" role="group">
                                    <input type="radio" class="btn-check" name="role" id="roleAdmin" value="admin" autocomplete="off" required>
                                    <label class="btn btn-outline-primary flex-fill" for="roleAdmin">
                                        <i class="bi bi-shield-check d-block mb-1"></i>
                                        <small>Admin</small>
                                    </label>
                                    <input type="radio" class="btn-check" name="role" id="roleTeacher" value="teacher" autocomplete="off" required>
                                    <label class="btn btn-outline-primary flex-fill" for="roleTeacher">
                                        <i class="bi bi-person-workspace d-block mb-1"></i>
                                        <small>Teacher</small>
                                    </label>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">Email Address</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email" required
                                           placeholder="admin@school.local"
                                           value="<?php echo isset($_COOKIE['remember_user']) ? explode(':', base64_decode($_COOKIE['remember_user']))[1] ?? '' : ''; ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label small fw-semibold">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" required placeholder="Enter password">
                                </div>
                            </div>

                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                                <label class="form-check-label small" for="remember">Remember me</label>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 mb-3 py-2">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                            </button>
                        </form>

                        <hr class="my-3">

                        <div class="text-center">
                            <p class="small text-muted mb-2">Quick LAN Access</p>
                            <div class="d-flex justify-content-center gap-2">
                                <span class="badge bg-light text-dark border px-3 py-2">
                                    <i class="bi bi-hdd-network me-1"></i> <?php echo getClientIP(); ?>
                                </span>
                            </div>

                        <div class="text-center mt-3">
                            <small class="text-muted">
                                Admin: admin@school.local / admin123<br>
                                Teacher: teacher@school.local / teacher123
                            </small>
                        </div>

                        <hr class="my-3">

                        <div class="text-center">
                            <small class="text-muted d-block">KK Guru &copy; <?php echo date('Y'); ?></small>
                            <small class="text-muted">Designed &amp; Developed by <strong>Kumud Sisodia</strong></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Role-selector visual feedback
    document.querySelectorAll('.btn-check').forEach(radio => {
        radio.addEventListener('change', function() {
            document.querySelectorAll('.btn-check + label').forEach(l => l.classList.remove('active'));
            if (this.checked) {
                document.querySelector(`label[for="${this.id}"]`).classList.add('active');
            }
        });
    });
    </script>
</body>
</html>
