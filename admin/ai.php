<?php
require_once '../config/database.php';
requireAuth();
requireAdmin();

// Generate AI insights based on data
function generateAIInsights($pdo) {
    // Weak student detection (low attendance + low content access)
    $stmt = $pdo->query("
        SELECT u.id, u.name, u.email, c.class_name,
            COALESCE(SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END), 0) as present_count,
            COALESCE(COUNT(a.id), 0) as total_attendance,
            COALESCE(sp.content_access_count, 0) as content_accessed
        FROM users u
        JOIN student_enrollments e ON u.id = e.student_id
        JOIN classes c ON e.class_id = c.id
        LEFT JOIN attendance a ON u.id = a.student_id
        LEFT JOIN student_performance sp ON u.id = sp.student_id
        WHERE u.role = 'student'
        GROUP BY u.id, u.name, u.email, c.class_name, sp.content_access_count
        HAVING (COALESCE(SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END), 0) * 100.0 / NULLIF(COUNT(a.id), 0)) < 70
            OR COALESCE(sp.content_access_count, 0) < 5
        ORDER BY present_count ASC
        LIMIT 5
    ");
    $weak_students = $stmt->fetchAll();

    // Class performance trends
    $stmt = $pdo->query("
        SELECT c.class_name, s.subject_name,
            COUNT(a.id) as total_marks,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present
        FROM attendance a
        JOIN classes c ON a.class_id = c.id
        JOIN subjects s ON a.subject_id = s.id
        WHERE a.attendance_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY c.id, s.id
        ORDER BY present DESC
        LIMIT 5
    ");
    $class_trends = $stmt->fetchAll();

    // Suggested revision topics (chapters with low engagement)
    $stmt = $pdo->query("
        SELECT ch.chapter_name, s.subject_name, c.class_name,
            COUNT(cont.id) as content_count,
            COALESCE(SUM(cont.access_count), 0) as total_access
        FROM chapters ch
        JOIN subjects s ON ch.subject_id = s.id
        JOIN classes c ON s.class_id = c.id
        LEFT JOIN content cont ON ch.id = cont.chapter_id
        GROUP BY ch.id, ch.chapter_name, s.subject_name, c.class_name
        HAVING total_access < 10 OR content_count = 0
        ORDER BY total_access ASC
        LIMIT 5
    ");
    $revision_topics = $stmt->fetchAll();

    // Teacher usage report
    $stmt = $pdo->query("
        SELECT u.name, COUNT(ll.id) as logins,
            COALESCE(SUM(ll.session_duration), 0) as total_time,
            COUNT(DISTINCT cont.id) as content_added
        FROM users u
        LEFT JOIN login_logs ll ON u.id = ll.user_id
        LEFT JOIN content cont ON u.id = cont.uploaded_by
        WHERE u.role = 'teacher'
        GROUP BY u.id, u.name
        ORDER BY logins DESC
    ");
    $teacher_usage = $stmt->fetchAll();

    return [
        'weak_students' => $weak_students,
        'class_trends' => $class_trends,
        'revision_topics' => $revision_topics,
        'teacher_usage' => $teacher_usage
    ];
}

$insights = generateAIInsights($pdo);

// Compute summary stats
$at_risk_count = count($insights['weak_students']);
$revision_count = count($insights['revision_topics']);
$active_teachers = count($insights['teacher_usage']);
$avg_attendance = 0;
if ($insights['class_trends']) {
    $tot_present = 0; $tot_total = 0;
    foreach ($insights['class_trends'] as $t) { $tot_present += $t['present']; $tot_total += $t['total_marks']; }
    $avg_attendance = $tot_total > 0 ? round(($tot_present / $tot_total) * 100) : 0;
}

// Store insights in DB for history
foreach ($insights['weak_students'] as $s) {
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO ai_insights (class_id, subject_id, insight_type, title, description, severity, data_json)
        VALUES (NULL, NULL, 'weak_students', ?, ?, 'high', ?)
    ");
    $title = "Weak Student: " . $s['name'];
    $desc = "Attendance rate: " . round(($s['present_count']/$s['total_attendance'])*100, 1) . "%, Content accessed: " . $s['content_accessed'];
    $stmt->execute([$title, $desc, json_encode($s)]);
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-1"><i class="bi bi-robot text-primary me-2"></i>AI Insights</h2>
        <small class="text-muted">Real-time analytics and intelligent recommendations for your school</small>
    </div>
    <button class="btn btn-primary" onclick="location.reload()"><i class="bi bi-arrow-clockwise me-1"></i> Refresh</button>
</div>

<!-- Summary Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon danger me-3"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-label">At-Risk Students</div>
                <div class="stat-value"><?php echo $at_risk_count; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon success me-3"><i class="bi bi-graph-up-arrow"></i></div>
            <div>
                <div class="stat-label">Avg Attendance</div>
                <div class="stat-value"><?php echo $avg_attendance; ?>%</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon warning me-3"><i class="bi bi-journal-bookmark"></i></div>
            <div>
                <div class="stat-label">Revision Topics</div>
                <div class="stat-value"><?php echo $revision_count; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card d-flex align-items-center">
            <div class="stat-icon info me-3"><i class="bi bi-person-workspace"></i></div>
            <div>
                <div class="stat-label">Active Teachers</div>
                <div class="stat-value"><?php echo $active_teachers; ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- At-Risk Students -->
    <div class="col-lg-6">
        <div class="muse-card h-100">
            <div class="muse-card-header">
                <h5><i class="bi bi-exclamation-triangle text-danger me-2"></i>At-Risk Students</h5>
                <span class="badge bg-danger rounded-pill"><?php echo $at_risk_count; ?></span>
            </div>
            <div class="muse-card-body p-0">
                <?php if (!empty($insights['weak_students'])): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($insights['weak_students'] as $s):
                        $att = $s['total_attendance'] > 0 ? round(($s['present_count'] / $s['total_attendance']) * 100) : 0;
                        $bar_color = $att > 50 ? 'bg-warning' : 'bg-danger';
                    ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <strong><?php echo sanitize($s['name']); ?></strong>
                                <small class="d-block text-muted">
                                    <i class="bi bi-building me-1"></i><?php echo sanitize($s['class_name']); ?>
                                    <i class="bi bi-envelope ms-2 me-1"></i><?php echo sanitize($s['email']); ?>
                                </small>
                            </div>
                            <span class="badge <?php echo $att > 50 ? 'bg-warning' : 'bg-danger'; ?> rounded-pill fs-6"><?php echo $att; ?>%</span>
                        </div>
                        <div class="progress-modern mb-2">
                            <div class="progress-bar <?php echo $bar_color; ?>" style="width: <?php echo $att; ?>%;"></div>
                        </div>
                        <small class="text-muted">
                            <i class="bi bi-calendar-check me-1"></i>Present: <strong><?php echo $s['present_count']; ?>/<?php echo $s['total_attendance']; ?></strong>
                            <i class="bi bi-folder ms-3 me-1"></i>Content: <strong><?php echo $s['content_accessed']; ?></strong>
                        </small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-5 text-success">
                    <i class="bi bi-check-circle display-3"></i>
                    <p class="mt-2 fw-semibold">No at-risk students detected currently</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Class Performance Trends -->
    <div class="col-lg-6">
        <div class="muse-card h-100">
            <div class="muse-card-header">
                <h5><i class="bi bi-graph-up text-success me-2"></i>Class Performance Trends</h5>
                <span class="badge bg-light text-dark border">Last 30 days</span>
            </div>
            <div class="muse-card-body p-0">
                <?php if (!empty($insights['class_trends'])): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($insights['class_trends'] as $t):
                        $pct = $t['total_marks'] > 0 ? round(($t['present'] / $t['total_marks']) * 100) : 0;
                        $bar_color = $pct >= 80 ? 'bg-success' : ($pct >= 60 ? 'bg-warning' : 'bg-danger');
                    ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <strong><?php echo sanitize($t['class_name']); ?></strong>
                                <small class="d-block text-muted"><i class="bi bi-book me-1"></i><?php echo sanitize($t['subject_name']); ?></small>
                            </div>
                            <div class="text-end">
                                <span class="badge <?php echo $bar_color; ?> fs-6"><?php echo $pct; ?>%</span>
                                <small class="d-block text-muted"><?php echo $t['present']; ?>/<?php echo $t['total_marks']; ?> present</small>
                            </div>
                        </div>
                        <div class="progress-modern">
                            <div class="progress-bar <?php echo $bar_color; ?>" style="width: <?php echo $pct; ?>%;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-graph-up display-3"></i>
                    <p class="mt-2">No attendance data available yet</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Suggested Revision Topics -->
    <div class="col-lg-6">
        <div class="muse-card h-100">
            <div class="muse-card-header">
                <h5><i class="bi bi-journal-bookmark text-warning me-2"></i>Suggested Revision Topics</h5>
                <span class="badge bg-light text-dark border">Low engagement</span>
            </div>
            <div class="muse-card-body p-0">
                <?php if (!empty($insights['revision_topics'])): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($insights['revision_topics'] as $r): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong><?php echo sanitize($r['chapter_name']); ?></strong>
                            <small class="d-block text-muted">
                                <i class="bi bi-book me-1"></i><?php echo sanitize($r['subject_name']); ?>
                                <i class="bi bi-building ms-2 me-1"></i><?php echo sanitize($r['class_name']); ?>
                            </small>
                        </div>
                        <div class="text-end">
                            <span class="badge bg-warning text-dark"><?php echo $r['total_access']; ?> views</span>
                            <small class="d-block text-muted"><?php echo $r['content_count']; ?> resources</small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-5 text-success">
                    <i class="bi bi-check2-all display-3"></i>
                    <p class="mt-2 fw-semibold">All chapters have good engagement</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Teacher Usage Report -->
    <div class="col-lg-6">
        <div class="muse-card h-100">
            <div class="muse-card-header">
                <h5><i class="bi bi-person-workspace text-info me-2"></i>Teacher Usage Report</h5>
                <a href="?page=reports" class="btn btn-sm btn-outline-primary">Full Report</a>
            </div>
            <div class="muse-card-body p-0">
                <div class="table-responsive">
                    <table class="modern-table mb-0">
                        <thead>
                            <tr>
                                <th>Teacher</th>
                                <th>Logins</th>
                                <th>Time Spent</th>
                                <th>Content Added</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($insights['teacher_usage'] as $t): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar-circle" style="width:32px;height:32px;font-size:0.8rem;">
                                            <?php echo strtoupper(substr($t['name'], 0, 1)); ?>
                                        </div>
                                        <strong><?php echo sanitize($t['name']); ?></strong>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-primary"><?php echo $t['logins']; ?></span>
                                </td>
                                <td><?php echo gmdate('H:i', $t['total_time']); ?></td>
                                <td>
                                    <span class="badge bg-success"><?php echo $t['content_added']; ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($insights['teacher_usage'])): ?>
                            <tr><td colspan="4" class="text-center py-5 text-muted">No teacher usage data</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
