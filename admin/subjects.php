<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_subject'])) {
        $class_id = (int)$_POST['class_id'];
        $subject_name = sanitize($_POST['subject_name']);
        if (!empty($class_id) && !empty($subject_name)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO subjects (class_id, subject_name) VALUES (?, ?)");
                $stmt->execute([$class_id, $subject_name]);
                $message = 'Subject added successfully!';
                logActivity($_SESSION['user_id'], "Added subject: $subject_name", 'admin/subjects.php');
            } catch (PDOException $e) {
                $error = 'Subject already exists for this class!';
            }
        }
    } elseif (isset($_POST['delete_subject'])) {
        $id = (int)$_POST['subject_id'];
        $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Subject deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted subject ID: $id", 'admin/subjects.php');
    }
}

// Get classes for dropdown
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();

// Get subjects with class info
$stmt = $pdo->query("
    SELECT s.*, c.class_name 
    FROM subjects s 
    JOIN classes c ON s.class_id = c.id 
    ORDER BY c.class_name, s.subject_name
");
$subjects = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-book"></i> Manage Subjects</h2>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">Add New Subject</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Select Class</label>
                        <select class="form-select form-select-lg" name="class_id" required>
                            <option value="">Choose...</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['id']; ?>"><?php echo sanitize($class['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subject Name</label>
                        <input type="text" class="form-control form-control-lg" name="subject_name" 
                               placeholder="e.g., Mathematics" required>
                    </div>
                    <button type="submit" name="add_subject" class="btn btn-primary w-100">
                        <i class="bi bi-plus-circle"></i> Add Subject
                    </button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">All Subjects (<?php echo count($subjects); ?>)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Class</th>
                                <th>Subject</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $subject): ?>
                                <tr>
                                    <td><?php echo sanitize($subject['class_name']); ?></td>
                                    <td><strong><?php echo sanitize($subject['subject_name']); ?></strong></td>
                                    <td>
                                        <form method="POST" style="display: inline;" 
                                              onsubmit="return confirm('Delete this subject?')">
                                            <input type="hidden" name="subject_id" value="<?php echo $subject['id']; ?>">
                                            <button type="submit" name="delete_subject" class="btn btn-danger btn-sm">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($subjects)): ?>
                                <tr><td colspan="3" class="text-center text-muted py-4">No subjects found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
