<?php
// UC-13: Smart Weakness Detector. Topics with repeated mistakes, and what to do about each.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/insights.php';

$user = require_role('student');
finish_expired($user['id']);
$weak = weak_topics($user);
$suggestions = array_filter(suggested_tasks($user), fn ($task) => $task['why'] === 'Weak topic');
$suggestedTitles = array_map(fn ($task) => $task['subject_id'] . '|' . $task['title'], $suggestions);

page_start('Weak topics', 'weak-topics.php');
?>
<div class="page-head"><h1>Weak topics</h1><a class="btn btn-outline" href="mistakes.php">Your mistakes</a></div>
<?php if ($weak === null): ?>
<section class="card form">
  <p>There aren't enough quiz results yet to find repeated mistakes. Take more quizzes, or take the same quiz again.</p>
  <a class="btn btn-primary" href="quizzes.php">Choose a quiz</a>
</section>
<?php elseif (!$weak): ?>
<section class="card form">
  <p class="done"><?= icon('circle-check') ?>No weak topics were found. You have no repeated mistakes in your latest quizzes.</p>
  <a class="btn btn-outline" href="quizzes.php">Keep practising</a>
</section>
<?php else: ?>
<p class="muted small intro">These topics had mistakes in at least <?= REPEATED_MISTAKES ?> of the last <?= RECENT_ATTEMPTS ?> quizzes that asked about them. A topic leaves this list when you do better.</p>
<div class="stack">
  <?php foreach ($weak as $topic):
      $marks = $topic['lessons'] ? implode(', ', array_fill(0, count($topic['lessons']), '?')) : 'NULL';
      $lessons = rows("SELECT lesson_id, lesson_title FROM lessons WHERE lesson_id IN ($marks) ORDER BY position", $topic['lessons']);
      $files = rows("SELECT * FROM resources WHERE lesson_id IN ($marks) AND kind <> 'past_exam' ORDER BY kind, resource_title LIMIT 3", $topic['lessons']);
      $title = mb_substr('Review: ' . $topic['topic'], 0, 150);
  ?>
  <section class="card">
    <div class="question-head">
      <h2 class="week-title"><bdi><?= e($topic['topic']) ?></bdi> <span class="muted">· <bdi><?= e($topic['subject_name']) ?></bdi></span></h2>
      <span class="pill pill-wrong"><?= $topic['wrong'] ?> of <?= $topic['total'] ?> wrong</span>
    </div>
    <p class="muted small">Mistakes in <?= $topic['with_mistakes'] ?> of your last <?= $topic['attempt_count'] ?> quizzes on this topic.</p>
    <h3 class="day">What to review</h3>
    <?php if ($lessons): ?>
    <ul class="items">
      <?php foreach ($lessons as $lesson): ?><li><a class="item" href="lesson.php?id=<?= $lesson['lesson_id'] ?>"><strong><bdi><?= e($lesson['lesson_title']) ?></bdi></strong><small>Lesson</small></a></li><?php endforeach ?>
    </ul>
    <?php if ($files) { resource_list($files); } ?>
    <?php else: ?>
    <p class="small"><a class="link" href="subjects.php?id=<?= $topic['subject_id'] ?>">Open the lessons of <bdi><?= e($topic['subject_name']) ?></bdi></a></p>
    <?php endif ?>
    <div class="buttons">
      <a class="btn btn-outline" href="mistakes.php?subject=<?= $topic['subject_id'] ?>">See your mistakes</a>
      <?php if (in_array($topic['subject_id'] . '|' . $title, $suggestedTitles, true)): ?>
      <form method="post" action="plan.php"><?= token_field() ?><input type="hidden" name="action" value="suggested"><input type="hidden" name="back" value="weak-topics.php"><input type="hidden" name="title" value="<?= e($title) ?>"><input type="hidden" name="subject" value="<?= $topic['subject_id'] ?>">
        <button class="btn btn-primary">Add to today's tasks</button></form>
      <?php endif ?>
    </div>
  </section>
  <?php endforeach ?>
</div>
<?php endif;
page_end();
