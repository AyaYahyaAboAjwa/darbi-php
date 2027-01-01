<?php
// Creates an admin, such as the first one.
//   C:\xampp\php\php.exe tools\make-admin.php you@example.com "Your name"
// No password is typed here: it prints a link where you choose one.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/auth.php';

$email = strtolower(trim($argv[1] ?? ''));
$name = trim($argv[2] ?? 'Admin');
if ($problem = check_email($email) ?? check_name($name)) {
    exit("$problem\nUsage: php tools/make-admin.php you@example.com \"Your name\"\n");
}

$account = find_account_by_email($email);
if ($account && $account['type'] === 'student') {
    exit("This email belongs to a student account. Use another email.\n");
}
if ($account) {
    exit("$email is already an admin. Log in with the same password.\n");
}
// A random password that nobody knows, until one is chosen through the link.
create_account($name, $email, bin2hex(random_bytes(20)), 'admin');
echo "Created. Open this link within an hour to choose a password:\n" . create_reset_link(find_account_by_email($email)) . "\n";
