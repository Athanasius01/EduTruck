<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_login();
$flashNotice = $_SESSION['flash_notice'] ?? '';
unset($_SESSION['flash_notice']);
page_start('Dashboard');
?>

<section class="dashboard-welcome">
    <div>
        <p class="eyebrow">Your workspace</p>
        <h1>Welcome back, <?= e($u['name']) ?></h1>
        <p><?= e(role_label($u['role'])) ?> account · Here is your school overview.</p>
    </div>
</section>
<?php if ($flashNotice !== ''): ?><p class="notice notice-success" role="status"><?= e($flashNotice) ?></p><?php endif; ?>

<?php if ($u['role'] === 'admin'): ?>
    <?php
    $total = one('SELECT COUNT(*) AS total FROM users');
    $pending = one('SELECT COUNT(*) AS total FROM users WHERE status = ?', ['pending']);
    $pendingParentLinks = one('SELECT COUNT(*) AS total FROM parent_link_requests WHERE status = ?', ['pending']);
    $today = one('SELECT COUNT(*) AS total FROM attendance WHERE attendance_date = CURDATE()');
    $draftResults = one('SELECT COUNT(*) AS total FROM exam_results WHERE published = 0');
    ?>
    <section class="stat-grid" aria-label="School overview">
        <article class="stat-card">
            <span class="stat-icon">AC</span>
            <span class="stat-label">Total accounts</span>
            <strong class="stat-value"><?= (int)($total['total'] ?? 0) ?></strong>
        </article>
        <article class="stat-card">
            <span class="stat-icon">AP</span>
            <span class="stat-label">Pending approvals</span>
            <strong class="stat-value"><?= (int)($pending['total'] ?? 0) ?></strong>
        </article>
        <article class="stat-card">
            <span class="stat-icon">PL</span>
            <span class="stat-label">Parent links to review</span>
            <strong class="stat-value"><?= (int)($pendingParentLinks['total'] ?? 0) ?></strong>
        </article>
        <article class="stat-card">
            <span class="stat-icon">AT</span>
            <span class="stat-label">Attendance entries today</span>
            <strong class="stat-value"><?= (int)($today['total'] ?? 0) ?></strong>
        </article>
        <article class="stat-card">
            <span class="stat-icon">EX</span>
            <span class="stat-label">Results awaiting publication</span>
            <strong class="stat-value"><?= (int)($draftResults['total'] ?? 0) ?></strong>
        </article>
    </section>
    <div class="quick-links">
        <a class="btn" href="admin/users.php">Manage accounts</a>
        <a class="btn" href="<?= e(app_url('/admin/users.php#parent-link-requests')) ?>">Review parent links</a>
        <a class="btn" href="attendance.php">View attendance</a>
        <a class="btn" href="exams.php">Review &amp; publish results</a>
    </div>

<?php elseif ($u['role'] === 'teacher'): ?>
    <?php
    $studentCount = one(
        'SELECT COUNT(*) AS total
         FROM teacher_students ts
         JOIN users u ON u.id = ts.student_id
         WHERE ts.teacher_id = ? AND u.role = ? AND u.status = ?',
        [(int)$u['id'], 'student', 'approved']
    );
    ?>
    <section class="stat-grid" aria-label="Teacher overview">
        <article class="stat-card">
            <span class="stat-icon">ST</span>
            <span class="stat-label">Approved students</span>
            <strong class="stat-value"><?= (int)($studentCount['total'] ?? 0) ?></strong>
        </article>
    </section>
    <section class="grid">
        <article>
            <h2>Attendance</h2>
            <p>Mark attendance and see statistics for your student roster.</p>
            <p><a href="attendance.php">Open attendance →</a></p>
        </article>
        <article>
            <h2>Examination results</h2>
            <p>Enter subject grades by assessment type and upload class marks for administrator publication.</p>
            <p><a href="exams.php">Open grades →</a></p>
        </article>
        <article>
            <h2>My students</h2>
            <p>Provision student portal records from registration numbers and guardian details.</p>
            <p><a href="<?= e(app_url('/teacher/roster.php')) ?>">Manage my students →</a></p>
        </article>
        <article>
            <h2>Promotion decisions</h2>
            <p>Confirm promoted or repeat decisions for students in your roster.</p>
            <p><a href="<?= e(app_url('/teacher/promotions.php')) ?>">Manage decisions →</a></p>
        </article>
    </section>

<?php elseif ($u['role'] === 'dos'): ?>
    <section class="grid">
        <article><h2>Academic records</h2><p>Enter grades by subject, assessment type, term, and academic year. Administrators publish grades.</p><p><a href="<?= e(app_url('/exams.php')) ?>">Manage grades →</a></p></article>
        <article><h2>Report cards</h2><p>Review published term reports for approved students.</p><p><a href="<?= e(app_url('/report_card.php')) ?>">Open report cards →</a></p></article>
    </section>

<?php elseif ($u['role'] === 'dod'): ?>
    <?php $todayAttendance = one('SELECT COUNT(*) AS total FROM attendance WHERE attendance_date = CURDATE()'); ?>
    <section class="stat-grid" aria-label="Discipline overview">
        <article class="stat-card"><span class="stat-icon">AT</span><span class="stat-label">Attendance entries today</span><strong class="stat-value"><?= (int)($todayAttendance['total'] ?? 0) ?></strong></article>
    </section>
    <section class="panel"><h2>Attendance</h2><p>Record and review attendance across the school.</p><p><a href="<?= e(app_url('/attendance.php')) ?>">Open attendance →</a></p></section>

<?php elseif ($u['role'] === 'student'): ?>
    <?php
    $present = one(
        'SELECT COUNT(*) AS total FROM attendance WHERE student_id = ? AND status = ?',
        [$u['id'], 'present']
    );
    $examCount = one(
        'SELECT COUNT(*) AS total FROM exam_results WHERE student_id = ? AND published = 1',
        [$u['id']]
    );
    $rows = all(
        'SELECT subject, exam_name, score, max_score, exam_date
         FROM exam_results
         WHERE student_id = ? AND published = 1
         ORDER BY exam_date DESC
         LIMIT 10',
        [$u['id']]
    );
    ?>
    <section class="stat-grid" aria-label="Student overview">
        <article class="stat-card">
            <span class="stat-icon">AT</span>
            <span class="stat-label">Days marked present</span>
            <strong class="stat-value"><?= (int)($present['total'] ?? 0) ?></strong>
        </article>
        <article class="stat-card">
            <span class="stat-icon">EX</span>
            <span class="stat-label">Results recorded</span>
            <strong class="stat-value"><?= (int)($examCount['total'] ?? 0) ?></strong>
        </article>
    </section>
    <section class="panel">
        <h2>Student portal account</h2>
        <p>Your login email is <strong><?= e($u['email']) ?></strong>. Use this email and your chosen password next time you sign in.</p>
        <p><a class="btn" href="<?= e(app_url('/report_card.php')) ?>">View term report card</a></p>
    </section>
    <section class="panel">
        <h2>Recent examination results</h2>
        <?php if (!$rows): ?>
            <p class="muted">No examination results have been recorded yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Exam</th><th>Subject</th><th>Score</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= e($r['exam_name']) ?></td>
                            <td><?= e($r['subject']) ?></td>
                            <td><?= e($r['score']) ?>/<?= e($r['max_score']) ?></td>
                            <td><?= e($r['exam_date']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($u['role'] === 'parent'): ?>
    <?php
    $children = all(
        'SELECT u.id, u.name, u.registration_number, u.class_level,
                COALESCE(g.grade_count, 0) AS grade_count,
                COALESCE(a.attendance_count, 0) AS attendance_count
         FROM parent_students ps
         JOIN users u ON u.id = ps.student_id
         LEFT JOIN (
             SELECT student_id, COUNT(*) AS grade_count
             FROM exam_results WHERE published = 1 GROUP BY student_id
         ) g ON g.student_id = u.id
         LEFT JOIN (
             SELECT student_id, COUNT(*) AS attendance_count
             FROM attendance GROUP BY student_id
         ) a ON a.student_id = u.id
         WHERE ps.parent_id = ? AND u.role = ? AND u.status = ?
         ORDER BY u.name',
        [(int)$u['id'], 'student', 'approved']
    );
    $pendingLinks = all(
        'SELECT id FROM parent_link_requests
         WHERE parent_id = ? AND status = ?
         ORDER BY requested_at DESC',
        [(int)$u['id'], 'pending']
    );
    ?>
    <section class="panel">
        <h2>Linked student progress</h2>
        <?php if ($pendingLinks): ?>
            <p class="notice" role="status"><?= count($pendingLinks) ?> student-link request(s) are waiting for school approval. Those student records remain private until approved.</p>
        <?php endif; ?>
        <?php if (!$children): ?>
            <p class="muted">No students are linked yet. If your email differs from the school record, your link request must be approved by school staff.</p>
            <p><a href="<?= e(app_url('/parent/children.php')) ?>">Link a student</a></p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Student</th><th>Registration number</th><th>Class</th><th>Published grades</th><th>Attendance entries</th><th>Report</th></tr></thead>
                    <tbody>
                    <?php foreach ($children as $child): ?>
                        <tr>
                            <td><?= e($child['name']) ?></td>
                            <td><?= e($child['registration_number']) ?></td>
                            <td><?= e($child['class_level'] ?: '—') ?></td>
                            <td><?= (int)$child['grade_count'] ?></td>
                            <td><?= (int)$child['attendance_count'] ?></td>
                            <td><a href="<?= e(app_url('/report_card.php?student_id=' . (int)$child['id'])) ?>">View report card</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p><a href="<?= e(app_url('/parent/children.php')) ?>">Manage linked students</a></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php page_end(); ?>
