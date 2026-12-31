<?php
// The super admin adds staff accounts and changes their roles.
require __DIR__ . '/app/bootstrap.php';

const ROLE_HINTS = [
    'teacher' => 'Manages only their own subjects.',
    'admin' => 'Manages all content, quizzes and student accounts.',
    'super_admin' => 'Can do everything, including adding staff and changing roles.',
];

$user = require_role('super_admin');
$new = ['name' => '', 'email' => '', 'role' => 'teacher'];
$errors = [];

if (is_post() && input('form') === 'role') {
    $id = (int) input('id');
    $role = input('role');
    if (!isset(STAFF_ROLES[$role])) {
        flash('Choose a role from the list.', 'error');
    } elseif ($id === $user['id']) {
        // So a super admin always remains.
        flash("You can't change your own role. Ask another super admin.", 'error');
    } else {
        $done = transaction(function () use ($user, $id, $role) {
            // One change at a time: two super admins demoting each other at once would leave none.
            $superAdmins = query("SELECT admin_id FROM admins WHERE role = 'super_admin' ORDER BY admin_id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            return in_array($user['id'], $superAdmins, true)
                && query('UPDATE admins SET role = ? WHERE admin_id = ?', [$role, $id]);
        });
        $account = find_account('admin', $id);
        if ($done && $account) {
            flash($account['full_name'] . ' is now: ' . STAFF_ROLES[$role]);
        } else {
            flash('This account no longer exists.', 'error');
        }
    }
    redirect('staff.php');
}

if (is_post() && input('form') === 'new') {
    $new = ['name' => input('name'), 'email' => strtolower(input('email')), 'role' => input('role')];
    $password = input_password('password');
    $errors = array_filter([
        'name' => check_name($new['name']),
        'email' => check_email($new['email']),
        'password' => check_new_password($password),
        'confirmation' => check_confirmation($password, input_password('confirmation')),
        'role' => isset(STAFF_ROLES[$new['role']]) ? null : 'Choose a role from the list',
    ]);
    if (!$errors && !create_account($new['name'], $new['email'], $password, $new['role'])) {
        $errors['email'] = 'An account with this email already exists';
    }
    if (!$errors) {
        flash('Account created');
        redirect('staff.php');
    }
    http_response_code(422);
}

$staff = rows('SELECT admin_id, full_name, email, role FROM admins ORDER BY full_name, admin_id');

function role_options(string $selected): void
{
    foreach (STAFF_ROLES as $value => $label) {
        echo '<option value="' . $value . '"' . ($value === $selected ? ' selected' : '') . '>' . $label . '</option>';
    }
}

page_start('Staff', 'staff.php');
?>
<h1 class="page-title">Staff</h1>
<div class="stack">
  <section class="card">
    <h2>Accounts and roles</h2>
    <p class="muted small">A new role works right away; the person doesn't need to log in again.</p>
    <ul class="people">
      <?php foreach ($staff as $person): $self = $person['admin_id'] === $user['id']; ?>
      <li>
        <div>
          <strong><bdi><?= e($person['full_name']) ?></bdi><?= $self ? ' (you)' : '' ?></strong>
          <span class="muted small"><?= e($person['email']) ?></span>
        </div>
        <?php if ($self): ?>
        <span class="pill"><?= STAFF_ROLES[$person['role']] ?></span>
        <?php else: ?>
        <form method="post" data-confirm="Change the role of <?= e($person['full_name']) ?>?">
          <?= token_field() ?>
          <input type="hidden" name="form" value="role">
          <input type="hidden" name="id" value="<?= $person['admin_id'] ?>">
          <select name="role" aria-label="Role of <?= e($person['full_name']) ?>"><?php role_options($person['role']) ?></select>
          <button class="btn btn-outline">Change</button>
        </form>
        <?php endif ?>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
  <form class="card form" method="post" novalidate>
    <h2>New staff account</h2>
    <?= token_field() ?>
    <input type="hidden" name="form" value="new">
    <?php
    field('Name', 'name', ['value' => $new['name'], 'error' => $errors['name'] ?? null, 'autocomplete' => 'off']);
    field('Email', 'email', ['type' => 'email', 'value' => $new['email'], 'error' => $errors['email'] ?? null, 'autocomplete' => 'off']);
    field('First password', 'password', ['type' => 'password', 'error' => $errors['password'] ?? null, 'hint' => 'Give it to the person yourself. They can change it in My Account.', 'autocomplete' => 'new-password']);
    field('Confirm first password', 'confirmation', ['type' => 'password', 'error' => $errors['confirmation'] ?? null, 'autocomplete' => 'new-password']);
    ?>
    <div class="field">
      <label for="f-role">Role</label>
      <select id="f-role" name="role" aria-describedby="f-role-note"><?php role_options($new['role']) ?></select>
      <?php if (isset($errors['role'])): ?>
      <p id="f-role-note" class="error"><?= e($errors['role']) ?></p>
      <?php else: ?>
      <p id="f-role-note" class="hint"><?php foreach (ROLE_HINTS as $role => $hint) { echo '<b>' . STAFF_ROLES[$role] . ':</b> ' . $hint . '<br>'; } ?></p>
      <?php endif ?>
    </div>
    <button class="btn btn-primary">Create account</button>
  </form>
</div>
<?php page_end();
