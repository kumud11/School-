<?php
require_once '../config/database.php';
requireAuth();
requireTeacher();

$message = '';
$error = '';
$upload_results = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_upload_students'])) {
    if (!isset($_FILES['student_file']) || $_FILES['student_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please select a file to upload.';
    } else {
        $file = $_FILES['student_file'];
        $filename = $file['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (!in_array($ext, ['csv'])) {
            $error = 'Only CSV files are supported. Please upload a .csv file.';
        } else {
            $class_id = (int)$_POST['class_id'];
            $section = sanitize($_POST['section']);
            
            if (!$class_id || empty($section)) {
                $error = 'Please select a class and enter a section.';
            } else {
                $handle = fopen($file['tmp_name'], 'r');
                if ($handle !== FALSE) {
                    $row_count = 0;
                    $success_count = 0;
                    $error_count = 0;
                    
                    // Skip header row
                    $header = fgetcsv($handle);
                    
                    while (($data = fgetcsv($handle)) !== FALSE) {
                        $row_count++;
                        $name = isset($data[0]) ? sanitize($data[0]) : '';
                        $roll_number = isset($data[1]) ? strtoupper(sanitize($data[1])) : '';
                        $student_section = isset($data[2]) ? sanitize($data[2]) : $section;
                        
                        if (empty($name) || empty($roll_number)) {
                            $upload_results[] = ['status' => 'error', 'message' => "Row $row_count: Missing name or roll number"];
                            $error_count++;
                            continue;
                        }
                        
                        $email = strtolower($roll_number) . '@school.local';
                        $password = bin2hex(random_bytes(4));
                        
                        try {
                            $stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
                            $stmt->execute([$email]);
                            if ($stmt->fetch()) {
                                $upload_results[] = ['status' => 'error', 'message' => "Row $row_count: Roll number '$roll_number' already exists"];
                                $error_count++;
                                continue;
                            }
                            
                            $hashed = password_hash($password, PASSWORD_DEFAULT);
                            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, student_id) VALUES (?,?,?,'student',?)");
                            $stmt->execute([$name, $email, $hashed, $roll_number]);
                            $new_id = $pdo->lastInsertId();
                            
                            $stmt = $pdo->prepare("INSERT INTO student_enrollments (student_id, class_id, section, academic_year) VALUES (?,?,?,'2026-2027')");
                            $stmt->execute([$new_id, $class_id, $student_section]);
                            
                            $upload_results[] = ['status' => 'success', 'message' => "Row $row_count: '$name' added successfully (Roll: $roll_number, Password: $password)"];
                            $success_count++;
                        } catch (Exception $e) {
                            $upload_results[] = ['status' => 'error', 'message' => "Row $row_count: Database error - " . $e->getMessage()];
                            $error_count++;
                        }
                    }
                    fclose($handle);
                    
                    $message = "Upload complete. Success: $success_count, Errors: $error_count";
                } else {
                    $error = 'Could not open uploaded file.';
                }
            }
        }
    }
}

// Get classes for dropdown
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();

$active_class_id = (int)($_SESSION['teacher_session']['class_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Upload Students - KK Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .upload-area { border: 2px dashed #dee2e6; border-radius: 8px; padding: 40px; text-align: center; transition: all 0.3s; cursor: pointer; }
        .upload-area:hover { border-color: #0d6efd; background: #f8f9ff; }
        .upload-area.dragover { border-color: #0d6efd; background: #e7f1ff; }
    </style>
</head>
<body class="bg-light">
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card shadow">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="bi bi-upload me-2"></i>Bulk Upload Students</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-info"><?php echo sanitize($message); ?></div>
                        <?php endif; ?>
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo sanitize($error); ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label">Select Class <span class="text-danger">*</span></label>
                                <select class="form-select" name="class_id" required>
                                    <option value="">Choose Class</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?php echo $c['id']; ?>" <?php echo $c['id'] == $active_class_id ? 'selected' : ''; ?>>
                                            <?php echo sanitize($c['class_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Section <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="section" required placeholder="e.g., A, B, C">
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Upload CSV File <span class="text-danger">*</span></label>
                                <div class="upload-area" id="uploadArea">
                                    <i class="bi bi-file-earmark-csv display-4 text-primary mb-3"></i>
                                    <p class="mb-2">Drag & drop your CSV file here or click to browse</p>
                                    <p class="small text-muted mb-3">Format: Name, Roll Number, Section (optional)</p>
                                    <input type="file" name="student_file" id="studentFile" accept=".csv" class="d-none" required>
                                    <button type="button" class="btn btn-outline-primary" onclick="document.getElementById('studentFile').click()">
                                        <i class="bi bi-folder2-open me-1"></i>Choose File
                                    </button>
                                    <p class="mt-2 small text-muted" id="fileName"></p>
                                </div>
                            </div>
                            
                            <div class="d-flex gap-2">
                                <button type="submit" name="bulk_upload_students" class="btn btn-primary flex-grow-1">
                                    <i class="bi bi-upload me-1"></i>Upload Students
                                </button>
                                <a href="../teacher/index.php?tab=students" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                        
                        <div class="mt-4">
                            <h6>CSV Format Example:</h6>
                            <pre class="bg-light p-3 rounded small">Name,Roll Number,Section
John Doe,001,A
Jane Smith,002,A
Bob Johnson,003,B</pre>
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($upload_results)): ?>
                <div class="card shadow mt-4">
                    <div class="card-header">
                        <h5 class="mb-0">Upload Results</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Status</th><th>Details</th></tr></thead>
                                <tbody>
                                    <?php foreach ($upload_results as $result): ?>
                                    <tr>
                                        <td>
                                            <span class="badge bg-<?php echo $result['status'] === 'success' ? 'success' : 'danger'; ?>">
                                                <?php echo ucfirst($result['status']); ?>
                                            </span>
                                        </td>
                                        <td><small><?php echo sanitize($result['message']); ?></small></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('studentFile');
        const fileName = document.getElementById('fileName');
        
        uploadArea.addEventListener('click', () => fileInput.click());
        
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });
        
        uploadArea.addEventListener('dragleave', () => {
            uploadArea.classList.remove('dragover');
        });
        
        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                fileInput.files = files;
                fileName.textContent = files[0].name;
            }
        });
        
        fileInput.addEventListener('change', () => {
            if (fileInput.files.length > 0) {
                fileName.textContent = fileInput.files[0].name;
            }
        });
    </script>
</body>
</html>