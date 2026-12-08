<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);

if (!$active_class_id) {
    $error = 'Please select a class first from your session.';
}

// Add student
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $name = sanitize($_POST['name']);
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    $student_id = strtoupper(sanitize($_POST['student_id']));
    $class_id = $active_class_id;

    if (empty($name) || empty($email) || empty($password) || empty($class_id)) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Check unique email
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'A user with this email already exists.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, student_id) VALUES (?, ?, ?, 'student', ?)");
            $stmt->execute([$name, $email, $hashed, $student_id ?: null]);
            $new_user_id = $pdo->lastInsertId();

            // Enroll in active class
            $stmt = $pdo->prepare("INSERT INTO student_enrollments (student_id, class_id, academic_year) VALUES (?, ?, '2026-2027')");
            $stmt->execute([$new_user_id, $class_id]);

            $message = "Student '$name' added and enrolled successfully!";
            logActivity($_SESSION['user_id'], "Added student: $name", 'teacher/add_students.php');
            header('Location: add_students.php?added=1');
            exit();
        }
    }
}

// Delete student (only from active class)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_student'])) {
    $id = (int)$_POST['student_id'];
    $stmt = $pdo->prepare("DELETE u FROM users u JOIN student_enrollments e ON u.id=e.student_id WHERE u.id=? AND u.role='student' AND e.class_id=?");
    $stmt->execute([$id, $active_class_id]);
    if ($stmt->rowCount()) {
        $message = 'Student account deleted.';
        logActivity($_SESSION['user_id'], "Deleted student account #$id from class $active_class_id", 'teacher/add_students.php');
    } else {
        $error = 'Student not found in your active class.';
    }
    header('Location: add_students.php?deleted=' . ($stmt->rowCount() ? 1 : 0));
    exit();
}

// CSV Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_csv'])) {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== 0) {
        $error = 'Please select a CSV file to upload.';
    } else {
        $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
        if ($file === FALSE) {
            $error = 'Could not open uploaded file.';
        } else {
            $imported = 0;
            $skipped = 0;
            $errors_list = [];
            $line = 0;
            $default_password = sanitize($_POST['default_password'] ?? 'password123');
            if (empty($default_password)) $default_password = 'password123';
            
            // Read header
            $headers = fgetcsv($file);
            if ($headers === FALSE) {
                $error = 'Empty CSV file.';
            } else {
                // Normalize headers
                $headers = array_map(function($h) { return strtolower(trim($h)); }, $headers);
                $name_idx = array_search('name', $headers);
                $email_idx = array_search('email', $headers);
                $password_idx = array_search('password', $headers);
                $student_id_idx = array_search('student_id', $headers);
                $class_id_idx = array_search('class_id', $headers);
                $class_name_idx = array_search('class_name', $headers);
                
                if ($name_idx === FALSE || $email_idx === FALSE) {
                    $error = 'CSV must contain at least: name, email columns. Optional: password, student_id, class_id, class_name';
                } else {
                    while (($row = fgetcsv($file)) !== FALSE) {
                        $line++;
                        if (empty(array_filter($row))) continue;
                        
                        $name = sanitize($row[$name_idx] ?? '');
                        $email = filter_var($row[$email_idx] ?? '', FILTER_SANITIZE_EMAIL);
                        $password = $row[$password_idx] ?? $default_password;
                        $student_id = strtoupper(sanitize($row[$student_id_idx] ?? ''));
                        $class_id = 0;
                        
                        // Resolve class
                        if ($class_id_idx !== FALSE && !empty($row[$class_id_idx])) {
                            $class_id = (int)$row[$class_id_idx];
                        } elseif ($class_name_idx !== FALSE && !empty($row[$class_name_idx])) {
                            $class_name_search = sanitize($row[$class_name_idx]);
                            $stmt = $pdo->prepare("SELECT id FROM classes WHERE class_name = ?");
                            $stmt->execute([$class_name_search]);
                            $class_id = (int)$stmt->fetchColumn();
                        }
                        
                        if (empty($name) || empty($email)) {
                            $skipped++;
                            $errors_list[] = "Line $line: Missing name or email";
                            continue;
                        }
                        
                        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $skipped++;
                            $errors_list[] = "Line $line: Invalid email '$email'";
                            continue;
                        }
                        
                        // Check duplicate email
                        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                        $stmt->execute([$email]);
                        if ($stmt->fetch()) {
                            $skipped++;
                            $errors_list[] = "Line $line: Email '$email' already exists";
                            continue;
                        }
                        
                        // Insert student
                        $hashed = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, student_id) VALUES (?, ?, ?, 'student', ?)");
                        $stmt->execute([$name, $email, $hashed, $student_id ?: null]);
                        $new_user_id = $pdo->lastInsertId();
                        
                        // Enroll if class provided
                        if ($class_id) {
                            $stmt = $pdo->prepare("INSERT INTO student_enrollments (student_id, class_id, academic_year) VALUES (?, ?, '2026-2027')");
                            $stmt->execute([$new_user_id, $class_id]);
                        }
                        
                        $imported++;
                    }
                    fclose($file);
                    
                    $message = "CSV Import complete. Imported: $imported, Skipped: $skipped";
                    if (!empty($errors_list)) {
                        $message .= "<br><small class='text-muted'>Details: " . implode(', ', array_slice($errors_list, 0, 10)) . "</small>";
                    }
                    logActivity($_SESSION['user_id'], "Imported $imported students from CSV", 'teacher/add_students.php');
                }
            }
        }
    }
}

$added = isset($_GET['added']);
$deleted = isset($_GET['deleted']);

// List students for active class only
$stmt = $pdo->prepare("
    SELECT u.id, u.name, u.email, u.student_id, u.created_at,
        GROUP_CONCAT(c.class_name SEPARATOR ', ') as classes
    FROM users u
    LEFT JOIN student_enrollments e ON u.id = e.student_id
    LEFT JOIN classes c ON e.class_id = c.id
    WHERE u.role = 'student' AND e.class_id = ?
    GROUP BY u.id
    ORDER BY u.name
");
$stmt->execute([$active_class_id]);
$students = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Students - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:var(--sidebar-bg);">
        <div class="container-fluid">
<a class="navbar-brand" href="index.php"><i class="bi bi-mortarboard"></i> KK Guru <small class="opacity-75">Teacher</small></a>
            <span class="navbar-text"><i class="bi bi-person-plus"></i> Manage Students</span>
            <div class="ms-auto">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Dashboard</a>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <h2 class="mb-4"><i class="bi bi-person-plus me-2"></i>Add &amp; Manage Students</h2>

        <?php if ($added): ?>
        <div class="alert alert-success alert-dismissible fade show">Student added successfully!<button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($deleted): ?>
        <div class="alert alert-warning alert-dismissible fade show">Student account deleted.<button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Add Student Form -->
            <div class="col-lg-4">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-person-plus me-2"></i>Add New Student</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Student Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="password" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Student ID</label>
                                <input type="text" class="form-control" name="student_id" placeholder="e.g., STU123">
                            </div>
                            <button type="submit" name="add_student" class="btn btn-primary w-100">
                                <i class="bi bi-person-plus"></i> Add Student
                            </button>
                        </form>
                    </div>
                </div>

                <!-- CSV Import -->
                <div class="muse-card mt-4">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-file-earmark-spreadsheet me-2"></i>Import Students (CSV)</h5>
                    </div>
                    <div class="muse-card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label">Select CSV File</label>
                                <input type="file" class="form-control" name="csv_file" accept=".csv" required>
                                <div class="form-text">Max file size: 10MB</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Default Password (optional)</label>
                                <input type="text" class="form-control" name="default_password" placeholder="Leave blank to use: password123">
                                <div class="form-text">Used if CSV does not include a password column.</div>
                            </div>
                            <button type="submit" name="import_csv" class="btn btn-success w-100">
                                <i class="bi bi-upload"></i> Import CSV
                            </button>
                        </form>
                        <hr>
                        <h6 class="small fw-semibold">CSV Format</h6>
                        <p class="small text-muted mb-2">Required columns: <code>name</code>, <code>email</code><br>Optional: <code>password</code>, <code>student_id</code>, <code>class_id</code>, <code>class_name</code></p>
                        <a href="#" class="small text-primary" onclick="event.preventDefault(); alert('name,email,password,student_id,class_id\nJohn Doe,john@example.com,pass123,STU01,1\nJane Smith,jane@example.com,pass456,STU02,2');">
                            <i class="bi bi-info-circle"></i> Show sample format
                        </a>
                    </div>
                </div>
            </div>

            <!-- Student List -->
            <div class="col-lg-8">
                <div class="muse-card">
                    <div class="muse-card-header">
                        <h5><i class="bi bi-people me-2"></i>Students (<?php echo count($students); ?>)</h5>
                    </div>
                    <div class="muse-card-body p-0">
                        <div class="table-responsive">
                            <table class="modern-table mb-0">
                                <thead><tr><th>Name</th><th>Email</th><th>Student ID</th><th>Class</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($students as $s): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($s['name']); ?></strong></td>
                                        <td><?php echo sanitize($s['email']); ?></td>
                                        <td><?php echo sanitize($s['student_id'] ?? '—'); ?></td>
                                        <td><?php echo sanitize($s['classes'] ?? 'No class'); ?></td>
                                        <td>
                                            <a href="ai_detection.php?student=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-primary" title="Register Biometrics">
                                                <i class="bi bi-camera"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this student?')">
                                                <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>">
                                                <button type="submit" name="delete_student" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($students)): ?>
                                    <tr><td colspan="5" class="text-center py-5 text-muted">No students yet. Add your first student.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
