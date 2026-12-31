<?php
// Settings for XAMPP on this computer. To change one, create app/config.local.php
// that returns only the values that differ.

$config = [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'darbi',
    'db_user' => 'root',
    'db_password' => '',
    // Used in the links of password emails.
    'app_url' => 'http://localhost/darbi',
    // No email service is set up yet: messages are written to this file in storage/logs.
    'mail_log' => 'mail.log',
    // The folder in storage for uploaded files.
    'files_folder' => 'files',
    'sessions_folder' => 'sessions',
];

if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_merge($config, require __DIR__ . '/config.local.php');
}
// The tests run on their own databases and files.
if (getenv('DARBI_DB_NAME')) {
    $config['db_name'] = getenv('DARBI_DB_NAME');
    $config['mail_log'] = 'mail-' . $config['db_name'] . '.log';
    $config['sessions_folder'] = 'sessions-' . $config['db_name'];
    $config['files_folder'] = 'files-' . $config['db_name'];
}

return $config;
