<?php
// UC-03, forgotten password: asks for a link by email.
require __DIR__ . '/app/bootstrap.php';

$email = strtolower(input('email'));
$error = null;
$sent = false;
$send = null;

if (is_post()) {
    $error = check_email($email);
    if (!$error && too_many_attempts('reset', $email)) {
        $error = 'Too many requests. Wait ' . ATTEMPT_MINUTES . ' minutes, then try again.';
    }
    if ($error) {
        http_response_code(422);
    } else {
        record_attempt('reset', $email);
        if ($account = find_account_by_email($email)) {
            $text = "Open this link to choose a new password for Darbi. It works once, for one hour.\n\n" . create_reset_link($account)
                . "\n\nIf you didn't ask for it, ignore this email. Your password stays the same.\n";
            $send = fn () => send_mail($email, 'Choose a new Darbi password', $text);
            if (!mail_is_set_up()) {
                $send();
                $send = null;
            }
        }
        $sent = true;
    }
}

page_start('Forgot password');
if ($sent): ?>
<div class="card narrow form" role="status">
  <h1>Check your email</h1>
  <p class="muted">If <strong dir="auto"><?= e($email) ?></strong> has an account, we sent a link to choose a new password. It works for one hour.</p>
  <p class="muted small">Nothing after a few minutes? Look in Spam, then try again.</p>
  <a class="btn btn-outline" href="login.php">Back to log in</a>
</div>
<?php else: ?>
<form class="card narrow form" method="post" novalidate>
  <h1>Forgot your password?</h1>
  <p class="muted">Enter your email and we'll send you a link to choose a new one.</p>
  <?= token_field() ?>
  <?php field('Email', 'email', ['type' => 'email', 'value' => $email, 'error' => $error, 'autocomplete' => 'email']) ?>
  <button class="btn btn-primary">Send reset link</button>
  <a class="link small center" href="login.php">Back to log in</a>
</form>
<?php endif;
page_end();
if ($send) {
    // The page comes first: waiting for the mail server would show which emails have an account.
    after_response($send);
}
