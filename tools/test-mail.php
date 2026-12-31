<?php
// Sends a test message, to check the email settings in app/config.local.php.
//   C:\xampp\php\php.exe tools\test-mail.php you@example.com
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/mail.php';
ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');

$to = trim($argv[1] ?? '');
if ($problem = check_email($to)) {
    exit("$problem\nUsage: php tools/test-mail.php you@example.com\n");
}
if (!mail_is_set_up()) {
    exit("No email account is set yet. Fill mail_user and mail_password in app/config.local.php, save it, and try again.\n");
}
$problem = send_mail($to, 'Darbi test message', "Email works. Students can now reset a forgotten password.\n");
echo $problem ? "Not sent. $problem\n" : "Sent to $to. If it isn't in the inbox, look in Spam.\n";
exit($problem ? 1 : 0);
