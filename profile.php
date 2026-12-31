<?php
// UC-06: account details and branch. UC-03: changing the password.
require __DIR__ . '/app/bootstrap.php';

$user = require_role('student', ...STAFF);
$isStudent = $user['type'] === 'student';
$form = input('form');
$name = $user['full_name'];
$email = $user['email'];
$branch = $user['branch'];
$errors = [];

/** The current password is asked for before anything that could take over the account. */
$checkCurrent = function () use ($user): ?string {
    $password = input_password('current_password');
    if ($password === '') {
        return 'Enter your current password to make this change';
    }
    if (too_many_attempts('login', $user['email'])) {
        return 'Too many attempts. Wait ' . ATTEMPT_MINUTES . ' minutes, then try again.';
    }
    if (!password_verify($password, $user['password_hash'])) {
        record_attempt('login', $user['email']);
        return 'This is not your current password';
    }
    return null;
};

if (is_post() && $form === 'details') {
    $name = input('name');
    $email = strtolower(input('email'));
    $branch = $isStudent ? input('branch') : null;
    $errors = array_filter([
        'name' => check_name($name),
        'email' => check_email($email),
        'branch' => $isStudent && !isset(BRANCHES[$branch]) ? 'Choose your branch' : null,
        'email_password' => $email !== $user['email'] ? $checkCurrent() : null,
    ]);
    if (!$errors && !update_details($user, $name, $email, $branch)) {
        $errors['email'] = 'An account with this email already exists';
    }
    if (!$errors) {
        if ($branch !== $user['branch']) {
            flash('Changes saved. These are the subjects of the ' . strtolower(BRANCHES[$branch]) . ' branch.');
            redirect('subjects.php');
        }
        flash('Changes saved');
        redirect('profile.php');
    }
    http_response_code(422);
}

if (is_post() && $form === 'password') {
    $password = input_password('password');
    $errors = array_filter([
        'current_password' => $checkCurrent(),
        'password' => check_new_password($password),
        'confirmation' => check_confirmation($password, input_password('confirmation')),
    ]);
    if (!$errors) {
        set_password($user['type'], $user['id'], $password);
        // Other devices are logged out; this one stays.
        start_login(find_account($user['type'], $user['id']));
        flash('Password changed');
        redirect('profile.php');
    }
    http_response_code(422);
}

page_start('My Account', 'profile.php');
?>
<div class="profile">
  <div class="card profile-card">
    <div class="avatar"><?= icon('user') ?></div>
    <h1><bdi><?= e($user['full_name']) ?></bdi></h1>
    <?php if ($isStudent): ?>
    <p class="muted small"><?= e($user['grade']) ?></p>
    <span class="pill"><?= BRANCHES[$user['branch']] ?> branch</span>
    <?php else: ?>
    <span class="pill"><?= STAFF_ROLES[$user['role']] ?></span>
    <?php endif ?>
    <form method="post" action="logout.php">
      <?= token_field() ?>
      <button class="btn btn-outline">Log out</button>
    </form>
  </div>
  <div class="stack">
    <form class="card form" method="post" novalidate>
      <h2>Personal details</h2>
      <?= token_field() ?>
      <input type="hidden" name="form" value="details">
      <?php
      field('Name', 'name', ['value' => $name, 'error' => $errors['name'] ?? null, 'autocomplete' => 'name']);
      field('Email', 'email', ['type' => 'email', 'value' => $email, 'error' => $errors['email'] ?? null, 'autocomplete' => 'email']);
      ?>
      <div data-show-when-changed="f-email">
        <?php field('Current password', 'current_password', ['id' => 'f-email-password', 'type' => 'password', 'error' => $errors['email_password'] ?? null, 'hint' => 'Needed only to change your email', 'autocomplete' => 'current-password']) ?>
      </div>
      <?php if ($isStudent) {
          branch_choice($branch, $errors['branch'] ?? null);
      } ?>
      <button class="btn btn-primary">Save changes</button>
    </form>
    <form class="card form" method="post" novalidate>
      <h2>Change password</h2>
      <?= token_field() ?>
      <input type="hidden" name="form" value="password">
      <?php
      field('Current password', 'current_password', ['type' => 'password', 'error' => $errors['current_password'] ?? null, 'autocomplete' => 'current-password']);
      field('New password', 'password', ['type' => 'password', 'error' => $errors['password'] ?? null, 'hint' => 'At least 8 characters', 'autocomplete' => 'new-password']);
      field('Confirm new password', 'confirmation', ['type' => 'password', 'error' => $errors['confirmation'] ?? null, 'autocomplete' => 'new-password']);
      ?>
      <button class="btn btn-primary">Change password</button>
    </form>
  </div>
</div>
<?php page_end();
