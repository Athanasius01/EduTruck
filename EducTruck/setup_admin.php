<?php
require __DIR__ . '/includes/bootstrap.php';

$existingAdmin = one("SELECT id FROM users WHERE role = 'admin' LIMIT 1");

if ($existingAdmin) {
    go('login.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (
        $name === '' ||
        strlen($name) > 120 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($password) < 12
    ) {
        $error = 'Enter a valid name and email. The password must contain at least 12 characters.';
    } elseif (one('SELECT id FROM users WHERE email = ?', [$email])) {
        $error = 'That email address is already registered.';
    } else {
        q(
            'INSERT INTO users (name, email, password_hash, role, status)
             VALUES (?, ?, ?, ?, ?)',
            [$name, $email, password_hash($password, PASSWORD_DEFAULT), 'admin', 'approved']
        );

        $admin = one('SELECT id FROM users WHERE email = ?', [$email]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$admin['id'];
        go('dashboard.php');
    }
}

page_start('Create administrator');

if ($error !== '') {
    notice($error);
}

if ($success !== '') {
    notice($success);
}
?>

<div class="form-card">
    <h1>Create first administrator</h1>
    <p>This page is available only until the first administrator account exists.</p>

    <form method="post">
        <?= csrf_field() ?>

        <label>Full name</label>
        <input type="text" name="name" maxlength="120" required>

        <label>Email address</label>
        <input type="email" name="email" maxlength="190" required>

        <label>Password (minimum 12 characters)</label>
        <input type="password" name="password" minlength="12" required>

        <button type="submit">Create administrator</button>
    </form>
</div>

<?php page_end(); ?>
