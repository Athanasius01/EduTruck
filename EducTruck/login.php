<?php
require __DIR__.'/includes/bootstrap.php';
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check(); $email=strtolower(trim($_POST['email']??'')); $pass=(string)($_POST['password']??'');
 $u=one('SELECT * FROM users WHERE email=?',[$email]);
 if($u && password_verify($pass,$u['password_hash']) && $u['status']==='approved' &&
    ($u['role'] !== 'student' || $u['account_claimed_at'] !== null)){
   session_regenerate_id(true); $_SESSION['uid']=$u['id']; go('dashboard.php');
 } else $error='Invalid login, or your account is awaiting administrator approval.';
}
page_start('Login'); if($error) notice($error); ?>
<div class="form-card"><h1>Sign in</h1><form method="post"><?=csrf_field()?><label>Email</label><input type="email" name="email" required><label>Password</label><input type="password" name="password" required><button>Login</button></form><p>Need an account? <a href="register.php">Register here</a>.</p></div>
<?php if(DEMO_MODE): ?><p class="muted">First run: create an administrator using the setup instructions in README.txt.</p><?php endif; page_end(); ?>
