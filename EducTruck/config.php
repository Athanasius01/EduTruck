<?php
declare(strict_types=1);

$appEnv = getenv('APP_ENV') ?: 'development';
$appBasePath = rtrim((string)(getenv('APP_BASE_PATH') ?: '/EducTruck'), '/');
if ($appBasePath === '') {
    $appBasePath = '';
}

define('APP_ENV', $appEnv);
define('APP_BASE_PATH', $appBasePath);
define('SCHOOL_NAME', 'EducTruck');
define('STUDENT_EMAIL_DOMAIN', getenv('STUDENT_EMAIL_DOMAIN') ?: 'students.educ-truck.com');
define('DEMO_MODE', filter_var(getenv('DEMO_MODE') ?: 'false', FILTER_VALIDATE_BOOLEAN));
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'educ_truck');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

function app_url(string $path = ''): string
{
    return rtrim(APP_BASE_PATH, '/') . '/' . ltrim($path, '/');
}

date_default_timezone_set('Africa/Kigali');
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'development' ? '1' : '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $cookieSecure = $isHttps || filter_var(getenv('COOKIE_SECURE') ?: 'false', FILTER_VALIDATE_BOOLEAN);
    session_name('EDUCTRUCKSESSID');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => APP_BASE_PATH !== '' ? APP_BASE_PATH : '/',
        'httponly' => true,
        'secure' => $cookieSecure,
        'samesite' => 'Lax',
    ]);
    session_start();
}
