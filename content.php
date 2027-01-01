<?php
// UC-16: all subjects.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

require_role('admin');

if (is_post()) {
    $id = (int) input('id');
    $subject = managed_subject($id);
    if (input('action') === 'delete') {
        delete_with_files('subject_id = ?', [$id], fn () => query('DELETE FROM subjects WHERE subject_id = ?', [$id]));
        flash('"' . $subject['subject_name'] . '" is deleted');
    } elseif (in_array(input('action'), ['up', 'down'], true)) {
        move_item('subjects', 'subject_id', $id, input('action'));
    }
    redirect('content.php');
}

$subjects = rows(
    'SELECT s.*,
        (SELECT COUNT(*) FROM lessons WHERE subject_id = s.subject_id) AS lessons,
        (SELECT COUNT(*) FROM resources WHERE subject_id = s.subject_id) AS files,
        (SELECT COUNT(*) FROM quizzes WHERE subject_id = s.subject_id AND deleted = 0) AS quizzes
     FROM subjects s ORDER BY s.position, s.subject_id',
);

page_start('Content', 'content.php');
?>
<div class="page-head">
  <h1>Content</h1>
  <a class="btn btn-primary" href="edit-subject.php"><?= icon('plus') ?>New subject</a>
</div>
<section class="card">
  <?php if (!$subjects): ?>
  <p class="muted">No subjects have been added yet.</p>
  <?php endif ?>
  <ul class="items">
    <?php foreach ($subjects as $i => $subject): ?>
    <li>
      <a class="item" href="manage-subject.php?id=<?= $subject['subject_id'] ?>">
        <strong><bdi><?= e($subject['subject_name']) ?></bdi></strong>
        <small>
          <?= $subject['branch'] ? BRANCHES[$subject['branch']] . ' branch' : 'Both branches' ?> ·
          <?= count_label($subject['lessons'], 'lesson', 'lessons') ?> · <?= count_label($subject['files'], 'file', 'files') ?>
        </small>
      </a>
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
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php page_end();
