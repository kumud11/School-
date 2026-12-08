<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$message = '';
$error = '';

$filter_class = (int)($_GET['class'] ?? 0);
$filter_board = (int)($_GET['board'] ?? 0);

// Handle edit chapter
$edit_chapter = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM chapters WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_chapter = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_chapter'])) {
        $subject_id = (int)$_POST['subject_id'];
        $chapter_name = sanitize($_POST['chapter_name']);
        $description = sanitize($_POST['description']);
        $order_index = (int)$_POST['order_index'];
        
        if (!empty($chapter_name) && $subject_id) {
            try {
                $stmt = $pdo->prepare("INSERT INTO chapters (subject_id, chapter_name, description, order_index) VALUES (?, ?, ?, ?)");
                $stmt->execute([$subject_id, $chapter_name, $description, $order_index]);
                $message = 'Chapter added successfully!';
                logActivity($_SESSION['user_id'], "Added chapter: $chapter_name", 'admin/chapters.php');
            } catch (PDOException $e) {
                $error = 'Chapter already exists for this subject!';
            }
        } else {
            $error = 'Please select a subject and enter a chapter name.';
        }
    } elseif (isset($_POST['update_chapter'])) {
        $id = (int)$_POST['chapter_id'];
        $subject_id = (int)$_POST['subject_id'];
        $chapter_name = sanitize($_POST['chapter_name']);
        $description = sanitize($_POST['description']);
        $order_index = (int)$_POST['order_index'];

        if (!empty($chapter_name) && $subject_id) {
            try {
                $stmt = $pdo->prepare("UPDATE chapters SET subject_id = ?, chapter_name = ?, description = ?, order_index = ? WHERE id = ?");
                $stmt->execute([$subject_id, $chapter_name, $description, $order_index, $id]);
                $message = 'Chapter updated successfully!';
                logActivity($_SESSION['user_id'], "Updated chapter: $chapter_name", 'admin/chapters.php');
            } catch (PDOException $e) {
                $error = 'Chapter already exists for this subject!';
            }
        } else {
            $error = 'Please select a subject and enter a chapter name.';
        }
    } elseif (isset($_POST['delete_chapter'])) {
        $id = (int)$_POST['chapter_id'];
        $stmt = $pdo->prepare("DELETE FROM chapters WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'Chapter deleted!';
        logActivity($_SESSION['user_id'], "Deleted chapter #$id", 'admin/chapters.php');
    }
}

$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();
$boards = $pdo->query("SELECT * FROM educational_boards ORDER BY board_name")->fetchAll();

$subjects = [];
if ($filter_class) {
    $subjects_query = "SELECT * FROM subjects WHERE class_id = ?";
    $params = [$filter_class];
    if ($filter_board > 0) {
        // Include general subjects (board_id IS NULL or 0) together with board-specific ones
        $subjects_query .= " AND (board_id = ? OR board_id IS NULL OR board_id = 0)";
        $params[] = $filter_board;
    }
    $subjects_query .= " ORDER BY subject_name";
    $stmt = $pdo->prepare($subjects_query);
    $stmt->execute($params);
    $subjects = $stmt->fetchAll();
}

$stmt = $pdo->query("
    SELECT ch.*, s.subject_name, c.class_name 
    FROM chapters ch 
    JOIN subjects s ON ch.subject_id = s.id 
    JOIN classes c ON s.class_id = c.id 
    ORDER BY c.class_name, s.subject_name, ch.order_index
");
$chapters = $stmt->fetchAll();

// Total chapter count
$total_chapters = count($chapters);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-1"><i class="bi bi-list-ul text-primary me-2"></i>Manage Chapters</h2>
        <small class="text-muted">Organize subjects into chapters for structured learning</small>
    </div>
    <a href="#addForm" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i> Add Chapter</a>
</div>

<?php if ($message): ?>
<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?php echo $message; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-circle me-2"></i><?php echo $error; ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<!-- Summary Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon info me-3"><i class="bi bi-list-ul"></i></div>
            <div>
                <div class="stat-label">Total Chapters</div>
                <div class="stat-value"><?php echo $total_chapters; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon primary me-3"><i class="bi bi-book"></i></div>
            <div>
                <div class="stat-label">Subjects</div>
                <div class="stat-value"><?php echo $pdo->query("SELECT COUNT(*) c FROM subjects")->fetch()['c']; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon success me-3"><i class="bi bi-building"></i></div>
            <div>
                <div class="stat-label">Classes</div>
                <div class="stat-value"><?php echo count($classes); ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon warning me-3"><i class="bi bi-file-earmark"></i></div>
            <div>
                <div class="stat-label">Content Items</div>
                <div class="stat-value"><?php echo $pdo->query("SELECT COUNT(*) c FROM content")->fetch()['c']; ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="muse-card mb-4">
    <div class="muse-card-body py-3">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="chapters">
            <div class="col-md-3">
                <label class="form-label small mb-1">Filter by Class</label>
                <select class="form-select form-select-sm" name="class" onchange="this.form.submit()">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $c): ?>
                    <option value="<?php echo $c['id']; ?>" <?php echo $filter_class == $c['id'] ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end gap-2">
                <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
                <?php if ($filter_class): ?>
                <a href="?page=chapters" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-circle me-1"></i>Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="row g-4">
    <!-- Add/Edit Form -->
    <div class="col-lg-4">
        <div class="muse-card" id="addForm">
            <div class="muse-card-header">
                <h5>
                    <?php if ($edit_chapter): ?>
                    <i class="bi bi-pencil-square text-primary me-2"></i>Edit Chapter
                    <?php else: ?>
                    <i class="bi bi-plus-circle text-primary me-2"></i>Add New Chapter
                    <?php endif; ?>
                </h5>
            </div>
            <div class="muse-card-body">
                <form method="POST">
                    <?php if ($edit_chapter): ?>
                    <input type="hidden" name="chapter_id" value="<?php echo $edit_chapter['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="mb-3">
                                            <label class="form-label">Board <span class="text-danger"></span></label>
                                            <select class="form-select" id="chBoard">
                                                <option value="0">General</option>
                                                <?php foreach ($boards as $b): ?>
                                                <option value="<?php echo $b['id']; ?>" <?php echo $filter_board == $b['id'] ? 'selected':''; ?>><?php echo sanitize($b['board_name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Class <span class="text-danger">*</span></label>
                        <select class="form-select" id="chClass" required>
                            <option value="">Select Class...</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo $filter_class == $c['id'] ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Select a class first to load its subjects.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subject <span class="text-danger">*</span></label>
                        <select class="form-select" name="subject_id" id="chSubject" required>
                            <option value="">Select Subject...</option>
                            <?php foreach ($subjects as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo $edit_chapter && $edit_chapter['subject_id'] == $s['id'] ? 'selected':''; ?>><?php echo sanitize($s['subject_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Chapter Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="chapter_name" required
                               value="<?php echo $edit_chapter ? sanitize($edit_chapter['chapter_name']) : ''; ?>" placeholder="e.g., Alphabet Basics">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Brief description of this chapter..."><?php echo $edit_chapter ? sanitize($edit_chapter['description']) : ''; ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Order Index</label>
                        <input type="number" class="form-control" name="order_index" min="1" value="<?php echo $edit_chapter ? $edit_chapter['order_index'] : 1; ?>">
                    </div>
                    <?php if ($edit_chapter): ?>
                    <div class="d-grid gap-2">
                        <button type="submit" name="update_chapter" class="btn btn-success"><i class="bi bi-check-lg me-1"></i> Update Chapter</button>
                        <a href="?page=chapters" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                    <?php else: ?>
                    <button type="submit" name="add_chapter" class="btn btn-primary w-100"><i class="bi bi-plus-circle me-1"></i> Add Chapter</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Chapters List -->
    <div class="col-lg-8">
        <div class="muse-card">
            <div class="muse-card-header">
                <h5><i class="bi bi-collection me-2"></i>Chapters (<?php echo $total_chapters; ?>)</h5>
                <span class="badge bg-light text-dark border"><?php echo $filter_class ? 'Filtered' : 'All'; ?></span>
            </div>
            <div class="muse-card-body p-0">
                <div class="table-responsive">
                    <table class="modern-table mb-0">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Chapter</th>
                                <th>Subject</th>
                                <th>Class</th>
                                <th>Content</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($chapters as $ch): ?>
                            <?php 
                            $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM content WHERE chapter_id = ?");
                            $stmt->execute([$ch['id']]);
                            $content_cnt = $stmt->fetch()['cnt'];
                            ?>
                            <tr>
                                <td><span class="badge bg-light text-dark border"><?php echo $ch['order_index']; ?></span></td>
                                <td>
                                    <strong><?php echo sanitize($ch['chapter_name']); ?></strong>
                                    <?php if ($ch['description']): ?>
                                    <small class="d-block text-muted"><?php echo sanitize(substr($ch['description'],0,50)); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><i class="bi bi-book text-primary me-1"></i><?php echo sanitize($ch['subject_name']); ?></td>
                                <td><?php echo sanitize($ch['class_name']); ?></td>
                                <td><span class="badge bg-primary"><?php echo $content_cnt; ?></span></td>
                                <td class="text-end">
                                    <a href="?page=chapters&edit=<?php echo $ch['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this chapter?')">
                                        <input type="hidden" name="chapter_id" value="<?php echo $ch['id']; ?>">
                                        <button type="submit" name="delete_chapter" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($chapters)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox display-4"></i>
                                    <p class="mt-2">No chapters found. Add your first chapter using the form.</p>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Load subjects when class is selected
document.getElementById('chClass')?.addEventListener('change', function() {
    const classId = this.value;
    const boardId = document.getElementById('chBoard') ? document.getElementById('chBoard').value : 0;
    const subjectSelect = document.getElementById('chSubject');
    if (!classId) {
        subjectSelect.innerHTML = '<option value="">Select Subject...</option>';
        return;
    }
    subjectSelect.innerHTML = '<option value="">Loading...</option>';
    fetch('get_subjects.php?class_id=' + classId + '&board_id=' + boardId)
        .then(r => r.json())
        .then(data => {
            subjectSelect.innerHTML = '<option value="">Select Subject...</option>';
            data.forEach(s => {
                subjectSelect.innerHTML += '<option value="' + s.id + '">' + s.subject_name + '</option>';
            });
        })
        .catch(() => {
            subjectSelect.innerHTML = '<option value="">Select Subject...</option>';
        });
});

// Update subjects when board changes
document.getElementById('chBoard')?.addEventListener('change', function() {
    const classSelect = document.getElementById('chClass');
    if (classSelect && classSelect.value) {
        classSelect.dispatchEvent(new Event('change'));
    }
});
</script>
