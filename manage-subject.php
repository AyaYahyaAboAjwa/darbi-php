<?php
// UC-16: the units, lessons and files of one subject.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

$user = require_role(...STAFF);
$id = query_id();
$subject = managed_subject($user, $id);
$action = input('action');

if (is_post()) {
    $itemId = (int) input('id');
    $move = str_ends_with($action, '-up') ? 'up' : 'down';
    switch ($action) {
        case 'unit-save':
            // Without an id it is a new unit.
            $title = input('unit_title');
            $unit = $itemId ? managed_item($subject, 'units', 'unit_id', $itemId) : null;
            if ($error = check_title($title)) {
                flash("The unit wasn't saved. $error.", 'error');
            } elseif ($unit) {
                query('UPDATE units SET unit_title = ? WHERE unit_id = ?', [$title, $itemId]);
                flash('Unit saved');
            } else {
                query('INSERT INTO units (subject_id, unit_title, position) VALUES (?, ?, ?)', [$id, $title, next_position('units', $id)]);
                flash('Unit added');
            }
            break;
        case 'unit-up':
        case 'unit-down':
            move_item('units', 'unit_id', $itemId, $move, 'subject_id = ?', [$id]);
            break;
        case 'unit-delete':
            $unit = managed_item($subject, 'units', 'unit_id', $itemId);
            query('DELETE FROM units WHERE unit_id = ?', [$itemId]);
            flash('"' . $unit['unit_title'] . '" is deleted. Its lessons are still here.');
            break;
        case 'lesson-up':
        case 'lesson-down':
            $lesson = managed_item($subject, 'lessons', 'lesson_id', $itemId);
            move_item('lessons', 'lesson_id', $itemId, $move, 'subject_id = ? AND unit_id <=> ?', [$id, $lesson['unit_id']]);
            break;
        case 'lesson-delete':
            $lesson = managed_item($subject, 'lessons', 'lesson_id', $itemId);
            delete_with_files('lesson_id = ?', [$itemId], fn () => query('DELETE FROM lessons WHERE lesson_id = ?', [$itemId]));
            flash('"' . $lesson['lesson_title'] . '" is deleted');
            break;
        case 'file-delete':
            $file = managed_item($subject, 'resources', 'resource_id', $itemId);
            delete_with_files('resource_id = ?', [$itemId], fn () => query('DELETE FROM resources WHERE resource_id = ?', [$itemId]));
            flash('"' . $file['resource_title'] . '" is deleted');
            break;
    }
    redirect('manage-subject.php?id=' . $id);
}

$units = rows('SELECT * FROM units WHERE subject_id = ? ORDER BY position, unit_id', [$id]);
$lessons = by_unit(lessons_of($id));
$files = rows(
    'SELECT r.*, l.lesson_title FROM resources r LEFT JOIN lessons l ON l.lesson_id = r.lesson_id
     WHERE r.subject_id = ? ORDER BY r.lesson_id IS NOT NULL, l.position, r.kind, r.exam_year DESC, r.resource_title',
    [$id],
);

function lesson_items(int $subjectId, array $lessons): void
{
    if (!$lessons) {
        echo '<p class="muted small">No lessons here yet.</p>';
        return;
    }
    echo '<ul class="items">';
    foreach ($lessons as $i => $lesson) {
        $lessonId = $lesson['lesson_id'];
        echo "<li><a class=\"item\" href=\"edit-lesson.php?subject=$subjectId&amp;id=$lessonId\"><strong><bdi>" . e($lesson['lesson_title']) . '</bdi></strong></a><div class="item-actions">';
        if ($i > 0) {
            action_button('lesson-up', $lessonId, 'arrow-up', 'Move up');
        }
        if ($i < count($lessons) - 1) {
            action_button('lesson-down', $lessonId, 'arrow-down', 'Move down');
        }
        action_button('lesson-delete', $lessonId, 'trash-2', 'Delete ' . $lesson['lesson_title'],
            "Delete \"{$lesson['lesson_title']}\" with its files? Students lose their progress in it, and this can't be undone.");
        echo '</div></li>';
    }
    echo '</ul>';
}

page_start($subject['subject_name'], 'content.php');
?>
<div class="page-head">
  <div>
    <a class="link small" href="content.php">All subjects</a>
    <h1><bdi><?= e($subject['subject_name']) ?></bdi> <span class="pill"><?= $subject['branch'] ? BRANCHES[$subject['branch']] . ' branch' : 'Both branches' ?></span></h1>
  </div>
  <a class="btn btn-outline" href="edit-subject.php?id=<?= $id ?>"><?= icon('pencil') ?>Edit details</a>
</div>
<div class="stack">
  <section class="card">
    <div class="page-head">
      <h2>Units and lessons</h2>
      <a class="btn btn-primary" href="edit-lesson.php?subject=<?= $id ?>"><?= icon('plus') ?>New lesson</a>
    </div>
    <?php foreach ($units as $i => $unit): ?>
    <section class="unit">
      <div class="unit-head">
        <form class="inline-form" method="post">
          <?= token_field() ?>
          <input type="hidden" name="action" value="unit-save">
          <input type="hidden" name="id" value="<?= $unit['unit_id'] ?>">
          <input class="input" name="unit_title" value="<?= e($unit['unit_title']) ?>" dir="auto" aria-label="Unit title">
          <button class="btn btn-outline">Rename</button>
        </form>
        <div class="item-actions">
          <?php
          if ($i > 0) {
              action_button('unit-up', $unit['unit_id'], 'arrow-up', 'Move unit up');
          }
          if ($i < count($units) - 1) {
              action_button('unit-down', $unit['unit_id'], 'arrow-down', 'Move unit down');
          }
          action_button('unit-delete', $unit['unit_id'], 'trash-2', 'Delete unit ' . $unit['unit_title'], "Delete the unit \"{$unit['unit_title']}\"? Its lessons stay, without a unit.");
          ?>
        </div>
      </div>
      <?php lesson_items($id, $lessons[$unit['unit_id']] ?? []) ?>
    </section>
    <?php endforeach ?>
    <?php if (isset($lessons[0]) || !$units): ?>
    <section class="unit">
      <?php if ($units): ?><h3>Lessons without a unit</h3><?php endif ?>
      <?php lesson_items($id, $lessons[0] ?? []) ?>
    </section>
    <?php endif ?>
    <form class="inline-form new-unit" method="post">
      <?= token_field() ?>
      <input type="hidden" name="action" value="unit-save">
      <input class="input" name="unit_title" dir="auto" placeholder="Title of a new unit" aria-label="Title of a new unit">
      <button class="btn btn-outline"><?= icon('plus') ?>Add unit</button>
    </form>
  </section>
  <section class="card">
    <div class="page-head">
      <h2>PDF files and past exams</h2>
      <a class="btn btn-primary" href="edit-file.php?subject=<?= $id ?>"><?= icon('plus') ?>Upload a file</a>
    </div>
    <?php if (!$files): ?><p class="muted small">No files yet.</p><?php endif ?>
    <ul class="items">
      <?php foreach ($files as $file): ?>
      <li>
        <a class="item" href="edit-file.php?subject=<?= $id ?>&amp;id=<?= $file['resource_id'] ?>">
          <strong><bdi><?= e($file['resource_title']) ?></bdi></strong>
          <small><?= resource_about($file) ?> · <?= $file['lesson_title'] ? '<bdi>' . e($file['lesson_title']) . '</bdi>' : 'Whole subject' ?></small>
        </a>
        <div class="item-actions">
          <a class="btn btn-outline btn-icon" href="file.php?id=<?= $file['resource_id'] ?>" target="_blank" title="Open" aria-label="Open <?= e($file['resource_title']) ?>"><?= icon('file-text') ?></a>
          <?php action_button('file-delete', $file['resource_id'], 'trash-2', 'Delete ' . $file['resource_title'], "Delete the file \"{$file['resource_title']}\"? This can't be undone.") ?>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
</div>
<?php page_end();
