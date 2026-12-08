<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';
$error = '';

// Add/Edit/Delete Class
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_class'])) {
        $class_name = sanitize($_POST['class_name']);
        if (!empty($class_name)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO classes (class_name) VALUES (?)");
                $stmt->execute([$class_name]);
                $message = 'Class added successfully!';
                logActivity($_SESSION['user_id'], "Added class: $class_name", 'admin/classes.php');
            } catch (PDOException $e) {
                $error = 'Class already exists!';
            }
        }
    } elseif (isset($_POST['delete_class'])) {
        $id = (int)$_POST['class_id'];
        $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Class deleted successfully!';
        logActivity($_SESSION['user_id'], "Deleted class ID: $id", 'admin/classes.php');
    }
}

// Get all classes
$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-building"></i> Manage Classes</h2>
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
                <h5 class="mb-0">Add New Class</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Class Name</label>
                        <input type="text" class="form-control form-control-lg" name="class_name" 
                               placeholder="e.g., Class 11" required>
                    </div>
                    <button type="submit" name="add_class" class="btn btn-primary w-100">
                        <i class="bi bi-plus-circle"></i> Add Class
                    </button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">All Classes (<?php echo count($classes); ?>)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Class Name</th>
                                <th>Subjects</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classes as $class): ?>
                                <?php
                                if (databaseTableHasColumn('subjects', 'class_id')) {
                                    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM subjects WHERE class_id = ?");
                                    $stmt->execute([$class['id']]);
                                } else {
                                    $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM subjects");
                                }
                                $subject_count = $stmt->fetch()['cnt'];
                                ?>
                                <tr>
                                    <td><?php echo $class['id']; ?></td>
                                    <td><strong><?php echo sanitize($class['class_name']); ?></strong></td>
                                    <td><?php echo $subject_count; ?> subjects</td>
                                    <td>
                                        <form method="POST" style="display: inline;" 
                                              onsubmit="return confirm('Delete this class? All related data will be removed.')">
                                            <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">
                                            <button type="submit" name="delete_class" class="btn btn-danger btn-sm">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($classes)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No classes found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
