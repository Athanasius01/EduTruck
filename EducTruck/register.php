<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    go(app_url('/dashboard.php'));
}

$error = '';
$activeTab = $_POST['account_type'] ?? 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accountType = $_POST['account_type'] ?? '';
    $name = trim((string)($_POST['name'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

    if (strlen($password) < 12 || $password !== $passwordConfirm) {
        $error = 'Enter matching passwords with at least 12 characters.';
    } elseif ($accountType === 'student') {
        $registrationNumber = strtoupper(trim((string)($_POST['registration_number'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9\/_-]{0,49}$/D', $registrationNumber)) {
            $error = 'Enter a valid registration number provided by your school.';
        } else {
            $student = one(
                'SELECT id FROM users
                 WHERE registration_number = ? AND role = ? AND status = ? AND account_claimed_at IS NULL',
                [$registrationNumber, 'student', 'approved']
            );
            if (!$student) {
                $error = 'This registration number is invalid, already claimed, or not yet provisioned by the school.';
            } else {
                $studentId = (int)$student['id'];
                $email = student_login_email($registrationNumber);
                $aliasOwner = one('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $studentId]);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $aliasOwner) {
                    $error = 'Your account could not be claimed securely. Please contact the school.';
                } else {
                    $updated = q(
                        'UPDATE users
                         SET email = ?, password_hash = ?, account_claimed_at = CURRENT_TIMESTAMP
                         WHERE id = ? AND account_claimed_at IS NULL AND status = ?',
                        [$email, password_hash($password, PASSWORD_DEFAULT), $studentId, 'approved']
                    );
                    if ($updated->rowCount() !== 1) {
                        $error = 'This account has already been claimed. Sign in or contact the school for help.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['uid'] = $studentId;
                        go(app_url('/dashboard.php'));
                    }
                }
            }
        }
    } elseif ($accountType === 'parent') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $registrationNumber = strtoupper(trim((string)($_POST['registration_number'] ?? '')));
        if ($name === '' || strlen($name) > 120) {
            $error = 'Enter your full name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $error = 'Enter a valid parent or guardian email address.';
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9\/_-]{0,49}$/D', $registrationNumber)) {
            $error = 'Enter a valid student registration number.';
        } elseif (one('SELECT id FROM users WHERE email = ?', [$email])) {
            $error = 'That email already has an account. Sign in to link another student.';
        } else {
            $student = one(
                'SELECT id, guardian_email FROM users
                 WHERE registration_number = ? AND role = ? AND status = ?',
                [$registrationNumber, 'student', 'approved']
            );
            if (!$student) {
                $error = 'The student registration number could not be verified. Check it with the school.';
            } else {
                $emailMatchesSchoolRecord = strtolower((string)$student['guardian_email']) === $email;
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    q(
                        'INSERT INTO users (name, email, password_hash, role, status)
                         VALUES (?, ?, ?, ?, ?)',
                        [$name, $email, password_hash($password, PASSWORD_DEFAULT), 'parent', 'approved']
                    );
                    $parentId = (int)$pdo->lastInsertId();
                    if ($emailMatchesSchoolRecord) {
                        q(
                            'INSERT INTO parent_students (parent_id, student_id) VALUES (?, ?)',
                            [$parentId, (int)$student['id']]
                        );
                        $_SESSION['flash_notice'] = 'Your parent account is ready and the student is linked.';
                    } else {
                        q(
                            'INSERT INTO parent_link_requests (parent_id, student_id) VALUES (?, ?)',
                            [$parentId, (int)$student['id']]
                        );
                        $_SESSION['flash_notice'] = 'Your parent account is ready. The school must approve the student-link request before student records are visible.';
                    }
                    $pdo->commit();
                    session_regenerate_id(true);
                    $_SESSION['uid'] = $parentId;
                    go(app_url('/dashboard.php'));
                } finally {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            }
        }
    } else {
        $error = 'Choose a valid account type.';
    }
}

page_start('Create account');
?>

<section class="form-card">
    <p class="eyebrow">EducTruck portal</p>
    <h1>Create an account</h1>
    <p class="muted">Students must first be added to the school roster. Parents may use their own email; if it differs from the school record, the student link needs school approval.</p>
    <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <label for="account-type">Account type</label>
        <select id="account-type" name="account_type" required>
            <option value="student" <?= $activeTab === 'student' ? 'selected' : '' ?>>Student</option>
            <option value="parent" <?= $activeTab === 'parent' ? 'selected' : '' ?>>Parent / guardian</option>
        </select>

        <div id="parent-name-field" hidden>
            <label for="name">Parent / guardian full name</label>
            <input id="name" type="text" name="name" maxlength="120" autocomplete="name">
        </div>

        <label for="registration-number">Student registration number</label>
        <input id="registration-number" type="text" name="registration_number" maxlength="50" autocomplete="off" required>

        <div id="parent-email-field">
            <label for="email">Parent / guardian email</label>
            <input id="email" type="email" name="email" maxlength="190" autocomplete="email">
        </div>

        <label for="password">Password (minimum 12 characters)</label>
        <input id="password" type="password" name="password" minlength="12" autocomplete="new-password" required>

        <label for="password-confirm">Confirm password</label>
        <input id="password-confirm" type="password" name="password_confirm" minlength="12" autocomplete="new-password" required>

        <p id="student-alias-note" class="muted">Your student login email will be generated from your registration number.</p>
        <button type="submit">Create account</button>
    </form>

    <p>Already have an account? <a href="<?= e(app_url('/login.php')) ?>">Sign in</a>.</p>
</section>

<script>
(() => {
    const type = document.getElementById('account-type');
    const email = document.getElementById('email');
    const emailField = document.getElementById('parent-email-field');
    const name = document.getElementById('name');
    const nameField = document.getElementById('parent-name-field');
    const aliasNote = document.getElementById('student-alias-note');
    const registration = document.getElementById('registration-number');
    const sync = () => {
        const isParent = type.value === 'parent';
        email.required = isParent;
        email.disabled = !isParent;
        name.required = isParent;
        emailField.hidden = !isParent;
        nameField.hidden = !isParent;
        aliasNote.hidden = isParent;
        registration.autocomplete = 'off';
    };
    type.addEventListener('change', sync);
    sync();
})();
</script>
<?php page_end(); ?>
