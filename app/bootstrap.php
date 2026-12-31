<?php
// Every page starts by requiring this file.
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
error_reporting(E_ALL);
mb_internal_encoding('UTF-8');

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/view.php';

set_exception_handler(function (Throwable $error) {
    error_log((string) $error);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    // Plain HTML: the normal layout needs the database, which may be what failed.
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
        . '<title>Darbi</title><link rel="stylesheet" href="assets/style.css"><body><main class="card narrow">'
        . '<h1>Something went wrong</h1><p class="muted">Try again in a moment. If you run Darbi on this computer, '
        . 'check that MySQL is started in the XAMPP Control Panel.</p><a class="btn btn-primary" href="index.php">Back to home</a></main>';
});
ob_start();

header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; media-src https:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

const SESSION_SECONDS = 7 * 24 * 60 * 60;
$sessions = __DIR__ . '/../storage/' . config('sessions_folder');
if (!is_dir($sessions)) {
    @mkdir($sessions);
}
session_save_path($sessions);
session_name('darbi_session');
session_start([
    'use_strict_mode' => 1,
    'gc_maxlifetime' => SESSION_SECONDS,
    'gc_probability' => 1,
    'gc_divisor' => 100,
    'cookie_lifetime' => SESSION_SECONDS,
    'cookie_path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/',
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);

if (is_post()) {
    check_form_token();
}
