<?php
// UC-01: a new student creates an account.
require __DIR__ . '/app/bootstrap.php';

if ($user = current_user()) {
    redirect(home_of($user));
}
$name = input('name');
$email = strtolower(input('email'));
$errors = [];

if (is_post()) {
    $password = input_password('password');
    $errors = array_filter([
        'name' => check_name($name),
        'email' => check_email($email),
        'password' => check_new_password($password),
        'confirmation' => check_confirmation($password, input_password('confirmation')),
    ]);
    if (!$errors && !create_account($name, $email, $password)) {
        $errors['email'] = 'An account with this email already exists';
    }
    if (!$errors) {
        flash('Your account is ready. Log in to start.');
        redirect('login.php');
    }
    http_response_code(422);
}

page_start('Sign up');
?>
<form class="card narrow form" method="post" novalidate>
  <h1>Create an account</h1>
  <?= token_field() ?>
  <?php
  field('Full name', 'name', ['value' => $name, 'error' => $errors['name'] ?? null, 'autocomplete' => 'name']);
  field('Email', 'email', ['type' => 'email', 'value' => $email, 'error' => $errors['email'] ?? null, 'autocomplete' => 'email']);
  field('Password', 'password', ['type' => 'password', 'error' => $errors['password'] ?? null, 'hint' => 'At least 8 characters', 'autocomplete' => 'new-password']);
  field('Confirm password', 'confirmation', ['type' => 'password', 'error' => $errors['confirmation'] ?? null, 'autocomplete' => 'new-password']);
  ?>
  <button class="btn btn-primary">Sign up</button>
  <p class="muted small center">Already have an account? <a class="link" href="login.php">Log in</a></p>
</form>
<?php page_end();
