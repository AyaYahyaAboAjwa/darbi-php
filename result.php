<?php
// UC-10: the score of one attempt, with the student's answers and the correct ones.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role('student');
finish_expired($user['id']);
$id = query_id();
$result = find_attempt($user['id'], $id);
if (!$result) {
    message_page(404, 'Result not found', 'Choose one of your results.', 'quiz-history.php', 'See your results');
}
if (!$result['submitted_at']) {
    redirect('quiz.php?id=' . $id);
}
$questions = questions_of_version($result['version_id']);
$answers = saved_answers($id);
$topics = [];
foreach ($questions as $question) {
    $topics[$question['topic']] ??= ['right' => 0, 'total' => 0];
    $topics[$question['topic']]['total']++;
    $topics[$question['topic']]['right'] += (int) (($answers[$question['question_id']] ?? null) === $question['correct_option']);
}
$canRetake = in_array($result['quiz_id'], array_column(quizzes_for($user), 'quiz_id'), true);

page_start('Result: ' . $result['quiz_title'], 'quizzes.php');
?>
<div class="lesson">
  <div class="stack">
    <div>
      <span class="pill"><bdi><?= e($result['subject_name']) ?></bdi></span>
      <h1 class="lesson-title" dir="auto"><?= e($result['quiz_title']) ?></h1>
    </div>
    <?php foreach ($questions as $i => $question): $chosen = $answers[$question['question_id']] ?? null; $right = $chosen === $question['correct_option']; ?>
    <section class="card">
      <div class="question-head">
        <h2>Question <?= $i + 1 ?></h2>
        <span class="pill <?= $right ? 'pill-completed' : 'pill-wrong' ?>"><?= $right ? 'Correct' : 'Incorrect' ?></span>
      </div>
      <?php question_review($question, $chosen) ?>
    </section>
    <?php endforeach ?>
  </div>
  <aside class="stack">
    <section class="card form">
      <h2>Your score</h2>
      <p class="score"><?= score_label($result['score']) ?></p>
      <p class="muted small"><?= $result['correct_answers'] ?> of <?= $result['total_questions'] ?> correct · <?= date_label($result['submitted_at']) ?></p>
      <?php if ($canRetake): ?>
      <form method="post" action="start-quiz.php"><?= token_field() ?><input type="hidden" name="quiz" value="<?= $result['quiz_id'] ?>"><button class="btn btn-primary wide">Take again</button></form>
      <?php endif ?>
      <a class="btn btn-outline" href="quiz-history.php">All your results</a>
    </section>
    <section class="card form">
      <h2>By topic</h2>
      <?php foreach ($topics as $topic => ['right' => $right, 'total' => $total]) { meter((string) $topic, $right, $total); } ?>
    </section>
  </aside>
</div>
<?php page_end();
