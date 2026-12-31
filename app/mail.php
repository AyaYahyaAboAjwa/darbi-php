<?php
// Sending email through an SMTP account, such as Gmail. Until one is set in app/config.local.php,
// messages are written to a file in storage/logs instead.
declare(strict_types=1);

/** curl's "login denied", which PHP has no name for. */
const LOGIN_DENIED = 67;

function mail_is_set_up(): bool
{
    return config('mail_user') !== '' && config('mail_password') !== '';
}

/** Returns null when the message was accepted, or what went wrong. */
function send_mail(string $to, string $subject, string $text): ?string
{
    if (!mail_is_set_up()) {
        $entry = sprintf("[%s] To: %s\nSubject: %s\n%s\n\n", date('Y-m-d H:i:s'), $to, $subject, $text);
        file_put_contents(__DIR__ . '/../storage/logs/' . config('mail_log'), $entry, FILE_APPEND | LOCK_EX);
        return null;
    }
    $from = config('mail_user');
    $message = implode("\r\n", [
        'Date: ' . date('r'),
        "From: Darbi <$from>",
        "To: <$to>",
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8'),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . substr(strrchr($from, '@') ?: '@localhost', 1) . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=utf-8',
        'Content-Transfer-Encoding: base64',
        '',
        chunk_split(base64_encode($text)),
    ]);
    $body = fopen('php://temp', 'r+');
    fwrite($body, $message);
    rewind($body);
    $curl = curl_init(config('mail_server'));
    curl_setopt_array($curl, [
        CURLOPT_USERNAME => $from,
        // Google shows the app password in groups of four, with spaces that are not part of it.
        CURLOPT_PASSWORD => preg_replace('/\s+/', '', config('mail_password')),
        CURLOPT_USE_SSL => config('mail_encrypted') ? CURLUSESSL_ALL : CURLUSESSL_NONE,
        CURLOPT_MAIL_FROM => "<$from>",
        CURLOPT_MAIL_RCPT => ["<$to>"],
        CURLOPT_UPLOAD => true,
        CURLOPT_INFILE => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
    ]);
    if (curl_exec($curl) !== false) {
        return null;
    }
    $problem = curl_errno($curl) === LOGIN_DENIED
        ? 'The mail server refused mail_user or mail_password. Gmail needs an app password, not the password of the account.'
        : curl_error($curl);
    error_log("An email was not sent: $problem");
    return $problem;
}

/** Sends the finished page to the visitor, then does $work, so a slow task doesn't keep them waiting. */
function after_response(callable $work): void
{
    session_write_close();
    ignore_user_abort(true);
    // PHP may have a buffer of its own around ours.
    while (ob_get_level() > 1) {
        ob_end_flush();
    }
    header('Content-Length: ' . ob_get_length());
    header('Connection: close');
    ob_end_flush();
    flush();
    try {
        $work();
    } catch (Throwable $error) {
        // The page is already sent, so the error page can't be shown any more.
        error_log((string) $error);
    }
}
