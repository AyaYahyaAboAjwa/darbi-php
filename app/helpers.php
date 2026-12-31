<?php
declare(strict_types=1);

const BRANCHES = ['scientific' => 'Scientific', 'literary' => 'Literary'];

/** Makes text safe to print inside HTML. */
function e(string|int|null $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

/** The address of the current page inside the site, such as "lesson.php?id=3". */
function this_page(): string
{
    return basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
}

/** A number from the address, or 0. */
function query_id(string $name = 'id'): int
{
    return is_numeric($_GET[$name] ?? null) ? (int) $_GET[$name] : 0;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/** A text field from the form, without spaces around it; '' when it is missing. */
function input(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Passwords are kept exactly as typed. */
function input_password(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? $value : '';
}

/** Shows a message on the next page. */
function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'kind' => $kind];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/* Every form carries a secret token, so another site can't submit forms for a logged-in user. */

function form_token(): string
{
    return $_SESSION['form_token'] ??= bin2hex(random_bytes(32));
}

function token_field(): string
{
    return '<input type="hidden" name="form_token" value="' . e(form_token()) . '">';
}

function check_form_token(): void
{
    if (hash_equals(form_token(), input('form_token'))) {
        return;
    }
    $tooLarge = !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_parse_quantity(ini_get('post_max_size'));
    // PHP drops the whole form when an upload is over its limit. Otherwise it is usually a page
    // that stayed open until its session ended.
    flash($tooLarge ? 'This file is too large. The limit is 10 MB.' : 'This page was open for too long. Please try again.', 'error');
    redirect(this_page());
}

/* Field checks: each returns an error message, or null when the value is fine. */

function check_name(string $name): ?string
{
    return match (true) {
        !mb_check_encoding($name, 'UTF-8'), mb_strlen($name) < 2 => 'Enter your full name',
        mb_strlen($name) > 100 => 'Use 100 characters or fewer',
        default => null,
    };
}

function check_email(string $email): ?string
{
    return match (true) {
        strlen($email) > 150 => 'This email is too long',
        filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'Enter a valid email address',
        default => null,
    };
}

function check_new_password(string $password): ?string
{
    return match (true) {
        mb_strlen($password) < 8 => 'Use at least 8 characters',
        // The hash ignores everything after 72 bytes.
        strlen($password) > 72 => 'This password is too long',
        str_contains($password, "\0") => 'This password has a character that is not allowed',
        default => null,
    };
}

function check_confirmation(string $password, string $confirmation): ?string
{
    return $password === $confirmation ? null : "The passwords don't match";
}

function check_title(string $title, int $max = 150): ?string
{
    return match (true) {
        !mb_check_encoding($title, 'UTF-8'), $title === '' => 'Enter a title',
        mb_strlen($title) > $max => "Use $max characters or fewer",
        default => null,
    };
}

function check_text(string $text, int $max): ?string
{
    return match (true) {
        !mb_check_encoding($text, 'UTF-8') => 'This text has characters that cannot be read',
        mb_strlen($text) > $max => 'Use ' . number_format($max) . ' characters or fewer',
        default => null,
    };
}
