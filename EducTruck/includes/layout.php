
<?php
require_once __DIR__ . '/auth.php';

function page_start(string $title): void {
    $u = current_user();
    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $navLink = static function (string $href, string $label, string $page, bool $primary = false): string {
        $active = basename($href) === $page ? ' active' : '';
        $class = ($primary ? ' class="nav-cta' : ' class="') . $active . '"';
        return '<a href="' . e($href) . '"' . $class . '>' . e($label) . '</a>';
    };

    echo '<!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>' . e($title) . ' - ' . SCHOOL_NAME . '</title>
        <meta name="theme-color" content="#ffffff">
        <link rel="stylesheet" href="' . e(app_url('/assets/style.css?v=5')) . '">
    </head>
    <body>';

    echo '<header class="site-header"><div class="header-inner">
        <a class="brand" href="' . e(app_url('/index.php')) . '">
            <span class="brand-mark">E</span>
            <span>' . e(SCHOOL_NAME) . '<span class="brand-caption">School management</span></span>
        </a>
        <nav aria-label="Main navigation">';

    if ($u) {
        echo $navLink(app_url('/dashboard.php'), 'Dashboard', $currentPage);

        if ($u['role'] === 'admin') {
            echo $navLink(app_url('/admin/users.php'), 'Users', $currentPage);
        }

        if ($u['role'] === 'teacher') {
            echo $navLink(app_url('/teacher/roster.php'), 'My students', $currentPage);
            echo $navLink(app_url('/teacher/promotions.php'), 'Promotions', $currentPage);
        }

        if (can_record_attendance($u) || in_array($u['role'], ['admin', 'student', 'parent'], true)) {
            echo $navLink(app_url('/attendance.php'), 'Attendance', $currentPage);
        }
        if (can_enter_grades($u) || in_array($u['role'], ['admin', 'student', 'parent'], true)) {
            echo $navLink(app_url('/exams.php'), 'Grades', $currentPage);
            echo $navLink(app_url('/report_card.php'), 'Report card', $currentPage);
        }
        if ($u['role'] === 'parent') {
            echo $navLink(app_url('/parent/children.php'), 'My children', $currentPage);
        }
        echo $navLink(app_url('/logout.php'), 'Sign out', $currentPage);

    } else {
        echo $navLink(app_url('/login.php'), 'Sign in', $currentPage);
        echo $navLink(app_url('/register.php'), 'Create account', $currentPage, true);
    }

    echo '</nav></div></header><main>';
}

function page_end(): void {
    echo '</main>
    <footer class="site-footer"><div class="footer-inner">' . e(SCHOOL_NAME) . ' · School management system</div></footer>
    </body>
    </html>';
}

function notice(string $msg): void {
    echo '<p class="notice">' . e($msg) . '</p>';
}
