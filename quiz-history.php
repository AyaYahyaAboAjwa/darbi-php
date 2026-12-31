<?php
// UC-10: every attempt of the student, newest first.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

const PER_PAGE = 20;

$user = require_role('student');
finish_expired($user['id']);
$total = value('SELECT COUNT(*) FROM results WHERE student_id = ? AND submitted_at IS NOT NULL', [$user['id']]);
$pages = max(1, (int) ceil($total / PER_PAGE));
$page = min($pages, max(1, query_id('page')));
$results = rows(
    'SELECT r.*, q.quiz_title, s.subject_name FROM results r JOIN quizzes q USING (quiz_id) JOIN subjects s USING (subject_id)
     WHERE r.student_id = ? AND r.submitted_at IS NOT NULL ORDER BY r.submitted_at DESC, r.result_id DESC LIMIT ' . PER_PAGE . ' OFFSET ' . ($page - 1) * PER_PAGE,
    [$user['id']],
);

page_start('Your results', 'quizzes.php');
?>
<div class="page-head"><h1>Your results</h1><a class="btn btn-outline" href="quizzes.php">Quizzes</a></div>
<?php if (!$results): ?>
<section class="card form">
  <p>You haven't finished a quiz yet. Complete one to see your results here.</p>
  <a class="btn btn-primary" href="quizzes.php">Choose a quiz</a>
</section>
<?php else: ?>
<section class="card">
  <ul class="items">
    <?php foreach ($results as $result): ?>
    <li>
      <a class="item result-row" href="result.php?id=<?= $result['result_id'] ?>">
        <span><strong><bdi><?= e($result['quiz_title']) ?></bdi></strong><small><bdi><?= e($result['subject_name']) ?></bdi> · <?= date_label($result['submitted_at']) ?></small></span>
        <span class="result-score"><b><?= score_label($result['score']) ?></b><small><?= $result['correct_answers'] ?> of <?= $result['total_questions'] ?></small></span>
      </a>
    </li>
    <?php endforeach ?>
  </ul>
  <?php page_links($page, $pages, 'quiz-history.php?page=') ?>
</section>
<?php endif;
page_end();
