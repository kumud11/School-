<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';
$error = '';

// Handle Teacher operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_teacher'])) {
        $name = sanitize($_POST['name']);
        $email = sanitize($_POST['email']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];

        if (empty($name) || empty($email) || empty($password)) {
            $error = 'All fields are required';
        } elseif ($password !== $confirm_password) {
            $error = 'Passwords do not match';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'teacher')");
                $stmt->execute([$name, $email, $hashed_password]);
                $message = 'Teacher added successfully!';
                logActivity($_SESSION['user_id'], "Added teacher: $name", 'admin/users.php');
            } catch (PDOException $e) {
                $error = 'Email already exists!';
            }
        }
    } elseif (isset($_POST['add_student'])) {
        $name = sanitize($_POST['name']);
        $email = sanitize($_POST['email']);
        $student_id = sanitize($_POST['student_id']);
        $class_id = (int)$_POST['class_id'];
        $password = $_POST['password'] ?? 'student123';

        if (empty($name) || empty($email) || empty($student_id) || !$class_id) {
            $error = 'All fields are required';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, student_id) VALUES (?, ?, ?, 'student', ?)");
                $stmt->execute([$name, $email, $hashed_password, $student_id]);
                $user_id = $pdo->lastInsertId();
                
                $stmt = $pdo->prepare("INSERT INTO student_enrollments (student_id, class_id, academic_year) VALUES (?, ?, '2026-2027')");
                $stmt->execute([$user_id, $class_id]);
                
                $message = 'Student added successfully!';
                logActivity($_SESSION['user_id'], "Added student: $name", 'admin/users.php');
            } catch (PDOException $e) {
                $error = 'Email or Student ID already exists!';
            }
        }
} elseif (isset($_POST['edit_teacher'])) {
        $id = (int)$_POST['user_id'];
        $name = sanitize($_POST['name']);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $password = $_POST['password'] ?? '';

        if (empty($name) || empty($email)) {
            $error = 'Name and email are required';
        } else {
            try {
                if (!empty($password)) {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, password = ? WHERE id = ? AND role = 'teacher'");
                    $stmt->execute([$name, $email, $hashed, $id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ? WHERE id = ? AND role = 'teacher'");
                    $stmt->execute([$name, $email, $id]);
                }
                $message = 'Teacher updated successfully!';
                logActivity($_SESSION['user_id'], "Updated teacher: $name", 'admin/users.php');
            } catch (PDOException $e) {
                $error = 'Email already exists!';
            }
        }
    } elseif (isset($_POST['edit_student'])) {
        $id = (int)$_POST['user_id'];
        $name = sanitize($_POST['name']);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $student_id = strtoupper(sanitize($_POST['student_id']));
        $class_id = (int)($_POST['class_id'] ?? 0);
        $password = $_POST['password'] ?? '';

        if (empty($name) || empty($email)) {
            $error = 'Name and email are required';
        } else {
            try {
                if (!empty($password)) {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, password = ?, student_id = ? WHERE id = ? AND role = 'student'");
                    $stmt->execute([$name, $email, $hashed, $student_id ?: null, $id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, student_id = ? WHERE id = ? AND role = 'student'");
                    $stmt->execute([$name, $email, $student_id ?: null, $id]);
                }
                if ($class_id) {
                    $stmt = $pdo->prepare("UPDATE student_enrollments SET class_id = ? WHERE student_id = ? AND academic_year = '2026-2027'");
                    $stmt->execute([$class_id, $id]);
                }
                $message = 'Student updated successfully!';
                logActivity($_SESSION['user_id'], "Updated student: $name", 'admin/users.php');
            } catch (PDOException $e) {
                $error = 'Email or Student ID already exists!';
            }
        }
    } elseif (isset($_POST['delete_user'])) {
        $id = (int)$_POST['user_id'];
        if ($id != $_SESSION['user_id']) {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'");
            $stmt->execute([$id]);
            $message = 'User deleted successfully!';
        }
    } elseif (isset($_POST['assign_teacher_class'])) {
        $teacher_id = (int)$_POST['teacher_id'];
        $class_id = (int)$_POST['class_id'];
        $subject_id = (int)$_POST['subject_id'];
        $board_id = (int)($_POST['board_id'] ?? 0);
        $is_class_teacher = isset($_POST['is_class_teacher']) ? 1 : 0;

        if ($teacher_id && $class_id && $subject_id) {
            $board_val = $board_id ?: null;
            $stmt = $pdo->prepare("
                INSERT INTO teacher_classes (teacher_id, class_id, subject_id, board_id, is_class_teacher)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE board_id = VALUES(board_id), is_class_teacher = VALUES(is_class_teacher)
            ");
            $stmt->execute([$teacher_id, $class_id, $subject_id, $board_val, $is_class_teacher]);
            $message = 'Teacher assignment updated!';
            logActivity($_SESSION['user_id'], "Assigned teacher #$teacher_id to class #$class_id subject #$subject_id", 'admin/users.php');
        }
    } elseif (isset($_POST['remove_teacher_class'])) {
        $teacher_id = (int)$_POST['teacher_id'];
        $class_id = (int)$_POST['class_id'];
        $subject_id = (int)$_POST['subject_id'];

        $stmt = $pdo->prepare("DELETE FROM teacher_classes WHERE teacher_id = ? AND class_id = ? AND subject_id = ?");
        $stmt->execute([$teacher_id, $class_id, $subject_id]);
        $message = 'Teacher assignment removed!';
        logActivity($_SESSION['user_id'], "Removed teacher #$teacher_id from class #$class_id subject #$subject_id", 'admin/users.php');
    } elseif (isset($_POST['reset_password'])) {
        $id = (int)$_POST['user_id'];
        $new_password = password_hash('password', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$new_password, $id]);
        $message = 'Password reset to: password';
    }
}

$stmt = $pdo->query("SELECT * FROM users WHERE role = 'teacher' ORDER BY name");
$teachers = $stmt->fetchAll();
$boards = $pdo->query("SELECT * FROM educational_boards ORDER BY board_name")->fetchAll();

$stmt = $pdo->query("SELECT u.*, 
        GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR ', ') as classes,
        MAX(e.academic_year) as academic_year,
        MAX(e.class_id) as enrolled_class_id
    FROM users u 
    LEFT JOIN student_enrollments e ON u.id = e.student_id AND e.academic_year = '2026-2027'
    LEFT JOIN classes c ON e.class_id = c.id
    WHERE u.role = 'student'
    GROUP BY u.id
    ORDER BY u.name");
$students = $stmt->fetchAll();

$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();

$stmt = $pdo->query("SELECT * FROM subjects ORDER BY subject_name");
$subjects = $stmt->fetchAll();

$stmt = $pdo->query("SELECT * FROM educational_boards ORDER BY id");
$boards = $stmt->fetchAll();

$teacher_assignments = [];
$stmt = $pdo->query("
    SELECT tc.*, c.class_name, s.subject_name, b.board_name
    FROM teacher_classes tc
    JOIN classes c ON tc.class_id = c.id
    JOIN subjects s ON tc.subject_id = s.id
    LEFT JOIN educational_boards b ON tc.board_id = b.id
    ORDER BY tc.teacher_id, c.class_name, s.subject_name
");
while ($row = $stmt->fetch()) {
    $teacher_assignments[$row['teacher_id']][] = $row;
}
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-people"></i> Manage Users</h2>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show"><?php echo $error; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<ul class="nav nav-tabs mb-4" id="userTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#teachers">Teachers (<?php echo count($teachers); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#students">Students (<?php echo count($students); ?>)</a></li>
</ul>

<div class="tab-content">
    <!-- Teachers Tab -->
    <div class="tab-pane fade show active" id="teachers">
        <div class="row">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white"><h5 class="mb-0">Add New Teacher</h5></div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" name="name" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" class="form-control" name="password" required minlength="6">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Confirm Password</label>
                                <input type="password" class="form-control" name="confirm_password" required>
                            </div>
                            <button type="submit" name="add_teacher" class="btn btn-primary w-100"><i class="bi bi-person-plus"></i> Add Teacher</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white"><h5 class="mb-0">Teachers</h5></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                                <table class="table table-hover mb-0 modern-table">
                                    <thead><tr><th>Name</th><th>Email</th><th>Joined</th><th>Assignments</th><th>Actions</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($teachers as $t): ?>
                                        <tr>
                                            <td><strong><?php echo sanitize($t['name']); ?></strong></td>
                                            <td><?php echo sanitize($t['email']); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($t['created_at'])); ?></td>
                                            <td>
                                                <?php
                                                $assigns = $teacher_assignments[$t['id']] ?? [];
                                                foreach ($assigns as $a):
                                                ?>
                                                <span class="badge bg-primary me-1 mb-1">
                                                    <?php echo sanitize($a['class_name']); ?> - <?php echo sanitize($a['subject_name']); ?>
                                                    <?php if ($a['board_name']): ?>(<?php echo sanitize($a['board_name']); ?>)<?php endif; ?>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Remove this assignment?')">
                                                        <input type="hidden" name="teacher_id" value="<?php echo $t['id']; ?>">
                                                        <input type="hidden" name="class_id" value="<?php echo $a['class_id']; ?>">
                                                        <input type="hidden" name="subject_id" value="<?php echo $a['subject_id']; ?>">
                                                        <button type="submit" name="remove_teacher_class" class="btn btn-xs btn-link text-white p-0 ms-1">&times;</button>
                                                    </form>
                                                </span>
                                                <?php endforeach; ?>
                                                <?php if (empty($assigns)): ?><span class="text-muted small">No assignments</span><?php endif; ?>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-success" title="Assign Class"
                                                    onclick="openAssignTeacher(<?php echo $t['id']; ?>, '<?php echo addslashes($t['name']); ?>')">
                                                    <i class="bi bi-building-add"></i>
                                                </button>
                                                <button type="button" class="btn btn-primary btn-sm" title="Edit"
                                                    onclick="openEditTeacher(<?php echo $t['id']; ?>, '<?php echo addslashes($t['name']); ?>', '<?php echo addslashes($t['email']); ?>')">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="user_id" value="<?php echo $t['id']; ?>">
                                                    <button type="submit" name="reset_password" class="btn btn-warning btn-sm" title="Reset Password"><i class="bi bi-key"></i></button>
                                                    <button type="submit" name="delete_user" class="btn btn-danger btn-sm" onclick="return confirm('Delete?')"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if (empty($teachers)): ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">No teachers</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Students Tab -->
    <div class="tab-pane fade" id="students">
        <div class="row">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white"><h5 class="mb-0">Add New Student</h5></div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" name="name" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Student ID</label>
                                <input type="text" class="form-control" name="student_id" required placeholder="e.g., STU001">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Class</label>
                                <select class="form-select" name="class_id" required>
                                    <option value="">Select Class</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password <small class="text-muted">(default: student123)</small></label>
                                <input type="password" class="form-control" name="password" value="student123">
                            </div>
                            <button type="submit" name="add_student" class="btn btn-primary w-100"><i class="bi bi-person-plus"></i> Add Student</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white"><h5 class="mb-0">Students</h5></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 modern-table">
                                <thead><tr><th>Name</th><th>Email</th><th>Student ID</th><th>Class</th><th>Year</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php foreach ($students as $s): ?>
                                    <tr>
                                        <td><strong><?php echo sanitize($s['name']); ?></strong></td>
                                        <td><?php echo sanitize($s['email']); ?></td>
                                        <td><?php echo sanitize($s['student_id'] ?? 'N/A'); ?></td>
<td><?php echo sanitize($s['classes'] ?? 'Not enrolled'); ?></td>
                                        <td><?php echo sanitize($s['academic_year'] ?? '-'); ?></td>
<td>
                                            <button type="button" class="btn btn-primary btn-sm" title="Edit"
                                                onclick="openEditStudent(<?php echo $s['id']; ?>, '<?php echo addslashes($s['name']); ?>', '<?php echo addslashes($s['email']); ?>', '<?php echo addslashes($s['student_id'] ?? ''); ?>', <?php echo (int)($s['enrolled_class_id'] ?? 0); ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="user_id" value="<?php echo $s['id']; ?>">
                                                <button type="submit" name="reset_password" class="btn btn-warning btn-sm" title="Reset Password"><i class="bi bi-key"></i></button>
                                                <button type="submit" name="delete_user" class="btn btn-danger btn-sm" onclick="return confirm('Delete?')"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($students)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No students</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Teacher Modal -->
<div class="modal fade" id="editTeacherModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-gear me-2"></i>Edit Teacher</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="user_id" id="editTeacherId">
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" class="form-control" name="name" id="editTeacherName" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" id="editTeacherEmail" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password <small class="text-muted">(leave blank to keep current)</small></label>
                        <input type="password" class="form-control" name="password" placeholder="Enter new password">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_teacher" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-gear me-2"></i>Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="user_id" id="editStudentId">
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" class="form-control" name="name" id="editStudentName" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" id="editStudentEmail" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Student ID</label>
                        <input type="text" class="form-control" name="student_id" id="editStudentIdNum" placeholder="e.g., STU001">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Class</label>
                        <select class="form-select" name="class_id" id="editStudentClass">
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password <small class="text-muted">(leave blank to keep current)</small></label>
                        <input type="password" class="form-control" name="password" placeholder="Enter new password">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_student" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Assign Teacher Modal -->
<div class="modal fade" id="assignTeacherModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-building-add me-2"></i>Assign Class & Subject</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="teacher_id" id="assignTeacherId">
                    <p class="small text-muted mb-3">Assigning for: <strong id="assignTeacherName"></strong></p>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Class <span class="text-danger">*</span></label>
                            <select class="form-select" name="class_id" id="assignClass" required onchange="loadAssignSubjects(this.value)">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $c): ?>
                                <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['class_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Subject <span class="text-danger">*</span></label>
                            <select class="form-select" name="subject_id" id="assignSubject" required>
                                <option value="">First select class</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Board</label>
                            <select class="form-select" name="board_id" id="assignBoard">
                                <option value="0">General</option>
                                <?php foreach ($boards as $b): ?>
                                <option value="<?php echo $b['id']; ?>"><?php echo sanitize($b['board_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check mt-4">
                                <input class="form-check-input" type="checkbox" name="is_class_teacher" id="assignClassTeacher" value="1">
                                <label class="form-check-label" for="assignClassTeacher">
                                    Class Teacher (Primary)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="assign_teacher_class" class="btn btn-success"><i class="bi bi-check-lg"></i> Assign</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Activate tab from URL hash
const hash = window.location.hash;
if (hash) {
    document.querySelectorAll('.nav-link').forEach(el => {
        el.classList.toggle('active', el.getAttribute('href') === hash);
    });
    document.querySelectorAll('.tab-pane').forEach(el => {
        el.classList.toggle('show', el.id === hash.substring(1));
        el.classList.toggle('active', el.id === hash.substring(1));
    });
}

// Open Edit Teacher Modal
function openEditTeacher(id, name, email) {
    document.getElementById('editTeacherId').value = id;
    document.getElementById('editTeacherName').value = name;
    document.getElementById('editTeacherEmail').value = email;
    new bootstrap.Modal(document.getElementById('editTeacherModal')).show();
}

// Open Edit Student Modal
function openEditStudent(id, name, email, studentId, classId) {
    document.getElementById('editStudentId').value = id;
    document.getElementById('editStudentName').value = name;
    document.getElementById('editStudentEmail').value = email;
    document.getElementById('editStudentIdNum').value = studentId || '';
    document.getElementById('editStudentClass').value = classId || '';
    new bootstrap.Modal(document.getElementById('editStudentModal')).show();
}

function openAssignTeacher(id, name) {
    document.getElementById('assignTeacherId').value = id;
    document.getElementById('assignTeacherName').textContent = name;
    document.getElementById('assignClass').value = '';
    document.getElementById('assignSubject').innerHTML = '<option value="">First select class</option>';
    document.getElementById('assignClassTeacher').checked = false;
    new bootstrap.Modal(document.getElementById('assignTeacherModal')).show();
}

function loadAssignSubjects(classId) {
    const sel = document.getElementById('assignSubject');
    sel.innerHTML = '<option value="">Loading...</option>';
    const assignBoardEl = document.getElementById('assignBoard');
    const boardVal = assignBoardEl ? assignBoardEl.value : 0;
    fetch('../admin/get_subjects.php?class_id=' + classId + '&board_id=' + boardVal)
        .then(r => r.json())
        .then(data => {
            sel.innerHTML = '<option value="">Select Subject...</option>';
            data.forEach(s => {
                sel.innerHTML += '<option value="' + s.id + '">' + s.subject_name + '</option>';
            });
        })
        .catch(() => { sel.innerHTML = '<option value="">No subjects found</option>'; });
}
// Update subjects when board selection changes
const assignBoardEl2 = document.getElementById('assignBoard');
if (assignBoardEl2) {
    assignBoardEl2.addEventListener('change', function() {
        const classSelect = document.getElementById('assignClass');
        if (classSelect && classSelect.value) loadAssignSubjects(classSelect.value);
    });
}
</script>
