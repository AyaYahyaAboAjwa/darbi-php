<?php
// UC-07: the subjects of the student's branch, with their units and lessons.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role('student');
$subjects = array_column(subjects_for_branch($user['branch']), null, 'subject_id');
$id = isset($_GET['id']) ? query_id() : array_key_first($subjects);
if (isset($_GET['id']) && !isset($subjects[$id])) {
    message_page(404, 'Subject not found', "It may have been removed, or it isn't in your branch.", 'subjects.php', 'See your subjects');
}

page_start('Subjects', 'subjects.php');
echo '<h1 class="page-title">Subjects <span class="pill">' . BRANCHES[$user['branch']] . ' branch</span></h1>';
if (!$subjects) {
    echo '<p class="card muted">No subjects have been added for your branch yet.</p>';
} else {
    $subject = $subjects[$id];
    $files = resources_of($id, null);
    $quizzes = array_filter(quizzes_for($user), fn ($quiz) => $quiz['subject_id'] === $id);
    subject_cards($subjects, $id);
    ?>
    <section class="card lessons">
      <h2><bdi><?= e($subject['subject_name']) ?></bdi> lessons</h2>
      <?php if ($subject['description']): ?><p class="muted" dir="auto"><?= e($subject['description']) ?></p><?php endif ?>
      <?php $number = 0; foreach (by_unit(lessons_of($id, $user['id'])) as $unitId => $lessons): ?>
        <h3 dir="auto"><?= $unitId ? e($lessons[0]['unit_title']) : 'Other lessons' ?></h3>
        <ol>
          <?php foreach ($lessons as $lesson): ?>
          <li>
            <a href="lesson.php?id=<?= $lesson['lesson_id'] ?>">
              <span><?= ++$number ?>. <bdi><?= e($lesson['lesson_title']) ?></bdi></span>
              <?= status_pill($lesson['status']) ?>
            </a>
          </li>
          <?php endforeach ?>
        </ol>
      <?php endforeach ?>
      <?php if (!$number): ?><p class="muted">No lessons have been added yet.</p><?php endif ?>
    </section>
    <?php if ($quizzes): ?>
    <section class="card lessons">
      <h2>Quizzes</h2>
      <?php quiz_list($quizzes) ?>
    </section>
    <?php endif ?>
    <?php if ($files): ?>
    <section class="card lessons">
      <h2>Files for the whole subject</h2>
      <?php resource_list($files) ?>
    </section>
    <?php endif;
}
page_end();
