<?php
// UC-17: creates a quiz, or changes its settings and questions. Earlier attempts keep their own version.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';
require __DIR__ . '/app/quizzes.php';

const MAX_MINUTES = 300;

$user = require_role(...STAFF);
$subject = managed_subject($user, query_id('subject'));
$subjectId = $subject['subject_id'];
$id = query_id();
$back = 'manage-quizzes.php?subject=' . $subjectId;
$quiz = isset($_GET['id'])
    ? managed_item($subject, 'quizzes', 'quiz_id', $id)
    : ['quiz_title' => '', 'lesson_id' => null, 'duration_minutes' => null, 'published' => 1, 'deleted' => 0];
if ($quiz['deleted']) {
    message_page(404, 'Quiz not found', 'It was deleted.', $back, 'Back to quizzes');
}
$lessons = array_column(lessons_of($subjectId), 'lesson_title', 'lesson_id');
$bank = array_column(rows('SELECT * FROM questions WHERE subject_id = ? AND archived = 0 ORDER BY topic, question_id', [$subjectId]), null, 'question_id');
$chosen = $id ? array_column(questions_of_version(value('SELECT MAX(version_id) FROM quiz_versions WHERE quiz_id = ?', [$id])), 'question_id') : [];
$errors = [];

if (is_post()) {
    $minutes = input('minutes');
    $posted = is_array($_POST['questions'] ?? null) ? $_POST['questions'] : [];
    $chosen = array_values(array_unique(array_map('intval', array_filter($posted, 'is_string'))));
    $quiz = [
        'quiz_title' => input('title'),
        'lesson_id' => input('lesson') === '' ? null : (int) input('lesson'),
        'duration_minutes' => $minutes,
        'published' => (int) (input('published') === '1'),
    ];
    $errors = array_filter([
        'title' => check_title($quiz['quiz_title']),
        'lesson' => $quiz['lesson_id'] !== null && !isset($lessons[$quiz['lesson_id']]) ? 'Choose a lesson from the list' : null,
        'minutes' => $minutes !== '' && (!ctype_digit($minutes) || (int) $minutes < 1 || (int) $minutes > MAX_MINUTES)
            ? 'Enter a number from 1 to ' . MAX_MINUTES . ', or leave it empty' : null,
        'questions' => match (true) {
            (bool) array_diff($chosen, array_keys($bank)) => 'The question bank has changed. Check your choices and save again.',
            !$chosen && $quiz['published'] => 'Choose at least one question, or hide the quiz until it is ready',
            default => null,
        },
    ]);
    if (!$errors) {
        $values = [$quiz['quiz_title'], $quiz['lesson_id'], $minutes === '' ? null : (int) $minutes, $quiz['published']];
        transaction(function () use (&$id, $subjectId, $values, $chosen) {
            lock_quizzes($subjectId);
            if ($id) {
                query('UPDATE quizzes SET quiz_title = ?, lesson_id = ?, duration_minutes = ?, published = ? WHERE quiz_id = ?', [...$values, $id]);
            } else {
                query('INSERT INTO quizzes (quiz_title, lesson_id, duration_minutes, published, subject_id) VALUES (?, ?, ?, ?, ?)', [...$values, $subjectId]);
                $id = (int) db()->lastInsertId();
            }
            set_quiz_questions($id, $chosen);
        });
        flash('Quiz saved. Earlier results stay as they were.');
        redirect($back);
    }
    http_response_code(422);
}

// The chosen questions come first, in their order in the quiz.
$chosen = array_values(array_intersect($chosen, array_keys($bank)));
$ordered = array_replace(array_flip($chosen), $bank);

page_start($id ? 'Edit quiz' : 'New quiz', 'manage-quizzes.php');
?>
<form class="card form editor" method="post" novalidate>
  <a class="link small" href="<?= $back ?>">Back to <bdi><?= e($subject['subject_name']) ?></bdi> quizzes</a>
  <h1><?= $id ? 'Edit quiz' : 'New quiz' ?></h1>
  <?= token_field() ?>
  <?php
  field('Title', 'title', ['value' => $quiz['quiz_title'], 'error' => $errors['title'] ?? null, 'autocomplete' => 'off']);
  select_field('Lesson', 'lesson', ['' => 'Whole subject'] + $lessons, $quiz['lesson_id'], $errors['lesson'] ?? null);
  field('Time limit in minutes', 'minutes', ['type' => 'number', 'value' => $quiz['duration_minutes'], 'error' => $errors['minutes'] ?? null, 'hint' => 'Leave it empty for no time limit']);
  ?>
  <label class="choice-row"><input type="checkbox" name="published" value="1"<?= $quiz['published'] ? ' checked' : '' ?>> Students can see this quiz</label>
  <fieldset class="choices">
    <legend>Questions, in the order that students see them</legend>
    <?php if (!$bank): ?>
    <p class="muted">The question bank is empty. <a class="link" href="edit-question.php?subject=<?= $subjectId ?>">Add a question first.</a></p>
    <?php endif ?>
    <ul class="items" data-sortable>
      <?php foreach ($ordered as $questionId => $question): ?>
      <li>
        <label class="item pick">
          <input type="checkbox" name="questions[]" value="<?= $questionId ?>"<?= in_array($questionId, $chosen, true) ? ' checked' : '' ?>>
          <span><strong dir="auto"><?= e($question['question_text']) ?></strong><small><bdi><?= e($question['topic']) ?></bdi> · <?= QUESTION_TYPES[$question['question_type']] ?></small></span>
        </label>
        <div class="item-actions">
          <button type="button" class="btn btn-outline btn-icon" data-move="up" title="Move up" aria-label="Move up"><?= icon('arrow-up') ?></button>
          <button type="button" class="btn btn-outline btn-icon" data-move="down" title="Move down" aria-label="Move down"><?= icon('arrow-down') ?></button>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
  </fieldset>
  <?php form_error($errors['questions'] ?? null) ?>
  <div class="buttons">
    <button class="btn btn-primary">Save quiz</button>
    <a class="btn btn-outline" href="<?= $back ?>">Cancel</a>
  </div>
</form>
<?php page_end();
