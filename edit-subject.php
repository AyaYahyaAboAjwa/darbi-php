<?php
// UC-16: adds a subject, or changes its details.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

$user = require_role('admin');
$id = query_id();
$subject = isset($_GET['id'])
    ? managed_subject($id)
    : ['subject_name' => '', 'branch' => null, 'description' => ''];
$errors = [];

if (is_post()) {
    $branch = input('branch');
    $subject['subject_name'] = input('name');
    $subject['branch'] = $branch === 'both' ? null : $branch;
    $subject['description'] = input('description');
    $errors = array_filter([
        'name' => check_title($subject['subject_name'], 100),
        'branch' => $branch !== 'both' && !isset(BRANCHES[$branch]) ? 'Choose a branch' : null,
        'description' => check_text($subject['description'], 1000),
    ]);
    if (!$errors) {
        $values = [$subject['subject_name'], $subject['branch'], $subject['description'] ?: null];
        if ($id) {
            query('UPDATE subjects SET subject_name = ?, branch = ?, description = ? WHERE subject_id = ?', [...$values, $id]);
        } else {
            // admin_id is who added the subject.
            query('INSERT INTO subjects (subject_name, branch, description, admin_id, position) VALUES (?, ?, ?, ?, ?)', [...$values, $user['id'], next_position('subjects')]);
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
  ?>
  <div class="buttons">
    <button class="btn btn-primary">Save subject</button>
    <a class="btn btn-outline" href="<?= $id ? 'manage-subject.php?id=' . $id : 'content.php' ?>">Cancel</a>
  </div>
</form>
<?php page_end();
