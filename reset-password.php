<?php
// UC-03, forgotten password: the page that the emailed link opens.
require __DIR__ . '/app/bootstrap.php';

$token = $_POST['token'] ?? $_GET['token'] ?? '';
if (!is_string($token) || !reset_link_works($token)) {
    message_page(400, "This link doesn't work", 'It has expired or was already used. Ask for a new one.', 'forgot-password.php', 'Get a new link');
}
$errors = [];

if (is_post()) {
    $password = input_password('password');
    $errors = array_filter([
        'password' => check_new_password($password),
        'confirmation' => check_confirmation($password, input_password('confirmation')),
    ]);
    if (!$errors) {
        if (!reset_password($token, $password)) {
            redirect('forgot-password.php');
        }
        flash('Password changed. Log in with your new password.');
        redirect('login.php');
    }
    http_response_code(422);
}

page_start('Choose a new password');
?>
<form class="card narrow form" method="post" action="reset-password.php" novalidate>
  <h1>Choose a new password</h1>
  <?= token_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <?php
  field('New password', 'password', ['type' => 'password', 'error' => $errors['password'] ?? null, 'hint' => 'At least 8 characters', 'autocomplete' => 'new-password']);
  field('Confirm new password', 'confirmation', ['type' => 'password', 'error' => $errors['confirmation'] ?? null, 'autocomplete' => 'new-password']);
  ?>
  <button class="btn btn-primary">Change password</button>
</form>
<?php page_end();
