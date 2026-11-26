<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/layout.php';

set_exception_handler(static function (Throwable $exception): void {
    error_log(sprintf(
        'EducTruck %s: %s in %s:%d',
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Service error</title>'
        . '<body><main><h1>We could not complete that request</h1>'
        . '<p>Please try again. If the problem continues, contact your system administrator.</p>'
        . '</main></body></html>';
});
