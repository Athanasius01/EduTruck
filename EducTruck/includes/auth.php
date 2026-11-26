<?php
require_once __DIR__.'/db.php';
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string { if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">'; }
function role_label(string $role): string {
    return ['admin' => 'Administrator', 'teacher' => 'Teacher', 'dos' => 'Director of Studies (DOS)', 'dod' => 'Director of Discipline (DOD)', 'student' => 'Student', 'parent' => 'Parent'][$role] ?? ucfirst($role);
}
function can_enter_grades(array $user): bool { return in_array($user['role'], ['teacher', 'dos'], true); }
function can_record_attendance(array $user): bool { return in_array($user['role'], ['teacher', 'dod'], true); }
function student_login_email(string $registrationNumber): string {
    $registrationNumber = strtoupper(trim($registrationNumber));
    $localPart = strtolower((string)preg_replace('/[^A-Z0-9._-]+/', '-', $registrationNumber));
    $localPart = trim($localPart, '.-_');
    if ($localPart !== strtolower($registrationNumber)) {
        $localPart = substr($localPart, 0, 45) . '-' . substr(hash('sha256', $registrationNumber), 0, 8);
    }
    return $localPart . '@' . strtolower(STUDENT_EMAIL_DOMAIN);
}
function csrf_check(): void {
    if($_SERVER['REQUEST_METHOD']==='POST' && !hash_equals($_SESSION['csrf']??'', (string)($_POST['csrf']??''))) {
        http_response_code(419); exit('Session expired. Refresh the page and try again.');
    }
}
function current_user(): ?array {
    if(empty($_SESSION['uid'])) return null;
    return one('SELECT id,name,email,role,status,registration_number,class_level,account_claimed_at FROM users WHERE id=? AND status="approved"',[(int)$_SESSION['uid']]);
}
function require_login(?string $role=null): array {
    csrf_check(); $u=current_user();
    if(!$u){ header('Location: '.app_url('/login.php')); exit; }
    if($role && $u['role']!==$role){ http_response_code(403); exit('Access denied.'); }
    return $u;
}
function require_admin(): array { return require_login('admin'); }
function go(string $to): never { header('Location: '.$to); exit; }
