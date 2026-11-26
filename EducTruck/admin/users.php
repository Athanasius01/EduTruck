
<?php
require __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();
$msg = $_SESSION['flash_notice'] ?? '';
unset($_SESSION['flash_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';

    // CREATE A NEW USER
    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = $_POST['role'] ?? '';

        $allowedRoles = ['teacher', 'dos', 'dod'];

        if (
            $name === '' || strlen($name) > 120 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 ||
            strlen($password) < 12 ||
            !in_array($role, $allowedRoles, true)
        ) {
            $msg = 'Please provide valid details. Password must have at least 12 characters.';
        } elseif (one('SELECT id FROM users WHERE email = ?', [$email])) {
            $msg = 'This email address is already registered.';
        } else {
            q(
                'INSERT INTO users (name, email, password_hash, role, status)
                 VALUES (?, ?, ?, ?, ?)',
                [
                    $name,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    'approved'
                ]
            );

            go('users.php');
        }
    }

    // Review parent requests to link students whose recorded guardian email differs.
    elseif ($action === 'review_parent_link') {
        $requestId = (int)($_POST['request_id'] ?? 0);
        $decision = $_POST['decision'] ?? '';
        if ($requestId < 1 || !in_array($decision, ['approved', 'declined'], true)) {
            $msg = 'Choose a valid parent-link request decision.';
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $request = one(
                    'SELECT r.id, r.parent_id, r.student_id, p.status AS parent_status, s.status AS student_status
                     FROM parent_link_requests r
                     JOIN users p ON p.id = r.parent_id AND p.role = ?
                     JOIN users s ON s.id = r.student_id AND s.role = ?
                     WHERE r.id = ? AND r.status = ? FOR UPDATE',
                    ['parent', 'student', $requestId, 'pending']
                );

                if (!$request) {
                    $pdo->rollBack();
                    $msg = 'That parent-link request is no longer pending.';
                } elseif (
                    $decision === 'approved' &&
                    ($request['parent_status'] !== 'approved' || $request['student_status'] !== 'approved')
                ) {
                    $pdo->rollBack();
                    $msg = 'Only active parent and student accounts can be linked.';
                } else {
                    if ($decision === 'approved') {
                        q(
                            'INSERT IGNORE INTO parent_students (parent_id, student_id) VALUES (?, ?)',
                            [(int)$request['parent_id'], (int)$request['student_id']]
                        );
                    }
                    q(
                        'UPDATE parent_link_requests
                         SET status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP
                         WHERE id = ? AND status = ?',
                        [$decision, (int)$admin['id'], $requestId, 'pending']
                    );
                    $pdo->commit();
                    $_SESSION['flash_notice'] = $decision === 'approved'
                        ? 'Parent link approved. The student is now visible in that parent account.'
                        : 'Parent link request declined. No student records were shared.';
                    go('users.php');
                }
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
    }

    // UPDATE ACCOUNT STATUS
    elseif ($action === 'approved' || $action === 'declined' || $action === 'suspended') {
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0 && $id !== (int)$admin['id']) {
            q(
                'UPDATE users SET status = ?
                 WHERE id = ? AND role <> ?',
                [$action, $id, 'admin']
            );
        }

        go('users.php');
    }
}

$users = all(
    'SELECT id, name, email, role, status, registration_number, account_claimed_at, created_at
     FROM users
     ORDER BY created_at DESC'
);
$parentLinkRequests = all(
    'SELECT r.id, r.requested_at, p.name AS parent_name, p.email AS parent_email,
            s.name AS student_name, s.registration_number
     FROM parent_link_requests r
     JOIN users p ON p.id = r.parent_id
     JOIN users s ON s.id = r.student_id
     WHERE r.status = ?
     ORDER BY r.requested_at',
    ['pending']
);

page_start('Manage users');

if ($msg) {
    notice($msg);
}
?>

<h1>Manage accounts</h1>
<p>Create staff accounts and manage access. Student and parent accounts are claimed through registration.</p>

<div class="form-card">
    <h2>Create new account</h2>

    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <label>Full name</label>
        <input type="text" name="name" required>

        <label>Email address</label>
        <input type="email" name="email" required>

        <label>Password (minimum 12 characters)</label>
            <input type="password" name="password" minlength="12" required>

        <label>User role</label>
        <select name="role" required>
            <option value="">Select role</option>
            <option value="teacher">Teacher</option>
            <option value="dos">Director of Studies (DOS)</option>
            <option value="dod">Director of Discipline (DOD)</option>
        </select>

        <button type="submit">Create account</button>
    </form>
</div>

<h2>Registered users</h2>

<div class="table-wrap">
<table>
    <thead><tr>
        <th>Name</th>
        <th>Email</th>
        <th>Role</th>
        <th>Account</th>
        <th>Status</th>
        <th>Action</th>
    </tr></thead>

    <tbody>
    <?php foreach ($users as $x): ?>
        <tr>
            <td><?= e($x['name']) ?></td>
            <td><?= e($x['email']) ?></td>
            <td><?= e(role_label($x['role'])) ?></td>
            <td>
                <?php if ($x['role'] === 'student' && $x['account_claimed_at'] === null): ?>
                    <span class="status-pill status-draft">Awaiting student claim</span>
                <?php else: ?>
                    <span class="status-pill status-published"><?= $x['role'] === 'student' ? 'Claimed' : 'Active account' ?></span>
                <?php endif; ?>
            </td>
            <td><?= e(ucfirst($x['status'])) ?></td>

            <td>
                <?php if ($x['role'] !== 'admin'): ?>

                    <form method="post" class="inline">
                        <?= csrf_field() ?>

                        <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">

                        <select name="action">
                            <option value="approved">Approve / Activate</option>
                            <option value="declined">Decline</option>
                            <option value="suspended">Suspend</option>
                        </select>

                        <button type="submit" class="smallbtn">Save</button>
                    </form>

                <?php else: ?>
                    <span>Protected administrator</span>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<section class="panel" id="parent-link-requests">
    <h2>Parent link requests <span class="muted">(<?= count($parentLinkRequests) ?> pending)</span></h2>
    <p class="muted">Approve only when the parent or guardian's relationship to the student has been verified by the school.</p>
    <?php if (!$parentLinkRequests): ?>
        <p class="muted">No parent-link requests are waiting for review.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Parent</th><th>Student</th><th>Registration number</th><th>Requested</th><th>Decision</th></tr></thead>
                <tbody>
                <?php foreach ($parentLinkRequests as $request): ?>
                    <tr>
                        <td><?= e($request['parent_name']) ?><br><span class="muted"><?= e($request['parent_email']) ?></span></td>
                        <td><?= e($request['student_name']) ?></td>
                        <td><?= e($request['registration_number']) ?></td>
                        <td><?= e($request['requested_at']) ?></td>
                        <td>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="review_parent_link">
                                <input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
                                <button type="submit" name="decision" value="approved" class="smallbtn">Approve</button>
                                <button type="submit" name="decision" value="declined" class="smallbtn">Decline</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php page_end(); ?>
