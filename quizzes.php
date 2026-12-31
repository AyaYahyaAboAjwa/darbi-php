<?php
// UC-09: the quizzes of the student's branch.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role('student');
finish_expired($user['id']);
$subjects = [];
foreach (quizzes_for($user) as $quiz) {
    $subjects[$quiz['subject_id']][] = $quiz;
}

page_start('Quizzes', 'quizzes.php');
?>
<div class="page-head">
  <h1>Quizzes <span class="pill"><?= BRANCHES[$user['branch']] ?> branch</span></h1>
  <a class="btn btn-outline" href="quiz-history.php">Your results</a>
</div>
<div class="stack">
  <?php if (!$subjects): ?><p class="card muted">There are no quizzes for your branch yet. Check back soon.</p><?php endif ?>
  <?php foreach ($subjects as $quizzes): ?>
  <section class="card">
    <h2><bdi><?= e($quizzes[0]['subject_name']) ?></bdi></h2>
    <?php quiz_list($quizzes) ?>
  </section>
  <?php endforeach ?>
</div>
<?php page_end();
