<?php
// UC-12: completed lessons, quiz results and recent activity, and which subjects need attention.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/insights.php';

$user = require_role('student');
finish_expired($user['id']);
$subjects = subject_progress($user);
$recent = recent_activity($user['id'], 8);
$results = rows('SELECT r.*, q.quiz_title FROM results r JOIN quizzes q USING (quiz_id) WHERE r.student_id = ? AND r.submitted_at IS NOT NULL ORDER BY r.submitted_at DESC, r.result_id DESC LIMIT 5', [$user['id']]);
$studied = [];
foreach (rows(
    "SELECT l.subject_id, l.lesson_id, l.lesson_title FROM progress p JOIN lessons l USING (lesson_id) LEFT JOIN units u ON u.unit_id = l.unit_id
     WHERE p.student_id = ? AND p.status = 'completed' ORDER BY u.unit_id IS NULL, u.position, l.position",
    [$user['id']],
) as $lesson) {
    $studied[$lesson['subject_id']][] = $lesson;
}

page_start('Your progress', 'progress.php');
?>
<h1 class="page-title">Your progress <span class="pill"><?= BRANCHES[$user['branch']] ?> branch</span></h1>
<?php if (!$recent): ?>
<section class="card form">
  <p>There is no progress to show yet. Open a lesson or take a quiz, and it will appear here.</p>
  <a class="btn btn-primary" href="subjects.php">Browse subjects</a>
</section>
<?php else: ?>
<div class="lesson">
  <div class="stack">
    <section class="card form"><?php meter('Lessons completed in all subjects', array_sum(array_column($subjects, 'completed')), array_sum(array_column($subjects, 'lessons'))) ?></section>
    <?php foreach ($subjects as $subject): $id = $subject['subject_id']; ?>
    <section class="card form">
      <div class="question-head">
        <h2 class="week-title"><a href="subjects.php?id=<?= $id ?>"><bdi><?= e($subject['subject_name']) ?></bdi></a></h2>
        <span class="pill pill-<?= $subject['status'] ?>"><?= SUBJECT_STATUSES[$subject['status']] ?></span>
      </div>
      <?php meter('Lessons completed', $subject['completed'], $subject['lessons']) ?>
      <p class="muted small"><?= $subject['average'] === null ? 'No quiz results yet' : 'Quiz average: ' . score_label($subject['average']) ?></p>
      <?php if (isset($studied[$id])): ?>
      <details>
        <summary><?= count_label(count($studied[$id]), 'studied topic', 'studied topics') ?></summary>
        <ul class="items"><?php foreach ($studied[$id] as $lesson): ?><li><a class="item" href="lesson.php?id=<?= $lesson['lesson_id'] ?>"><strong><bdi><?= e($lesson['lesson_title']) ?></bdi></strong></a></li><?php endforeach ?></ul>
      </details>
      <?php endif ?>
    </section>
    <?php endforeach ?>
  </div>
  <aside class="stack">
    <section class="card">
      <h2>Last quiz results</h2>
      <?php if (!$results): ?><p class="muted small">You haven't finished a quiz yet.</p><?php endif ?>
      <ul class="items">
        <?php foreach ($results as $result): ?>
        <li><a class="item result-row" href="result.php?id=<?= $result['result_id'] ?>"><span><strong><bdi><?= e($result['quiz_title']) ?></bdi></strong><small><?= date_label($result['submitted_at']) ?></small></span><span class="result-score"><b><?= score_label($result['score']) ?></b></span></a></li>
        <?php endforeach ?>
      </ul>
    </section>
    <section class="card">
      <h2>Recent activity</h2>
      <ul class="items">
        <?php foreach ($recent as $item): $text = '<strong><bdi>' . e($item['title']) . '</bdi></strong><small>' . $item['about'] . ' · ' . date_label($item['happened_at']) . '</small>'; ?>
        <li><?= $item['href'] ? '<a class="item" href="' . $item['href'] . '">' . $text . '</a>' : '<div class="item">' . $text . '</div>' ?></li>
        <?php endforeach ?>
      </ul>
    </section>
  </aside>
</div>
<?php endif;
page_end();
