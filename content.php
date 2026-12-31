<?php
// UC-16: the subjects that this account manages.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

$user = require_role(...STAFF);
$isTeacher = $user['role'] === 'teacher';

if (is_post()) {
    // Deleting and ordering whole subjects is only for admins.
    require_role('admin', 'super_admin');
    $id = (int) input('id');
    $subject = managed_subject($user, $id);
    if (input('action') === 'delete') {
        delete_with_files('subject_id = ?', [$id], fn () => query('DELETE FROM subjects WHERE subject_id = ?', [$id]));
        flash('"' . $subject['subject_name'] . '" is deleted');
    } elseif (in_array(input('action'), ['up', 'down'], true)) {
        move_item('subjects', 'subject_id', $id, input('action'));
    }
    redirect('content.php');
}

$subjects = rows(
    'SELECT s.*, a.full_name AS teacher,
        (SELECT COUNT(*) FROM lessons WHERE subject_id = s.subject_id) AS lessons,
        (SELECT COUNT(*) FROM resources WHERE subject_id = s.subject_id) AS files,
        (SELECT COUNT(*) FROM quizzes WHERE subject_id = s.subject_id AND deleted = 0) AS quizzes
     FROM subjects s LEFT JOIN admins a ON a.admin_id = s.admin_id
     WHERE ? = 0 OR s.admin_id = ? ORDER BY s.position, s.subject_id',
    [(int) $isTeacher, $user['id']],
);

page_start('Content', 'content.php');
?>
<div class="page-head">
  <h1><?= $isTeacher ? 'Your subjects' : 'Content' ?></h1>
  <a class="btn btn-primary" href="edit-subject.php"><?= icon('plus') ?>New subject</a>
</div>
<section class="card">
  <?php if (!$subjects): ?>
  <p class="muted"><?= $isTeacher ? 'You have no subjects yet. Add one, or ask an admin to put you in charge of one.' : 'No subjects have been added yet.' ?></p>
  <?php endif ?>
  <ul class="items">
    <?php foreach ($subjects as $i => $subject): ?>
    <li>
      <a class="item" href="manage-subject.php?id=<?= $subject['subject_id'] ?>">
        <strong><bdi><?= e($subject['subject_name']) ?></bdi></strong>
        <small>
          <?= $subject['branch'] ? BRANCHES[$subject['branch']] . ' branch' : 'Both branches' ?> ·
          <?= count_label($subject['lessons'], 'lesson', 'lessons') ?> · <?= count_label($subject['files'], 'file', 'files') ?>
          <?php if (!$isTeacher): ?>· <?= $subject['teacher'] ? '<bdi>' . e($subject['teacher']) . '</bdi>' : 'No teacher' ?><?php endif ?>
        </small>
      </a>
      <?php if (!$isTeacher): ?>
      <div class="item-actions">
        <?php
        if ($i > 0) {
            action_button('up', $subject['subject_id'], 'arrow-up', 'Move up');
        }
        if ($i < count($subjects) - 1) {
            action_button('down', $subject['subject_id'], 'arrow-down', 'Move down');
        }
        action_button('delete', $subject['subject_id'], 'trash-2', 'Delete ' . $subject['subject_name'],
            "Delete \"{$subject['subject_name']}\" with its " . count_label($subject['lessons'], 'lesson', 'lessons') . ', ' . count_label($subject['files'], 'file', 'files') . ' and ' . count_label($subject['quizzes'], 'quiz', 'quizzes') . "? Students also lose their results in it. This can't be undone.");
        ?>
      </div>
      <?php endif ?>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php page_end();
