<?php
require __DIR__ . '/../includes/bootstrap.php';

$parent = require_login('parent');
$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $registrationNumber = strtoupper(trim((string)($_POST['registration_number'] ?? '')));
    if (!preg_match('/^[A-Z0-9][A-Z0-9\/_-]{0,49}$/D', $registrationNumber)) {
        $error = 'Enter a valid student registration number.';
    } else {
        $student = one(
            'SELECT id, guardian_email FROM users
             WHERE registration_number = ? AND role = ? AND status = ?',
            [$registrationNumber, 'student', 'approved']
        );
        if (!$student) {
            $error = 'The student registration number could not be verified. Check it with the school.';
        } else {
            $alreadyLinked = one(
                'SELECT student_id FROM parent_students WHERE parent_id = ? AND student_id = ?',
                [(int)$parent['id'], (int)$student['id']]
            );
            if ($alreadyLinked) {
                $message = 'This student is already linked to your account.';
            } else {
                $pendingRequest = one(
                    'SELECT id FROM parent_link_requests
                     WHERE parent_id = ? AND student_id = ? AND status = ?',
                    [(int)$parent['id'], (int)$student['id'], 'pending']
                );
                if ($pendingRequest) {
                    $message = 'Your request to link this student is awaiting school approval.';
                } elseif (strtolower((string)$student['guardian_email']) === strtolower($parent['email'])) {
                    q(
                        'INSERT INTO parent_students (parent_id, student_id) VALUES (?, ?)',
                        [(int)$parent['id'], (int)$student['id']]
                    );
                    $message = 'Student linked to your parent account.';
                } else {
                    q(
                        'INSERT INTO parent_link_requests (parent_id, student_id) VALUES (?, ?)',
                        [(int)$parent['id'], (int)$student['id']]
                    );
                    $message = 'Your student-link request was sent to the school for approval. Records remain hidden until approval.';
                }
            }
        }
    }
}

$children = all(
    'SELECT u.id, u.name, u.registration_number, u.class_level
     FROM parent_students ps
     JOIN users u ON u.id = ps.student_id
     WHERE ps.parent_id = ? AND u.role = ? AND u.status = ?
     ORDER BY u.name',
    [(int)$parent['id'], 'student', 'approved']
);
$pendingRequests = all(
    'SELECT requested_at
     FROM parent_link_requests
     WHERE parent_id = ? AND status = ?
     ORDER BY requested_at DESC',
    [(int)$parent['id'], 'pending']
);

page_start('My children');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Parent portal</p>
        <h1>My children</h1>
        <p>Enter a student's registration number. If your email differs from the school record, access starts after school approval.</p>
    </div>
</section>

<?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="notice notice-success" role="status"><?= e($message) ?></p><?php endif; ?>

<section class="panel">
    <h2>Link another student</h2>
    <form method="post">
        <?= csrf_field() ?>
        <label for="registration-number">Student registration number</label>
        <input id="registration-number" name="registration_number" maxlength="50" required>
        <button type="submit">Request or verify student link</button>
    </form>
</section>

<?php if ($pendingRequests): ?>
    <section class="panel">
        <h2>Link requests awaiting approval</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Request</th><th>Requested</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($pendingRequests as $request): ?>
                    <tr><td>Student link</td><td><?= e($request['requested_at']) ?></td><td><span class="status-pill status-draft">Pending school approval</span></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="panel">
    <h2>Linked students</h2>
    <?php if (!$children): ?>
        <p class="muted">No students are linked to your account yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Student</th><th>Registration number</th><th>Class</th><th>Progress</th></tr></thead>
                <tbody>
                <?php foreach ($children as $child): ?>
                    <tr>
                        <td><?= e($child['name']) ?></td>
                        <td><?= e($child['registration_number']) ?></td>
                        <td><?= e($child['class_level'] ?: '—') ?></td>
                        <td><a href="<?= e(app_url('/report_card.php?student_id=' . (int)$child['id'])) ?>">View report card</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php page_end(); ?>
