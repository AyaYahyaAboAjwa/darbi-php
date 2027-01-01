<?php
// Accounts, sessions and roles.
//
// There are two roles, each in its own table, as in the report: students learn, and
// admins manage all content, quizzes, students and admins.
declare(strict_types=1);

const MAX_ATTEMPTS_PER_EMAIL = ['login' => 10, 'reset' => 3];
const MAX_ATTEMPTS_PER_IP = ['login' => 100, 'reset' => 30];
const ATTEMPT_MINUTES = 15;
const RESET_MINUTES = 60;

const STUDENT_COLUMNS = "student_id AS id, 'student' AS type, 'student' AS role, full_name, email, password_hash, grade, branch, status, session_version";
const ADMIN_COLUMNS = "admin_id AS id, 'admin' AS type, 'admin' AS role, full_name, email, password_hash, NULL AS grade, NULL AS branch, 'active' AS status, session_version";

function find_account(string $type, int $id): ?array
{
    return $type === 'student'
        ? row('SELECT ' . STUDENT_COLUMNS . ' FROM students WHERE student_id = ?', [$id])
        : row('SELECT ' . ADMIN_COLUMNS . ' FROM admins WHERE admin_id = ?', [$id]);
}

function find_account_by_email(string $email): ?array
{
    return row('SELECT ' . STUDENT_COLUMNS . ' FROM students WHERE email = ?', [$email])
        ?? row('SELECT ' . ADMIN_COLUMNS . ' FROM admins WHERE email = ?', [$email]);
}

/** Runs $save while nobody else can take an email, because an email must be unique across both tables. */
function with_email_lock(callable $save): mixed
{
    $lock = config('db_name') . '_email';
    if ((int) value('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
        throw new RuntimeException('Could not get the email lock');
    }
    try {
        return $save();
    } finally {
        value('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

/** Returns false when the email is already used. $type is 'student' or 'admin'. */
function create_account(string $name, string $email, string $password, string $type = 'student'): bool
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    return with_email_lock(function () use ($name, $email, $hash, $type) {
        if (find_account_by_email($email)) {
            return false;
        }
        if ($type === 'student') {
            query('INSERT INTO students (full_name, email, password_hash) VALUES (?, ?, ?)', [$name, $email, $hash]);
        } else {
            query('INSERT INTO admins (full_name, email, password_hash) VALUES (?, ?, ?)', [$name, $email, $hash]);
        }
        return true;
    });
}

/** Returns false when the email belongs to another account. */
function update_details(array $user, string $name, string $email, ?string $branch): bool
{
    return with_email_lock(function () use ($user, $name, $email, $branch) {
        $owner = find_account_by_email($email);
        if ($owner && [$owner['type'], $owner['id']] !== [$user['type'], $user['id']]) {
            return false;
        }
        if ($user['type'] === 'student') {
            query('UPDATE students SET full_name = ?, email = ?, branch = ? WHERE student_id = ?', [$name, $email, $branch, $user['id']]);
        } else {
            query('UPDATE admins SET full_name = ?, email = ? WHERE admin_id = ?', [$name, $email, $user['id']]);
        }
        // A link already sent to the old address must not outlive the change.
        delete_reset_links($user['type'], $user['id']);
        return true;
    });
}

/** Returns false when either account no longer exists. */
function delete_admin(int $byId, int $id): bool
{
    return transaction(function () use ($byId, $id) {
        // One change at a time: two admins deleting each other at once would leave none.
        $admins = query('SELECT admin_id FROM admins ORDER BY admin_id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
        if ($byId === $id || !in_array($byId, $admins, true) || !in_array($id, $admins, true)) {
            return false;
        }
        delete_reset_links('admin', $id);
        query('DELETE FROM admins WHERE admin_id = ?', [$id]);
        return true;
    });
}

/* Sessions */

/** The logged-in account, or null. */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        $login = $_SESSION['login'] ?? null;
        if ($login) {
            $account = find_account($login['type'], $login['id']);
            if ($account && $account['session_version'] === $login['version'] && $account['status'] === 'active') {
                $user = $account;
            } else {
                unset($_SESSION['login']);
            }
        }
    }
    return $user;
}

function start_login(array $account): void
{
    // A new session id, so an id known before the login is useless.
    session_regenerate_id(true);
    unset($_SESSION['form_token']);
    $_SESSION['login'] = ['type' => $account['type'], 'id' => $account['id'], 'version' => $account['session_version']];
}

function end_login(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function home_of(array $user): string
{
    return $user['type'] === 'student' ? 'dashboard.php' : 'admin.php';
}

/** The logged-in account, if it has one of these roles. Otherwise the page stops here. */
function require_role(string ...$roles): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php?next=' . urlencode(this_page()));
    }
    if (!in_array($user['role'], $roles, true)) {
        message_page(403, "You can't open this page", 'Your account has no access to it.', home_of($user), 'Back to your dashboard');
    }
    // UC-05: a branch has to be chosen before anything else.
    if ($user['type'] === 'student' && !$user['branch'] && basename($_SERVER['SCRIPT_NAME']) !== 'choose-branch.php') {
        redirect('choose-branch.php');
    }
    return $user;
}

/** Only a page of this site is accepted, so a link can't send people elsewhere after login. */
function safe_next(mixed $next): ?string
{
    return is_string($next) && preg_match('/^[a-z0-9-]+\.php(\?[\w=&%.-]*)?$/D', $next) ? $next : null;
}

/* Limits on guessing passwords and on asking for emails */

function too_many_attempts(string $kind, string $email): bool
{
    $since = 'attempted_at > NOW() - INTERVAL ' . ATTEMPT_MINUTES . ' MINUTE';
    return value("SELECT COUNT(*) FROM auth_attempts WHERE kind = ? AND email = ? AND $since", [$kind, $email]) >= MAX_ATTEMPTS_PER_EMAIL[$kind]
        || value("SELECT COUNT(*) FROM auth_attempts WHERE kind = ? AND ip = ? AND $since", [$kind, $_SERVER['REMOTE_ADDR']]) >= MAX_ATTEMPTS_PER_IP[$kind];
}

function record_attempt(string $kind, string $email): void
{
    query('INSERT INTO auth_attempts (kind, email, ip) VALUES (?, ?, ?)', [$kind, $email, $_SERVER['REMOTE_ADDR']]);
    query('DELETE FROM auth_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}

/** Returns the account, or an error message. */
function try_login(string $email, string $password): array|string
{
    if (check_email($email) !== null) {
        return 'Wrong email or password';
    }
    if (too_many_attempts('login', $email)) {
        return 'Too many attempts. Wait ' . ATTEMPT_MINUTES . ' minutes, then try again.';
    }
    $account = find_account_by_email($email);
    // Work of the same length when the email is unknown, so the response time doesn't show which emails exist.
    $matches = $account
        ? password_verify($password, $account['password_hash'])
        : password_hash($password, PASSWORD_DEFAULT) === '';
    if (!$matches) {
        record_attempt('login', $email);
        return 'Wrong email or password';
    }
    if ($account['status'] === 'suspended') {
        return 'This account is suspended. Contact the administrator.';
    }
    query("DELETE FROM auth_attempts WHERE kind = 'login' AND email = ?", [$email]);
    return $account;
}

/* Passwords */

/** Saves a new password and logs the account out on every device. */
function set_password(string $type, int $id, string $password): void
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = $type === 'student'
        ? 'UPDATE students SET password_hash = ?, session_version = session_version + 1 WHERE student_id = ?'
        : 'UPDATE admins SET password_hash = ?, session_version = session_version + 1 WHERE admin_id = ?';
    query($sql, [$hash, $id]);
    delete_reset_links($type, $id);
}

function delete_reset_links(string $type, int $id): void
{
    query('DELETE FROM password_resets WHERE account_type = ? AND account_id = ?', [$type, $id]);
}

/** Returns the link. Only the newest one works, once, for an hour. */
function create_reset_link(array $account): string
{
    $token = bin2hex(random_bytes(32));
    transaction(function () use ($account, $token) {
        delete_reset_links($account['type'], $account['id']);
        query(
            'INSERT INTO password_resets (token_hash, account_type, account_id, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ' . RESET_MINUTES . ' MINUTE)',
            [hash('sha256', $token), $account['type'], $account['id']],
        );
    });
    return config('app_url') . '/reset-password.php?token=' . $token;
}

/** Returns false when the link is expired or was already used. */
function reset_password(string $token, string $password): bool
{
    return transaction(function () use ($token, $password) {
        $reset = row('SELECT account_type, account_id FROM password_resets WHERE token_hash = ? AND expires_at > NOW() FOR UPDATE', [hash('sha256', $token)]);
        if (!$reset) {
            return false;
        }
        set_password($reset['account_type'], $reset['account_id'], $password);
        return true;
    });
}

function reset_link_works(string $token): bool
{
    return (bool) value('SELECT COUNT(*) FROM password_resets WHERE token_hash = ? AND expires_at > NOW()', [hash('sha256', $token)]);
}
