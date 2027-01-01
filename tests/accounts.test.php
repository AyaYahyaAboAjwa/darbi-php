<?php
declare(strict_types=1);

test('UC-01: signup checks every field and explains the problem', function () {
    $page = visitor()->get('signup.php')->post('signup.php', ['name' => 'A', 'email' => 'nope', 'password' => 'short', 'confirmation' => 'other']);
    check($page->status === 422, "status {$page->status}");
    foreach (['Enter your full name', 'Enter a valid email address', 'Use at least 8 characters', "The passwords don't match"] as $text) {
        check($page->sees($text), "missing: $text");
    }
    check((int) value("SELECT COUNT(*) FROM students WHERE email = 'nope'") === 0, 'an account was created');
});

test('UC-01: signup saves a hashed password and goes to the login page', function () {
    $page = visitor()->get('signup.php')->post('signup.php', ['name' => 'سارة أحمد', 'email' => 'New@Example.com', 'password' => PASSWORD, 'confirmation' => PASSWORD]);
    check($page->url === 'login.php' && $page->sees('Your account is ready'), "went to {$page->url}");
    $student = row("SELECT * FROM students WHERE email = 'new@example.com'");
    check($student['full_name'] === 'سارة أحمد', 'the Arabic name changed');
    check($student['branch'] === null, 'a branch was set');
    check(password_verify(PASSWORD, $student['password_hash']), 'the password is not hashed properly');
});

test('UC-01: an email can be used once, by a student or by an admin', function () {
    student('taken@example.com');
    admin('admin-taken@example.com');
    foreach (['TAKEN@example.com', 'admin-taken@example.com'] as $email) {
        $page = visitor()->get('signup.php')->post('signup.php', ['name' => 'Someone', 'email' => $email, 'password' => PASSWORD, 'confirmation' => PASSWORD]);
        check($page->status === 422 && $page->sees('already exists'), "$email was accepted");
    }
});

test('UC-02: wrong email and wrong password get the same answer', function () {
    student('login@example.com');
    foreach ([['login@example.com', 'wrong-password'], ['nobody@example.com', PASSWORD]] as [$email, $password]) {
        $page = visitor()->get('login.php')->post('login.php', ['email' => $email, 'password' => $password]);
        check($page->status === 422 && $page->sees('Wrong email or password'), "$email: status {$page->status}");
    }
});

test('UC-02: each role goes to its own dashboard and cannot open the others', function () {
    $student = student('roles@example.com');
    check($student->get('login.php')->url === 'dashboard.php', "student: {$student->url}");
    foreach (['admin.php', 'admins.php'] as $page) {
        check($student->get($page)->status === 403, "a student opened $page");
    }
    $admin = admin('admin-roles@example.com');
    check($admin->url === 'admin.php', "admin: {$admin->url}");
    check($admin->get('dashboard.php')->status === 403, 'an admin opened the student dashboard');
    foreach (['content.php', 'manage-quizzes.php', 'students.php', 'admins.php'] as $page) {
        check($admin->get($page)->status === 200, "an admin at $page: {$admin->status}");
    }
});

test('UC-02: after login the page that was asked for opens, but only on this site', function () {
    student('next@example.com');
    $page = visitor()->get('profile.php');
    check($page->url === 'login.php?next=profile.php', $page->url);
    $page->post('login.php', ['email' => 'next@example.com', 'password' => PASSWORD, 'next' => 'profile.php']);
    check($page->url === 'profile.php', $page->url);
    foreach (['https://evil.example', '//evil.example/a.php', "profile.php\r\nX: y"] as $next) {
        $page = visitor()->get('login.php')->post('login.php', ['email' => 'next@example.com', 'password' => PASSWORD, 'next' => $next]);
        check($page->url === 'dashboard.php', "$next led to {$page->url}");
    }
});

test('UC-02: guessing passwords is stopped after 10 tries', function () {
    student('guess@example.com');
    $browser = visitor()->get('login.php');
    for ($i = 0; $i < 10; $i++) {
        $browser->post('login.php', ['email' => 'guess@example.com', 'password' => "wrong-$i"]);
    }
    $browser->post('login.php', ['email' => 'guess@example.com', 'password' => PASSWORD]);
    check($browser->sees('Too many attempts'), 'the right password still worked');
    query("UPDATE auth_attempts SET attempted_at = attempted_at - INTERVAL 16 MINUTE WHERE email = 'guess@example.com'");
    $browser->post('login.php', ['email' => 'guess@example.com', 'password' => PASSWORD]);
    check($browser->url === 'dashboard.php' || $browser->url === 'choose-branch.php', 'still blocked after the wait');
});

test('UC-02: a suspended student is logged out and cannot log in', function () {
    $browser = student('suspended@example.com');
    query("UPDATE students SET status = 'suspended' WHERE email = 'suspended@example.com'");
    check($browser->get('dashboard.php')->url === 'login.php?next=dashboard.php', 'the open session still works');
    $browser->post('login.php', ['email' => 'suspended@example.com', 'password' => PASSWORD]);
    check($browser->sees('This account is suspended'), 'login was allowed');
});

test('UC-02: logging in gives a new session id', function () {
    student('fixation@example.com');
    $browser = visitor()->get('login.php');
    $before = $browser->cookie();
    $browser->post('login.php', ['email' => 'fixation@example.com', 'password' => PASSWORD]);
    check($before !== null && $browser->cookie() !== $before, 'the id stayed the same');
    check(stripos($browser->headers, 'httponly') !== false, 'the cookie is readable by scripts');
});

test('UC-03: changing the password needs the current one and a matching confirmation', function () {
    $browser = student('change@example.com');
    $other = visitor()->get('login.php')->post('login.php', ['email' => 'change@example.com', 'password' => PASSWORD]);
    $browser->get('profile.php')->post('profile.php', ['form' => 'password', 'current_password' => 'wrong', 'password' => 'new-password-2', 'confirmation' => 'different']);
    check($browser->status === 422 && $browser->sees('This is not your current password') && $browser->sees("The passwords don't match"), 'the errors are missing');
    $browser->post('profile.php', ['form' => 'password', 'current_password' => PASSWORD, 'password' => 'new-password-2', 'confirmation' => 'new-password-2']);
    check($browser->url === 'profile.php' && $browser->sees('Password changed'), 'not changed');
    check($other->get('dashboard.php')->url === 'login.php?next=dashboard.php', 'the other device is still logged in');
    $other->post('login.php', ['email' => 'change@example.com', 'password' => 'new-password-2']);
    check($other->url === 'dashboard.php', 'the new password does not work');
});

test('UC-03: a forgotten password is reset with a link that works once', function () use ($mailLog) {
    $old = student('forgot@example.com');
    $browser = visitor()->get('forgot-password.php')->post('forgot-password.php', ['email' => 'unknown@example.com']);
    check($browser->sees('Check your email') && !is_file($mailLog), 'an unknown email is treated differently');
    $browser->get('forgot-password.php')->post('forgot-password.php', ['email' => 'forgot@example.com']);
    check($browser->sees('Check your email'), 'no confirmation');
    check((bool) preg_match('/token=(\w+)/', file_get_contents($mailLog), $match), 'no link was sent');
    $token = $match[1];
    check((int) value('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]) === 0, 'the link is stored readable');
    $browser->get("reset-password.php?token=$token")->post('reset-password.php', ['token' => $token, 'password' => 'brand-new-3', 'confirmation' => 'brand-new-3']);
    check($browser->url === 'login.php' && $browser->sees('Password changed'), "went to {$browser->url}");
    check($old->get('dashboard.php')->url === 'login.php?next=dashboard.php', 'old sessions still work');
    check($browser->get("reset-password.php?token=$token")->status === 400, 'the link works twice');
    $browser->get('login.php')->post('login.php', ['email' => 'forgot@example.com', 'password' => 'brand-new-3']);
    check($browser->url === 'dashboard.php', 'the new password does not work');
});

test('UC-03: the link is sent through the mail server, and a server that fails is not shown', function () {
    student('smtp@example.com');
    $inbox = sys_get_temp_dir() . '/darbi-inbox-' . PORT . '.txt';
    foreach (['accept' => 'token=', 'refuse' => 'AUTH'] as $mode => $expected) {
        @unlink($inbox);
        $smtp = proc_open([PHP_BINARY, __DIR__ . '/smtp-server.php', (string) (PORT + 100), $inbox, $mode], [2 => ['file', 'NUL', 'w']], $pipes);
        $site = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . (PORT + 200), '-t', dirname(__DIR__)], [2 => ['file', 'NUL', 'w']], $pipes, null, ['DARBI_MAIL_SERVER' => 'smtp://127.0.0.1:' . (PORT + 100)] + getenv());
        try {
            for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', PORT + 200); $i++) {
                usleep(100_000);
            }
            $browser = new Browser('http://127.0.0.1:' . (PORT + 200));
            $browser->get('forgot-password.php')->post('forgot-password.php', ['email' => 'smtp@example.com']);
            check($browser->status === 200 && $browser->sees('Check your email') && str_ends_with(trim($browser->body), '</html>'), 'the page is not complete');
            for ($i = 0; $i < 50 && !str_contains((string) @file_get_contents($inbox), $mode === 'accept' ? 'QUIT' : base64_encode("\0darbi@example.com\0testpassword")); $i++) {
                usleep(100_000);
            }
            $received = (string) @file_get_contents($inbox);
            // The body is base64, and the password is sent without its spaces.
            $text = base64_decode(explode("\r\n.\r\n", explode("\r\n\r\n", $received, 2)[1] ?? '')[0]);
            check(str_contains($mode === 'accept' ? $text : $received, $expected), "nothing arrived: $received");
            check(str_contains($received, base64_encode("\0darbi@example.com\0testpassword")), 'wrong login');
            if ($mode === 'accept') {
                check(str_contains($received, 'RCPT TO:<smtp@example.com>') && str_contains($received, 'From: Darbi <darbi@example.com>'), 'wrong addresses');
                preg_match('/token=(\w+)/', $text, $match);
                check(visitor()->get("reset-password.php?token={$match[1]}")->status === 200, 'the link does not work');
            }
        } finally {
            proc_terminate($smtp);
            proc_terminate($site);
        }
    }
    @unlink($inbox);
});

test('UC-03: an expired reset link is refused', function () use ($mailLog) {
    student('expired@example.com');
    visitor()->get('forgot-password.php')->post('forgot-password.php', ['email' => 'expired@example.com']);
    preg_match_all('/token=(\w+)/', file_get_contents($mailLog), $matches);
    query('UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 SECOND');
    check(visitor()->get('reset-password.php?token=' . end($matches[1]))->status === 400, 'it still works');
});

test('UC-04: logout ends the session and shows the login page, also when it had expired', function () {
    $browser = student('logout@example.com');
    $browser->get('profile.php')->post('logout.php', []);
    check($browser->url === 'login.php' && $browser->sees('You are logged out'), $browser->url);
    check($browser->get('dashboard.php')->url === 'login.php?next=dashboard.php', 'still logged in');
    check(visitor()->post('logout.php', [])->url === 'login.php', 'an expired session does not lead to the login page');
});

test('UC-05: a new student must choose a branch before anything else', function () {
    $browser = student('branch@example.com', null);
    check($browser->url === 'choose-branch.php', "after login: {$browser->url}");
    foreach (['dashboard.php', 'subjects.php', 'profile.php'] as $page) {
        check($browser->get($page)->url === 'choose-branch.php', "$page opened without a branch");
    }
    check($browser->sees('Log out') && !$browser->sees('href="profile.php"'), 'the page has no way out');
    foreach ([[], ['branch' => 'medical']] as $fields) {
        check($browser->post('choose-branch.php', $fields)->status === 422 && $browser->sees('Choose your branch to continue'), 'no message');
    }
    $browser->post('choose-branch.php', ['branch' => 'literary']);
    check($browser->url === 'subjects.php' && $browser->sees('Literary branch'), $browser->url);
    check($browser->get('choose-branch.php')->url === 'dashboard.php', 'the question comes back');
});

test('UC-06: the profile changes name and branch, and the subjects follow', function () {
    query("INSERT INTO subjects (subject_name, branch) VALUES ('Physics', 'scientific'), ('History', 'literary')");
    $browser = student('profile@example.com');
    check($browser->get('subjects.php')->sees('Physics') && !$browser->sees('History') && $browser->sees('Mathematics'), 'wrong scientific subjects');
    $browser->get('profile.php')->post('profile.php', ['form' => 'details', 'name' => '<b>Name</b>', 'email' => 'profile@example.com', 'branch' => 'literary']);
    check($browser->url === 'subjects.php' && $browser->sees('History') && !$browser->sees('Physics'), 'wrong literary subjects');
    $hidden = value("SELECT subject_id FROM subjects WHERE subject_name = 'Physics'");
    check($browser->get("subjects.php?id=$hidden")->status === 404, 'a subject of the other branch opened');
    check(str_contains($browser->get('dashboard.php')->body, '&lt;b&gt;Name'), 'the name is not escaped');
});

test('UC-06: changing the email needs the current password and a free address', function () {
    student('busy@example.com');
    $browser = student('email@example.com')->get('profile.php');
    $details = ['form' => 'details', 'name' => 'Test Student', 'branch' => 'scientific'];
    $browser->post('profile.php', $details + ['email' => 'moved@example.com']);
    check($browser->status === 422 && $browser->sees('Enter your current password'), 'changed without the password');
    $browser->post('profile.php', $details + ['email' => 'busy@example.com', 'current_password' => PASSWORD]);
    check($browser->status === 422 && $browser->sees('already exists'), 'took a used address');
    $browser->post('profile.php', $details + ['email' => 'moved@example.com', 'current_password' => PASSWORD]);
    check($browser->url === 'profile.php' && $browser->sees('Changes saved'), 'not saved');
});

test('Admins: an admin adds and deletes other admins, but not their own account', function () {
    $boss = admin('boss@example.com');
    $account = ['action' => 'new', 'name' => 'New Admin', 'email' => 'added@example.com', 'password' => PASSWORD, 'confirmation' => PASSWORD];
    $boss->get('admins.php')->post('admins.php', $account);
    check($boss->sees('Account created'), 'not created');
    $boss->post('admins.php', $account);
    check($boss->status === 422 && $boss->sees('already exists'), 'the same email was used twice');
    $id = (int) value("SELECT admin_id FROM admins WHERE email = 'added@example.com'");
    $added = visitor()->get('login.php')->post('login.php', ['email' => 'added@example.com', 'password' => PASSWORD]);
    check($added->url === 'admin.php', "the new admin: {$added->url}");

    $added->get('edit-subject.php')->post('edit-subject.php', ['name' => 'Kept', 'branch' => 'both', 'description' => '']);
    check((int) value("SELECT admin_id FROM subjects WHERE subject_name = 'Kept'") === $id, 'who added the subject is not saved');

    $own = (int) value("SELECT admin_id FROM admins WHERE email = 'boss@example.com'");
    $boss->get('admins.php')->post('admins.php', ['action' => 'delete', 'id' => $own]);
    check($boss->sees("You can't delete your own account") && find_account('admin', $own) !== null, 'deleted their own account');
    $student = student('not-admin@example.com');
    $student->get('profile.php')->post('admins.php', ['action' => 'delete', 'id' => $id]);
    check($student->status === 403 && find_account('admin', $id) !== null, 'a student deleted an admin');

    $boss->post('admins.php', ['action' => 'delete', 'id' => $id]);
    check($boss->sees('is deleted') && find_account('admin', $id) === null, 'not deleted');
    check(str_starts_with($added->get('admin.php')->url, 'login.php'), 'the deleted admin is still logged in');
    check((int) value("SELECT COUNT(*) FROM subjects WHERE subject_name = 'Kept'") === 1, 'the subject went with the admin');
    check(!delete_admin($id, $own) && find_account('admin', $own) !== null, 'a deleted admin deleted another');
});

test('Security: a form without the right token changes nothing', function () {
    $browser = student('token@example.com');
    $browser->get('profile.php')->post('profile.php', ['form_token' => 'wrong', 'form' => 'details', 'name' => 'Attacker', 'email' => 'token@example.com', 'branch' => 'literary']);
    check($browser->sees('Please try again'), 'no message');
    check(value("SELECT full_name FROM students WHERE email = 'token@example.com'") === 'Test Student', 'the form was accepted');
});

test('Every page is kept out of search results', function () {
    foreach (['index.php', 'login.php', 'signup.php', 'forgot-password.php'] as $page) {
        check(str_contains(visitor()->get($page)->body, 'noindex, nofollow'), "$page can be indexed");
    }
});
