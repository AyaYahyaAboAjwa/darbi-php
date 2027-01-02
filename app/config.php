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
    // The account that sends emails; see app/mail.php. Set the user and password in config.local.php.
    'mail_server' => 'smtp://smtp.gmail.com:587',
    // The connection must be encrypted before the password is sent.
    'mail_encrypted' => true,
    'mail_user' => '',
    'mail_password' => '',
    // Without an account, messages are written to this file in storage/logs.
    'mail_log' => 'mail.log',
    // The Smart Assistant; see app/assistant.php. Set the key in config.local.php.
    'assistant_key' => '',
    'assistant_url' => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
    // The first two are fast and allow 500 questions a day each on the free plan. The next one is tried when one is busy or
    // has reached its limit. The last allows only 20 and is often slow. See aistudio.google.com/rate-limit.
    'assistant_models' => ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-3.8-flash'],
    // Questions in a day, for each student and for the whole site.
    'assistant_student_limit' => 15,
    'assistant_site_limit' => 400,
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
    // Tests never use the real email account.
    $config['mail_server'] = (string) getenv('DARBI_MAIL_SERVER');
    $config['mail_encrypted'] = false;
    $config['mail_user'] = $config['mail_server'] === '' ? '' : 'darbi@example.com';
    $config['mail_password'] = 'test pass word';
    $config['mail_log'] = 'mail-' . $config['db_name'] . '.log';
    // Nor the real assistant.
    $config['assistant_url'] = (string) getenv('DARBI_ASSISTANT_URL');
    $config['assistant_key'] = $config['assistant_url'] === '' ? '' : 'test-key';
    $config['assistant_student_limit'] = 4;
    $config['assistant_site_limit'] = 30;
    $config['sessions_folder'] = 'sessions-' . $config['db_name'];
    $config['files_folder'] = 'files-' . $config['db_name'];
}

return $config;
