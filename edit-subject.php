<?php
// UC-16: adds a subject, or changes its details.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

$user = require_role(...STAFF);
$isTeacher = $user['role'] === 'teacher';
$id = query_id();
$subject = isset($_GET['id'])
    ? managed_subject($user, $id)
    : ['subject_name' => '', 'branch' => null, 'description' => '', 'admin_id' => $isTeacher ? $user['id'] : null];
$teachers = [];
foreach (rows('SELECT admin_id, full_name, role FROM admins ORDER BY full_name, admin_id') as $person) {
    $teachers[$person['admin_id']] = $person['full_name'] . ' (' . STAFF_ROLES[$person['role']] . ')';
}
$errors = [];

if (is_post()) {
    $branch = input('branch');
    $subject['subject_name'] = input('name');
    $subject['branch'] = $branch === 'both' ? null : $branch;
    $subject['description'] = input('description');
    if (!$isTeacher) {
        // A teacher can't give a subject away.
        $subject['admin_id'] = input('teacher') === '' ? null : (int) input('teacher');
    }
    $errors = array_filter([
        'name' => check_title($subject['subject_name'], 100),
        'branch' => $branch !== 'both' && !isset(BRANCHES[$branch]) ? 'Choose a branch' : null,
        'description' => check_text($subject['description'], 1000),
        'teacher' => !$isTeacher && $subject['admin_id'] !== null && !isset($teachers[$subject['admin_id']]) ? 'Choose a person from the list' : null,
    ]);
    if (!$errors) {
        $values = [$subject['subject_name'], $subject['branch'], $subject['description'] ?: null, $subject['admin_id']];
        if ($id) {
            query('UPDATE subjects SET subject_name = ?, branch = ?, description = ?, admin_id = ? WHERE subject_id = ?', [...$values, $id]);
        } else {
            query('INSERT INTO subjects (subject_name, branch, description, admin_id, position) VALUES (?, ?, ?, ?, ?)', [...$values, next_position('subjects')]);
            $id = (int) db()->lastInsertId();
        }
        flash('Subject saved');
        redirect('manage-subject.php?id=' . $id);
    }
    http_response_code(422);
}

page_start($id ? 'Edit subject' : 'New subject', 'content.php');
?>
<form class="card form editor" method="post" novalidate>
  <h1><?= $id ? 'Edit subject' : 'New subject' ?></h1>
  <?= token_field() ?>
  <?php
  field('Name', 'name', ['value' => $subject['subject_name'], 'error' => $errors['name'] ?? null, 'autocomplete' => 'off']);
  select_field('Branch', 'branch', ['both' => 'Both branches'] + BRANCHES, $subject['branch'] ?? 'both', $errors['branch'] ?? null);
  text_area('Description', 'description', (string) $subject['description'], 3, $errors['description'] ?? null, 'Optional');
  if (!$isTeacher) {
      select_field('Teacher', 'teacher', ['' => 'No teacher'] + $teachers, $subject['admin_id'], $errors['teacher'] ?? null);
  }
  ?>
  <div class="buttons">
    <button class="btn btn-primary">Save subject</button>
    <a class="btn btn-outline" href="<?= $id ? 'manage-subject.php?id=' . $id : 'content.php' ?>">Cancel</a>
  </div>
</form>
<?php page_end();
