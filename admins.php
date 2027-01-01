<?php
// Admins add other admins, and remove them.
require __DIR__ . '/app/bootstrap.php';

$user = require_role('admin');
$new = ['name' => '', 'email' => ''];
$errors = [];

if (is_post() && input('action') === 'delete') {
    $id = (int) input('id');
    $account = find_account('admin', $id);
    if ($id === $user['id']) {
        // So an admin always remains.
        flash("You can't delete your own account. Ask another admin.", 'error');
    } elseif ($account && delete_admin($user['id'], $id)) {
        flash('The account of ' . $account['full_name'] . ' is deleted');
    } else {
        flash('This account no longer exists.', 'error');
    }
    redirect('admins.php');
}

if (is_post()) {
    $new = ['name' => input('name'), 'email' => strtolower(input('email'))];
    $password = input_password('password');
    $errors = array_filter([
        'name' => check_name($new['name']),
        'email' => check_email($new['email']),
        'password' => check_new_password($password),
        'confirmation' => check_confirmation($password, input_password('confirmation')),
    ]);
    if (!$errors && !create_account($new['name'], $new['email'], $password, 'admin')) {
        $errors['email'] = 'An account with this email already exists';
    }
    if (!$errors) {
        flash('Account created');
        redirect('admins.php');
    }
    http_response_code(422);
}

$admins = rows('SELECT admin_id, full_name, email FROM admins ORDER BY full_name, admin_id');

page_start('Admins', 'admins.php');
?>
<h1 class="page-title">Admins</h1>
<div class="stack">
  <section class="card">
    <h2>Accounts</h2>
    <p class="muted small">Every admin manages all content, quizzes, students and admins.</p>
    <ul class="people">
      <?php foreach ($admins as $person): $self = $person['admin_id'] === $user['id']; ?>
      <li>
        <div>
          <strong><bdi><?= e($person['full_name']) ?></bdi><?= $self ? ' (you)' : '' ?></strong>
          <span class="muted small"><?= e($person['email']) ?></span>
        </div>
        <?php
        if (!$self) {
            action_button('delete', $person['admin_id'], 'trash-2', 'Delete ' . $person['full_name'],
                "Delete the admin account of {$person['full_name']}? Subjects and quizzes stay. This can't be undone.");
        }
        ?>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
  <form class="card form" method="post" novalidate>
    <h2>New admin</h2>
    <?= token_field() ?>
    <input type="hidden" name="action" value="new">
    <?php
    field('Name', 'name', ['value' => $new['name'], 'error' => $errors['name'] ?? null, 'autocomplete' => 'off']);
    field('Email', 'email', ['type' => 'email', 'value' => $new['email'], 'error' => $errors['email'] ?? null, 'autocomplete' => 'off']);
    field('First password', 'password', ['type' => 'password', 'error' => $errors['password'] ?? null, 'hint' => 'Give it to the person yourself. They can change it in My Account.', 'autocomplete' => 'new-password']);
    field('Confirm first password', 'confirmation', ['type' => 'password', 'error' => $errors['confirmation'] ?? null, 'autocomplete' => 'new-password']);
    ?>
    <button class="btn btn-primary">Create account</button>
  </form>
</div>
<?php page_end();
