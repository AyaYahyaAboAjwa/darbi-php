<?php
// UC-02: students and admins log in, and each goes to their own dashboard.
require __DIR__ . '/app/bootstrap.php';

$next = safe_next($_POST['next'] ?? $_GET['next'] ?? null);
if ($user = current_user()) {
    redirect($next ?? home_of($user));
}
$email = strtolower(input('email'));
$error = null;

if (is_post()) {
    $result = try_login($email, input_password('password'));
    if (is_array($result)) {
        start_login($result);
        redirect($next ?? home_of($result));
    }
    $error = $result;
    http_response_code(422);
}

page_start('Log in');
?>
<form class="card narrow form" method="post" action="login.php" novalidate>
  <h1>Log in</h1>
  <?= token_field() ?>
  <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif ?>
  <?php
  field('Email', 'email', ['type' => 'email', 'value' => $email, 'autocomplete' => 'email']);
  field('Password', 'password', ['type' => 'password', 'autocomplete' => 'current-password']);
  form_error($error);
  ?>
  <a class="link small" href="forgot-password.php">Forgot password?</a>
  <button class="btn btn-primary">Log in</button>
  <p class="muted small center">New to Darbi? <a class="link" href="signup.php">Create an account</a></p>
</form>
<?php page_end();
