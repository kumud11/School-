<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

$filter_class = (int)($_GET['class'] ?? 0);
$filter_date = $_GET['date'] ?? date('Y-m-d');

$stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll();

$query = "
    SELECT a.*, u.name as student_name, u.student_id as sid, cl.class_name, s.subject_name 
    FROM attendance a
    JOIN users u ON a.student_id = u.id
    JOIN classes cl ON a.class_id = cl.id
    JOIN subjects s ON a.subject_id = s.id
    WHERE 1=1
";
$params = [];
if ($filter_class) {
    $query .= " AND a.class_id = ?";
    $params[] = $filter_class;
}
if ($filter_date) {
    $query .= " AND a.attendance_date = ?";
    $params[] = $filter_date;
}
$query .= " ORDER BY a.attendance_date DESC, cl.class_name, s.subject_name, u.name LIMIT 200";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll();

// Stats
$stats = [];
if ($filter_class) {
    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) as cnt FROM attendance WHERE class_id = ? AND attendance_date = ?
        GROUP BY status
    ");
    $stmt->execute([$filter_class, $filter_date]);
    $stats = $stmt->fetchAll();
}
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-calendar-check"></i> Attendance Records</h2>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <select class="form-select" onchange="window.location='?page=attendance&class='+this.value+'&date=<?php echo $filter_date; ?>'">
            <option value="">All Classes</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?php echo $c['id']; ?>" <?php echo $filter_class == $c['id'] ? 'selected':''; ?>><?php echo sanitize($c['class_name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <input type="date" class="form-control" value="<?php echo $filter_date; ?>" 
               onchange="window.location='?page=attendance&class=<?php echo $filter_class; ?>&date='+this.value">
    </div>

<?php if (!empty($stats)): ?>
<div class="row g-3 mb-4">
    <?php 
    $stat_map = ['present'=>'success', 'absent'=>'danger', 'late'=>'warning', 'excused'=>'info'];
    foreach ($stats as $s): 
    ?>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center">
                <h6 class="text-muted mb-1"><?php echo ucfirst($s['status']); ?></h6>
                <h3 class="fw-bold text-<?php echo $stat_map[$s['status']] ?? 'secondary'; ?> mb-0"><?php echo $s['cnt']; ?></h3>
            </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 modern-table">
                <thead><tr><th>Date</th><th>Student</th><th>ID</th><th>Class</th><th>Subject</th><th>Status</th><th>Marked By</th></tr></thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                    <tr>
                        <td><?php echo date('d M Y', strtotime($r['attendance_date'])); ?></td>
                        <td><strong><?php echo sanitize($r['student_name']); ?></strong></td>
                        <td><?php echo sanitize($r['sid'] ?? 'N/A'); ?></td>
                        <td><?php echo sanitize($r['class_name']); ?></td>
                        <td><?php echo sanitize($r['subject_name']); ?></td>
                        <td>
                            <span class="badge bg-<?php echo $r['status']=='present'?'success':($r['status']=='late'?'warning':($r['status']=='excused'?'info':'danger')); ?>">
                                <?php echo ucfirst($r['status']); ?>
                            </span>
                        </td>
                        <td><small class="text-muted">Teacher</small></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($records)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No attendance records found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
</div>
