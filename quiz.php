<?php
// UC-09: answering a quiz. Answers are saved while the student works, so nothing is lost when the connection drops.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role('student');
$id = query_id();
$attempt = find_attempt($user['id'], $id);
if (!$attempt) {
    message_page(404, 'Quiz not found', 'Choose a quiz to start.', 'quizzes.php', 'See your quizzes');
}

if (is_post()) {
    $answers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
    $state = save_answers($user['id'], $id, $answers);
    if (input('action') === 'save') {
        header('Content-Type: application/json');
        echo json_encode(['state' => $state]);
        exit;
    }
    if (submit_attempt($id)) {
        redirect('result.php?id=' . $id);
    }
    flash('Answer the remaining questions, then submit again.', 'error');
    redirect("quiz.php?id=$id&check=1");
}
finish_expired($user['id']);
if ($attempt['submitted_at'] || find_attempt($user['id'], $id)['submitted_at']) {
    redirect('result.php?id=' . $id);
}

$questions = questions_of_version($attempt['version_id']);
$answers = saved_answers($id);
$check = isset($_GET['check']);

page_start($attempt['quiz_title'], 'quizzes.php');
?>
<form class="quiz-form" method="post" action="quiz.php?id=<?= $id ?>" data-quiz<?= $attempt['deadline_at'] ? ' data-seconds="' . $attempt['seconds_left'] . '"' : '' ?>>
  <?= token_field() ?>
  <div class="page-head">
    <div>
      <span class="pill"><bdi><?= e($attempt['subject_name']) ?></bdi></span>
      <h1 class="lesson-title" dir="auto"><?= e($attempt['quiz_title']) ?></h1>
    </div>
    <?php if ($attempt['deadline_at']): ?>
    <p class="timer" role="timer">Time left: <b data-timer><?= sprintf('%d:%02d', intdiv($attempt['seconds_left'], 60), $attempt['seconds_left'] % 60) ?></b></p>
    <?php else: ?>
    <p class="muted small">No time limit. You can leave and continue later.</p>
    <?php endif ?>
  </div>
  <div class="stack">
    <?php foreach ($questions as $i => $question): $questionId = $question['question_id']; ?>
    <fieldset class="card question<?= $check && !isset($answers[$questionId]) ? ' missing' : '' ?>">
      <legend>Question <?= $i + 1 ?> of <?= count($questions) ?></legend>
      <p class="question-text" dir="auto"><?= e($question['question_text']) ?></p>
      <?php foreach (choices($question) as $letter => $text): ?>
      <label class="branch">
        <input type="radio" name="answers[<?= $questionId ?>]" value="<?= $letter ?>"<?= ($answers[$questionId] ?? null) === $letter ? ' checked' : '' ?>>
        <span dir="auto"><?= e($text) ?></span>
      </label>
      <?php endforeach ?>
      <p class="error question-note">Choose an answer</p>
    </fieldset>
    <?php endforeach ?>
    <div class="submit-row">
      <button class="btn btn-primary">Submit answers</button>
      <p class="small muted" role="status" data-quiz-status></p>
    </div>
  </div>
</form>
<?php page_end();
