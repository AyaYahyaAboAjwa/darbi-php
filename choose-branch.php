<?php
// UC-05: the student chooses a branch at the first login. Later changes are made in the profile.
require __DIR__ . '/app/bootstrap.php';

$user = require_role('student');
if ($user['branch']) {
    redirect('dashboard.php');
}
$error = null;
if (is_post()) {
    $branch = input('branch');
    if (isset(BRANCHES[$branch])) {
        query('UPDATE students SET branch = ? WHERE student_id = ?', [$branch, $user['id']]);
        flash('Saved. These are the subjects of the ' . strtolower(BRANCHES[$branch]) . ' branch.');
        redirect('subjects.php');
    }
    $error = 'Choose your branch to continue';
    http_response_code(422);
}

page_start('Choose your branch');
?>
<form class="card narrow form" method="post" novalidate>
  <h1>Choose your academic branch</h1>
  <p class="muted">Darbi shows you the subjects of your branch. You can change it later in My Account.</p>
  <?= token_field() ?>
  <?php branch_choice(null, $error) ?>
  <button class="btn btn-primary">Continue</button>
</form>
<form class="center-block" method="post" action="logout.php">
  <?= token_field() ?>
  <button class="link-button">Log out</button>
</form>
<?php page_end();
