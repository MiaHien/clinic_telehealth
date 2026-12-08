<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/record_crypto.php';
ini_set('display_errors','0');
set_exception_handler(function(Throwable $e) {
    error_log(
        'Clinic application exception: ' . get_class($e)
        . ' | Message: ' . $e->getMessage()
        . ' | File: ' . $e->getFile()
        . ' | Line: ' . $e->getLine()
    );

    http_response_code(500);
    echo 'Hệ thống tạm thời không khả dụng. Vui lòng thử lại.';
});
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
