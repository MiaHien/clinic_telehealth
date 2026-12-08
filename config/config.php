<?php
declare(strict_types=1);
define('APP_NAME', 'Clinic Care');
$localFile = __DIR__ . '/local.json';
if (is_file($localFile)) {
    $local = json_decode(file_get_contents($localFile), true, 512, JSON_THROW_ON_ERROR);
    foreach ($local as $key => $value) {
        if (preg_match('/^(DB_|SMTP_|MAIL_|CHAT_|APP_|RECORD_|OIDC_)[A-Z_]+$/D', $key) && is_scalar($value)) putenv($key.'='.$value);
    }
}
// Tự nhận đường dẫn project trong htdocs, ví dụ /clinic_telehealth_source hoặc /ten-folder-khac
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$projectDir = dirname($scriptName);
// Nếu đang ở thư mục con (admin, doctor, ...), lấy thư mục gốc chứa config.
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
$appRoot = realpath(__DIR__ . '/..') ?: '';
if ($documentRoot !== '' && $appRoot !== '' && str_starts_with($appRoot, $documentRoot)) {
    $relativeRoot = str_replace('\\', '/', substr($appRoot, strlen($documentRoot)));
    define('APP_URL', $relativeRoot === '' ? '' : $relativeRoot);
} else {
    define('APP_URL', rtrim(str_replace('\\', '/', dirname($scriptName)), '/'));
}
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'clinic_telehealth');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
date_default_timezone_set('Asia/Ho_Chi_Minh');
