<?php
// The Smart Assistant (report section 3.3.9): helps a student understand a lesson or a difficult topic.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/subjects.php';
require __DIR__ . '/app/assistant.php';

$user = require_role('student');
if (!assistant_is_set_up()) {
    message_page(503, 'Smart Assistant', 'The assistant is not set up yet. Until then, the lessons and your mistakes can help.', 'subjects.php', 'See your subjects');
}

$lessons = array_column(rows(
    'SELECT l.*, s.subject_name FROM lessons l JOIN subjects s ON s.subject_id = l.subject_id LEFT JOIN units u ON u.unit_id = l.unit_id
     WHERE s.branch IS NULL OR s.branch = ? ORDER BY s.position, s.subject_id, u.unit_id IS NULL, u.position, u.unit_id, l.position, l.lesson_id',
    [$user['branch']],
), null, 'lesson_id');
$question = '';
$lessonId = query_id('lesson');
$error = null;

if (is_post() && input('action') === 'clear') {
    clear_questions($user['id']);
    flash('Your questions are deleted');
    redirect('assistant.php');
}
if (is_post()) {
    $question = input('question');
    $lessonId = (int) input('lesson');
    $error = match (true) {
        $question === '' => 'Write your question',
        $lessonId !== 0 && !isset($lessons[$lessonId]) => 'This lesson is no longer available. Choose another one.',
        default => check_text($question, MAX_QUESTION),
    };
    if (!$error) {
        // The answer can take a while, and the student's other pages don't have to wait for it.
        session_write_close();
        $error = ask_assistant($user['id'], $lessons[$lessonId] ?? null, $question);
        if (!$error) {
            redirect('assistant.php' . ($lessonId ? "?lesson=$lessonId" : ''));
        }
    }
    http_response_code(422);
}

$left = questions_left($user['id']);
$answers = answered_questions($user['id']);
$choices = ['' => 'No lesson in particular'];
foreach ($lessons as $id => $lesson) {
    $choices[$id] = $lesson['subject_name'] . ' › ' . $lesson['lesson_title'];
}

page_start('Smart Assistant', 'assistant.php');
?>
<div class="editor stack">
  <div class="page-head"><h1>Smart Assistant</h1><span class="pill"><?= count_label($left, 'question', 'questions') ?> left today</span></div>
  <form class="card form" method="post" action="assistant.php" novalidate>
    <p class="muted small">Ask about anything you find difficult, in Arabic or English.</p>
    <?= token_field() ?>
    <?php select_field('About', 'lesson', $choices, $lessonId ?: '') ?>
    <?php text_area('Your question', 'question', $question, 4, $error, 'Up to ' . number_format(MAX_QUESTION) . " characters. Don't write your name, phone number or other personal details.") ?>
    <button class="btn btn-primary"<?= $left ? '' : ' disabled' ?>>Ask</button>
    <?php if ($left): ?><p class="busy muted small" role="status">Writing the answer. This can take half a minute.</p><?php endif ?>
    <p class="hint">Answers are written by artificial intelligence and can be wrong. Check them with the lesson or your teacher. Your question and the text of the lesson are sent to Google Gemini, without your name or email, and Google may use them to improve its products.</p>
  </form>
  <?php foreach ($answers as $answer): ?>
  <article class="card">
    <p class="muted small"><bdi><?= e($answer['lesson_title'] ?? 'General question') ?></bdi> · <?= date('j M, H:i', strtotime($answer['asked_at'])) ?></p>
    <h2 class="question-text" dir="auto"><?= e(isolate_equations($answer['question'])) ?></h2>
    <p class="text" dir="auto"><?= e(isolate_equations($answer['answer'])) ?></p>
  </article>
  <?php endforeach ?>
  <?php if ($answers): ?>
  <form method="post" action="assistant.php" data-confirm="Delete all your questions and answers? This can't be undone."><?= token_field() ?><input type="hidden" name="action" value="clear">
    <button class="link-button">Delete my questions</button></form>
  <?php endif ?>
</div>
<?php page_end();
