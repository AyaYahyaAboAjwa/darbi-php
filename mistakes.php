<?php
// UC-14: Mistake Coach. The questions the student got wrong, beside the correct answers.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/insights.php';

const PER_PAGE = 10;

$user = require_role('student');
finish_expired($user['id']);
$all = mistakes($user);
$subjects = array_column($all, 'subject_name', 'subject_id');
$subjectId = isset($subjects[query_id('subject')]) ? query_id('subject') : 0;
$shown = $subjectId ? array_values(array_filter($all, fn ($mistake) => $mistake['subject_id'] === $subjectId)) : $all;
$pages = max(1, (int) ceil(count($shown) / PER_PAGE));
$page = min($pages, max(1, query_id('page')));
$hasResults = $all || value('SELECT COUNT(*) FROM results WHERE student_id = ? AND submitted_at IS NOT NULL', [$user['id']]);

page_start('Mistake Coach', 'mistakes.php');
?>
<div class="page-head"><h1>Mistake Coach</h1><a class="btn btn-outline" href="quiz-history.php">Your results</a></div>
<?php if (!$hasResults): ?>
<section class="card form">
  <p>Complete a quiz first. Your mistakes will appear here with the correct answers.</p>
  <a class="btn btn-primary" href="quizzes.php">Choose a quiz</a>
</section>
<?php elseif (!$all): ?>
<section class="card form"><p class="done"><?= icon('circle-check') ?>You have no wrong answers. Well done!</p></section>
<?php else: ?>
<?php if (count($subjects) > 1): ?>
<nav class="filters" aria-label="Subjects">
  <a class="pill" href="mistakes.php"<?= $subjectId ? '' : ' aria-current="page"' ?>>All subjects</a>
  <?php foreach ($subjects as $id => $name): ?><a class="pill" href="mistakes.php?subject=<?= $id ?>"<?= $id === $subjectId ? ' aria-current="page"' : '' ?>><bdi><?= e($name) ?></bdi></a><?php endforeach ?>
</nav>
<?php endif ?>
<div class="stack">
  <?php foreach (array_slice($shown, ($page - 1) * PER_PAGE, PER_PAGE) as $mistake): ?>
  <section class="card">
    <div class="question-head">
      <h2><bdi><?= e($mistake['subject_name']) ?></bdi> · <bdi><?= e($mistake['topic']) ?></bdi></h2>
      <span class="pill <?= $mistake['fixed'] ? 'pill-completed' : 'pill-wrong' ?>"><?= $mistake['fixed'] ? 'Correct last time' : ($mistake['times'] > 1 ? 'Wrong ' . $mistake['times'] . ' times' : 'Wrong') ?></span>
    </div>
    <?php question_review($mistake, $mistake['chosen_option']) ?>
    <p class="small muted mistake-from">From <a class="link" href="result.php?id=<?= $mistake['result_id'] ?>"><bdi><?= e($mistake['quiz_title']) ?></bdi></a>, <?= date_label($mistake['submitted_at']) ?></p>
  </section>
  <?php endforeach ?>
</div>
<?php page_links($page, $pages, 'mistakes.php?' . ($subjectId ? "subject=$subjectId&" : '') . 'page=') ?>
<?php endif;
page_end();
